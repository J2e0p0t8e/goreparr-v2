import { config, resolveOwnerJids } from '../config.js';
import { createServiceOrder } from '../laravelClient.js';
import { sendWithHumanDelay } from './stealth.js';
import { log } from './logger.js';

export function formatPaymentFooter(profile = {}) {
    const lines = [];
    if (profile.mtn_number) lines.push(`• *MTN MoMo :* +${profile.mtn_number}`);
    if (profile.moov_number) lines.push(`• *Moov Money :* +${profile.moov_number}`);
    if (profile.payment_instructions) lines.push(`ℹ️ ${profile.payment_instructions}`);
    if (profile.showcase_url) lines.push(`🌐 *Vitrine complète :* ${profile.showcase_url}`);
    return lines.join('\n');
}

export async function submitWhatsAppOrder({
    sock,
    msg,
    remoteJid,
    sender,
    orderType,
    serviceSlug = null,
    preferredSlot = null,
    brief,
}) {
    const cleanPhone = (sender || remoteJid || '').split('@')[0].split(':')[0].replace(/\D/g, '') || '00000000';
    const clientName = msg.pushName || `+${cleanPhone}`;

    const res = await createServiceOrder({
        order_type: orderType,
        service_slug: serviceSlug,
        client_name: clientName,
        client_phone: cleanPhone,
        chat_jid: remoteJid,
        brief,
        preferred_slot: preferredSlot,
    });

    const order = res?.order || {};
    const profile = res?.profile || {};
    const kindLabel = orderType === 'booking' ? 'Rendez-vous / Appel' : 'Commande / Devis';

    const clientReply =
        `✅ *${kindLabel} enregistré(e) !*\n` +
        `🔖 *Référence :* \`${order.reference || 'CMD'}\`\n` +
        (order.offer_title ? `🧩 *Prestation :* ${order.offer_title}\n` : '') +
        (preferredSlot ? `🕒 *Créneau :* ${preferredSlot}\n` : '') +
        `📝 *Brief :* ${brief}\n\n` +
        `💳 *Paiement / Suite :*\n${formatPaymentFooter(profile) || 'Je te confirme le devis en direct juste après validation !'}`;

    await sendWithHumanDelay(sock, remoteJid, { text: clientReply }, { quoted: msg });

    // Notification directe Owner
    try {
        const ownerJids = await resolveOwnerJids(sock);
        const target = ownerJids[0];
        if (target && target !== remoteJid) {
            const alertText =
                `💼 *NOUVEAU ${orderType === 'booking' ? 'RDV' : 'DEVIS'} WHATSAPP*\n` +
                `🔖 Réf : *${order.reference || 'N/A'}*\n` +
                `👤 Client : ${clientName} (+${cleanPhone})\n` +
                (order.offer_title ? `🧩 Offre : ${order.offer_title}\n` : '') +
                (preferredSlot ? `🕒 Créneau : ${preferredSlot}\n` : '') +
                `📝 Besoin : ${brief}`;
            await sock.sendMessage(target, { text: alertText });
        }
    } catch (err) {
        log.warn(`[BUSINESS] Notification owner échouée: ${err.message}`);
    }

    log.success(`[BUSINESS] ${kindLabel} ${order.reference || ''} créé par +${cleanPhone}`);
}
