import { config } from '../config.js';
import { isOwner, authorizeUser, getAuthorizedUsers } from '../services/authService.js';
import { log } from '../utils/logger.js';

export default {
    name: 'authorize',
    aliases: ['autoriser', 'autorize', 'auth'],
    description: 'Autorise un utilisateur à discuter avec le bot en message privé (DM)',
    category: 'Sécurité & Accès',
    adminOnly: true,
    async execute({ sock, msg, remoteJid, args, sender }) {
        if (!isOwner(sock, sender, msg)) {
            await sock.sendMessage(remoteJid, { text: '🚫 *Accès refusé :* Seul le propriétaire du bot peut accorder des autorisations DM.' }, { quoted: msg });
            return;
        }

        const subAction = args[0]?.toLowerCase();

        if (subAction === 'list' || subAction === 'liste') {
            const users = getAuthorizedUsers();
            if (users.length === 0) {
                await sock.sendMessage(remoteJid, { text: 'ℹ️ Aucun utilisateur tiers autorisé en DM.' }, { quoted: msg });
                return;
            }
            let listText = `📋 *UTILISATEURS AUTORISÉS EN PRIVÉ (${users.length}) :*\n\n`;
            users.forEach((u, i) => { listText += `${i + 1}. \`${u}\`\n`; });
            listText += `\n💡 _Utilisez \`${config.prefix}unauthorize <numero>\` pour retirer un accès._`;
            await sock.sendMessage(remoteJid, { text: listText }, { quoted: msg });
            return;
        }

        let targetUser = null;
        const contextInfo = msg.message?.extendedTextMessage?.contextInfo;
        if (contextInfo?.mentionedJid?.length > 0) {
            targetUser = contextInfo.mentionedJid[0];
        } else if (contextInfo?.participant) {
            targetUser = contextInfo.participant;
        } else if (args[0] && args[0].replace(/\D/g, '').length >= 6) {
            targetUser = `${args[0].replace(/\D/g, '')}@s.whatsapp.net`;
        } else if (!remoteJid.endsWith('@g.us')) {
            targetUser = remoteJid;
        }

        if (!targetUser) {
            await sock.sendMessage(remoteJid, {
                text: `⚠️ *Usage :* \`${config.prefix}authorize\` dans le DM ou \`${config.prefix}authorize <numero>\`.`,
            }, { quoted: msg });
            return;
        }

        const authorizedId = await authorizeUser(targetUser);
        const targetHandle = targetUser.split('@')[0];

        await sock.sendMessage(remoteJid, {
            text:
                `✅ *ACCÈS DM AUTORISÉ !* 🔓\n\n` +
                `👤 *Utilisateur :* @${targetHandle}\n` +
                `🔑 *Identifiant :* \`${authorizedId}\``,
            mentions: [targetUser],
        }, { quoted: msg });

        log.success(`Utilisateur ${targetUser} autorisé en DM par ${sender}`);
    },
};
