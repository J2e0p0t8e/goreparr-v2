import { config } from '../config.js';
import { pushConfigToLaravel } from '../laravelClient.js';

export default {
    name: 'selfrespond',
    aliases: ['self', 'autorespond'],
    description: 'Active ou désactive la réponse du bot à ses propres commandes (utile pour les tests)',
    category: 'Configuration',
    ownerOnly: true,
    async execute({ sock, msg, remoteJid, args }) {
        const action = args[0]?.toLowerCase();

        if (action === 'on' || action === 'enable' || action === 'activer') {
            config.allowSelfResponse = true;
            await pushConfigToLaravel({ allow_self_response: true });
            await sock.sendMessage(remoteJid, { text: '✅ *Auto-réponse ACTIVÉE*' }, { quoted: msg });
        } else if (action === 'off' || action === 'disable' || action === 'desactiver') {
            config.allowSelfResponse = false;
            await pushConfigToLaravel({ allow_self_response: false });
            await sock.sendMessage(remoteJid, { text: '🛑 *Auto-réponse DÉSACTIVÉE*' }, { quoted: msg });
        } else {
            await sock.sendMessage(remoteJid, {
                text: `⚙️ *STATUT AUTO-RÉPONSE :* ${config.allowSelfResponse ? 'ACTIVÉ ✅' : 'DÉSACTIVÉ 🛑'}\n• \`${config.prefix}self on\` / \`${config.prefix}self off\``,
            }, { quoted: msg });
        }
    },
};
