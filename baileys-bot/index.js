import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import express from 'express';
import pino from 'pino';
import NodeCache from 'node-cache';
import qrcodeTerminal from 'qrcode-terminal';
import makeWASocket, {
    ALL_WA_PATCH_NAMES,
    Browsers,
    DisconnectReason,
    fetchLatestBaileysVersion,
    makeCacheableSignalKeyStore,
} from '@whiskeysockets/baileys';
import { Boom } from '@hapi/boom';
import { HttpsProxyAgent } from 'https-proxy-agent';
import { useLaravelAuthState } from './laravelAuthState.js';
import { applyRemoteConfig, config, envConfig } from './src/config.js';
import { syncConfigFromLaravel } from './src/laravelClient.js';
import { CommandHandler } from './src/handlers/commandHandler.js';
import { handleIncomingMessage } from './src/handlers/messageHandler.js';
import { handleUpsert, handleUpdate } from './src/services/antidelete.js';
import scheduler from './src/services/scheduler.js';
import { cachedGroupMetadata, invalidateGroupMetadata } from './src/utils/group.js';
import {
    rememberMessage,
    recallMessage,
    rememberSentMessage,
    getTrackedSentMessages,
    forgetTrackedSentMessage,
} from './src/utils/messageStore.js';
import { log as botLog } from './src/utils/logger.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const logger = pino({ level: envConfig.LOG_LEVEL || 'warn' });
const msgRetryCounterCache = new NodeCache({ stdTTL: 300, checkperiod: 60 });
const knownContacts = new Set();

let sock = null;
let currentStatus = 'disconnected';
let currentQr = null;
let connectedPhone = null;
let reconnectTimer = null;
let botReady = false;
let reconnectAttempts = 0;

const commandHandler = new CommandHandler();

function log(level, msg) {
    const ts = new Date().toISOString();
    console.log(`[${ts}] [BAILEYS:${level}] ${msg}`);
}

process.on('uncaughtException', (err) => {
    log('ERROR', `uncaughtException (ignorée): ${err?.message || err}`);
});

process.on('unhandledRejection', (reason) => {
    log('ERROR', `unhandledRejection (ignorée): ${reason?.message || reason}`);
});

async function waitForLaravel() {
    let attempt = 0;
    while (true) {
        attempt++;
        try {
            const res = await fetch(`${envConfig.LARAVEL_API_URL}/api/ping`);
            if (res.ok) {
                log('INFO', `Laravel API joignable sur ${envConfig.LARAVEL_API_URL}`);
                return;
            }
        } catch {}
        if (attempt === 1 || attempt % 5 === 0) {
            log('WARN', `Attente démarrage Laravel (tentative ${attempt})...`);
        }
        await new Promise((r) => setTimeout(r, 3000));
    }
}

async function reportStatus(status, extra = {}) {
    currentStatus = status;
    if (status !== 'qr_ready') {
        currentQr = null;
    } else if (Object.prototype.hasOwnProperty.call(extra, 'qr_code')) {
        currentQr = extra.qr_code;
    }

    try {
        await fetch(`${envConfig.LARAVEL_API_URL}/api/whatsapp/status`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Bot-Token': envConfig.BOT_API_TOKEN,
            },
            body: JSON.stringify({ status, ...extra }),
        });
    } catch (err) {
        log('WARN', `Impossible de remonter le statut à Laravel: ${err.message}`);
    }
}

function scheduleReconnect(delayMs = 3000) {
    clearTimeout(reconnectTimer);
    reconnectTimer = setTimeout(() => {
        startWhatsApp().catch((e) => {
            log('ERROR', `Erreur reconnexion: ${e.message}`);
            scheduleReconnect(5000);
        });
    }, delayMs);
}

