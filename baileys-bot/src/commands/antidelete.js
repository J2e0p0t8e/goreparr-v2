import { config } from '../config.js';
import { addFocus, removeFocus, clearFocus, getFocusList, getDeletedHistory, getLastDeletedMessage } from '../services/antidelete.js';
import { pushConfigToLaravel } from '../laravelClient.js';

export default {
    name: 'antidelete',
    aliases: ['antidel', 'antidelstatut', 'snipe', 'deleted', 'del'],
    description: "Système complet de contrôle de l'Anti-Suppression (Messages & Statuts)",
    category: 'Utilitaires & Sécurité',
    ownerOnly: true,
    async execute({ sock, msg, remoteJid, args, body }) {
        const action = args[0]?.toLowerCase();
        const subAction = args[1]?.toLowerCase();
        const target = args[2];

        if (body.toLowerCase().includes('antidelstatut')) {
            const mode = args[0]?.toLowerCase();
            if (mode === 'on' || mode === 'activer') config.antiDeleteStatusEnabled = true;
            else if (mode === 'off' || mode === 'desactiver') config.antiDeleteStatusEnabled = false;
            else config.antiDeleteStatusEnabled = !config.antiDeleteStatusEnabled;

            await pushConfigToLaravel({ anti_delete_status_enabled: config.antiDeleteStatusEnabled });
            return await sock.sendMessage(remoteJid, {
                text: `📸 *Anti-Delete Statuts :* ${config.antiDeleteStatusEnabled ? 'ACTIVÉ ✅' : 'DÉSACTIVÉ ❌'}`,
            }, { quoted: msg });
        }

        if (action === 'statut' || action === 'status') {
            if (subAction === 'on') {
                config.antiDeleteStatusEnabled = true;
                await pushConfigToLaravel({ anti_delete_status_enabled: true });
                return await sock.sendMessage(remoteJid, { text: '📸 *Anti-Delete Statuts : ACTIVÉ ✅*' }, { quoted: msg });
            }
            if (subAction === 'off') {
                config.antiDeleteStatusEnabled = false;
                await pushConfigToLaravel({ anti_delete_status_enabled: false });
                return await sock.sendMessage(remoteJid, { text: '📸 *Anti-Delete Statuts : DÉSACTIVÉ ❌*' }, { quoted: msg });
            }
            return await sock.sendMessage(remoteJid, {
                text: `📸 *Anti-Delete Statuts :* ${config.antiDeleteStatusEnabled ? 'ACTIVÉ ✅' : 'DÉSACTIVÉ ❌'}\nUsage: \`${config.prefix}antidelete statut on|off\``,
            }, { quoted: msg });
        }

        if (action === 'skip') {
            if (!Array.isArray(config.antiDeleteSkipGroups)) config.antiDeleteSkipGroups = [];

            if (subAction === 'add') {
                const jidToAdd = target || remoteJid;
                if (!jidToAdd.endsWith('@g.us')) {
                    return await sock.sendMessage(remoteJid, { text: '❌ Veuillez spécifier un JID de groupe valide (`120363xxx@g.us`).' }, { quoted: msg });
                }
                if (!config.antiDeleteSkipGroups.includes(jidToAdd)) {
                    config.antiDeleteSkipGroups.push(jidToAdd);
                    await pushConfigToLaravel({ anti_delete_skip_groups: config.antiDeleteSkipGroups });
                }
                return await sock.sendMessage(remoteJid, { text: `✅ Groupe ajouté à la skip-list :\n\`${jidToAdd}\`` }, { quoted: msg });
            }
            if (subAction === 'remove' || subAction === 'del') {
                const jidToDel = target || remoteJid;
                config.antiDeleteSkipGroups = config.antiDeleteSkipGroups.filter((j) => j !== jidToDel);
                await pushConfigToLaravel({ anti_delete_skip_groups: config.antiDeleteSkipGroups });
                return await sock.sendMessage(remoteJid, { text: `✅ Groupe retiré de la skip-list :\n\`${jidToDel}\`` }, { quoted: msg });
            }
            if (subAction === 'list') {
                const list = config.antiDeleteSkipGroups.length > 0 ? config.antiDeleteSkipGroups.map((j) => `• \`${j}\``).join('\n') : 'Aucun groupe ignoré.';
                return await sock.sendMessage(remoteJid, { text: `📋 *GROUPES IGNORÉS ANTI-DELETE :*\n\n${list}` }, { quoted: msg });
            }
            if (subAction === 'clear') {
                config.antiDeleteSkipGroups = [];
                await pushConfigToLaravel({ anti_delete_skip_groups: [] });
                return await sock.sendMessage(remoteJid, { text: '🧹 Liste des groupes ignorés vidée.' }, { quoted: msg });
            }
        }

        if (action === 'focus') {
            if (subAction === 'add') {
                if (!target) return await sock.sendMessage(remoteJid, { text: '❌ Précisez un numéro ou un JID.' }, { quoted: msg });
                await addFocus(target);
                return await sock.sendMessage(remoteJid, { text: `🎯 Cible ajoutée au focus anti-delete : \`${target}\`` }, { quoted: msg });
            }
            if (subAction === 'remove' || subAction === 'del') {
                if (!target) return await sock.sendMessage(remoteJid, { text: '❌ Précisez un numéro ou un JID.' }, { quoted: msg });
                await removeFocus(target);
                return await sock.sendMessage(remoteJid, { text: `🎯 Cible retirée du focus : \`${target}\`` }, { quoted: msg });
            }
            if (subAction === 'list') {
                const list = getFocusList().length > 0 ? getFocusList().map((j) => `• \`${j}\``).join('\n') : 'Aucune cible (tous les messages surveillés).';
                return await sock.sendMessage(remoteJid, { text: `🎯 *CIBLES FOCUS ANTI-DELETE :*\n\n${list}` }, { quoted: msg });
            }
            if (subAction === 'off' || subAction === 'clear') {
                await clearFocus();
                return await sock.sendMessage(remoteJid, { text: '🧹 Focus anti-delete vidé.' }, { quoted: msg });
            }
        }

        if (action === 'on' || action === 'activer') {
            config.antiDeleteEnabled = true;
            await pushConfigToLaravel({ anti_delete_enabled: true });
            return await sock.sendMessage(remoteJid, { text: '✅ *Anti-Delete ACTIVÉ !*' }, { quoted: msg });
        }
        if (action === 'off' || action === 'desactiver') {
            config.antiDeleteEnabled = false;
            await pushConfigToLaravel({ anti_delete_enabled: false });
            return await sock.sendMessage(remoteJid, { text: '🛑 *Anti-Delete DÉSACTIVÉ !*' }, { quoted: msg });
        }

        if (action === 'list' || action === 'historique') {
            const history = getDeletedHistory(remoteJid);
            if (history.length === 0) {
                return await sock.sendMessage(remoteJid, { text: 'ℹ️ Aucun message supprimé récent dans ce salon.' }, { quoted: msg });
            }
            let listText = `🗑️ *HISTORIQUE DES MESSAGES SUPPRIMÉS (${history.length}) :*\n\n`;
            history.forEach((item, index) => {
                const senderTag = `@${item.from.split('@')[0]}`;
                const time = new Date(item.timestamp * 1000).toLocaleTimeString('fr-FR');
                const preview = item.content ? `"${item.content.slice(0, 50)}"` : `[${item.type}]`;
                listText += `${index + 1}. ${senderTag} à ${time} ➜ ${preview}\n`;
            });
            const mentions = history.map((h) => h.from);
            return await sock.sendMessage(remoteJid, { text: listText, mentions }, { quoted: msg });
        }

        const lastDeleted = getLastDeletedMessage(remoteJid);
        if (!lastDeleted) {
            return await sock.sendMessage(remoteJid, {
                text:
                    `🗑️ *PANNEAU ANTI-DELETE*\n\n` +
                    `• Messages : ${config.antiDeleteEnabled ? 'ACTIVÉ ✅' : 'DÉSACTIVÉ ❌'}\n` +
                    `• Statuts : ${config.antiDeleteStatusEnabled ? 'ACTIVÉ ✅' : 'DÉSACTIVÉ ❌'}\n\n` +
                    `• \`${config.prefix}antidelete on|off\`\n` +
                    `• \`${config.prefix}antidelete statut on|off\`\n` +
                    `• \`${config.prefix}antidelete focus add|remove|list|off <num>\`\n` +
                    `• \`${config.prefix}antidelete skip add|remove|list|clear [jid]\`\n` +
                    `• \`${config.prefix}antidelete list\``,
            }, { quoted: msg });
        }

        if (lastDeleted.report) {
            if (lastDeleted.media) {
                if (lastDeleted.type === 'imageMessage') {
                    return await sock.sendMessage(remoteJid, { image: lastDeleted.media, caption: lastDeleted.report }, { quoted: msg });
                }
                if (lastDeleted.type === 'videoMessage') {
                    return await sock.sendMessage(remoteJid, { video: lastDeleted.media, caption: lastDeleted.report }, { quoted: msg });
                }
                if (lastDeleted.type === 'audioMessage') {
                    await sock.sendMessage(remoteJid, { audio: lastDeleted.media, mimetype: 'audio/mp4', ptt: true }, { quoted: msg });
                    return await sock.sendMessage(remoteJid, { text: lastDeleted.report }, { quoted: msg });
                }
                if (lastDeleted.type === 'stickerMessage') {
                    await sock.sendMessage(remoteJid, { sticker: lastDeleted.media }, { quoted: msg });
                    return await sock.sendMessage(remoteJid, { text: lastDeleted.report }, { quoted: msg });
                }
            }
            return await sock.sendMessage(remoteJid, { text: lastDeleted.report }, { quoted: msg });
        }
    },
};
