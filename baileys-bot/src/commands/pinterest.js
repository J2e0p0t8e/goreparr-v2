import btch from 'btch-downloader';
import { log } from '../utils/logger.js';

export default {
  name: 'pinterest',
  description: 'Télécharge une image ou vidéo Pinterest',
  usage: '!pinterest <lien pinterest>',
  category: "Téléchargements",
  allowMembers: true,
  async execute({ sock, msg, args }) {
    const remoteJid = msg.key.remoteJid;
    const url = args[0];

    if (!url || !/pinterest/i.test(url)) {
      return await sock.sendMessage(remoteJid, { text: '❌ Donne un lien Pinterest valide.\nExemple : `!pinterest https://pin.it/...`' }, { quoted: msg });
    }

    try { await sock.sendMessage(remoteJid, { react: { text: "🕘", key: msg.key } }); } catch (e) {}

    try {
        const data = await btch.pinterest(url);
        
        if (!data || !data.status) {
            try { await sock.sendMessage(remoteJid, { react: { text: "❌", key: msg.key } }); } catch (e) {}
            return await sock.sendMessage(remoteJid, { text: `❌ Téléchargement Pinterest impossible. Lien invalide ou introuvable.` }, { quoted: msg });
        }
        
        const mediaUrl = data.url;
        
        if (!mediaUrl) {
            try { await sock.sendMessage(remoteJid, { react: { text: "❌", key: msg.key } }); } catch (e) {}
            return await sock.sendMessage(remoteJid, { text: `❌ Aucun fichier trouvé.` }, { quoted: msg });
        }
        
        const isVideo = /\.mp4(\?|$)/i.test(mediaUrl) || String(mediaUrl).includes('video');
        
        const caption = `╭───────◇\n│ 🤖 *Th3-H4ck-b0T PINTEREST* 🤖\n╰───────◇\n\n> © Th3-H4ck-b0T`;

        if (isVideo) {
            await sock.sendMessage(remoteJid, {
                video: { url: mediaUrl },
                caption: caption,
                mimetype: 'video/mp4'
            }, { quoted: msg });
        } else {
            await sock.sendMessage(remoteJid, {
                image: { url: mediaUrl },
                caption: caption
            }, { quoted: msg });
        }
        
        try { await sock.sendMessage(remoteJid, { react: { text: "✅", key: msg.key } }); } catch (e) {}

    } catch (err) {
      log.error(`[PINTEREST] Erreur: ${err.message}`);
      try { await sock.sendMessage(remoteJid, { react: { text: "❌", key: msg.key } }); } catch (e) {}
      await sock.sendMessage(remoteJid, { text: `❌ Erreur Pinterest : ${err.message}` }, { quoted: msg });
    }
  }
};