async function startWhatsApp() {
    await waitForLaravel();
    await syncConfigFromLaravel();
    await reportStatus('connecting', { qr_code: null });

    if (sock) {
        try {
            sock.ev.removeAllListeners();
            sock.end(undefined);
        } catch {}
        sock = null;
    }
    botReady = false;

    const { state, saveCreds, clearAll } = await useLaravelAuthState(
        envConfig.LARAVEL_API_URL,
        envConfig.BOT_API_TOKEN
    );

    const { version } = await fetchLatestBaileysVersion();
    log('INFO', `Démarrage ${config.botName} (Baileys WA v${version.join('.')})`);

    const socketOptions = {
        version,
        auth: {
            creds: state.creds,
            keys: makeCacheableSignalKeyStore(state.keys, logger),
        },
        logger,
        msgRetryCounterCache,
        cachedGroupMetadata,
        getMessage: async (key) => recallMessage(key),
        browser: Browsers.ubuntu('Chrome'),
        printQRInTerminal: false,
        syncFullHistory: false,
        shouldSyncHistoryMessage: () => false,
        markOnlineOnConnect: false,
        connectTimeoutMs: 60000,
        defaultQueryTimeoutMs: 60000,
        keepAliveIntervalMs: 30000,
    };

    if (config.proxyUrl && config.proxyUrl.trim() !== '') {
        socketOptions.agent = new HttpsProxyAgent(config.proxyUrl);
    }

    sock = makeWASocket(socketOptions);

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            log('INFO', 'Nouveau QR Code généré (scannable dans le Back-Office Laravel).');
            qrcodeTerminal.generate(qr, { small: true });
            await reportStatus('qr_ready', { qr_code: qr, last_error: null });
        }

        if (connection === 'open') {
            reconnectAttempts = 0;
            connectedPhone = (sock.user?.id || '').split(':')[0].split('@')[0];
            log('OK', `${config.botName} connecté sur +${connectedPhone}`);
            await reportStatus('connected', {
                qr_code: null,
                connected_phone: connectedPhone,
                connected_name: sock.user?.name || config.botName,
                last_error: null,
            });

            botReady = false;
            setTimeout(() => {
                botReady = true;
                botLog.info('🛡️ [ANTI-REPLAY] Verrou levé — le bot accepte les nouveaux messages.');
            }, 6000);

            try {
                sock.resyncAppState(ALL_WA_PATCH_NAMES, false).catch(() => {});
            } catch {}

            scheduler.startScheduler(sock, {
                getStatusJidList: () => Array.from(knownContacts),
            });
            syncConfigFromLaravel().catch(() => {});
        }

        if (connection === 'close') {
            botReady = false;
            const statusCode = (lastDisconnect?.error instanceof Boom)
                ? lastDisconnect.error.output?.statusCode
                : lastDisconnect?.error?.output?.statusCode;

            const shouldClearAuth = statusCode === DisconnectReason.loggedOut
                || statusCode === 401
                || statusCode === 405;
            const errMsg = lastDisconnect?.error?.message || `Code ${statusCode || 'inconnu'}`;
            log('WARN', `Connexion fermée (code=${statusCode}, ${errMsg}).`);

            await reportStatus('disconnected', { qr_code: null, last_error: errMsg });

            if (shouldClearAuth) {
                log('WARN', 'Session invalide/déconnectée. Nettoyage auth pour nouveau QR...');
                await clearAll();
                scheduleReconnect(2000);
            } else {
                reconnectAttempts++;
                const base = config.baseReconnectDelayMs || 4000;
                const max = config.maxReconnectDelayMs || 60000;
                const delay = Math.min(max, base * Math.pow(1.5, Math.min(reconnectAttempts, 8))) + Math.floor(Math.random() * 1500);
                scheduleReconnect(delay);
            }
        }
    });

    sock.ev.on('contacts.upsert', (contacts) => {
        for (const contact of contacts) {
            if (contact.id && contact.id !== 'status@broadcast') knownContacts.add(contact.id);
        }
    });

    sock.ev.on('groups.update', (updates) => {
        for (const u of updates) if (u.id) invalidateGroupMetadata(u.id);
    });
    sock.ev.on('group-participants.update', (update) => {
        if (update.id) invalidateGroupMetadata(update.id);
    });

    sock.ev.on('messages.upsert', async (m) => {
        for (const msg of m.messages || []) {
            const jid = msg.key?.remoteJid;
            const participant = msg.key?.participant;
            if (jid && jid !== 'status@broadcast') knownContacts.add(jid);
            if (participant) knownContacts.add(participant);
            if (msg.message) rememberMessage(msg.key, msg.message);
            if (msg.key?.fromMe && msg.key?.id) rememberSentMessage(msg.key);
        }
        await handleUpsert(sock, m);
        await handleIncomingMessage({
            sock,
            m,
            commandHandler,
            isBotReady: () => botReady,
        });
    });

    sock.ev.on('messages.update', async (updates) => {
        await handleUpdate(sock, updates);
    });
}

// Express HTTP bridge for Laravel
const app = express();
app.use(express.json({ limit: '25mb' }));

app.get('/health', (_req, res) => {
    res.json({
        status: 'alive',
        service: 'j4y3-bot-gateway',
        whatsapp_status: currentStatus,
        connected_phone: connectedPhone,
        has_qr: Boolean(currentQr),
        commands_loaded: commandHandler.commands.size,
        timestamp: new Date().toISOString(),
    });
});

