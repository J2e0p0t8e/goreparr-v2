import { downloadMediaMessage } from '@whiskeysockets/baileys';
import { config, getOwnerJid } from '../config.js';
import { log, logger } from '../utils/logger.js';
import { sendWithHumanDelay } from '../utils/stealth.js';
import { getGroupMetadata } from '../utils/group.js';
import { globalCache } from '../utils/cache.js';
import { pushConfigToLaravel, recordEvent } from '../laravelClient.js';

const messageCache = new Map();
const CACHE_LIMIT = config.antiDeleteCacheLimit || 500;
const deletedHistory = new Map();
const MAX_DELETED_HISTORY = 20;

function focusSet() {
    return new Set(Array.isArray(config.antiDeleteFocusJids) ? config.antiDeleteFocusJids : []);
}

export async function addFocus(jid) {
    const set = focusSet();
    set.add(jid);
    config.antiDeleteFocusJids = Array.from(set);
    await pushConfigToLaravel({ anti_delete_focus_jids: config.antiDeleteFocusJids });
}

export async function removeFocus(jid) {
    const set = focusSet();
    set.delete(jid);
    config.antiDeleteFocusJids = Array.from(set);
    await pushConfigToLaravel({ anti_delete_focus_jids: config.antiDeleteFocusJids });
}

export async function clearFocus() {
    config.antiDeleteFocusJids = [];
    await pushConfigToLaravel({ anti_delete_focus_jids: [] });
}

export function getFocusList() {
    return Array.from(focusSet());
}

function mediaInfoForType(type) {
    switch (type) {
        case 'imageMessage':
            return { mediaType: 'image', mime: 'image/jpeg' };
        case 'videoMessage':
            return { mediaType: 'video', mime: 'video/mp4' };
        case 'audioMessage':
            return { mediaType: 'audio', mime: 'audio/ogg' };
        case 'stickerMessage':
            return { mediaType: 'sticker', mime: 'image/webp' };
        default:
            return { mediaType: 'text', mime: null };
    }
}

