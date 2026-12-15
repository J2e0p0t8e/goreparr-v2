<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $profile['brand_name'] }} · Compétences, Offres &amp; Devis</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preload" href="/fonts/Taillade-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/Taillade-Bold.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/css/j4y3-charte.css">
    <script>
        (function () {
            const saved = localStorage.getItem('j4y3-theme');
            if (saved === 'clair' || saved === 'sombre') {
                document.documentElement.setAttribute('data-theme', saved);
            }
        })();
    </script>
</head>
<body>
    <header class="tete">
        <div class="marque">
            <img src="/favicon.svg" alt="Logo" class="logo-j">
            <div>
                <h1><i class="lame"></i>{{ $profile['brand_name'] }}</h1>
                <p class="sous">{{ $profile['headline'] }}</p>
            </div>
        </div>
        <div class="ligne">
            <button type="button" id="theme-toggle" class="btn btn-discret btn-mini">Clair / Sombre</button>
            <a href="#commander" class="btn btn-braise btn-mini">Demander un devis</a>
            <a href="#rdv" class="btn btn-principal btn-mini">Réserver un appel</a>
        </div>
    </header>

    <div class="conteneur pile" style="margin-top: 28px; gap: 26px;">
        @if($createdOrder)
            <div id="confirmation" class="carte pile-sm" style="border-color: var(--acquis);">
                <div class="ligne-entre">
                    <h3>Demande enregistrée · <span class="mono mot-braise">{{ $createdOrder->reference }}</span></h3>
                    <span class="pastille pastille-ok">{{ $createdOrder->order_type === 'booking' ? 'Rendez-vous' : 'Devis / Commande' }}</span>
                </div>
                <p>
                    Merci <strong>{{ $createdOrder->client_name }}</strong> ! Ta demande
                    @if($createdOrder->offer)
                        pour <strong>{{ $createdOrder->offer->title }}</strong>
                    @endif
                    a bien été transmise.
                </p>
                @if($profile['mtn_number'] !== '' || $profile['moov_number'] !== '')
                    <div class="groupe pile-sm">
                        <strong>Règlement Mobile Money (après validation) :</strong>
                        @if($profile['mtn_number'] !== '')
                            <div class="mono">MTN MoMo : +{{ $profile['mtn_number'] }}</div>
                        @endif
                        @if($profile['moov_number'] !== '')
                            <div class="mono">Moov Money : +{{ $profile['moov_number'] }}</div>
                        @endif
                        <p class="aide" style="margin: 0;">{{ $profile['payment_instructions'] }}</p>
                    </div>
                @endif
                @php
                    $waText = "Bonjour ! Référence {$createdOrder->reference} ({$createdOrder->client_name}) : " . $createdOrder->brief;
                    $waUrl = 'https://wa.me/' . $profile['owner_phone'] . '?text=' . rawurlencode($waText);
                @endphp
                <div class="ligne">
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="btn btn-principal btn-mini">
                        Continuer sur WhatsApp avec la référence
                    </a>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="alerte alerte-err">
                <ul style="padding-left: 18px;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Présentation & Filtres -->
        <div class="carte pile-sm">
            <div class="ligne-entre">
                <div style="max-width: 72ch;">
                    <h2>Ce que je construis &amp; livre pour toi</h2>
                    <p class="sous" style="margin-top: 6px;">{{ $profile['bio'] }}</p>
                </div>
                <div class="filtres">
                    <a href="{{ route('offres.index') }}" class="filtre-puce" aria-current="{{ $selectedCategory === '' ? 'true' : 'false' }}">Tout voir</a>
                    @foreach($categories as $cat)
                        <a href="{{ route('offres.index', ['cat' => $cat]) }}" class="filtre-puce" aria-current="{{ $selectedCategory === $cat ? 'true' : 'false' }}">
                            {{ $cat }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Catalogue des Offres -->
        <div class="grille-2">
            @forelse($filteredOffers as $offer)
                <article class="carte pile" style="{{ $offer->is_featured ? 'border-color: var(--braise);' : '' }}">
                    <div class="ligne-entre">
                        <span class="pastille">{{ $offer->category }}</span>
                        @if($offer->is_featured)
                            <span class="pastille pastille-eclat">Populaire</span>
                        @endif
                    </div>

                    <div>
                        <h3>{{ $offer->title }}</h3>
                        <div class="ligne" style="margin-top: 8px; gap: 12px;">
                            <strong class="mot-braise" style="font-size: 1.25rem;">{{ $offer->formattedPrice() }}</strong>
                            @if($offer->delivery_days)
                                <span class="aide" style="margin: 0;">· Livraison : {{ $offer->delivery_days }}</span>
                            @endif
                        </div>
                    </div>

                    @if($offer->tagline)
                        <p style="font-weight: 700; font-size: 0.94rem;">{{ $offer->tagline }}</p>
                    @endif
                    @if($offer->description)
                        <p class="aide" style="margin: 0; font-size: 0.9rem;">{{ $offer->description }}</p>
                    @endif

                    @if(!empty($offer->deliverables))
                        <ul class="pile-sm" style="padding-left: 18px; font-size: 0.88rem;">
                            @foreach($offer->deliverables as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="ligne-entre" style="margin-top: auto; padding-top: 10px; border-top: 1px solid var(--trait);">
                        <span class="aide mono" style="margin: 0;">!commander {{ $offer->slug }}</span>
                        <button type="button"
                                class="btn {{ $offer->cta_type === 'booking' ? 'btn-principal' : 'btn-braise' }} btn-mini"
                                onclick="selectOffer({{ $offer->id }}, '{{ $offer->cta_type === 'booking' ? 'booking' : 'quote' }}')">
                            {{ $offer->cta_type === 'booking' ? 'Réserver cet appel' : 'Commander / Devis' }}
                        </button>
                    </div>
                </article>
            @empty
                <div class="carte">
                    <p class="aide">Aucune offre disponible pour cette catégorie pour le moment.</p>
                </div>
            @endforelse
        </div>

        <!-- Formulaire Commande / Devis & Prise de RDV -->
        <div class="grille-2" style="align-items: start;">
            <div id="commander" class="carte pile">
                <div>
                    <h2>Commander ou demander un <span class="mot-braise">devis</span></h2>
                    <p class="aide">Décris ton besoin en 30 secondes. Je te réponds directement sur WhatsApp avec le plan d'action et le paiement Mobile Money.</p>
                </div>

                <form method="POST" action="{{ route('offres.order') }}" class="pile-sm">
                    @csrf
                    <input type="hidden" name="order_type" value="quote">
                    <div>
                        <label class="champ-nom">Prestation souhaitée</label>
                        <select id="quote-offer-select" name="service_offer_id">
                            <option value="">Projet sur mesure / Autre besoin</option>
                            @foreach($offers as $offer)
                                <option value="{{ $offer->id }}" {{ (string) old('service_offer_id') === (string) $offer->id ? 'selected' : '' }}>
                                    {{ $offer->title }} ({{ $offer->formattedPrice() }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grille-2" style="gap: 10px;">
                        <div>
                            <label class="champ-nom">Ton nom</label>
                            <input type="text" name="client_name" value="{{ old('client_name') }}" placeholder="Ex: Marc K." required>
                        </div>
                        <div>
                            <label class="champ-nom">Numéro WhatsApp</label>
                            <input type="text" name="client_phone" value="{{ old('client_phone') }}" placeholder="Ex: 2290197..." class="mono" required>
                        </div>
                    </div>
                    <div>
                        <label class="champ-nom">Email (optionnel)</label>
                        <input type="email" name="client_email" value="{{ old('client_email') }}" placeholder="email@exemple.com">
                    </div>
                    <div>
                        <label class="champ-nom">Ton besoin &amp; objectif</label>
                        <textarea name="brief" rows="4" placeholder="Décris ton projet, tes fonctionnalités clés ou ton délai souhaité..." required>{{ old('brief') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-braise">Envoyer ma demande</button>
                </form>
            </div>

            <div id="rdv" class="carte pile">
                <div>
                    <h2>Réserver un <span class="mot-braise">appel / RDV</span></h2>
                    <p class="aide">Besoin d'un audit technique ou d'échanger en direct sur ton projet avant de te lancer ?</p>
                </div>

                @if($profile['booking_url'] !== '')
                    <a href="{{ $profile['booking_url'] }}" target="_blank" rel="noopener" class="btn btn-discret btn-mini" style="align-self: flex-start;">
                        Ouvrir l'agenda externe
                    </a>
                @endif

                <form method="POST" action="{{ route('offres.order') }}" class="pile-sm">
                    @csrf
                    <input type="hidden" name="order_type" value="booking">
                    <div>
                        <label class="champ-nom">Type de session</label>
                        <select id="booking-offer-select" name="service_offer_id">
                            <option value="">Appel découverte / Cadrage projet</option>
                            @foreach($offers as $offer)
                                <option value="{{ $offer->id }}">
                                    {{ $offer->title }} ({{ $offer->formattedPrice() }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grille-2" style="gap: 10px;">
                        <div>
                            <label class="champ-nom">Ton nom</label>
                            <input type="text" name="client_name" placeholder="Ex: Afi D." required>
                        </div>
                        <div>
                            <label class="champ-nom">Numéro WhatsApp</label>
                            <input type="text" name="client_phone" placeholder="Ex: 2290196..." class="mono" required>
                        </div>
                    </div>
                    <div>
                        <label class="champ-nom">Créneau souhaité</label>
                        <input type="text" name="preferred_slot" placeholder="Ex: Demain à 15h00 (heure Bénin)" required>
                    </div>
                    <div>
                        <label class="champ-nom">Sujet de l'appel</label>
                        <textarea name="brief" rows="3" placeholder="Ex: Création d'un bot WhatsApp + site vitrine pour ma boutique..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-principal">Réserver ce créneau</button>
                </form>

                <div class="groupe pile-sm" style="margin-top: 6px;">
                    <strong>Commander aussi sur WhatsApp :</strong>
                    <div class="aide mono" style="margin: 0;">!services · !commander bot-whatsapp mon besoin · !rdv demain 15h</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('theme-toggle')?.addEventListener('click', function () {
            const root = document.documentElement;
            const current = root.getAttribute('data-theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const next = current ? (current === 'sombre' ? 'clair' : 'sombre') : (prefersDark ? 'clair' : 'sombre');
            root.setAttribute('data-theme', next);
            localStorage.setItem('j4y3-theme', next);
        });

        function selectOffer(offerId, kind) {
            if (kind === 'booking') {
                const sel = document.getElementById('booking-offer-select');
                if (sel) sel.value = String(offerId);
                document.getElementById('rdv')?.scrollIntoView({ behavior: 'smooth' });
            } else {
                const sel = document.getElementById('quote-offer-select');
                if (sel) sel.value = String(offerId);
                document.getElementById('commander')?.scrollIntoView({ behavior: 'smooth' });
            }
        }
    </script>
</body>
</html>
