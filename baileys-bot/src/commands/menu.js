import { config } from "../config.js";
import { isGroupOpened } from "../services/groupMode.js";

export default {
  name: "menu",
  aliases: ["help", "aide"],
  description: "Affiche le menu interactif et la liste des commandes disponibles",
  category: "Général",
  allowMembers: true,
  async execute({ sock, msg, remoteJid, commands }) {
    const isGroup = remoteJid.endsWith("@g.us");
    const groupStatus = isGroup 
      ? (isGroupOpened(remoteJid) ? "🔓 *Open-Group (ACTIF)*" : "🔒 *Open-Group (INACTIF)*") 
      : "💬 *Message Privé*";

    let menuText = `🤖 *--- ${config.botName.toUpperCase()} ---*\n`;
    menuText += `*Préfixe actuel:* \`${config.prefix}\`\n`;
    menuText += `*Statut Salon:* ${groupStatus}\n`;
    menuText += `*Créateur:* ${config.ownerName}\n\n`;
    menuText += `📌 *COMMANDES DISPONIBLES :*\n\n`;

    const categories = {};
    for (const [name, cmd] of commands.entries()) {
      if (cmd.name !== name) continue; // Ignorer les alias doublons dans l'affichage
      const cat = cmd.category || "Divers";
      if (!categories[cat]) categories[cat] = [];
      categories[cat].push(cmd);
    }

    for (const [catName, cmdList] of Object.entries(categories)) {
      menuText += `📂 *[ ${catName.toUpperCase()} ]*\n`;
      cmdList.forEach(cmd => {
        const badge = cmd.requiresGroupOpen ? " 🔓 *(Requiert !open-group)*" : "";
        menuText += `  • \`${config.prefix}${cmd.name}\` : ${cmd.description}${badge}\n`;
      });
      menuText += `\n`;
    }

    menuText += `💡 _Tapez \`${config.prefix}<commande>\` pour exécuter une action._`;

    await sock.sendMessage(remoteJid, { text: menuText }, { quoted: msg });
  }
};
