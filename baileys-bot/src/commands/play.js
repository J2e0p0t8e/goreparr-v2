import btch from 'btch-downloader';
import { log } from '../utils/logger.js';

export default {
  name: 'play',
  description: 'Télécharge une musique ou vidéo YouTube',
  usage: '!play <titre ou lien>',
  category: "Téléchargements",
  allowMembers: true,
  async execute({ sock, msg, args }) {
    const remoteJid = msg.key.remoteJid;
    const arg = args.join(' ');
    
    if (!arg) {
      return await sock.sendMessage(remoteJid, { text: '❌ Veuillez fournir un titre ou un lien YouTube.\n\nExemple : `!play Eminem Mockingbird`' }, { quoted: msg });
    }

    await sock.sendMessage(remoteJid, { text: `🕘 Recherche en cours...` }, { quoted: msg });

    try {
        let url = arg;
        // Si pas une URL → recherche YouTube
        if (!/^https?:\/\//i.test(arg)) {
            const search = await btch.yts(arg);
            const first = search?.result?.[0] || search?.results?.[0];
            if (!first || !first.url) {
                return await sock.sendMessage(remoteJid, { text: `❌ Aucun résultat YouTube pour *${arg}*.` }, { quoted: msg });
            }
            url = first.url;
        }
        
        const data = await btch.youtube(url);
        if (!data || !data.status) {
            return await sock.sendMessage(remoteJid, { text: `❌ Téléchargement YouTube impossible. Lien invalide ou contenu protégé.` }, { quoted: msg });
        }
        
        const title = data.title || 'YouTube';
        // Mode audio (priorité mp3)
        const mediaUrl = data.mp3 || data.mp4;
        
        if (!mediaUrl) {
            return await sock.sendMessage(remoteJid, { text: `❌ Aucun fichier disponible pour ce lien.` }, { quoted: msg });
        }

        await sock.sendMessage(remoteJid, { text: `📥 Téléchargement de *${title}*...\nVeuillez patienter...` }, { quoted: msg });

        await sock.sendMessage(remoteJid, {
            audio: { url: mediaUrl },
            mimetype: 'audio/mpeg',
            ptt: false,
        }, { quoted: msg });

    } catch (err) {
      log.error(`[PLAY] Erreur globale: ${err.message}`);
      await sock.sendMessage(remoteJid, { text: `❌ Erreur YouTube : ${err.message}` }, { quoted: msg });
    }
  }
};
