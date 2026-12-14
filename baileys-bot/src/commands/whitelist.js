import { config } from '../config.js';
import { pushConfigToLaravel } from '../laravelClient.js';

export default {
    name: 'whitelist',
    category: 'Chatbot IA',
    description: "Gère la liste blanche de l'IA",
    usage: '!whitelist <add|remove|list> <numéro>',
    adminOnly: false,
    ownerOnly: true,
    async execute({ sock, msg, args }) {
        const remoteJid = msg.key.remoteJid;
        const action = args[0]?.toLowerCase();
        const num = args[1]?.replace(/[^\d]/g, '');

        if (!Array.isArray(config.aiAllowedNumbers)) config.aiAllowedNumbers = [];
        const list = config.aiAllowedNumbers;

        if (action === 'add' && num) {
            if (!list.includes(num)) list.push(num);
            await pushConfigToLaravel({ ai_allowed_numbers: list });
            await sock.sendMessage(remoteJid, { text: `✅ +${num} ajouté à la whitelist IA.\nActuelle : ${list.length ? list.map((n) => '+' + n).join(', ') : '(vide)'}` }, { quoted: msg });
        } else if (action === 'remove' && num) {
            config.aiAllowedNumbers = list.filter((n) => n !== num);
            await pushConfigToLaravel({ ai_allowed_numbers: config.aiAllowedNumbers });
            await sock.sendMessage(remoteJid, { text: `🗑️ +${num} retiré de la whitelist IA.\nActuelle : ${config.aiAllowedNumbers.length ? config.aiAllowedNumbers.map((n) => '+' + n).join(', ') : '(vide)'}` }, { quoted: msg });
        } else if (action === 'list') {
            await sock.sendMessage(remoteJid, { text: `🤖 *Whitelist IA* (${list.length})\n${list.length ? list.map((n) => '• +' + n).join('\n') : '_(vide — répond à tous)_'}` }, { quoted: msg });
        } else {
            await sock.sendMessage(remoteJid, { text: '❌ Usage : !whitelist <add|remove|list> <numéro>' }, { quoted: msg });
        }
    },
};
