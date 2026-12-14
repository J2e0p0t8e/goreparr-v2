/**
 * Store mémoire borné des messages (id -> contenu proto).
 *
 * Sert de source pour le callback `getMessage` de Baileys : quand un
 * destinataire n'arrive pas à déchiffrer un message du bot, son app envoie une
 * demande de renvoi (retry receipt). Baileys appelle alors `getMessage(key)`
 * pour récupérer le contenu original et le ré-encrypter. Sans ce store, le
 * renvoi est impossible et le destinataire reste bloqué sur
 * « En attente de ce message ».
 */
const store = new Map(); // id -> WAMessageContent (msg.message)
const sentHistory = new Map(); // `${chatJid}::${id}` -> { key, chat_jid, wa_message_id, participant, sent_at }
const MAX_SIZE = 3000;
const MAX_SENT_HISTORY = 500;

/** Mémorise le contenu d'un message par son id. */
export function rememberMessage(key, message) {
  const id = key?.id;
  if (!id || !message) return;
  if (store.size >= MAX_SIZE) {
    const oldest = store.keys().next().value;
    if (oldest !== undefined) store.delete(oldest);
  }
  store.set(id, message);
}

/** Récupère le contenu d'un message par sa clé (pour getMessage / retries). */
export function recallMessage(key) {
  const id = key?.id;
  return id ? store.get(id) : undefined;
}

/**
 * Mémorise la clé d'un message envoyé par le bot/compte (pour suppression pour tous).
 */
export function rememberSentMessage(msgOrKey) {
  const key = msgOrKey?.key || msgOrKey;
  const chatJid = key?.remoteJid;
  const id = key?.id;
  if (!chatJid || !id) return;

  const mapKey = `${chatJid}::${id}`;
  if (sentHistory.size >= MAX_SENT_HISTORY) {
    const oldest = sentHistory.keys().next().value;
    if (oldest !== undefined) sentHistory.delete(oldest);
  }

  sentHistory.set(mapKey, {
    chat_jid: chatJid,
    wa_message_id: id,
    participant: key?.participant || null,
    sent_at: Date.now(),
  });
}

/** Retourne les messages envoyés suivis en mémoire (du plus récent au plus ancien). */
export function getTrackedSentMessages({ chatJid = null, sinceMinutes = null } = {}) {
  const cutoff = sinceMinutes && Number(sinceMinutes) > 0
    ? Date.now() - Number(sinceMinutes) * 60_000
    : 0;

  return Array.from(sentHistory.values())
    .filter((entry) => (!chatJid || entry.chat_jid === chatJid) && entry.sent_at >= cutoff)
    .reverse();
}

/** Retire un message de l'historique suivi après révocation réussie. */
export function forgetTrackedSentMessage(chatJid, waMessageId) {
  if (!chatJid || !waMessageId) return;
  sentHistory.delete(`${chatJid}::${waMessageId}`);
}
