import btch from 'btch-downloader';
import { log } from '../utils/logger.js';

export default {
  name: 'twitter',
  description: 'Télécharge une vidéo X (Twitter)',
  usage: '!twitter <lien x/twitter>',
  category: "Téléchargements",
  allowMembers: true,
  async execute({ sock, msg, args }) {
    const remoteJid = msg.key.remoteJid;
    const url = args[0];

    if (!url || !/(twitter\.com|x\.com)/i.test(url)) {
      return await sock.sendMessage(remoteJid, { text: '❌ Donne un lien Twitter/X valide.\nExemple : `!twitter https://x.com/...`' }, { quoted: msg });
    }

    await sock.sendMessage(remoteJid, { text: `🕘 Téléchargement en cours...` }, { quoted: msg });

    try {
        const data = await btch.twitter(url);
        if (!data || !data.status) {
            return await sock.sendMessage(remoteJid, { text: `❌ Tweet privé, supprimé ou sans média.` }, { quoted: msg });
        }
        
        let mediaUrl = null;
        if (Array.isArray(data.url)) {
            const hd = data.url.find(u => u.hd)?.hd;
            const sd = data.url.find(u => u.sd)?.sd;
            mediaUrl = hd || sd;
        } else if (typeof data.url === 'string') {
            mediaUrl = data.url;
        }
        
        if (!mediaUrl) {
            return await sock.sendMessage(remoteJid, { text: `❌ Aucune vidéo dans ce tweet.` }, { quoted: msg });
        }
        
        await sock.sendMessage(remoteJid, {
            video: { url: mediaUrl },
            caption: data.title || 'Twitter Video',
            mimetype: 'video/mp4'
        }, { quoted: msg });

    } catch (err) {
      log.error(`[TWITTER] Erreur: ${err.message}`);
      await sock.sendMessage(remoteJid, { text: `❌ Erreur Twitter : ${err.message}` }, { quoted: msg });
    }
  }
};
