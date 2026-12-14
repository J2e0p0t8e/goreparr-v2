import scheduler from '../services/scheduler.js';

export default {
    name: 'planreset',
    description: 'Annule toutes les programmations en cours.',
    usage: '!planreset',
    category: 'Planification',
    ownerOnly: true,
    async execute({ sock, msg }) {
        const remoteJid = msg.key.remoteJid;
        const count = await scheduler.resetTasks();
        await sock.sendMessage(remoteJid, { text: `🧹 ${count} tâche(s) annulée(s).` }, { quoted: msg });
    },
};