export const reportRevocation = async (sock, deletedId) => {
    if (!config.antiDeleteEnabled) {
        log.info(`[ANTIDELETE] Suppression ignorée (ID: ${deletedId}) car l'option est sur OFF.`);
        return;
    }

    if (!deletedId) return;
    const revokeKey = `revoked:${deletedId}`;
    if (globalCache.has(revokeKey)) return;
    globalCache.add(revokeKey);

    const cached = messageCache.get(deletedId);
    if (!cached) {
        log.info(`[ANTIDELETE] Message ${deletedId} supprimé mais absent du cache.`);
        return;
    }

    if (cached.chat === 'status@broadcast' && config.antiDeleteStatusEnabled === false) {
        messageCache.delete(deletedId);
        return;
    }

    if (
        cached.chat.endsWith('@g.us') &&
        Array.isArray(config.antiDeleteSkipGroups) &&
        config.antiDeleteSkipGroups.includes(cached.chat)
    ) {
        messageCache.delete(deletedId);
        return;
    }

    const focus = focusSet();
    if (focus.size > 0) {
        const senderNum = cached.from.split('@')[0].split(':')[0];
        const chatNum = cached.chat.split('@')[0].split(':')[0];
        const senderPnNum = cached.fromPn ? cached.fromPn.split('@')[0].split(':')[0] : null;

        const isTargeted = Array.from(focus).some((jid) =>
            cached.from.includes(jid) ||
            cached.chat.includes(jid) ||
            senderNum === jid ||
            chatNum === jid ||
            (senderPnNum && (senderPnNum === jid || cached.fromPn.includes(jid)))
        );

        if (!isTargeted) return;
    }

    try {
        const botJid = sock.user?.id ? (sock.user.id.split(':')[0] + '@s.whatsapp.net') : null;
        const ownerJid = getOwnerJid();
        const destination = config.antiDeleteChat || ownerJid || botJid || cached.chat;

        const senderRaw = (cached.fromPn || cached.from).split('@')[0].split(':')[0];
        const senderDisplay = cached.pushName ? `${cached.pushName} (+${senderRaw})` : `+${senderRaw}`;

        const isGroup = cached.chat.endsWith('@g.us');
        const isStatus = cached.chat === 'status@broadcast';

        let typeLabel;
        let sourceLabel;
        let typeIcon;
        if (isStatus) {
            typeIcon = '📸';
            typeLabel = 'Statut supprimé';
            sourceLabel = `Statut de ${senderDisplay}`;
        } else if (isGroup) {
            let groupName = cached.chat.split('@')[0];
            const meta = await getGroupMetadata(sock, cached.chat);
            if (meta?.subject) groupName = meta.subject;
            typeIcon = '👥';
            typeLabel = 'Message de groupe supprimé';
            sourceLabel = `Groupe "${groupName}"`;
        } else {
            typeIcon = '💬';
            typeLabel = 'Message privé supprimé';
            sourceLabel = `Chat privé avec ${senderDisplay}`;
        }

        const timestampVal =
            typeof cached.timestamp === 'object' && cached.timestamp.toNumber
                ? cached.timestamp.toNumber()
                : Number(cached.timestamp);
        const time = new Date(timestampVal * 1000).toLocaleString('fr-FR');

        const report =
            `╭───〔 ❌ *${typeLabel.toUpperCase()}* 〕───⬣\n` +
            `│ ${typeIcon} *Type:* ${typeLabel}\n` +
            `│ 👤 *Auteur:* ${senderDisplay}\n` +
            `│ 📍 *Source:* ${sourceLabel}\n` +
            `│ ⏰ *Heure:* ${time}\n` +
            `│ 💬 *Contenu:* ${cached.content || '(Pas de texte)'}\n` +
            `│ 🆔 *Message ID:* \`${cached.id || deletedId}\`\n` +
            `╰──────────────⬣`;

        const history = deletedHistory.get(cached.chat) || [];
        history.unshift({
            ...cached,
            deleteTimestamp: Date.now(),
            report,
            typeLabel,
            sourceLabel,
        });
        if (history.length > MAX_DELETED_HISTORY) history.pop();
        deletedHistory.set(cached.chat, history);

        const { mediaType, mime } = mediaInfoForType(cached.type);
        const mediaBase64 =
            cached.media && cached.media.length <= 16 * 1024 * 1024
                ? cached.media.toString('base64')
                : null;

        await recordEvent({
            event_type: 'anti_delete',
            chat_jid: cached.chat,
            sender_phone: senderRaw,
            sender_name: cached.pushName || null,
            source_label: sourceLabel,
            media_type: mediaType,
            content: cached.content || null,
            media_base64: mediaBase64,
            media_mime: cached.mediaMime || mime,
            metadata: { message_id: deletedId, type_label: typeLabel },
        });

        const destinations = new Set();
        if (destination) destinations.add(destination);
        if (ownerJid) destinations.add(ownerJid);

        for (const targetDm of destinations) {
            if (cached.media) {
                if (cached.type === 'imageMessage') {
                    await sendWithHumanDelay(sock, targetDm, { image: cached.media, caption: report });
                } else if (cached.type === 'videoMessage') {
                    await sendWithHumanDelay(sock, targetDm, { video: cached.media, caption: report });
                } else if (cached.type === 'audioMessage') {
                    await sendWithHumanDelay(sock, targetDm, { audio: cached.media, mimetype: 'audio/mp4', ptt: true });
                    await sendWithHumanDelay(sock, targetDm, { text: report });
                } else if (cached.type === 'stickerMessage') {
                    await sendWithHumanDelay(sock, targetDm, { sticker: cached.media });
                    await sendWithHumanDelay(sock, targetDm, { text: report });
                } else {
                    await sendWithHumanDelay(sock, targetDm, { text: report });
                }
            } else {
                await sendWithHumanDelay(sock, targetDm, { text: report });
            }
        }

        log.success(`[ANTIDELETE] Rapport envoyé pour ${deletedId} (${typeLabel})`);
        messageCache.delete(deletedId);
    } catch (e) {
        log.error('[ANTIDELETE] Send error:', e.message || e);
    }
};

export const handleUpsert = async (sock, m) => {
    if (!m || !m.messages || m.messages.length === 0) return;
    for (const msg of m.messages) {
        await cacheSingleMessage(sock, msg);
    }
};

