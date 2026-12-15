import { downloadMediaMessage } from '@whiskeysockets/baileys';
import pino from 'pino';
import { config, resolveOwnerJids } from '../config.js';
import { log } from '../utils/logger.js';
import { checkAndProcessAntiSpam } from '../services/antiSpam.js';
import { isGroupOpened } from '../services/groupMode.js';
import { isUserAuthorized, isOwner, normalizeId } from '../services/authService.js';
import { getGroupMetadata, isGroupAdmin } from '../utils/group.js';
import { globalCache } from '../utils/cache.js';
import { findViewOnce, mediaKeyOf, downloadViewOnce, sendMediaBuffer, unwrapMessageContent } from '../utils/viewonce.js';
import { sendWithHumanDelay, sleep } from '../utils/stealth.js';
import { rememberSentMessage } from '../utils/messageStore.js';
import { handleIncomingDmAi, recordEvent, recordChatMessage } from '../laravelClient.js';

const silentMediaLogger = pino({ level: 'silent' });

// Rolling recent messages per group so the AI understands who is talking to whom
const groupContextBuffer = new Map();
const lastGroupReplyAt = new Map();
const GROUP_REPLY_COOLDOWN_MS = 8000;

function pushGroupContext(groupJid, speaker, text) {
    if (!groupJid || !text) return;
    const arr = groupContextBuffer.get(groupJid) || [];
    arr.push(`[${speaker}]: ${text.slice(0, 220)}`);
    if (arr.length > 8) arr.shift();
    groupContextBuffer.set(groupJid, arr);
}

async function resolveSenderNumber(sock, senderJid, msg) {
    let pn = msg.key?.participantPn;
    if (!pn && senderJid?.endsWith('@lid')) {
        try {
            pn = await sock.signalRepository?.lidMapping?.getPNForLID?.(senderJid);
        } catch {}
    }
    return (pn || senderJid || '').split('@')[0].split(':')[0];
}

function guessMediaMeta(mediaType, mediaParent) {
    const t = mediaType.toLowerCase();
    const inner = mediaParent?.[mediaType] || {};
    if (t.includes('image')) return { shortType: 'image', mime: inner.mimetype || 'image/jpeg' };
    if (t.includes('video') || t.includes('ptv')) return { shortType: 'video', mime: inner.mimetype || 'video/mp4' };
    if (t.includes('audio')) return { shortType: 'audio', mime: inner.mimetype || 'audio/ogg' };
    return { shortType: 'document', mime: inner.mimetype || 'application/octet-stream' };
}

function getMessageContextInfo(message) {
    const inner = unwrapMessageContent(message);
    if (!inner || typeof inner !== 'object') return null;
    for (const val of Object.values(inner)) {
        if (val && typeof val === 'object' && val.contextInfo) {
            return val.contextInfo;
        }
    }
    return inner.contextInfo || null;
}

function isBotMentionedOrReplied(sock, msg, body) {
    const contextInfo = getMessageContextInfo(msg.message);
    const botPn = normalizeId(sock?.user?.id);
    const botLid = normalizeId(sock?.user?.lid);

    if (contextInfo?.participant) {
        const qp = normalizeId(contextInfo.participant);
        if (qp && (qp === botPn || qp === botLid)) return true;
    }

    const mentioned = contextInfo?.mentionedJid || [];
    for (const jid of mentioned) {
        const mj = normalizeId(jid);
        if (mj && (mj === botPn || mj === botLid)) return true;
    }

    if (botPn && body.includes(`@${botPn}`)) return true;
    if (botLid && body.includes(`@${botLid}`)) return true;

    const lower = body.toLowerCase();
    return lower.includes('pdg') || lower.includes((config.botName || 'j4y3').toLowerCase());
}

function isLowSignalNoise(text) {
    const t = text.trim().toLowerCase();
    if (t.length <= 2) return true;
    return /^(ok+|oui+|non+|mdr+|lol+|ptdr+|haha+|aha+|cv+|bien|merci|cc+|yo+|salut|👍+|😂+|❤️+|😭+|🙏+|🔥+)$/i.test(t);
}

