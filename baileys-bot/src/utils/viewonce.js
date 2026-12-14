import { downloadContentFromMessage, downloadMediaMessage } from "@whiskeysockets/baileys";
import pino from "pino";
import { log } from "./logger.js";

const silentLogger = pino({ level: "silent" });
const MEDIA_KEY_RE = /^(image|video|audio|document|ptv)Message$/i;

/**
 * Dépaquette les conteneurs WhatsApp (éphémère, édité, viewOnce, légende document, etc.).
 */
export function unwrapMessageContent(message, depth = 0) {
  if (!message || typeof message !== "object" || depth > 8) return message;
  const wrappers = [
    "ephemeralMessage",
    "viewOnceMessage",
    "viewOnceMessageV2",
    "viewOnceMessageV2Extension",
    "documentWithCaptionMessage",
    "editedMessage",
    "associatedChildMessage",
    "groupStatusMessage",
    "groupStatusMessageV2",
  ];
  for (const w of wrappers) {
    if (message[w]?.message && typeof message[w].message === "object") {
      return unwrapMessageContent(message[w].message, depth + 1);
    }
  }
  return message;
}

/**
 * Parcourt récursivement un objet message pour détecter une Vue Unique,
 * qu'elle soit encapsulée (viewOnceMessage*) ou en inline (flag viewOnce).
 * @returns {{ mediaType: string, mediaParent: object, mediaObject: object }|null}
 */
export function findViewOnce(message, depth = 0) {
  if (!message || typeof message !== "object" || depth > 10) return null;

  for (const [key, value] of Object.entries(message)) {
    if (!value || typeof value !== "object") continue;

    // 1. Wrapper explicite viewOnce*
    if (key.toLowerCase().includes("viewonce")) {
      if (value.message && typeof value.message === "object") {
        const inner = findViewOnce(value.message, depth + 1);
        if (inner) return inner;
        const mediaType = Object.keys(value.message).find((k) => MEDIA_KEY_RE.test(k));
        if (mediaType) {
          return {
            mediaType,
            mediaParent: { [mediaType]: value.message[mediaType] },
            mediaObject: value.message[mediaType],
          };
        }
      }
      const directType = Object.keys(value).find((k) => MEDIA_KEY_RE.test(k));
      if (directType) {
        return {
          mediaType: directType,
          mediaParent: { [directType]: value[directType] },
          mediaObject: value[directType],
        };
      }
    }

    // 2. Média direct portant le flag viewOnce
    if (MEDIA_KEY_RE.test(key)) {
      const vo = value.viewOnce;
      if (vo === true || vo === 1 || value.isViewOnce === true || String(vo).toLowerCase() === "true") {
        return {
          mediaType: key,
          mediaParent: { [key]: value },
          mediaObject: value,
        };
      }
    }

    // 3. Récursion (ex: ephemeralMessage, associatedChildMessage, etc.)
    const next = value.message && typeof value.message === "object" ? value.message : value;
    const found = findViewOnce(next, depth + 1);
    if (found) return found;
  }
  return null;
}

/** Clé de déduplication stable d'un média (mediaKey en base64). */
export function mediaKeyOf(mediaParent, mediaType) {
  return mediaParent?.[mediaType]?.mediaKey?.toString("base64") || null;
}

async function streamToBuffer(stream) {
  const chunks = [];
  for await (const chunk of stream) {
    chunks.push(chunk);
  }
  return Buffer.concat(chunks);
}

/**
 * Télécharge le média d'une Vue Unique en buffer avec multi-fallback :
 * 1) downloadMediaMessage sur payload normalisé { [mediaType]: mediaObj }
 * 2) downloadContentFromMessage direct (supporte directPath sans url + ptvMessage)
 * 3) reuploadRequest puis downloadMediaMessage sur message brut
 */
export async function downloadViewOnce(sock, msg, mediaParent, explicitMediaType = null) {
  const opts = { logger: silentLogger, reuploadRequest: sock.updateMediaMessage };
  const resolvedType = explicitMediaType || Object.keys(mediaParent || {}).find((k) => MEDIA_KEY_RE.test(k));
  const mediaObj = resolvedType ? mediaParent?.[resolvedType] : null;
  const cleanMsg = resolvedType && mediaObj ? { ...msg, message: { [resolvedType]: mediaObj } } : { ...msg, message: mediaParent };

  try {
    return await downloadMediaMessage(cleanMsg, "buffer", {}, opts);
  } catch (firstErr) {
    log.warn(`[VIEW-ONCE] Essai 1 (downloadMediaMessage) échoué: ${firstErr.message}`);
  }

  if (mediaObj && (mediaObj.directPath || mediaObj.url) && mediaObj.mediaKey) {
    const rawType = (resolvedType || "imageMessage").replace(/Message$/i, "").toLowerCase();
    const hkdfType = rawType === "ptv" ? "video" : rawType;
    try {
      const stream = await downloadContentFromMessage(
        {
          mediaKey: mediaObj.mediaKey,
          directPath: mediaObj.directPath,
          url: mediaObj.url,
        },
        hkdfType
      );
      return await streamToBuffer(stream);
    } catch (secondErr) {
      log.warn(`[VIEW-ONCE] Essai 2 (downloadContentFromMessage/${hkdfType}) échoué: ${secondErr.message}`);
    }
  }

  return await downloadMediaMessage(msg, "buffer", {}, opts);
}

/**
 * Envoie un buffer média sur WhatsApp en choisissant le bon type de payload.
 * @param {Function} send Fonction d'envoi (jid, payload, options) => Promise.
 */
export async function sendMediaBuffer(send, jid, mediaType, buffer, caption, options = {}, mediaObject = null) {
  const type = mediaType.toLowerCase();
  const mime = mediaObject?.mimetype || null;

  if (type.includes("image")) {
    await send(jid, { image: buffer, caption, mimetype: mime || "image/jpeg" }, options);
  } else if (type.includes("video") || type.includes("ptv")) {
    await send(jid, { video: buffer, caption, mimetype: mime || "video/mp4" }, options);
  } else if (type.includes("audio")) {
    const isPtt = Boolean(mediaObject?.ptt);
    await send(jid, { audio: buffer, mimetype: mime || "audio/ogg; codecs=opus", ptt: isPtt }, options);
    if (caption) await send(jid, { text: caption }, options);
  } else {
    await send(jid, {
      document: buffer,
      mimetype: mime || "application/octet-stream",
      fileName: mediaObject?.fileName || "view_once_media",
      caption,
    }, options);
  }
}
