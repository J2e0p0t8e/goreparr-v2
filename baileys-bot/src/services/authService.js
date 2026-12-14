import { config } from '../config.js';
import { pushConfigToLaravel } from '../laravelClient.js';

export function normalizeId(jid) {
    if (!jid) return '';
    return String(jid).split('@')[0].split(':')[0].replace(/\D/g, '');
}

function ownerNumberSet() {
    const list = Array.isArray(config.ownerNumbers) ? config.ownerNumbers : [config.ownerNumber];
    return new Set(list.map(normalizeId).filter(Boolean));
}

export function isOwner(sock, sender, msg) {
    if (msg?.key?.fromMe) return true;

    const senderPn = normalizeId(sender);
    if (!senderPn) return false;

    const botPn = normalizeId(sock?.user?.id);
    if (botPn && senderPn === botPn) return true;

    return ownerNumberSet().has(senderPn);
}

export function isUserAuthorized(sock, sender, msg) {
    if (isOwner(sock, sender, msg)) return true;
    const senderPn = normalizeId(sender);
    const list = Array.isArray(config.authorizedUsers) ? config.authorizedUsers.map(normalizeId) : [];
    return senderPn ? list.includes(senderPn) : false;
}

export async function authorizeUser(jid) {
    const clean = normalizeId(jid);
    if (!clean) return '';
    const set = new Set((config.authorizedUsers || []).map(normalizeId).filter(Boolean));
    set.add(clean);
    config.authorizedUsers = Array.from(set);
    await pushConfigToLaravel({ authorized_users: config.authorizedUsers });
    return clean;
}

export async function unauthorizeUser(jid) {
    const clean = normalizeId(jid);
    if (!clean) return '';
    const set = new Set((config.authorizedUsers || []).map(normalizeId).filter(Boolean));
    set.delete(clean);
    config.authorizedUsers = Array.from(set);
    await pushConfigToLaravel({ authorized_users: config.authorizedUsers });
    return clean;
}

export function getAuthorizedUsers() {
    return Array.isArray(config.authorizedUsers) ? config.authorizedUsers : [];
}
