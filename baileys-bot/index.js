import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import dotenv from 'dotenv';
import express from 'express';
import pino from 'pino';
import qrcodeTerminal from 'qrcode-terminal';
import makeWASocket, {
    Browsers,
    DisconnectReason,
    fetchLatestBaileysVersion,
} from '@whiskeysockets/baileys';
import { Boom } from '@hapi/boom';
import { useLaravelAuthState } from './laravelAuthState.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
dotenv.config({ path: path.resolve(__dirname, '../.env') });

const CONFIG = {
    LARAVEL_API_URL: (process.env.LARAVEL_API_URL || `http://127.0.0.1:${process.env.PORT || 8000}`).replace(/\/+$/, ''),
    BOT_API_TOKEN: process.env.BOT_API_TOKEN || 'goreparr-secret-token',
    BAILEYS_PORT: Number(process.env.BAILEYS_PORT || 3001),
    ALLOW_GROUPS: String(process.env.WHATSAPP_ALLOW_GROUPS || 'false').toLowerCase() === 'true',
    AUTO_PING_URL: (process.env.AUTO_PING_URL || process.env.RENDER_EXTERNAL_URL || '').replace(/\/+$/, ''),
    BAILEYS_PUBLIC_URL: (process.env.BAILEYS_PUBLIC_URL || '').replace(/\/+$/, ''),
    AUTO_PING_INTERVAL_MS: Math.max(60, Number(process.env.AUTO_PING_INTERVAL_SECONDS || 600)) * 1000,
};

const logger = pino({ level: process.env.BAILEYS_LOG_LEVEL || 'warn' });

let sock = null;
let currentStatus = 'disconnected';
let currentQr = null;
let connectedPhone = null;
let reconnectTimer = null;

function log(level, msg) {
    const ts = new Date().toISOString();
    console.log(`[${ts}] [BAILEYS:${level}] ${msg}`);
}

process.on('uncaughtException', (err) => {
    log('ERROR', `uncaughtException (ignorée pour stabilité): ${err?.message || err}`);
});

process.on('unhandledRejection', (reason) => {
    log('ERROR', `unhandledRejection (ignorée pour stabilité): ${reason?.message || reason}`);
});

async function waitForLaravel() {
    let attempt = 0;
    while (true) {
        attempt++;
        try {
            const res = await fetch(`${CONFIG.LARAVEL_API_URL}/api/ping`);
            if (res.ok) {
                log('INFO', `Laravel API joignable sur ${CONFIG.LARAVEL_API_URL}`);
                return;
            }
        } catch (_) {}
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
        await fetch(`${CONFIG.LARAVEL_API_URL}/api/whatsapp/status`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Bot-Token': CONFIG.BOT_API_TOKEN,
            },
            body: JSON.stringify({ status, ...extra }),
        });
    } catch (err) {
        log('WARN', `Impossible de remonter le statut à Laravel: ${err.message}`);
    }
}

function extractText(message) {
    if (!message) return '';
    return (
        message.conversation ||
        message.extendedTextMessage?.text ||
        message.imageMessage?.caption ||
        message.videoMessage?.caption ||
        message.buttonsResponseMessage?.selectedDisplayText ||
        message.listResponseMessage?.title ||
        ''
    ).trim();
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
    await reportStatus('connecting', { qr_code: null });

    const { state, saveCreds, clearAll } = await useLaravelAuthState(
        CONFIG.LARAVEL_API_URL,
        CONFIG.BOT_API_TOKEN
    );

    const { version } = await fetchLatestBaileysVersion();
    log('INFO', `Démarrage Baileys WA v${version.join('.')}`);

    sock = makeWASocket({
        version,
        auth: state,
        logger,
        browser: Browsers.ubuntu('Chrome'),
        printQRInTerminal: false,
        syncFullHistory: false,
        shouldSyncHistoryMessage: () => false,
        markOnlineOnConnect: true,
        connectTimeoutMs: 60000,
        defaultQueryTimeoutMs: 60000,
    });

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            log('INFO', 'Nouveau QR Code généré (scannable dans le Back-Office Laravel).');
            qrcodeTerminal.generate(qr, { small: true });
            await reportStatus('qr_ready', { qr_code: qr, last_error: null });
        }

        if (connection === 'open') {
            connectedPhone = (sock.user?.id || '').split(':')[0].split('@')[0];
            log('OK', `WhatsApp connecté sur +${connectedPhone}`);
            await reportStatus('connected', {
                qr_code: null,
                connected_phone: connectedPhone,
                connected_name: sock.user?.name || 'GoReparr Bot',
                last_error: null,
            });
        }

        if (connection === 'close') {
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
            }

            scheduleReconnect(3000);
        }
    });

    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;

        for (const msg of messages) {
            try {
                if (!msg.message || msg.key.fromMe) continue;
                const jid = msg.key.remoteJid;
                if (!jid || jid === 'status@broadcast') continue;

                const isGroup = jid.endsWith('@g.us');
                if (isGroup && !CONFIG.ALLOW_GROUPS) continue;

                const text = extractText(msg.message);
                if (!text) continue;

                if (isGroup && !text.startsWith('!') && !text.toLowerCase().includes('goreparr')) {
                    continue;
                }

                const senderJid = isGroup ? (msg.key.participant || jid) : jid;
                const phone = senderJid.split('@')[0].split(':')[0];
                const senderName = msg.pushName || null;

                log('INFO', `Message de ${phone}: "${text}"`);
                sock.sendPresenceUpdate('composing', jid).catch(() => {});

                const res = await fetch(`${CONFIG.LARAVEL_API_URL}/api/whatsapp/incoming`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Bot-Token': CONFIG.BOT_API_TOKEN,
                    },
                    body: JSON.stringify({
                        from: phone,
                        message: text,
                        sender_name: senderName,
                    }),
                });

                if (!res.ok) {
                    throw new Error(`Laravel HTTP ${res.status}`);
                }

                const data = await res.json();
                if (data.reply) {
                    await sock.sendMessage(jid, { text: data.reply }, { quoted: msg });
                }
            } catch (err) {
                log('ERROR', `Traitement message échoué: ${err.message}`);
            }
        }
    });
}

