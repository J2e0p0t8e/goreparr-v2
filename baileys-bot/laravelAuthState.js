import { initAuthCreds, BufferJSON, proto } from '@whiskeysockets/baileys';

/**
 * Custom Baileys AuthState persisted in Laravel's database via batched REST API.
 * Avoids SQLite/HTTP lock contention during WhatsApp QR pairing and survives Render restarts.
 */
export async function useLaravelAuthState(laravelBaseUrl, botToken) {
    const baseUrl = laravelBaseUrl.replace(/\/+$/, '');
    const cache = new Map();

    const headers = {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Bot-Token': botToken,
    };

    async function readKey(key) {
        if (cache.has(key)) {
            return cache.get(key);
        }

        const res = await fetch(`${baseUrl}/api/whatsapp/auth/${encodeURIComponent(key)}`, {
            method: 'GET',
            headers,
        });

        if (!res.ok) {
            throw new Error(`Laravel auth GET failed (${res.status}) for ${key}`);
        }

        const data = await res.json();
        if (!data.found || !data.value) {
            return null;
        }

        const parsed = JSON.parse(data.value, BufferJSON.reviver);
        cache.set(key, parsed);
        return parsed;
    }

    async function readKeysBatch(keys) {
        const missing = keys.filter((k) => !cache.has(k));
        for (let i = 0; i < missing.length; i += 200) {
            const chunk = missing.slice(i, i + 200);
            const res = await fetch(`${baseUrl}/api/whatsapp/auth-get-batch`, {
                method: 'POST',
                headers,
                body: JSON.stringify({ keys: chunk }),
            });
            if (!res.ok) {
                throw new Error(`Laravel auth batch-get failed (${res.status})`);
            }
            const data = await res.json();
            const values = data.values || {};
            for (const k of chunk) {
                if (values[k]) {
                    cache.set(k, JSON.parse(values[k], BufferJSON.reviver));
                } else {
                    cache.set(k, null);
                }
            }
        }
    }

    async function writeKey(key, value) {
        cache.set(key, value);
        const serialized = JSON.stringify(value, BufferJSON.replacer);

        const res = await fetch(`${baseUrl}/api/whatsapp/auth/${encodeURIComponent(key)}`, {
            method: 'POST',
            headers,
            body: JSON.stringify({ value: serialized }),
        });

        if (!res.ok) {
            throw new Error(`Laravel auth POST failed (${res.status}) for ${key}`);
        }
    }

    async function writeBatch(upserts, deletes) {
        const serializedUpserts = {};
        for (const [k, v] of Object.entries(upserts)) {
            cache.set(k, v);
            serializedUpserts[k] = JSON.stringify(v, BufferJSON.replacer);
        }
        for (const k of deletes) {
            cache.delete(k);
        }

        const res = await fetch(`${baseUrl}/api/whatsapp/auth-batch`, {
            method: 'POST',
            headers,
            body: JSON.stringify({ upserts: serializedUpserts, deletes }),
        });

        if (!res.ok) {
            throw new Error(`Laravel auth batch-set failed (${res.status})`);
        }
    }

    async function clearAll() {
        cache.clear();
        await fetch(`${baseUrl}/api/whatsapp/auth/__all__`, {
            method: 'DELETE',
            headers,
        });
    }

    const creds = (await readKey('creds')) || initAuthCreds();

    return {
        state: {
            creds,
            keys: {
                get: async (type, ids) => {
                    const fullKeys = ids.map((id) => `${type}-${id}`);
                    await readKeysBatch(fullKeys);

                    const data = {};
                    for (const id of ids) {
                        let value = cache.get(`${type}-${id}`) ?? null;
                        if (type === 'app-state-sync-key' && value) {
                            value = proto.Message.AppStateSyncKeyData.fromObject(value);
                        }
                        data[id] = value;
                    }
                    return data;
                },
                set: async (data) => {
                    const upserts = {};
                    const deletes = [];
                    for (const category of Object.keys(data)) {
                        for (const id of Object.keys(data[category])) {
                            const value = data[category][id];
                            const key = `${category}-${id}`;
                            if (value) {
                                upserts[key] = value;
                            } else {
                                deletes.push(key);
                            }
                        }
                    }
                    if (Object.keys(upserts).length > 0 || deletes.length > 0) {
                        await writeBatch(upserts, deletes);
                    }
                },
            },
        },
        saveCreds: async () => {
            await writeKey('creds', creds);
        },
        clearAll,
    };
}