app.post('/sync-config', (req, res) => {
    const token = req.header('X-Bot-Token');
    if (envConfig.BOT_API_TOKEN && token !== envConfig.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }
    if (req.body?.config) {
        applyRemoteConfig(req.body.config);
    }
    return res.json({ ok: true });
});

let groupsCache = { at: 0, list: [] };

app.get('/chats', async (req, res) => {
    const token = req.header('X-Bot-Token');
    if (envConfig.BOT_API_TOKEN && token !== envConfig.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }
    if (!sock || currentStatus !== 'connected') {
        return res.json({ ok: true, groups: [] });
    }
    if (groupsCache.list.length > 0 && Date.now() - groupsCache.at < 60_000) {
        return res.json({ ok: true, groups: groupsCache.list });
    }
    try {
        const all = await Promise.race([
            sock.groupFetchAllParticipating(),
            new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), 2500)),
        ]);
        const groups = Object.values(all || {})
            .filter((g) => g && g.id)
            .map((g) => ({
                jid: String(g.id),
                subject: String(g.subject || g.id),
            }));
        groupsCache = { at: Date.now(), list: groups };
        return res.json({ ok: true, groups });
    } catch {
        return res.json({ ok: true, groups: groupsCache.list });
    }
});

app.post('/send', async (req, res) => {
    const token = req.header('X-Bot-Token');
    if (envConfig.BOT_API_TOKEN && token !== envConfig.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }

    const { to, message, media_url, media_base64, media_type, media_mime, file_name } = req.body || {};
    if (!to || (!message && !media_url && !media_base64)) {
        return res.status(422).json({ error: 'Destinataire et message ou média requis.' });
    }
    if (!sock || currentStatus !== 'connected') {
        return res.status(503).json({ error: 'WhatsApp non connecté.' });
    }

    const rawTo = String(to).trim();
    const jid = rawTo.includes('@') ? rawTo : `${rawTo.replace(/\D+/g, '')}@s.whatsapp.net`;

    let mediaInput = null;
    if (media_base64) {
        mediaInput = Buffer.from(String(media_base64), 'base64');
    } else if (media_url) {
        mediaInput = { url: String(media_url) };
    }

    let sent = null;
    if (mediaInput) {
        const caption = message ? String(message) : undefined;
        let payload;
        if (media_type === 'image') {
            payload = { image: mediaInput, caption };
        } else if (media_type === 'video') {
            payload = { video: mediaInput, caption };
        } else if (media_type === 'audio') {
            payload = { audio: mediaInput, mimetype: media_mime || 'audio/mp4', ptt: false };
        } else {
            payload = {
                document: mediaInput,
                mimetype: media_mime || 'application/octet-stream',
                fileName: file_name || 'fichier',
                caption,
            };
        }
        sent = await sock.sendMessage(jid, payload);
        if (sent?.key) rememberSentMessage(sent.key);
        if (media_type === 'audio' && caption) {
            const extra = await sock.sendMessage(jid, { text: caption });
            if (extra?.key) rememberSentMessage(extra.key);
        }
    } else {
        sent = await sock.sendMessage(jid, { text: String(message) });
        if (sent?.key) rememberSentMessage(sent.key);
    }

    return res.json({ ok: true, to: jid, wa_message_id: sent?.key?.id || null });
});

