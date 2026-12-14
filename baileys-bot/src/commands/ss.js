import axios from 'axios';
import { log } from '../utils/logger.js';

const BRAND = 'Th3-H4ck-b0T'; // Custom brand

export default {
    name: 'ss',
    description: 'Capture une image d\'un site web à partir d\'une URL.',
    usage: '!ss <url>',
    category: "Utilitaires & Sécurité",
    allowMembers: true,
    async execute({ sock, msg, args }) {
        const remoteJid = msg.key.remoteJid;
        const url = args[0];

        if (!url) {
            return await sock.sendMessage(remoteJid, { text: "❌ Veuillez fournir une URL valide. Exemple: `!ss https://google.com`" }, { quoted: msg });
        }

        // Vérification basique de l'URL
        if (!url.startsWith('http')) {
            return await sock.sendMessage(remoteJid, { text: "❌ L'URL doit commencer par http:// ou https://" }, { quoted: msg });
        }

        try {
            log.info(`[SS] Tentative de capture pour: ${url}`);
            
            // Signalement visuel
            try { await sock.sendMessage(remoteJid, { react: { text: "📸", key: msg.key } }); } catch (e) {}

            // Utilisation de l'API Microlink avec un délai (8s) pour laisser charger les sites dynamiques (React, animations)
            const apiUrl = `https://api.microlink.io/?url=${encodeURIComponent(url)}&screenshot=true&meta=false&waitForTimeout=8000`;
            
            const apiRes = await axios.get(apiUrl, { timeout: 25000 });
            
            if (!apiRes.data || !apiRes.data.data || !apiRes.data.data.screenshot || !apiRes.data.data.screenshot.url) {
                throw new Error("L'API n'a pas pu générer l'image.");
            }

            const imageUrl = apiRes.data.data.screenshot.url;
            const imageRes = await axios.get(imageUrl, { responseType: "arraybuffer", timeout: 15000 });

            await sock.sendMessage(
                remoteJid,
                {
                    image: Buffer.from(imageRes.data, "binary"),
                    caption: `╭───────◇\n│ 🤖 *${BRAND} SS-WEB* 🤖\n╰───────◇\n\n🔗 *URL:* ${url}\n\n> © ${BRAND}`,
                },
                { quoted: msg }
            );
            
            try { await sock.sendMessage(remoteJid, { react: { text: "✅", key: msg.key } }); } catch (e) {}
        } catch (error) {
            log.error(`[SS] Error: ${error.message}`);
            try { await sock.sendMessage(remoteJid, { react: { text: "❌", key: msg.key } }); } catch (e) {}
            await sock.sendMessage(remoteJid, { text: `❌ Impossible de capturer ce site. Erreur: ${error.message}` }, { quoted: msg });
        }
    }
};
