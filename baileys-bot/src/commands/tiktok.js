import btch from 'btch-downloader';
import { log } from '../utils/logger.js';

export default {
  name: 'tiktok',
  description: 'Télécharge une vidéo TikTok sans filigrane',
  usage: '!tiktok <lien tiktok>',
  category: "Téléchargements",
  allowMembers: true,
  async execute({ sock, msg, args }) {
    const remoteJid = msg.key.remoteJid;
    const url = args[0];

    if (!url || !/^https?:\/\//i.test(url)) {
      return await sock.sendMessage(remoteJid, { text: '❌ Donne un lien TikTok valide.\nExemple : `!tiktok https://vm.tiktok.com/...`' }, { quoted: msg });
    }

    await sock.sendMessage(remoteJid, { text: `🕘 Téléchargement en cours...` }, { quoted: msg });

    try {
        const data = await btch.ttdl(url);
        if (!data || !data.status) {
            return await sock.sendMessage(remoteJid, { text: `❌ Téléchargement TikTok impossible. Lien invalide ou contenu privé.` }, { quoted: msg });
        }
        
        const videos = Array.isArray(data.video) ? data.video : (data.video ? [data.video] : []);
        const videoUrl = videos[0];
        
        if (!videoUrl) {
            // Diaporama (slideshow)
            const images = Array.isArray(data.images) ? data.images : [];
            if (images.length > 0) {
                for (const img of images.slice(0, 10)) {
                    await sock.sendMessage(remoteJid, { image: { url: img } }, { quoted: msg });
                }
                await sock.sendMessage(remoteJid, { text: data.title || 'TikTok' }, { quoted: msg });
                return;
            }
            return await sock.sendMessage(remoteJid, { text: `❌ Aucune vidéo trouvée.` }, { quoted: msg });
        }
        
        await sock.sendMessage(remoteJid, {
            video: { url: videoUrl },
            caption: data.title || 'TikTok (Sans filigrane)',
            mimetype: 'video/mp4'
        }, { quoted: msg });

    } catch (err) {
      log.error(`[TIKTOK] Erreur: ${err.message}`);
      await sock.sendMessage(remoteJid, { text: `❌ Erreur TikTok : ${err.message}` }, { quoted: msg });
    }
  }
};
