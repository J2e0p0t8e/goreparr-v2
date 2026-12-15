<?php

namespace Database\Seeders;

use App\Models\AiPersonality;
use App\Models\BotSetting;
use App\Models\ServiceOffer;
use Illuminate\Database\Seeder;

class BusinessShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $offers = [
            [
                'slug' => 'bot-whatsapp',
                'title' => 'Bot WhatsApp Sur Mesure (IA & Automatisation)',
                'category' => 'Bots & IA',
                'price_fcfa' => 75000,
                'price_label' => 'À partir de 75 000 FCFA',
                'delivery_days' => '3 à 5 jours',
                'tagline' => 'Assistant WhatsApp 24/7 pour répondre aux clients, qualifier des leads et gérer tes groupes.',
                'description' => 'Conception complète d\'un bot WhatsApp connecté via Baileys avec tableau de bord web privé, réponses IA personnalisées, capture média et notifications.',
                'deliverables' => [
                    'Connexion QR sécurisée & hébergement Render/Docker',
                    'Réponses IA entraînées sur ton activité et tes tarifs',
                    'Commandes personnalisées & prise de commandes directe',
                    'Interface d\'administration privée + 7 jours de support',
                ],
                'cta_type' => 'order',
                'is_featured' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'auto-ia',
                'title' => 'Automatisation IA & Workflows Métier',
                'category' => 'Bots & IA',
                'price_fcfa' => 60000,
                'price_label' => 'À partir de 60 000 FCFA',
                'delivery_days' => '3 à 7 jours',
                'tagline' => 'Connecte ton business à l\'IA (support client, devis auto, relances, Google Sheets / CRM).',
                'description' => 'Mise en place de workflows automatisés avec LLM (NVIDIA/Groq/Gemini/OpenAI), webhooks, extraction de données et alertes instantanées.',
                'deliverables' => [
                    'Audit du processus & architecture d\'automatisation',
                    'Connexion API & base de connaissances métier',
                    'Alertes WhatsApp / Email en temps réel',
                    'Documentation claire de prise en main',
                ],
                'cta_type' => 'order',
                'is_featured' => false,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'web-fullstack',
                'title' => 'Application Web & SaaS (Laravel / React / API)',
                'category' => 'Développement Web',
                'price_fcfa' => 120000,
                'price_label' => 'À partir de 120 000 FCFA',
                'delivery_days' => '7 à 14 jours',
                'tagline' => 'Site pro, dashboard métier, e-commerce ou plateforme SaaS rapide et prête pour la production.',
                'description' => 'Développement full-stack sur mesure avec Laravel, React/Vite, PostgreSQL/MySQL, authentification sécurisée, intégration Cloudinary et déploiement cloud.',
                'deliverables' => [
                    'Design responsive moderne (mobile & desktop)',
                    'Back-office d\'administration & base de données',
                    'Mise en ligne HTTPS + optimisation SEO & vitesse',
                    'Code source propre sur GitHub',
                ],
                'cta_type' => 'order',
                'is_featured' => true,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'slug' => 'design-motion',
                'title' => 'Design UI/UX, Identité Visuelle & Motion',
                'category' => 'Design & Motion',
                'price_fcfa' => 45000,
                'price_label' => 'À partir de 45 000 FCFA',
                'delivery_days' => '2 à 5 jours',
                'tagline' => 'Interfaces soignées, charte graphique, maquettes interactives et animations web/vidéo.',
                'description' => 'Création de maquettes haute fidélité, systèmes de design, logos vectoriels et micro-animations qui démarquent immédiatement ton projet.',
                'deliverables' => [
                    'Charte graphique (couleurs, typo, logo SVG)',
                    'Maquettes écrans clés (desktop & mobile)',
                    'Assets optimisés & animations CSS/Lottie/Rive',
                ],
                'cta_type' => 'order',
                'is_featured' => false,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'slug' => 'appel-audit',
                'title' => 'Appel Stratégique & Audit Technique (45 min)',
                'category' => 'Consultation & RDV',
                'price_fcfa' => 10000,
                'price_label' => '10 000 FCFA · 45 min',
                'delivery_days' => 'Sous 24h',
                'tagline' => 'On débloque ton projet ensemble : architecture, choix techniques, devis précis et plan d\'action.',
                'description' => 'Session vidéo ou appel WhatsApp de 45 minutes pour cadrer ton projet, auditer ton code ou concevoir ton automatisation.',
                'deliverables' => [
                    'Visio ou appel WhatsApp de 45 minutes',
                    'Plan d\'action clair + estimation budget/délais',
                    'Déduit à 100 % si tu lances le projet dans les 7 jours',
                ],
                'cta_type' => 'booking',
                'is_featured' => false,
                'is_active' => true,
                'sort_order' => 5,
            ],
        ];

        foreach ($offers as $offer) {
            ServiceOffer::firstOrCreate(
                ['slug' => $offer['slug']],
                $offer
            );
        }

        AiPersonality::firstOrCreate(
            ['slug' => 'commercial'],
            [
                'name' => 'Commercial & Freelance',
                'system_prompt' => "Tu représentes un développeur & designer freelance expert (Bots WhatsApp, IA, Laravel/React, UI/UX, Motion & Intégrations API). Tu es chaleureux, clair, confiant et orienté solution. Tu réponds en 1 à 3 phrases courtes et concrètes. Ne dis jamais que tu es une IA.",
                'description' => "Quand un prospect te demande tes services, prix ou délais :\n- Présente brièvement l'offre adaptée parmi ton catalogue actif.\n- Invite-le soit à lancer `!commander <code_service> <besoin>`, soit à réserver un appel avec `!rdv <créneau>`, soit à consulter la vitrine web.\n- Pour les paiements au Bénin : propose le règlement par Mobile Money (MTN Moov) après validation du brief.",
                'examples' => [
                    [
                        'user' => 'Tu crées des bots WhatsApp à combien ?',
                        'assistant' => 'Oui je crée des bots WhatsApp sur mesure avec IA dès 75 000 FCFA (livré en 3 à 5 jours). Dis-moi ce que tu veux automatiser ou tape `!commander bot-whatsapp ton besoin` pour démarrer !',
                    ],
                    [
                        'user' => 'On peut faire un appel pour parler de mon site ?',
                        'assistant' => 'Avec plaisir ! Réserve un créneau directement avec `!rdv demain 15h site vitrine` ou passe par la page des offres pour bloquer ton appel.',
                    ],
                ],
                'is_active' => true,
                'is_default' => false,
            ]
        );

        $ownerPhone = preg_replace('/\D+/', '', (string) config('bot.owner_number', '2290160698085')) ?: '2290160698085';
        $defaults = [
            'business_brand_name' => 'Jephté · Dev, IA & Bots',
            'business_headline' => 'Transforme tes idées en produits rentables : Bots WhatsApp, IA, Web & Design.',
            'business_bio' => 'Développeur Full-Stack (Laravel, React), spécialiste automatisation IA & Bots WhatsApp, UI/UX & Motion Design.',
            'business_mtn_number' => $ownerPhone,
            'business_moov_number' => '',
            'business_payment_instructions' => "Paiement par Mobile Money (MTN / Moov) après validation du devis : envoie la référence de commande + capture de transfert directement sur WhatsApp pour lancer la production.",
            'business_booking_url' => '',
            'business_ai_pitch_enabled' => 'true',
        ];

        foreach ($defaults as $key => $value) {
            BotSetting::firstOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }
    }
}