async function handleViewOnceCapture(sock, msg, remoteJid, participantJid) {
    const hit = findViewOnce(msg.message || {});
    if (!hit) return;

    const dedupKey = mediaKeyOf(hit.mediaParent, hit.mediaType) || (msg.key?.id ? `vo:${msg.key.id}` : null);
    if (dedupKey) {
        if (globalCache.has(dedupKey)) return;
        globalCache.add(dedupKey);
    }

    try {
        const senderJid = participantJid || remoteJid;
        const senderNumber = await resolveSenderNumber(sock, senderJid, msg);
        const isGroupChat = remoteJid.endsWith('@g.us');

        log.info(`[VIEW-ONCE] 👁️ Vue unique reçue de +${senderNumber} (${isGroupChat ? 'Groupe' : 'Privé'}).`);

        const buffer = await downloadViewOnce(sock, msg, hit.mediaParent, hit.mediaType);
        const originalCaption = hit.mediaParent?.[hit.mediaType]?.caption
            ? String(hit.mediaParent[hit.mediaType].caption)
            : '';

        let sourceLabel = 'Discussion privée';
        if (isGroupChat) {
            const meta = await getGroupMetadata(sock, remoteJid);
            sourceLabel = `Groupe "${meta?.subject || remoteJid}"`;
        }

        const { shortType, mime } = guessMediaMeta(hit.mediaType, hit.mediaParent);
        const mediaBase64 = buffer && buffer.length <= 16 * 1024 * 1024 ? buffer.toString('base64') : null;

        const evRes = await recordEvent({
            event_type: 'view_once',
            chat_jid: remoteJid,
            sender_phone: senderNumber,
            sender_name: msg.pushName || null,
            source_label: sourceLabel,
            media_type: shortType,
            content: originalCaption || `[Vue Unique ${shortType}]`,
            media_base64: mediaBase64,
            media_mime: mime,
            metadata: { mode: 'auto' },
        });

        await recordChatMessage({
            chat_jid: remoteJid,
            chat_name: isGroupChat ? sourceLabel.replace(/^Groupe "|"/g, '') : (msg.pushName || `+${senderNumber}`),
            sender_phone: senderNumber,
            sender_name: msg.pushName || null,
            is_group: isGroupChat,
            direction: 'in',
            message_type: shortType,
            is_view_once: true,
            body: originalCaption || `[Vue Unique ${shortType}]`,
            media_url: evRes?.media_url || null,
            media_base64: evRes?.media_url ? null : mediaBase64,
            media_mime: mime,
            wa_message_id: msg.key?.id ? `vo:${msg.key.id}` : null,
        });

        const ownerJids = await resolveOwnerJids(sock);
        const botSelfJid = sock?.user?.id ? `${sock.user.id.split(':')[0].split('@')[0]}@s.whatsapp.net` : null;
        const targets = [...ownerJids];
        if (botSelfJid && !targets.includes(botSelfJid)) {
            targets.push(botSelfJid);
        }
        if (targets.length === 0) return;

        const caption =
            `👁️ *VUE UNIQUE CAPTURÉE (AUTO)*\n` +
            `👤 *Expéditeur :* +${senderNumber}\n` +
            `📍 *Provenance :* ${sourceLabel}` +
            (originalCaption ? `\n📝 *Légende :* ${originalCaption}` : '');

        let forwardedTo = null;
        let lastSendErr = null;
        for (const targetJid of targets) {
            try {
                await sendMediaBuffer(
                    (jid, payload, opts) => sock.sendMessage(jid, payload, opts),
                    targetJid,
                    hit.mediaType,
                    buffer,
                    caption,
                    {},
                    hit.mediaObject
                );
                forwardedTo = targetJid;
                // Si le 1er destinataire n'est pas le compte connecté lui-même, envoie aussi au compte connecté ("Vous")
                if (botSelfJid && targetJid !== botSelfJid) {
                    await sendMediaBuffer(
                        (jid, payload, opts) => sock.sendMessage(jid, payload, opts),
                        botSelfJid,
                        hit.mediaType,
                        buffer,
                        caption,
                        {},
                        hit.mediaObject
                    ).catch(() => {});
                }
                break;
            } catch (sendErr) {
                lastSendErr = sendErr;
            }
        }

        if (forwardedTo) {
            log.success(`[VIEW-ONCE] ✅ Vue unique (+${senderNumber}) transmise vers ${forwardedTo}.`);
        } else if (lastSendErr) {
            log.warn(`[VIEW-ONCE] Capturée en base mais échec transfert WhatsApp: ${lastSendErr.message || lastSendErr}`);
        }
    } catch (err) {
        log.error('[VIEW-ONCE] Échec de la capture:', err.message || err);
        await recordEvent({
            event_type: 'view_once',
            chat_jid: remoteJid,
            sender_phone: (participantJid || remoteJid).split('@')[0].split(':')[0],
            sender_name: msg.pushName || null,
            source_label: 'Erreur capture Vue Unique',
            media_type: 'text',
            content: `[Échec décryptage Vue Unique] ${err.message || 'erreur inconnue'}`,
            metadata: { error: err.message || String(err) },
        }).catch(() => {});
    }
}

