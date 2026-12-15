import { config } from '../config.js';
import { sendWithHumanDelay } from '../utils/stealth.js';
import { submitWhatsAppOrder } from '../utils/businessOrders.js';

export default {
    name: 'rdv',
    aliases: ['appel', 'call', 'booking', 'reserver'],
    description: 'Réserve un appel ou audit technique (!rdv <créneau souhaité> - <sujet>).',
    usage: '!rdv Demain 15h - Création site + bot WhatsApp',
    category: 'Business & Revenus',
    allowMembers: true,
    publicInDm: true,
    async execute({ sock, msg, remoteJid, args, sender }) {
        const raw = args.join(' ').trim();
        if (!raw) {
            return await sendWithHumanDelay(
                sock,
                remoteJid,
                {
                    text:
                        `📅 *RÉSERVER UN APPEL / AUDIT TECHNIQUE*\n\n` +
                        `Format : \`${config.prefix}rdv <créneau> - <sujet>\`\n` +
                        `Exemple : \`${config.prefix}rdv Demain 16h - Audit et création de mon bot WhatsApp\``,
                },
                { quoted: msg }
            );
        }

        let preferredSlot = null;
        let brief = raw;
        if (raw.includes('-')) {
            const [slotPart, ...rest] = raw.split('-');
            preferredSlot = slotPart.trim();
            brief = rest.join('-').trim() || `Appel demandé pour le créneau : ${preferredSlot}`;
        }

        await submitWhatsAppOrder({
            sock,
            msg,
            remoteJid,
            sender,
            orderType: 'booking',
            serviceSlug: 'appel-audit',
            preferredSlot,
            brief,
        });
    },
};
