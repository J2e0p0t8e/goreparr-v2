import { config } from '../config.js';
import { log } from '../utils/logger.js';
import { isOwner } from '../services/authService.js';
import { askAi, clearAiHistory, getAiStats, pushConfigToLaravel } from '../laravelClient.js';

export default {
    name: 'ai',
    description: "Interroge l'IA ou gère les modèles IA (!ai <question>, !ai stats, !ai clear, !ai provider <nom>, !ai model <nom>).",
    usage: '!ai <question|stats|clear|provider|model>',
    category: 'Chatbot IA',
    allowMembers: true,
    async execute({ sock, msg, args, sender }) {
        const remoteJid = msg.key.remoteJid;
        const sub = args[0]?.toLowerCase();

        if (!sub) {
            return await sock.sendMessage(remoteJid, {
                text:
                    `🤖 *IA MULTI-MODÈLES*\n\n` +
                    `• \`${config.prefix}ai <question>\`\n` +
                    `• \`${config.prefix}ai stats\`\n` +
                    `• \`${config.prefix}ai clear [all]\` (owner)\n` +
                    `• \`${config.prefix}ai provider <nvidia|groq|gemini|cerebras|openrouter|openai>\` (owner)\n` +
                    `• \`${config.prefix}ai model <nom>\` (owner)`,
            }, { quoted: msg });
        }

        if (sub === 'stats') {
            try {
                const stats = await getAiStats();
                return await sock.sendMessage(remoteJid, {
                    text:
                        `📊 *Stats IA*\n` +
                        `• Provider : \`${stats.provider}\`\n` +
                        `• Modèle : \`${stats.model}\`\n` +
                        `• Conversations : ${stats.active_conversations}\n` +
                        `• Messages en mémoire : ${stats.total_messages}`,
                }, { quoted: msg });
            } catch (err) {
                return await sock.sendMessage(remoteJid, { text: `❌ Erreur stats IA : ${err.message}` }, { quoted: msg });
            }
        }

        if (sub === 'clear') {
            if (!isOwner(sock, sender, msg)) {
                return await sock.sendMessage(remoteJid, { text: '🚫 Réservé au propriétaire.' }, { quoted: msg });
            }
            const clearAll = args[1]?.toLowerCase() === 'all';
            const phone = clearAll ? null : remoteJid.split('@')[0].replace(/\D/g, '');
            const res = await clearAiHistory(phone);
            return await sock.sendMessage(remoteJid, {
                text: `🧹 Historique IA vidé (${res.deleted || 0} messages supprimés).`,
            }, { quoted: msg });
        }

        if (sub === 'provider' && args[1]) {
            if (!isOwner(sock, sender, msg)) {
                return await sock.sendMessage(remoteJid, { text: '🚫 Réservé au propriétaire.' }, { quoted: msg });
            }
            const prov = args[1].toLowerCase();
            await pushConfigToLaravel({ ai_provider: prov, ai_model: '' });
            return await sock.sendMessage(remoteJid, { text: `✅ Provider IA changé vers \`${prov}\`.` }, { quoted: msg });
        }

        if (sub === 'model' && args[1]) {
            if (!isOwner(sock, sender, msg)) {
                return await sock.sendMessage(remoteJid, { text: '🚫 Réservé au propriétaire.' }, { quoted: msg });
            }
            const model = args.slice(1).join(' ');
            await pushConfigToLaravel({ ai_model: model });
            return await sock.sendMessage(remoteJid, { text: `✅ Modèle IA défini sur \`${model}\`.` }, { quoted: msg });
        }

        const question = args.join(' ');
        try {
            await sock.sendMessage(remoteJid, { react: { text: '🤖', key: msg.key } });
            const phone = (msg.key.participant || remoteJid).split('@')[0].replace(/\D/g, '');
            const res = await askAi({
                from: phone || remoteJid,
                question,
                senderName: msg.pushName || null,
            });
            if (!res.ok || !res.reply) {
                throw new Error(res.error || 'Réponse IA indisponible.');
            }
            await sock.sendMessage(remoteJid, { text: res.reply }, { quoted: msg });
        } catch (err) {
            log.error(`[AI COMMAND] Erreur: ${err.message}`);
            await sock.sendMessage(remoteJid, { text: `❌ Erreur IA : ${err.message}` }, { quoted: msg });
        }
    },
};
