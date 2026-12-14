import { getOwnerJid } from '../config.js';
import { sendWithHumanDelay } from '../utils/stealth.js';
import { log } from '../utils/logger.js';
import {
    cancelTask as apiCancelTask,
    createTask as apiCreateTask,
    listTasks as apiListTasks,
    resetTasks as apiResetTasks,
    updateTaskStatus,
} from '../laravelClient.js';

let schedulerTimer = null;
let statusListProvider = null;

const parseSchedule = (raw) => {
    const s = (raw || '').trim();
    const hmOnly = /^(\d{1,2}):(\d{2})$/;
    const dmHm = /^(\d{1,2})\/(\d{1,2})\s+(\d{1,2}):(\d{2})$/;
    const dmyHm = /^(\d{1,2})\/(\d{1,2})\/(\d{2,4})\s+(\d{1,2}):(\d{2})$/;

    const now = new Date();
    let target = null;

    const inRange = (n, lo, hi) => Number.isInteger(n) && n >= lo && n <= hi;
    const daysInMonth = (y, moIdx) => new Date(y, moIdx + 1, 0).getDate();

    let m;
    if ((m = s.match(dmyHm))) {
        const [, d, mo, y, h, mi] = m;
        const day = parseInt(d, 10);
        const month = parseInt(mo, 10);
        let year = parseInt(y, 10);
        if (year < 100) year += 2000;
        const hour = parseInt(h, 10);
        const min = parseInt(mi, 10);
        if (!inRange(hour, 0, 23) || !inRange(min, 0, 59)) return { error: 'Heure hors plage (00:00 à 23:59).' };
        if (!inRange(month, 1, 12)) return { error: 'Mois hors plage (1 à 12).' };
        if (!inRange(day, 1, daysInMonth(year, month - 1))) return { error: `Jour hors plage pour ${String(month).padStart(2, '0')}/${year}.` };
        target = new Date(year, month - 1, day, hour, min, 0, 0);
        if (target.getTime() <= now.getTime()) return { error: 'Cette date est déjà passée.' };
    } else if ((m = s.match(dmHm))) {
        const [, d, mo, h, mi] = m;
        const day = parseInt(d, 10);
        const month = parseInt(mo, 10);
        const hour = parseInt(h, 10);
        const min = parseInt(mi, 10);
        if (!inRange(hour, 0, 23) || !inRange(min, 0, 59)) return { error: 'Heure hors plage (00:00 à 23:59).' };
        if (!inRange(month, 1, 12)) return { error: 'Mois hors plage (1 à 12).' };
        let year = now.getFullYear();
        if (!inRange(day, 1, daysInMonth(year, month - 1))) return { error: 'Jour hors plage.' };
        target = new Date(year, month - 1, day, hour, min, 0, 0);
        if (target.getTime() <= now.getTime()) {
            target = new Date(year + 1, month - 1, day, hour, min, 0, 0);
        }
    } else if ((m = s.match(hmOnly))) {
        const [, h, mi] = m;
        const hour = parseInt(h, 10);
        const min = parseInt(mi, 10);
        if (!inRange(hour, 0, 23) || !inRange(min, 0, 59)) return { error: 'Heure hors plage (00:00 à 23:59).' };
        target = new Date(now.getFullYear(), now.getMonth(), now.getDate(), hour, min, 0, 0);
        if (target.getTime() <= now.getTime()) {
            target.setDate(target.getDate() + 1);
        }
    } else {
        return { error: 'Format invalide. Utilise HH:MM, JJ/MM HH:MM ou JJ/MM/AAAA HH:MM.' };
    }

    const label = target.toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });

    return { ts: target.getTime(), label };
};

const addTask = async ({ type, ts, label, target, message }) => {
    let mediaBase64 = null;
    let mediaType = null;
    let mediaMime = null;
    let ptt = false;
    let payloadText = message?.text || message?.caption || null;

    for (const k of ['image', 'video', 'audio', 'document']) {
        if (message?.[k] && Buffer.isBuffer(message[k])) {
            mediaType = k;
            mediaBase64 = message[k].toString('base64');
            mediaMime = message.mimetype || null;
            ptt = Boolean(message.ptt);
            break;
        }
    }

    const res = await apiCreateTask({
        type,
        target_jid: target || null,
        schedule_label: label,
        run_at_ms: ts,
        payload_text: payloadText,
        media_base64: mediaBase64,
        media_type: mediaType,
        media_mime: mediaMime,
        ptt,
    });

    return res.task;
};

const listTasks = async () => {
    const res = await apiListTasks(false);
    return res?.tasks || [];
};

const cancelTask = async (id) => {
    try {
        await apiCancelTask(id);
        return true;
    } catch {
        return false;
    }
};

const resetTasks = async () => {
    const res = await apiResetTasks();
    return res?.cancelled || 0;
};

function buildPayloadFromTask(task) {
    if (task.media_type && task.media_base64) {
        const buffer = Buffer.from(task.media_base64, 'base64');
        if (task.media_type === 'image') return { image: buffer, caption: task.payload_text || '' };
        if (task.media_type === 'video') return { video: buffer, caption: task.payload_text || '' };
        if (task.media_type === 'audio') {
            return { audio: buffer, mimetype: task.media_mime || 'audio/mpeg', ptt: Boolean(task.ptt) };
        }
        return { document: buffer, mimetype: task.media_mime || 'application/octet-stream', fileName: 'file' };
    }
    return { text: task.payload_text || '' };
}

const checkTasks = async (sock) => {
    let dueTasks = [];
    try {
        const res = await apiListTasks(true);
        dueTasks = res?.tasks || [];
    } catch {
        return;
    }

    for (const task of dueTasks) {
        const payload = buildPayloadFromTask(task);
        try {
            if (task.type === 'status') {
                let contacts = typeof statusListProvider === 'function' ? statusListProvider() : [];
                const botBare = sock.user?.id ? sock.user.id.split(':')[0] + '@s.whatsapp.net' : null;
                const ownerJid = getOwnerJid();
                const allRecipients = new Set(contacts || []);
                if (botBare) allRecipients.add(botBare);
                if (ownerJid) allRecipients.add(ownerJid);
                await sendWithHumanDelay(sock, 'status@broadcast', payload, {
                    statusJidList: Array.from(allRecipients),
                });
            } else if (task.target_jid) {
                await sendWithHumanDelay(sock, task.target_jid, payload);
            }
            await updateTaskStatus(task.id, 'sent');
            log.success(`[SCHEDULER] Tâche #${task.id} (${task.type}) exécutée.`);
        } catch (err) {
            log.error(`[SCHEDULER] Échec tâche #${task.id}: ${err.message}`);
            await updateTaskStatus(task.id, 'failed', err.message).catch(() => {});
        }
    }
};

const startScheduler = (sock, options = {}) => {
    if (options.getStatusJidList) statusListProvider = options.getStatusJidList;
    if (schedulerTimer) clearInterval(schedulerTimer);
    schedulerTimer = setInterval(() => {
        checkTasks(sock).catch((e) => log.error('[SCHEDULER]', e.message));
    }, 15000);
    if (typeof schedulerTimer.unref === 'function') schedulerTimer.unref();
    log.info('[SCHEDULER] Planificateur (persisté Laravel) démarré (tick 15s).');
};

export default {
    parseSchedule,
    addTask,
    listTasks,
    cancelTask,
    resetTasks,
    startScheduler,
};
