import { config } from '../config.js';
import { sendWithHumanDelay } from '../utils/stealth.js';
import { submitWhatsAppOrder } from '../utils/businessOrders.js';

export default {
    name: 'commander',
    aliases: ['devis', 'order', 'pack'],
    description: 'Lance une commande ou demande de devis (!commander <service> <description>).',
    usage: '!commander bot-whatsapp Je veux un bot pour ma boutique',
    category: 'Business & Revenus',
    allowMembers: true,
    publicInDm: true,
    async execute({ sock, msg, remoteJid, args, sender }) {
        if (args.length === 0) {
            return await sendWithHumanDelay(
                sock,
                remoteJid,
                {
                    text:
                        `💼 *PASSER UNE COMMANDE / DEMANDER UN DEVIS*\n\n` +
                        `Format : \`${config.prefix}commander <code_ou_mot_cle> <ton besoin>\`\n` +
                        `Exemple : \`${config.prefix}commander bot-whatsapp Bot client pour ma boutique\`\n\n` +
                        `Tape \`${config.prefix}services\` pour voir tous les codes et tarifs.`,
                },
                { quoted: msg }
            );
        }

        const firstToken = args[0];
        const hasSlug = /^[a-z0-9_-]{3,40}$/i.test(firstToken) && args.length > 1;
        const serviceSlug = hasSlug ? firstToken.toLowerCase() : null;
        const brief = (hasSlug ? args.slice(1) : args).join(' ').trim();

        await submitWhatsAppOrder({
            sock,
            msg,
            remoteJid,
            sender,
            orderType: 'quote',
            serviceSlug,
            brief: brief || `Intéressé par l'offre ${firstToken}`,
        });
    },
};