// Lightweight HTTP server for health checks & outbound messages from Laravel
const app = express();
app.use(express.json());

app.get('/health', (_req, res) => {
    res.json({
        status: 'alive',
        service: 'goreparr-baileys-bot',
        whatsapp_status: currentStatus,
        connected_phone: connectedPhone,
        has_qr: Boolean(currentQr),
        timestamp: new Date().toISOString(),
    });
});

app.post('/send', async (req, res) => {
    const token = req.header('X-Bot-Token');
    if (CONFIG.BOT_API_TOKEN && token !== CONFIG.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }

    const { to, message } = req.body || {};
    if (!to || !message) {
        return res.status(422).json({ error: 'Champs "to" et "message" requis.' });
    }
    if (!sock || currentStatus !== 'connected') {
        return res.status(503).json({ error: 'WhatsApp non connecté.' });
    }

    const digits = String(to).replace(/\D+/g, '');
    const jid = `${digits}@s.whatsapp.net`;
    await sock.sendMessage(jid, { text: String(message) });
    return res.json({ ok: true, to: jid });
});

app.post('/logout', async (req, res) => {
    const token = req.header('X-Bot-Token');
    if (CONFIG.BOT_API_TOKEN && token !== CONFIG.BOT_API_TOKEN) {
        return res.status(401).json({ error: 'Unauthorized' });
    }

    log('WARN', 'Déconnexion manuelle demandée — purge complète de la session WhatsApp.');
    clearTimeout(reconnectTimer);

    try {
        if (sock) {
            await sock.logout().catch(() => {});
            try { sock.end(undefined); } catch (_) {}
            sock = null;
        }
    } catch (_) {}

    // Remove any local auth directories if present
    for (const dirName of ['auth_info_baileys', 'auth_info', '.wwebjs_auth']) {
        const target = path.join(__dirname, dirName);
        if (fs.existsSync(target)) {
            fs.rmSync(target, { recursive: true, force: true });
        }
    }

    // Purge Laravel persisted auth keys
    try {
        await fetch(`${CONFIG.LARAVEL_API_URL}/api/whatsapp/auth/__all__`, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Bot-Token': CONFIG.BOT_API_TOKEN,
            },
        });
    } catch (_) {}

    connectedPhone = null;
    currentQr = null;
    await reportStatus('disconnected', {
        qr_code: null,
        connected_phone: null,
        connected_name: null,
        last_error: 'Déconnecté manuellement depuis le back-office.',
    });

    scheduleReconnect(1500);
    return res.json({ ok: true, message: 'Session WhatsApp déconnectée et purgée.' });
});

app.listen(CONFIG.BAILEYS_PORT, '0.0.0.0', () => {
    log('INFO', `Serveur HTTP Baileys prêt sur port ${CONFIG.BAILEYS_PORT}`);
});

// Keep-alive auto-ping loop for Render free tier
function startAutoPing() {
    const targets = [];
    if (CONFIG.AUTO_PING_URL) targets.push(`${CONFIG.AUTO_PING_URL}/ping`);
    if (CONFIG.BAILEYS_PUBLIC_URL) targets.push(`${CONFIG.BAILEYS_PUBLIC_URL}/health`);

    if (targets.length === 0) {
        log('INFO', 'Auto-ping JS en veille (définir AUTO_PING_URL ou RENDER_EXTERNAL_URL sur Render).');
        return;
    }

    log('INFO', `Auto-ping Render actif toutes les ${CONFIG.AUTO_PING_INTERVAL_MS / 1000}s -> ${targets.join(', ')}`);
    setInterval(async () => {
        for (const url of targets) {
            try {
                const res = await fetch(url, { headers: { 'User-Agent': 'GoReparr-Baileys-KeepAlive/2.0' } });
                log('INFO', `Auto-ping ${url} -> HTTP ${res.status}`);
            } catch (err) {
                log('WARN', `Auto-ping échoué (${url}): ${err.message}`);
            }
        }
    }, CONFIG.AUTO_PING_INTERVAL_MS);
}

startAutoPing();
startWhatsApp().catch((err) => {
    log('ERROR', `Erreur démarrage Baileys: ${err.message}`);
    scheduleReconnect(5000);
});
