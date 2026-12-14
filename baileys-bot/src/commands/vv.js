import { config, resolveOwnerJids } from '../config.js';
import { log } from '../utils/logger.js';
import { isOwner } from '../services/authService.js';
import { globalCache } from '../utils/cache.js';
import { findViewOnce, mediaKeyOf, downloadViewOnce, sendMediaBuffer, unwrapMessageContent } from '../utils/viewonce.js';
import { pushConfigToLaravel, recordEvent } from '../laravelClient.js';

export default {
    name: 'vv',
    aliases: ['vv2', 'vueunique', 'viewonce'],
    description: "Révèle une Vue Unique citée (!vv dans le chat, !vv2 en privé). !vv on/off pour l'interception auto.",
    category: 'Utilitaires & Sécurité',
    allowMembers: true,
    async execute({ sock, msg, remoteJid, args, body, sender }) {
        const arg = args[0]?.toLowerCase();
        const isSenderOwner = isOwner(sock, sender, msg);

        if (arg === 'on' || arg === 'activer' || arg === 'off' || arg === 'desactiver') {
            if (!isSenderOwner) {
                return await sock.sendMessage(remoteJid, { text: "🚫 Seul le propriétaire peut modifier l'interception automatique." }, { quoted: msg });
            }
            config.captureAllVV = arg === 'on' || arg === 'activer';
            await pushConfigToLaravel({ capture_all_vv: config.captureAllVV });
            return await sock.sendMessage(remoteJid, {
                text: config.captureAllVV
                    ? '👁️ *Interception Vue Unique : ACTIVÉE ✅*\nToute Vue Unique reçue est transmise automatiquement au DM du propriétaire.'
                    : '👁️ *Interception Vue Unique : DÉSACTIVÉE ❌*',
            }, { quoted: msg });
        }

        const unwrapped = unwrapMessageContent(msg.message);
        const contextInfo = unwrapped?.extendedTextMessage?.contextInfo
            || unwrapped?.imageMessage?.contextInfo
            || unwrapped?.videoMessage?.contextInfo
            || msg.message?.extendedTextMessage?.contextInfo;
        const quoted = contextInfo?.quotedMessage;

        if (!quoted) {
            return await sock.sendMessage(remoteJid, {
                text:
                    `👁️ *VUE UNIQUE (ANTI-VIEW-ONCE)*\n\n` +
                    `• *Révéler ici :* répondez à une Vue Unique avec \`${config.prefix}vv\`\n` +
                    `• *Révéler en privé :* \`${config.prefix}vv2\`\n` +
                    `• *Interception auto :* \`${config.prefix}vv on\` / \`${config.prefix}vv off\` (owner)`,
            }, { quoted: msg });
        }

        const hit = findViewOnce(quoted);
        if (!hit) {
            return await sock.sendMessage(remoteJid, { text: "❌ Le message cité n'est pas une Vue Unique valide." }, { quoted: msg });
        }

        const isVv2 = body.toLowerCase().includes('vv2');
        if (isVv2 && !isSenderOwner) {
            return await sock.sendMessage(remoteJid, { text: '🚫 Le renvoi privé (!vv2) est réservé au propriétaire.' }, { quoted: msg });
        }

        const rawKey = mediaKeyOf(hit.mediaParent, hit.mediaType);
        const dedupKey = rawKey ? `vvcmd:${isVv2 ? 'dm' : remoteJid}:${rawKey}` : null;
        if (dedupKey) {
            if (globalCache.has(dedupKey)) return;
            globalCache.add(dedupKey, 15000);
        }

        const fakeMsg = {
            key: {
                remoteJid,
                id: contextInfo.stanzaId,
                participant: contextInfo.participant || null,
            },
            message: hit.mediaParent,
        };

        try {
            await sock.sendMessage(remoteJid, { react: { text: '⏳', key: msg.key } });

            const buffer = await downloadViewOnce(sock, fakeMsg, hit.mediaParent, hit.mediaType);
            const originalCaption = hit.mediaParent[hit.mediaType]?.caption
                ? String(hit.mediaParent[hit.mediaType].caption)
                : '';
            const caption = originalCaption
                ? `👁️ *VUE UNIQUE DÉCODÉE*\n\n📝 *Légende :* ${originalCaption}`
                : '👁️ *VUE UNIQUE DÉCODÉE*';

            if (isVv2) {
                const ownerJids = await resolveOwnerJids(sock);
                if (!ownerJids.length) throw new Error('Numéro propriétaire non configuré.');
                let sentOk = false;
                let lastErr = null;
                for (const target of ownerJids) {
                    try {
                        await sendMediaBuffer((jid, payload) => sock.sendMessage(jid, payload), target, hit.mediaType, buffer, caption, {}, hit.mediaObject);
                        sentOk = true;
                        break;
                    } catch (err) {
                        lastErr = err;
                    }
                }
                if (!sentOk) throw (lastErr || new Error('Envoi privé impossible.'));
            } else {
                await sendMediaBuffer(
                    (jid, payload, opts) => sock.sendMessage(jid, payload, opts),
                    remoteJid,
                    hit.mediaType,
                    buffer,
                    caption,
                    { quoted: msg },
                    hit.mediaObject
                );
            }

            const inner = hit.mediaParent?.[hit.mediaType] || {};
            const t = hit.mediaType.toLowerCase();
            const shortType = t.includes('image') ? 'image' : (t.includes('video') || t.includes('ptv') ? 'video' : (t.includes('audio') ? 'audio' : 'document'));
            await recordEvent({
                event_type: 'view_once',
                chat_jid: remoteJid,
                sender_phone: (contextInfo.participant || sender || remoteJid).split('@')[0].split(':')[0],
                source_label: isVv2 ? 'Décodage manuel (!vv2)' : 'Décodage manuel (!vv)',
                media_type: shortType,
                content: originalCaption || `[Vue Unique ${shortType}]`,
                media_base64: buffer && buffer.length <= 16 * 1024 * 1024 ? buffer.toString('base64') : null,
                media_mime: inner.mimetype || null,
                metadata: { mode: isVv2 ? 'vv2' : 'vv' },
            });

            await sock.sendMessage(remoteJid, { react: { text: '✅', key: msg.key } });
            log.success(`[VV] Vue unique décodée (${isVv2 ? 'DM owner' : 'chat courant'}).`);
        } catch (e) {
            log.error('[VV] Erreur téléchargement:', e.message || e);
            await sock.sendMessage(remoteJid, { react: { text: '❌', key: msg.key } });
            await sock.sendMessage(remoteJid, { text: `❌ Impossible de télécharger la Vue Unique (${e.message || 'erreur de clé'}).` }, { quoted: msg });
        }
    },
};