async function handleAiAutoReply(sock, msg, remoteJid, participantJid, isGroup) {
    const senderNum = await resolveSenderNumber(sock, participantJid || remoteJid, msg);
    const num = senderNum.replace(/\D/g, '');

    if (Array.isArray(config.aiBlockedNumbers) && config.aiBlockedNumbers.includes(num)) return;
    if (!isGroup && Array.isArray(config.aiAllowedNumbers) && config.aiAllowedNumbers.length > 0 && !config.aiAllowedNumbers.includes(num)) {
        return;
    }

    if (isGroup) {
        const isGroupAllowed = config.aiRespondToGroups || (Array.isArray(config.aiAllowedGroups) && config.aiAllowedGroups.includes(remoteJid));
        if (!isGroupAllowed) return;
    }

    const body = extractBody(msg.message).trim();
    if (!body) return;

    const senderLabel = msg.pushName || `+${num}`;
    let groupSubject = null;
    let isMentioned = false;
    let recentGroupContext = [];

    if (isGroup) {
        isMentioned = isBotMentionedOrReplied(sock, msg, body);
        recentGroupContext = [...(groupContextBuffer.get(remoteJid) || [])];
        pushGroupContext(remoteJid, senderLabel, body);

        // Human-like filtering in busy groups:
        // Don't reply to short noise unless directly addressed, and respect cooldown
        if (!isMentioned && isLowSignalNoise(body)) return;

        const lastAt = lastGroupReplyAt.get(remoteJid) || 0;
        if (!isMentioned && Date.now() - lastAt < GROUP_REPLY_COOLDOWN_MS) return;

        const meta = await getGroupMetadata(sock, remoteJid);
        groupSubject = meta?.subject || remoteJid;
    }

    try {
        // Génère d'abord la réponse IA AVANT d'afficher "en train d'écrire..."
        const res = await handleIncomingDmAi({
            from: num || senderLabel,
            message: body,
            senderName: msg.pushName || null,
            isGroup,
            groupJid: isGroup ? remoteJid : null,
            groupSubject,
            isMentioned,
            recentGroupContext,
        });

        if (!res?.handled || res?.skipped || !res?.reply) {
            if (res?.error) {
                log.warn(`[AI AUTO] Réponse ignorée (${remoteJid}): ${res.error}`);
            }
            return;
        }

        // Simulation humaine uniquement quand le message est prêt à partir
        await sleep(300 + Math.floor(Math.random() * 500));
        await sock.readMessages([msg.key]).catch(() => {});
        await sock.presenceSubscribe(remoteJid).catch(() => {});
        await sock.sendPresenceUpdate('composing', remoteJid).catch(() => {});

        const delay = Math.min(Math.max(Number(res.typing_delay_ms || 1800), 900), 4500);
        await sleep(delay);
        await sock.sendPresenceUpdate('paused', remoteJid).catch(() => {});

        let sent = null;
        try {
            sent = await sock.sendMessage(remoteJid, { text: res.reply }, { quoted: msg });
        } catch (quoteErr) {
            log.warn(`[AI AUTO] Envoi avec citation échoué (${quoteErr.message}), nouvel envoi direct...`);
            sent = await sock.sendMessage(remoteJid, { text: res.reply });
        }

        if (sent?.key) {
            rememberSentMessage(sent.key);
        }

        await recordChatMessage({
            chat_jid: remoteJid,
            chat_name: isGroup ? groupSubject : (msg.pushName || null),
            sender_name: config.botName || 'Bot IA',
            is_group: isGroup,
            direction: 'out',
            message_type: 'text',
            body: res.reply,
            wa_message_id: sent?.key?.id || null,
        });

        if (isGroup) {
            lastGroupReplyAt.set(remoteJid, Date.now());
            pushGroupContext(remoteJid, config.botName || 'Moi', res.reply);
        }
        log.success(`[AI AUTO] ✅ Réponse envoyée dans ${remoteJid}.`);
    } catch (err) {
        await sock.sendPresenceUpdate('paused', remoteJid).catch(() => {});
        log.error(`[AI AUTO] Erreur: ${err.message}`);
        await recordEvent({
            event_type: 'ai_reply',
            chat_jid: remoteJid,
            sender_phone: num || senderLabel,
            sender_name: msg.pushName || null,
            source_label: isGroup ? `Erreur groupe: ${groupSubject || remoteJid}` : 'Erreur réponse DM',
            media_type: 'text',
            content: body,
            reply_text: `[ÉCHEC ENVOI] ${err.message || 'erreur inconnue'}`,
            metadata: { error: err.message || String(err), is_group: isGroup },
        }).catch(() => {});
    }
}