const cacheSingleMessage = async (sock, msg) => {
    try {
        if (!msg || !msg.message) return;

        const protocolMsg = msg.message.protocolMessage;
        if (protocolMsg && (protocolMsg.type === 0 || protocolMsg.type === 3 || protocolMsg.type === 'REVOKE')) {
            const deletedId = protocolMsg.key?.id;
            if (deletedId) {
                log.info(`[ANTIDELETE] Suppression détectée dans UPSERT (ID: ${deletedId})`);
                await reportRevocation(sock, deletedId);
                return;
            }
        }

        if (msg.key.fromMe) return;

        const id = msg.key.id;
        const from = msg.key.remoteJid;
        const participant = msg.key.participant || from;

        let content = '';
        let mediaBuffer = null;
        let mediaMime = null;
        let type = Object.keys(msg.message)[0];

        const UNWRAPPABLE = new Set([
            'ephemeralMessage',
            'viewOnceMessage',
            'viewOnceMessageV2',
            'viewOnceMessageV2Extension',
            'documentWithCaptionMessage',
            'editedMessage',
            'botInvokeMessage',
        ]);
        let safety = 0;
        let currentMsg = { ...msg.message };
        while (UNWRAPPABLE.has(type) && safety++ < 6) {
            const inner = currentMsg[type]?.message;
            if (!inner) break;
            currentMsg = inner;
            type = Object.keys(currentMsg)[0];
        }

        if (type === 'conversation') {
            content = currentMsg.conversation;
        } else if (type === 'extendedTextMessage') {
            content = currentMsg.extendedTextMessage.text;
        } else if (type === 'imageMessage') {
            content = currentMsg.imageMessage.caption || '[Image]';
            mediaMime = currentMsg.imageMessage.mimetype || 'image/jpeg';
        } else if (type === 'videoMessage') {
            content = currentMsg.videoMessage.caption || '[Vidéo]';
            mediaMime = currentMsg.videoMessage.mimetype || 'video/mp4';
        } else if (type === 'audioMessage') {
            content = currentMsg.audioMessage?.ptt ? '[Vocal]' : '[Audio]';
            mediaMime = currentMsg.audioMessage?.mimetype || 'audio/ogg';
        } else if (type === 'stickerMessage') {
            content = '[Sticker]';
            mediaMime = currentMsg.stickerMessage?.mimetype || 'image/webp';
        } else if (type === 'documentMessage') {
            content = `[Document] ${currentMsg.documentMessage.fileName || ''}`;
        } else if (type === 'contactMessage') {
            content = `[Contact] ${currentMsg.contactMessage?.displayName || ''}`;
        } else if (type === 'contactsArrayMessage') {
            const names = (currentMsg.contactsArrayMessage?.contacts || []).map((c) => c.displayName).filter(Boolean);
            content = `[Contacts] ${names.join(', ')}`;
        } else if (type === 'locationMessage') {
            const lm = currentMsg.locationMessage || {};
            content = `[Localisation] ${lm.degreesLatitude},${lm.degreesLongitude}${lm.name ? ` (${lm.name})` : ''}`;
        } else if (type === 'liveLocationMessage') {
            content = '[Localisation live]';
        } else if (type === 'pollCreationMessage' || type === 'pollCreationMessageV2' || type === 'pollCreationMessageV3') {
            const poll = currentMsg[type] || {};
            const opts = (poll.options || []).map((o) => o.optionName).filter(Boolean);
            content = `[Sondage] ${poll.name || ''}${opts.length ? ` — ${opts.join(' / ')}` : ''}`;
        } else if (type === 'reactionMessage') {
            content = `[Réaction] ${currentMsg.reactionMessage?.text || ''}`;
        } else if (type === 'senderKeyDistributionMessage' || type === 'messageContextInfo') {
            return;
        } else {
            content = `[${type}]`;
        }

        if (['imageMessage', 'videoMessage', 'audioMessage', 'stickerMessage'].includes(type)) {
            try {
                const mm = currentMsg[type];
                const mediaSize = Number(mm?.fileLength || 0);
                const maxBytes = config.antiDeleteMaxMediaBytes || 5 * 1024 * 1024;
                if (mm && mm.mediaKey && mediaSize < maxBytes) {
                    mediaBuffer = await downloadMediaMessage(
                        { ...msg, message: currentMsg },
                        'buffer',
                        {},
                        { logger, reuploadRequest: sock.updateMediaMessage }
                    );
                }
            } catch (_) {}
        }

        if (messageCache.size >= CACHE_LIMIT) {
            const oldestKey = messageCache.keys().next().value;
            messageCache.delete(oldestKey);
        }

        messageCache.set(id, {
            id,
            chat: from,
            from: participant,
            fromPn: msg.key.participantPn || msg.key.remoteJidAlt || null,
            pushName: msg.pushName || null,
            type,
            content,
            media: mediaBuffer,
            mediaMime,
            timestamp: msg.messageTimestamp || Math.floor(Date.now() / 1000),
        });
    } catch (e) {
        log.error('[ANTIDELETE] handleUpsert error:', e.message || e);
    }
};

export const handleUpdate = async (sock, updates) => {
    try {
        if (!Array.isArray(updates)) return;
        for (const update of updates) {
            const protocolMsg = update.update?.message?.protocolMessage;
            if (protocolMsg && (protocolMsg.type === 0 || protocolMsg.type === 3 || protocolMsg.type === 'REVOKE')) {
                const deletedId = protocolMsg.key?.id;
                if (deletedId) {
                    log.info(`[ANTIDELETE] Suppression détectée dans UPDATE (ID: ${deletedId})`);
                    await reportRevocation(sock, deletedId);
                }
            }
        }
    } catch (e) {
        log.error('[ANTIDELETE] handleUpdate error:', e.message || e);
    }
};

export function getLastDeletedMessage(remoteJid) {
    const history = deletedHistory.get(remoteJid);
    if (!history || history.length === 0) return null;
    return history[0];
}

export function getDeletedHistory(remoteJid) {
    return deletedHistory.get(remoteJid) || [];
}
