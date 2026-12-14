# J4y3-Bot — Vue Unique, Anti-Delete & IA Multi-Personnalités (Laravel 13 + Baileys v7)

Bot WhatsApp complet combinant la puissance de **J4y3-Bot** (récupération de Vues Uniques, Anti-Delete messages & statuts, Chatbot IA multi-personnalités, Planificateur, outils groupe & médias) avec un **Back-Office Laravel 13 + PostgreSQL/SQLite** prêt pour Render.

## Fonctionnalités principales

1. **Récupération de Vues Uniques (`!vv`, `!vv2`, `!vv on/off`, `!sendvv`)** :
   - Capture automatique de toute Vue Unique reçue (images, vidéos, vocaux/audio, PTV) avec transfert vers ton DM propriétaire **et** sauvegarde dans le journal web (`/events`).
   - Décodage manuel à la demande en répondant à une Vue Unique (`!vv` dans le salon ou `!vv2` en DM privé).
2. **Anti-Delete Messages & Statuts (`!antidelete`, `!deleted`, `!snipe`)** :
   - Intercepte les suppressions (*« Supprimer pour tout le monde »*) en privé, en groupe et sur les statuts, les redirige vers ton DM et les archive dans la base de données + **Cloudinary**.
3. **Stockage Médias Cloudinary** :
   - Renseigne `CLOUDINARY_URL` (ou `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`) dans `.env` pour stocker automatiquement les images/vidéos/vocaux capturés sur Cloudinary (avec fallback local automatique si absent).
4. **Page Web Publique (`/`) + Page Cachée Admin (`/{ADMIN_HIDDEN_PATH}`)** :
   - **`/`** : Vitrine publique **Bénin Tech Radar** (section spéciale Événements Bénin, Hackathons & Workshops, flux filtrable). Aucun lien vers l'administration.
   - **`/studio-j4y3`** (personnalisable via `ADMIN_HIDDEN_PATH` dans `.env`, protégée par `ADMIN_ACCESS_PASSWORD`) : Tour de Contrôle cachée pour QR Code WhatsApp, Vues Uniques & Anti-Delete (`/captures`), Personnalités & Autorisations & Conversations (`/personalities`), Veille Tech (`/radar`), Planificateur (`/scheduler`).
   - Profils pré-chargés : **PDG (Standard)** (`default`) et **Mode Romantique** (`romantic`), entièrement éditables et extensibles depuis le dashboard.
   - Multi-providers avec fallback automatique : **NVIDIA NIM**, **Groq**, **Google Gemini**, **Cerebras**, **OpenRouter**, **OpenAI**.
   - Gestion de la **Whitelist**, **Blacklist**, **Mode Romantique** (`!romantique`), assignation personnalisée par contact, et historique persistant en base.
4. **Planificateur (`!planmsg`, `!planstatus`, `!planlist`, `!plancancel`, `!planreset`)** :
   - Tâches stockées en base de données (`scheduled_tasks`), gérables depuis WhatsApp ou depuis `/scheduler`.
5. **Outils Groupe & Médias** :
   - Anti-spam automatique, `!open-group`, `!close-group`, `!lock`, `!unlock`, `!ban`, `!tagall`, `!sticker`, `!ss`, `!play`, `!tiktok`, `!instagram`, `!facebook`, `!pinterest`, `!twitter`.
6. **Session WhatsApp persistée en base (`whatsapp_auth_states`) + Auto-Ping Render**.

## Lancement en local

```bash
composer install
php artisan migrate --force
php artisan db:seed --class=J4y3BotSeeder --force
php artisan serve --port=8000

cd baileys-bot
npm install
npm start
```

Puis ouvre `http://127.0.0.1:8000`, connecte-toi avec `ADMIN_ACCESS_PASSWORD`, et scanne le QR Code WhatsApp dans la Tour de Contrôle.

## Tests

```bash
php artisan test
```