function extractBody(message) {
    const inner = unwrapMessageContent(message);
    return (
        inner?.conversation ||
        inner?.extendedTextMessage?.text ||
        inner?.imageMessage?.caption ||
        inner?.videoMessage?.caption ||
        inner?.documentMessage?.caption ||
        ''
    );
}

function extractRegularMedia(message) {
    const inner = unwrapMessageContent(message);
    if (!inner || typeof inner !== 'object') return null;
    if (inner.imageMessage) return { type: 'image', mime: inner.imageMessage.mimetype || 'image/jpeg', caption: inner.imageMessage.caption || '' };
    if (inner.videoMessage) return { type: 'video', mime: inner.videoMessage.mimetype || 'video/mp4', caption: inner.videoMessage.caption || '' };
    if (inner.ptvMessage) return { type: 'video', mime: inner.ptvMessage.mimetype || 'video/mp4', caption: '' };
    if (inner.audioMessage) return { type: 'audio', mime: inner.audioMessage.mimetype || 'audio/ogg', caption: '' };
    if (inner.stickerMessage) return { type: 'sticker', mime: inner.stickerMessage.mimetype || 'image/webp', caption: '' };
    if (inner.documentMessage) return { type: 'document', mime: inner.documentMessage.mimetype || 'application/octet-stream', caption: inner.documentMessage.fileName || '' };
    return null;
}

async function logRegularChatMessage(sock, msg, remoteJid, participantJid, isGroup) {
    try {
        if (findViewOnce(msg.message || {})) return;
        const text = extractBody(msg.message).trim();
        const mediaMeta = extractRegularMedia(msg.message);
        if (!text && !mediaMeta) return;

        const senderJid = participantJid || remoteJid;
        const senderNum = await resolveSenderNumber(sock, senderJid, msg);
        let chatName = msg.pushName || (senderNum ? `+${senderNum}` : null);
        if (isGroup) {
            const meta = await getGroupMetadata(sock, remoteJid);
            chatName = meta?.subject || remoteJid;
        }

        let mediaBase64 = null;
        if (mediaMeta) {
            try {
                const buf = await downloadMediaMessage(msg, 'buffer', {}, { logger: silentMediaLogger, reuploadRequest: sock.updateMediaMessage });
                if (buf && buf.length <= 16 * 1024 * 1024) {
                    mediaBase64 = buf.toString('base64');
                }
            } catch {}
        }

        await recordChatMessage({
            chat_jid: remoteJid,
            chat_name: chatName,
            sender_phone: senderNum || null,
            sender_name: msg.key?.fromMe ? 'Moi' : (msg.pushName || null),
            is_group: isGroup,
            direction: msg.key?.fromMe ? 'out' : 'in',
            message_type: mediaMeta ? mediaMeta.type : 'text',
            is_view_once: false,
            body: text || (mediaMeta?.caption ? String(mediaMeta.caption) : null),
            media_base64: mediaBase64,
            media_mime: mediaMeta?.mime || null,
            wa_message_id: msg.key?.id || null,
        });
    } catch {}
}

function timestampToMs(ts) {
    if (!ts) return null;
    const seconds = typeof ts === 'number' ? ts : (ts.toNumber ? ts.toNumber() : ts.low || Number(ts));
    return seconds * 1000;
}

