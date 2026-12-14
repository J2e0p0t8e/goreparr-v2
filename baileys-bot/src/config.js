import path from 'node:path';
import { fileURLToPath } from 'node:url';
import dotenv from 'dotenv';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
dotenv.config({ path: path.resolve(__dirname, '../../.env') });

const parseList = (raw) =>
    String(raw || '')
        .split(',')
        .map((s) => s.replace(/\D/g, '').trim())
        .filter(Boolean);

const envOwner = String(process.env.WHATSAPP_OWNER_NUMBER || process.env.WHATSAPP_ADMIN_PHONES || '22960698085')
    .replace(/\D/g, '');
const envOwners = parseList(process.env.WHATSAPP_OWNER_NUMBERS || process.env.WHATSAPP_ADMIN_PHONES || '2290160698085,22960698085,21054584049701');
if (envOwner && !envOwners.includes(envOwner)) envOwners.unshift(envOwner);

export const envConfig = {
    LARAVEL_API_URL: (process.env.LARAVEL_API_URL || `http://127.0.0.1:${process.env.PORT || 8000}`).replace(/\/+$/, ''),
    BOT_API_TOKEN: process.env.BOT_API_TOKEN || 'j4y3-bot-secret-token',
    BAILEYS_PORT: Number(process.env.BAILEYS_PORT || 3001),
    AUTO_PING_URL: (process.env.AUTO_PING_URL || process.env.RENDER_EXTERNAL_URL || '').replace(/\/+$/, ''),
    BAILEYS_PUBLIC_URL: (process.env.BAILEYS_PUBLIC_URL || '').replace(/\/+$/, ''),
    AUTO_PING_INTERVAL_MS: Math.max(60, Number(process.env.AUTO_PING_INTERVAL_SECONDS || 600)) * 1000,
    LOG_LEVEL: process.env.BAILEYS_LOG_LEVEL || 'warn',
};

export const config = {
    botName: process.env.BOT_NAME || 'J4y3-Bot',
    ownerName: process.env.BOT_OWNER_NAME || 'J4y3 Admin',
    ownerNumber: envOwner,
    ownerNumbers: envOwners,
    prefix: process.env.BOT_PREFIX || '!',
    allowSelfResponse: true,

    // Anti-Spam Groupe
    antiSpamEnabled: true,
    spamMaxMessages: 10,
    spamTimeWindowMs: 180000,

    // Anti-Delete & Vue Unique
    antiDeleteEnabled: true,
    antiDeleteStatusEnabled: true,
    antiDeleteForwardToDM: true,
    antiDeleteChat: '',
    antiDeleteSkipGroups: [],
    antiDeleteFocusJids: [],
    captureAllVV: true,
    antiDeleteMaxMediaBytes: 5 * 1024 * 1024,
    antiDeleteCacheLimit: 500,

    // Furtivité & Anti-Ban
    proxyUrl: process.env.PROXY_URL || '',
    enableHumanDelays: true,
    minHumanDelayMs: 1500,
    maxHumanDelayMs: 3500,

    // Reconnexion & Anti-Replay
    baseReconnectDelayMs: 4000,
    maxReconnectDelayMs: 60000,
    logLevel: 'silent',
    maxMessageAgeMs: 60000,

    // Chatbot IA (synchronisé avec Laravel)
    aiAutoReply: false,
    aiProvider: process.env.AI_PROVIDER || 'nvidia',
    aiModel: process.env.AI_MODEL || '',
    aiMaxContextMessages: 10,
    aiRespondToGroups: false,
    aiAllowedNumbers: [],
    aiBlockedNumbers: [],
    aiRomanticNumbers: [],
    aiAllowedGroups: [],
    contactPersonalities: {},
    authorizedUsers: [],
};

export function applyRemoteConfig(remote) {
    if (!remote || typeof remote !== 'object') return;
    const keys = [
        'botName', 'ownerName', 'prefix', 'ownerNumber', 'ownerNumbers',
        'allowSelfResponse', 'captureAllVV', 'antiDeleteEnabled',
        'antiDeleteStatusEnabled', 'antiDeleteSkipGroups', 'antiDeleteFocusJids',
        'antiSpamEnabled', 'enableHumanDelays', 'aiAutoReply',
        'aiRespondToGroups', 'aiProvider', 'aiModel', 'aiMaxContextMessages',
        'aiAllowedNumbers', 'aiBlockedNumbers', 'aiRomanticNumbers', 'aiAllowedGroups',
        'contactPersonalities', 'authorizedUsers',
    ];
    for (const key of keys) {
        if (remote[key] !== undefined && remote[key] !== null) {
            config[key] = remote[key];
        }
    }
}

export function getOwnerJid() {
    const num = String(config.ownerNumber || '').replace(/\D/g, '');
    return num ? `${num}@s.whatsapp.net` : null;
}

const resolvedOwnerCache = { at: 0, jids: null };

/**
 * Résout le ou les JID WhatsApp valides du propriétaire (gère les numéros Bénin
 * 8/10 chiffres 229xxxxxxxx <-> 22901xxxxxxxx et retombe sur le compte du bot).
 */
export async function resolveOwnerJids(sock) {
    const botSelfJid = sock?.user?.id ? `${sock.user.id.split(':')[0].split('@')[0]}@s.whatsapp.net` : null;
    if (resolvedOwnerCache.jids && Date.now() - resolvedOwnerCache.at < 300_000) {
        return resolvedOwnerCache.jids.length ? resolvedOwnerCache.jids : (botSelfJid ? [botSelfJid] : []);
    }

    const rawCandidates = [
        config.ownerNumber,
        ...(Array.isArray(config.ownerNumbers) ? config.ownerNumbers : []),
    ]
        .map((n) => String(n || '').replace(/\D/g, ''))
        .filter(Boolean);

    const expanded = [];
    for (const num of rawCandidates) {
        if (!expanded.includes(num)) expanded.push(num);
        if (num.startsWith('229') && num.length === 11 && !num.startsWith('22901')) {
            const tenDigit = `22901${num.slice(3)}`;
            if (!expanded.includes(tenDigit)) expanded.push(tenDigit);
        }
    }

    const validJids = [];
    if (sock?.onWhatsApp && expanded.length > 0) {
        try {
            const checks = await sock.onWhatsApp(...expanded.slice(0, 5));
            for (const row of checks || []) {
                if (row?.exists && row?.jid && !validJids.includes(row.jid)) {
                    validJids.push(row.jid);
                }
            }
        } catch {}
    }

    if (validJids.length === 0) {
        for (const num of expanded) {
            const fallback = `${num}@s.whatsapp.net`;
            if (!validJids.includes(fallback)) validJids.push(fallback);
        }
    }

    if (botSelfJid && !validJids.includes(botSelfJid)) {
        validJids.push(botSelfJid);
    }

    resolvedOwnerCache.at = Date.now();
    resolvedOwnerCache.jids = validJids;
    return validJids;
}
