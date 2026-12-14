import btch from 'btch-downloader';
import { log } from '../utils/logger.js';

export default {
  name: 'fb',
  description: 'Télécharge une vidéo Facebook',
  usage: '!fb <lien facebook>',
  category: "Téléchargements",
  allowMembers: true,
  async execute({ sock, msg, args }) {
    const remoteJid = msg.key.remoteJid;
    const url = args[0];

    if (!url || !/(facebook\.com|fb\.watch)/i.test(url)) {
      return await sock.sendMessage(remoteJid, { text: '❌ Donne un lien Facebook valide.\nExemple : `!fb https://www.facebook.com/...`' }, { quoted: msg });
    }

    await sock.sendMessage(remoteJid, { text: `🕘 Téléchargement en cours...` }, { quoted: msg });

    try {
        const data = await btch.fbdown(url);
        if (!data || data.status !== true || (!data.HD && !data.Normal_video)) {
            return await sock.sendMessage(remoteJid, { text: `❌ Vidéo Facebook introuvable ou privée.` }, { quoted: msg });
        }
        
        const mediaUrl = data.HD || data.Normal_video;
        const title = (data.title && String(data.title).trim()) || 'Facebook Video';
        
        await sock.sendMessage(remoteJid, {
            video: { url: mediaUrl },
            caption: title,
            mimetype: 'video/mp4'
        }, { quoted: msg });

    } catch (err) {
      log.error(`[FB] Erreur: ${err.message}`);
      await sock.sendMessage(remoteJid, { text: `❌ Erreur Facebook : ${err.message}` }, { quoted: msg });
    }
  }
};
