import { config } from '../config.js';
import { listOffers } from '../laravelClient.js';
import { sendWithHumanDelay } from '../utils/stealth.js';
import { formatPaymentFooter } from '../utils/businessOrders.js';

export default {
    name: 'services',
    aliases: ['offres', 'tarifs', 'catalogue', 'competences'],
    description: 'Affiche mes compétences, services, tarifs et comment commander ou réserver un appel.',
    category: 'Business & Revenus',
    allowMembers: true,
    publicInDm: true,
    async execute({ sock, msg, remoteJid }) {
        const data = await listOffers();
        const offers = Array.isArray(data?.offers) ? data.offers : [];
        const profile = data?.profile || {};

        if (offers.length === 0) {
            return await sendWithHumanDelay(
                sock,
                remoteJid,
                { text: 'Aucun service publié pour le moment. Contacte-moi directement pour un devis sur mesure !' },
                { quoted: msg }
            );
        }

        const blocks = offers.map((o, idx) => {
            const badge = o.cta_type === 'booking' ? '📅' : '🚀';
            const deliv = o.delivery_days ? ` · ⏱️ ${o.delivery_days}` : '';
            const tag = o.tagline ? `\n   _${o.tagline}_` : '';
            return `${idx + 1}. ${badge} *${o.title}*\n   💰 *${o.price_label}*${deliv}\n   ⌨️ \`${config.prefix}commander ${o.slug} <ton besoin>\`${tag}`;
        });

        const message =
            `💼 *${profile.brand_name || 'MES COMPÉTENCES & SERVICES'}*\n` +
            `${profile.headline || ''}\n\n` +
            blocks.join('\n\n') +
            `\n\n📌 *Comment démarrer ?*\n` +
            `• Commande/Devis : \`${config.prefix}commander <code_service> <description>\`\n` +
            `• Appel / RDV : \`${config.prefix}rdv <date/heure> - <sujet>\`\n\n` +
            formatPaymentFooter(profile);

        await sendWithHumanDelay(sock, remoteJid, { text: message.trim() }, { quoted: msg });
    },
};
