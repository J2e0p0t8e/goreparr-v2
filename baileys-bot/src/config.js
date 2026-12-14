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
