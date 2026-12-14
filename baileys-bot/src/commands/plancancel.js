import scheduler from '../services/scheduler.js';

export default {
    name: 'plancancel',
    aliases: ['pc'],
    description: 'Annule une tâche programmée.',
    usage: '!plancancel <ID>',
    category: 'Planification',
    ownerOnly: true,
    async execute({ sock, msg, args }) {
        const remoteJid = msg.key.remoteJid;
        const idArg = args[0];

        if (!idArg) {
            return await sock.sendMessage(remoteJid, { text: '❌ Spécifie l’id (ex: !plancancel 3). Liste avec !planlist.' }, { quoted: msg });
        }

        const ok = await scheduler.cancelTask(idArg);
        if (!ok) {
            return await sock.sendMessage(remoteJid, { text: `❌ Tâche #${idArg} introuvable.` }, { quoted: msg });
        }

        await sock.sendMessage(remoteJid, { text: `🗑️ Tâche #${idArg} annulée.` }, { quoted: msg });
    },
};
