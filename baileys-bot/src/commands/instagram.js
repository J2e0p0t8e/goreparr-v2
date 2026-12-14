import btch from 'btch-downloader';
import { log } from '../utils/logger.js';

export default {
  name: 'ig',
  description: 'Télécharge une publication Instagram (Reel, Photo)',
  usage: '!ig <lien instagram>',
  category: "Téléchargements",
  allowMembers: true,
  async execute({ sock, msg, args }) {
    const remoteJid = msg.key.remoteJid;
    const url = args[0];

    if (!url || !/instagram\.com/i.test(url)) {
      return await sock.sendMessage(remoteJid, { text: '❌ Donne un lien Instagram valide.\nExemple : `!ig https://www.instagram.com/reel/...`' }, { quoted: msg });
    }

    await sock.sendMessage(remoteJid, { text: `🕘 Téléchargement en cours...` }, { quoted: msg });

    try {
        const data = await btch.igdl(url);
        const items = Array.isArray(data?.result) ? data.result.filter(it => it && it.url) : [];
        const first = items[0];
        
        if (!first) {
            return await sock.sendMessage(remoteJid, { text: `❌ Contenu Instagram introuvable ou privé.` }, { quoted: msg });
        }
        
        const isVideo = /\.mp4(\?|$)/i.test(first.url) || !!first.is_video;
        
        if (isVideo) {
            await sock.sendMessage(remoteJid, {
                video: { url: first.url },
                caption: 'Instagram Reel',
                mimetype: 'video/mp4'
            }, { quoted: msg });
        } else {
            for (const item of items.slice(0, 10)) {
                await sock.sendMessage(remoteJid, { image: { url: item.url } }, { quoted: msg });
            }
        }

    } catch (err) {
      log.error(`[IG] Erreur: ${err.message}`);
      await sock.sendMessage(remoteJid, { text: `❌ Erreur Instagram : ${err.message}` }, { quoted: msg });
    }
  }
};
