import { config } from '../config.js';
import { pushConfigToLaravel } from '../laravelClient.js';

export default {
    name: 'chatbot',
    category: 'Chatbot IA',
    description: 'Active/désactive la réponse IA automatique dans les messages privés.',
    usage: '!chatbot <on|off>',
    adminOnly: false,
    ownerOnly: true,
    async execute({ sock, msg, args }) {
        const remoteJid = msg.key.remoteJid;
        const arg = args[0]?.toLowerCase();

        if (arg === 'on') {
            config.aiAutoReply = true;
            await pushConfigToLaravel({ ai_auto_reply: true });
            await sock.sendMessage(remoteJid, {
                text: `🤖 *Chatbot IA : ACTIVÉ ✅*\n\nLes messages privés recevront une réponse automatique (${config.aiProvider}).`,
            }, { quoted: msg });
        } else if (arg === 'off') {
            config.aiAutoReply = false;
            await pushConfigToLaravel({ ai_auto_reply: false });
            await sock.sendMessage(remoteJid, { text: '🤖 *Chatbot IA : DÉSACTIVÉ ❌*' }, { quoted: msg });
        } else {
            await sock.sendMessage(remoteJid, {
                text: `🤖 *Chatbot IA :* ${config.aiAutoReply ? 'ACTIVÉ ✅' : 'DÉSACTIVÉ ❌'}\nUsage : \`${config.prefix}chatbot on|off\``,
            }, { quoted: msg });
        }
    },
};
