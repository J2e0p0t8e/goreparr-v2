# GoRéparr V2 — Bot WhatsApp Stock (Laravel + Baileys + Nemotron + Auto-Ping Render)

Premier module opérationnel issu du **Cahier des Charges Technique GoRéparr V2** :
- **Back-Office & API Core Laravel 13** : protégé par mot de passe administrateur (`ADMIN_ACCESS_PASSWORD`), gestion des grossistes partenaires (6 micro-zones Grand Nokoué), catalogue de pièces détachées, mouvements de stock, journal WhatsApp et téléchargement du [Guide PDF](docs/Guide_Utilisation_GoReparr_V2_Bot_Stock.pdf) (`/guide-pdf`).
- **Passerelle WhatsApp `@whiskeysockets/baileys` v7** (`baileys-bot/`) : réponses directes et humanisées avec le nom du client, bouton de déconnexion & purge complète des fichiers/clés de session (`/whatsapp/disconnect`).
- **Compréhension autonome NVIDIA Nemotron** : `nvidia/nemotron-3.5-bolt-e4b` via `.env` (`NVIDIA_API_KEY`) pour comprendre les demandes libres sans inventer de stock.
- **Session WhatsApp persistée en base de données** (`whatsapp_auth_states`) : survit aux redémarrages sur Render Free Tier sans perdre l'appairage QR.
- **Auto-Ping Anti-Sommeil Render** : double mécanisme (commande Laravel `php artisan app:auto-ping --loop` + timer JS dans Baileys) qui ping l'URL publique `RENDER_EXTERNAL_URL/ping` toutes les 10 minutes.

## Lancement en local

1. **Configurer `.env`** (`ADMIN_ACCESS_PASSWORD`, `NVIDIA_API_KEY`, `WHATSAPP_ADMIN_PHONES`).
2. **Migrer et peupler la base de données** :
   ```bash
   php artisan migrate
   php artisan db:seed --class=GoReparrStockSeeder
   ```
3. **Démarrer Laravel et Baileys** :
   ```bash
   php artisan serve --port=8000
   cd baileys-bot && npm start
   ```
4. Ouvrir `http://127.0.0.1:8000`, saisir `ADMIN_ACCESS_PASSWORD`, puis scanner le QR Code WhatsApp.

## Commandes WhatsApp

- **Clients** : question libre (`"Je veux du gaz"`), `!stock` / `!liste` / `!produits`, `!catalogue`, `!categorie <nom>`, `!zones`, `!dispo <produit>`, `!aide`.
- **Admins (`WHATSAPP_ADMIN_PHONES`)** : `!stock <SKU> <qté|+5|-2>`, `!ajout SKU | Nom | Catégorie | Prix | Quantité | [Zone]`, `!rupture`, `!stats`.

## Déploiement sur Render

Le dépôt est prêt pour **Render Blueprint** (`Dockerfile`, `docker/start.sh`, `docker/nginx.conf.template`, `render.yaml`) :
1. Poussez ce dossier sur un dépôt GitHub.
2. Dans Render : **New → Blueprint** et sélectionnez le dépôt (`render.yaml` crée le Web Service Docker + PostgreSQL gratuit).
3. Dans Render **Environment**, renseignez `NVIDIA_API_KEY` (et personnalisez `ADMIN_ACCESS_PASSWORD` si souhaité ; sinon Render le génère automatiquement).
4. Ouvrez l'URL Render, connectez-vous et scannez le QR Code.