app.post('/revoke-sent', async (req, res) => {
    const token = req.header('X-Bot-Token');
    if (envConfig.BOT_API_TOKEN && token !== envConfig.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }
    if (!sock || currentStatus !== 'connected') {
        return res.status(503).json({
            ok: false,
            error: 'WhatsApp non connecté — impossible de supprimer les messages pour tout le monde.',
        });
    }

    const body = req.body || {};
    const includeTracked = body.include_tracked !== false;
    const chatJidFilter = body.chat_jid ? String(body.chat_jid).trim() : null;
    const sinceMinutes = body.since_minutes ? Number(body.since_minutes) : null;
    const explicitMessages = Array.isArray(body.messages) ? body.messages : [];

    const targetsMap = new Map();
    for (const item of explicitMessages) {
        const chatJid = String(item?.chat_jid || '').trim();
        const waId = String(item?.wa_message_id || '').trim();
        if (!chatJid || !waId) continue;
        targetsMap.set(`${chatJid}::${waId}`, {
            chat_jid: chatJid,
            wa_message_id: waId,
            participant: item?.participant || null,
        });
    }

    if (includeTracked) {
        for (const tracked of getTrackedSentMessages({ chatJid: chatJidFilter, sinceMinutes })) {
            const k = `${tracked.chat_jid}::${tracked.wa_message_id}`;
            if (!targetsMap.has(k)) {
                targetsMap.set(k, tracked);
            }
        }
    }

    const targets = Array.from(targetsMap.values());
    const ownPnJid = sock.user?.id ? `${sock.user.id.split(':')[0]}@s.whatsapp.net` : null;

    let revoked = 0;
    let failed = 0;
    const revokedIds = [];
    const errors = [];

    for (const target of targets) {
        try {
            const deleteKey = {
                remoteJid: target.chat_jid,
                fromMe: true,
                id: target.wa_message_id,
            };
            if (target.chat_jid.endsWith('@g.us')) {
                deleteKey.participant = target.participant || ownPnJid;
            }
            await sock.sendMessage(target.chat_jid, { delete: deleteKey });
            forgetTrackedSentMessage(target.chat_jid, target.wa_message_id);
            revoked++;
            revokedIds.push(target.wa_message_id);
        } catch (err) {
            failed++;
            errors.push(`${target.wa_message_id}: ${err.message || 'erreur'}`);
        }

        if (targets.length > 1) {
            await new Promise((r) => setTimeout(r, 220));
        }
    }

    log('WARN', `[REVOKE] Suppression pour tous : ${revoked}/${targets.length} révoqué(s), ${failed} échec(s).`);

    return res.json({
        ok: true,
        attempted: targets.length,
        revoked,
        failed,
        revoked_ids: revokedIds,
        errors: errors.slice(0, 10),
    });
});

app.post('/logout', async (req, res) => {
    const token = req.header('X-Bot-Token');
    if (envConfig.BOT_API_TOKEN && token !== envConfig.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }

    log('WARN', 'Déconnexion manuelle demandée — purge complète de la session WhatsApp.');
    clearTimeout(reconnectTimer);

    try {
        if (sock) {
            await sock.logout().catch(() => {});
            try { sock.end(undefined); } catch {}
            sock = null;
        }
    } catch {}

    for (const dirName of ['auth_info_baileys', 'auth_info', '.wwebjs_auth']) {
        const target = path.join(__dirname, dirName);
        if (fs.existsSync(target)) {
            fs.rmSync(target, { recursive: true, force: true });
        }
    }

    try {
        await fetch(`${envConfig.LARAVEL_API_URL}/api/whatsapp/auth/__all__`, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Bot-Token': envConfig.BOT_API_TOKEN,
            },
        });
    } catch {}

    connectedPhone = null;
    currentQr = null;
    botReady = false;
    await reportStatus('disconnected', {
        qr_code: null,
        connected_phone: null,
        connected_name: null,
        last_error: 'Déconnecté manuellement depuis le back-office.',
    });

    scheduleReconnect(1500);
    return res.json({ ok: true, message: 'Session WhatsApp déconnectée et purgée.' });
});

app.listen(envConfig.BAILEYS_PORT, '0.0.0.0', () => {
    log('INFO', `Serveur HTTP Baileys prêt sur port ${envConfig.BAILEYS_PORT}`);
});

function startAutoPing() {
    const targets = [];
    if (envConfig.AUTO_PING_URL) targets.push(`${envConfig.AUTO_PING_URL}/ping`);
    if (envConfig.BAILEYS_PUBLIC_URL) targets.push(`${envConfig.BAILEYS_PUBLIC_URL}/health`);

    if (targets.length === 0) {
        log('INFO', 'Auto-ping JS en veille (définir AUTO_PING_URL ou RENDER_EXTERNAL_URL sur Render).');
        return;
    }

    log('INFO', `Auto-ping Render actif toutes les ${envConfig.AUTO_PING_INTERVAL_MS / 1000}s -> ${targets.join(', ')}`);
    setInterval(async () => {
        for (const url of targets) {
            try {
                const res = await fetch(url, { headers: { 'User-Agent': 'J4y3Bot-Baileys-KeepAlive/2.0' } });
                log('INFO', `Auto-ping ${url} -> HTTP ${res.status}`);
            } catch (err) {
                log('WARN', `Auto-ping échoué (${url}): ${err.message}`);
            }
        }
    }, envConfig.AUTO_PING_INTERVAL_MS);
}

setInterval(() => {
    syncConfigFromLaravel().catch(() => {});
}, 60000).unref();

async function boot() {
    await commandHandler.loadCommands();
    startAutoPing();
    await startWhatsApp();
}

boot().catch((err) => {
    log('ERROR', `Erreur démarrage Baileys: ${err.message}`);
    scheduleReconnect(5000);
});
