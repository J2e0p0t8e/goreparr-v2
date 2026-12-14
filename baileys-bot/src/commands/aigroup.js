import { config } from '../config.js';
import { pushConfigToLaravel } from '../laravelClient.js';

export default {
    name: 'aigroup',
    aliases: ['groupai', 'iagroup'],
    description: "Autorise ou retire un groupe WhatsApp pour que l'IA y discute comme un humain.",
    usage: '!aigroup <add|remove|list|on|off> [jid]',
    category: 'Chatbot IA',
    ownerOnly: true,
    async execute({ sock, msg, remoteJid, args }) {
        const action = args[0]?.toLowerCase();
        const targetJid = args[1] || (remoteJid.endsWith('@g.us') ? remoteJid : null);

        if (!Array.isArray(config.aiAllowedGroups)) config.aiAllowedGroups = [];

        if (action === 'on') {
            config.aiRespondToGroups = true;
            await pushConfigToLaravel({ ai_respond_to_groups: true });
            return await sock.sendMessage(remoteJid, { text: '🤖 *IA Groupes (Global) : ACTIVÉE ✅*\nLe bot peut désormais répondre dans tous les groupes (si `!chatbot on`).' }, { quoted: msg });
        }

        if (action === 'off') {
            config.aiRespondToGroups = false;
            await pushConfigToLaravel({ ai_respond_to_groups: false });
            return await sock.sendMessage(remoteJid, { text: '🤖 *IA Groupes (Global) : DÉSACTIVÉE*\nSeuls les groupes autorisés dans `!aigroup list` répondront.' }, { quoted: msg });
        }

        if (action === 'add') {
            if (!targetJid || !targetJid.endsWith('@g.us')) {
                return await sock.sendMessage(remoteJid, { text: '❌ Lancez `!aigroup add` dans le groupe souhaité ou précisez son JID (`120363xxx@g.us`).' }, { quoted: msg });
            }
            if (!config.aiAllowedGroups.includes(targetJid)) {
                config.aiAllowedGroups.push(targetJid);
                await pushConfigToLaravel({ ai_allowed_groups: config.aiAllowedGroups });
            }
            if (!config.aiAutoReply) {
                config.aiAutoReply = true;
                await pushConfigToLaravel({ ai_auto_reply: true });
            }
            return await sock.sendMessage(remoteJid, {
                text: `✅ *Groupe autorisé pour l'IA !*\n🆔 \`${targetJid}\`\n🤖 Le bot y participera naturellement comme un membre humain.`,
            }, { quoted: msg });
        }

        if (action === 'remove' || action === 'del') {
            if (!targetJid || !targetJid.endsWith('@g.us')) {
                return await sock.sendMessage(remoteJid, { text: '❌ Lancez `!aigroup remove` dans le groupe ou précisez le JID.' }, { quoted: msg });
            }
            config.aiAllowedGroups = config.aiAllowedGroups.filter((g) => g !== targetJid);
            await pushConfigToLaravel({ ai_allowed_groups: config.aiAllowedGroups });
            return await sock.sendMessage(remoteJid, { text: `🗑️ Groupe retiré de la liste IA :\n\`${targetJid}\`` }, { quoted: msg });
        }

        if (action === 'list') {
            const list = config.aiAllowedGroups;
            return await sock.sendMessage(remoteJid, {
                text: `💬 *Groupes autorisés pour l'IA* (${list.length})\n` +
                    (list.length ? list.map((g) => `• \`${g}\``).join('\n') : '_(aucun)_') +
                    `\n\n• Mode global tous groupes : ${config.aiRespondToGroups ? 'ON ✅' : 'OFF'}\n• Chatbot IA actif : ${config.aiAutoReply ? 'ON ✅' : 'OFF ❌'}`,
            }, { quoted: msg });
        }

        return await sock.sendMessage(remoteJid, {
            text:
                `💬 *IA DANS LES GROUPES*\n\n` +
                `• \`${config.prefix}aigroup add\` — Autoriser ce groupe (+ active l'IA)\n` +
                `• \`${config.prefix}aigroup remove\` — Retirer ce groupe\n` +
                `• \`${config.prefix}aigroup list\` — Lister les groupes autorisés\n` +
                `• \`${config.prefix}aigroup on|off\` — Activer/couper pour TOUS les groupes`,
        }, { quoted: msg });
    },
};
