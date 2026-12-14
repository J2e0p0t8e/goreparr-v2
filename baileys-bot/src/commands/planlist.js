import scheduler from '../services/scheduler.js';

export default {
    name: 'planlist',
    aliases: ['pl'],
    description: 'Affiche la liste des messages et statuts en attente.',
    usage: '!planlist',
    category: 'Planification',
    ownerOnly: true,
    async execute({ sock, msg }) {
        const remoteJid = msg.key.remoteJid;
        const tasks = await scheduler.listTasks();

        if (tasks.length === 0) {
            return await sock.sendMessage(remoteJid, { text: '📭 Aucune tâche programmée.' }, { quoted: msg });
        }

        const rows = tasks.map((t) => {
            const typeLbl = t.type === 'status' ? '📢 Statut' : `💬 → ${t.target_jid || '?'}`;
            return `#${t.id} • ${t.schedule_label} • ${typeLbl}`;
        }).join('\n');

        await sock.sendMessage(remoteJid, { text: `⏰ *Tâches programmées* (${tasks.length})\n\n${rows}\n\nPour annuler : !plancancel <id>` }, { quoted: msg });
    },
};
