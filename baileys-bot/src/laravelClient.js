import { envConfig, applyRemoteConfig } from './config.js';
import { log } from './utils/logger.js';

function headers(extra = {}) {
    return {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Bot-Token': envConfig.BOT_API_TOKEN,
        ...extra,
    };
}

async function request(path, options = {}) {
    const res = await fetch(`${envConfig.LARAVEL_API_URL}${path}`, {
        ...options,
        headers: headers(options.headers || {}),
    });
    if (!res.ok) {
        const text = await res.text().catch(() => '');
        throw new Error(`Laravel HTTP ${res.status}${text ? `: ${text.slice(0, 200)}` : ''}`);
    }
    return res.json();
}

export async function syncConfigFromLaravel() {
    try {
        const data = await request('/api/bot/config');
        if (data?.config) applyRemoteConfig(data.config);
        return data;
    } catch (err) {
        log.warn(`[LARAVEL] Sync config échouée: ${err.message}`);
        return null;
    }
}

export async function pushConfigToLaravel(partial) {
    try {
        const data = await request('/api/bot/config', {
            method: 'POST',
            body: JSON.stringify(partial),
        });
        if (data?.config) applyRemoteConfig(data.config);
        return data;
    } catch (err) {
        log.warn(`[LARAVEL] Push config échoué: ${err.message}`);
        return null;
    }
}

export async function recordEvent(payload) {
    try {
        return await request('/api/bot/events', {
            method: 'POST',
            body: JSON.stringify(payload),
        });
    } catch (err) {
        log.warn(`[LARAVEL] Enregistrement événement échoué: ${err.message}`);
        return null;
    }
}

export async function recordChatMessage(payload) {
    try {
        return await request('/api/whatsapp/chat-messages', {
            method: 'POST',
            body: JSON.stringify(payload),
        });
    } catch (err) {
        log.warn(`[LARAVEL] Enregistrement message chat échoué: ${err.message}`);
        return null;
    }
}

export async function askAi({ from, question, mode = null, senderName = null }) {
    return request('/api/bot/ai-ask', {
        method: 'POST',
        body: JSON.stringify({
            from,
            question,
            mode,
            sender_name: senderName,
        }),
    });
}

export async function clearAiHistory(phone = null) {
    return request('/api/bot/ai-clear', {
        method: 'POST',
        body: JSON.stringify({ phone }),
    });
}

export async function getAiStats() {
    return request('/api/bot/ai-stats');
}

export async function handleIncomingDmAi(payload) {
    return request('/api/whatsapp/incoming', {
        method: 'POST',
        body: JSON.stringify({
            from: payload.from,
            message: payload.message,
            sender_name: payload.senderName || null,
            is_group: Boolean(payload.isGroup),
            group_jid: payload.groupJid || null,
            group_subject: payload.groupSubject || null,
            is_mentioned: Boolean(payload.isMentioned),
            recent_group_context: payload.recentGroupContext || [],
        }),
    });
}

export async function listTasks(dueOnly = false) {
    return request(`/api/bot/tasks${dueOnly ? '?due=1' : ''}`);
}

export async function createTask(payload) {
    return request('/api/bot/tasks', {
        method: 'POST',
        body: JSON.stringify(payload),
    });
}

export async function updateTaskStatus(taskId, status, lastError = null) {
    return request(`/api/bot/tasks/${taskId}`, {
        method: 'PATCH',
        body: JSON.stringify({ status, last_error: lastError }),
    });
}

export async function cancelTask(taskId) {
    return request(`/api/bot/tasks/${taskId}`, { method: 'DELETE' });
}

export async function resetTasks() {
    return request('/api/bot/tasks', { method: 'DELETE' });
}

export async function listOffers() {
    return request('/api/bot/offers');
}

export async function createServiceOrder(payload) {
    return request('/api/bot/orders', {
        method: 'POST',
        body: JSON.stringify(payload),
    });
}