export async function handleIncomingMessage({ sock, m, commandHandler, isBotReady }) {
    try {
        if (!m.messages || m.messages.length === 0) return;
        if (!isBotReady()) return;
        if (m.type !== 'notify') return;

        for (const msg of m.messages) {
            await processMessage(sock, msg, commandHandler);
        }
    } catch (error) {
        log.error('Erreur dans messageHandler:', error);
    }
}

async function processMessage(sock, msg, commandHandler) {
    if (!msg.message) return;

    const msgMs = timestampToMs(msg.messageTimestamp);
    if (msgMs && Date.now() - msgMs > config.maxMessageAgeMs) return;

    const stanzaId = msg.key?.id;
    if (stanzaId) {
        if (globalCache.has(stanzaId)) return;
        globalCache.add(stanzaId);
    }

    const remoteJid = msg.key.remoteJid;
    if (!remoteJid || remoteJid === 'status@broadcast') return;

    const participantJid = msg.key.participant;
    const sender = participantJid || remoteJid;
    const isGroup = remoteJid.endsWith('@g.us');

    if (config.captureAllVV && !msg.key.fromMe) {
        await handleViewOnceCapture(sock, msg, remoteJid, participantJid);
    }

    logRegularChatMessage(sock, msg, remoteJid, participantJid, isGroup);

    if (msg.key.fromMe && !config.allowSelfResponse) return;

    if (await checkAndProcessAntiSpam({ sock, remoteJid, sender })) return;

    const trimmedBody = extractBody(msg.message).trim();
    const isPrefixed = trimmedBody.startsWith(config.prefix) || trimmedBody.startsWith('/');

    if (!isPrefixed) {
        if (config.aiAutoReply && !msg.key.fromMe) {
            await handleAiAutoReply(sock, msg, remoteJid, participantJid, isGroup);
        }
        return;
    }

    await dispatchCommand({ sock, msg, commandHandler, remoteJid, sender, isGroup, trimmedBody });
}

async function dispatchCommand({ sock, msg, commandHandler, remoteJid, sender, isGroup, trimmedBody }) {
    const usedPrefix = trimmedBody.startsWith(config.prefix) ? config.prefix : '/';
    const args = trimmedBody.slice(usedPrefix.length).trim().split(/ +/);
    const commandName = args.shift().toLowerCase();

    const command = commandHandler.getCommand(commandName);
    if (!command) return;

    const isSenderOwner = isOwner(sock, sender, msg);

    if (command.ownerOnly && !isSenderOwner) {
        await sock.sendMessage(remoteJid, { text: '🚫 *Accès refusé :* Cette commande est strictement réservée au créateur du bot.' }, { quoted: msg });
        return;
    }

    if (!isGroup && !command.publicInDm && !isUserAuthorized(sock, sender, msg)) {
        log.warn(`Commande '${commandName}' ignorée en DM (non autorisé: ${sender.split('@')[0]})`);
        return;
    }

    if (isGroup) {
        const meta = await getGroupMetadata(sock, remoteJid);
        const isAdmin = isSenderOwner || (meta && isGroupAdmin(meta, sender));

        if (command.requiresGroupOpen && !isGroupOpened(remoteJid) && !isSenderOwner) {
            await sock.sendMessage(remoteJid, {
                text: `⚠️ *Commande inactive :* \`${config.prefix}${command.name}\` nécessite d'activer le mode via \`${config.prefix}open-group\`.`,
            }, { quoted: msg });
            return;
        }

        const openGroupBypass = command.requiresGroupOpen && isGroupOpened(remoteJid) && command.adminOnly !== true;
        const isMemberAllowed = command.allowMembers === true || openGroupBypass;

        if (!isAdmin && !isMemberAllowed) {
            await sock.sendMessage(remoteJid, { text: '🚫 *Accès restreint :* Seuls les administrateurs peuvent utiliser cette commande.' }, { quoted: msg });
            return;
        }
    }

    log.cmd(sender, `${usedPrefix}${commandName}`);

    try {
        await command.execute({
            sock,
            msg,
            remoteJid,
            args,
            sender,
            body: trimmedBody,
            commandHandler,
            commands: commandHandler.commands,
            startTime: Date.now(),
        });
    } catch (err) {
        log.error(`Erreur lors de l'exécution de '${commandName}':`, err.message || err);
        try {
            await sock.sendMessage(remoteJid, { text: `❌ Une erreur est survenue lors de l'exécution de \`${commandName}\`.` }, { quoted: msg });
        } catch {}
    }
}
