@extends('layouts.app')

@section('content')
<div class="vue-tete">
    <div>
        <h2>Compétences, Offres &amp; <span class="mot-braise">Revenus</span></h2>
        <p class="aide">Catalogue commercial, devis clients WhatsApp/Web, réservations d'appels et suivi Mobile Money.</p>
    </div>
    <div class="ligne">
        <a href="{{ route('offres.index') }}" target="_blank" rel="noopener" class="btn btn-braise btn-mini">
            Ouvrir ma vitrine publique (/offres)
        </a>
    </div>
</div>

<!-- KPIs Revenus -->
<div class="grille-kpi">
    <div class="carte carte-compact">
        <div class="kpi-lbl">Revenus encaissés</div>
        <div class="kpi-val mot-braise">{{ number_format($stats['paid_fcfa'], 0, ',', ' ') }} F</div>
        <div class="aide">Total validé</div>
    </div>
    <div class="carte carte-compact">
        <div class="kpi-lbl">Devis en attente</div>
        <div class="kpi-val">{{ number_format($stats['pending_fcfa'], 0, ',', ' ') }} F</div>
        <div class="aide">À convertir</div>
    </div>
    <div class="carte carte-compact">
        <div class="kpi-lbl">Demandes actives</div>
        <div class="kpi-val">{{ $stats['active_orders'] }}</div>
        <div class="aide">{{ $stats['bookings_count'] }} RDV · devis</div>
    </div>
    <div class="carte carte-compact">
        <div class="kpi-lbl">Offres publiées</div>
        <div class="kpi-val">{{ $stats['active_offers'] }}</div>
        <div class="aide">Sur /offres &amp; !services</div>
    </div>
</div>

<!-- Partage & Configuration Mobile Money / RDV -->
<div class="grille-2" style="align-items: start;">
    <div class="carte pile">
        <div>
            <h3>Où partager &amp; vendre tout de suite</h3>
            <p class="aide">Envoie ce lien dans tes statuts WhatsApp, bio et discussions, ou utilise les commandes directement sur WhatsApp.</p>
        </div>

        <div class="groupe pile-sm">
            <label class="champ-nom" style="margin: 0;">Lien vitrine public à partager :</label>
            <div class="ligne">
                <input type="text" id="showcase-link" value="{{ url('/offres') }}" class="mono" readonly style="flex: 1;">
                <button type="button" class="btn btn-principal btn-mini" onclick="navigator.clipboard?.writeText(document.getElementById('showcase-link').value)">
                    Copier
                </button>
            </div>
        </div>

        <div class="groupe pile-sm">
            <strong>Commandes WhatsApp actives :</strong>
            <div class="aide mono" style="margin: 0;">!services — Affiche tout ton catalogue avec prix et délais</div>
            <div class="aide mono" style="margin: 0;">!commander &lt;slug&gt; &lt;besoin&gt; — Crée une commande + alerte Owner</div>
            <div class="aide mono" style="margin: 0;">!rdv &lt;créneau&gt; - &lt;sujet&gt; — Réserve un appel + alerte Owner</div>
        </div>
    </div>

    <div class="carte pile">
        <div>
            <h3>Identité commerciale, Mobile Money &amp; RDV</h3>
            <p class="aide">Affiché sur /offres et envoyé automatiquement lors des commandes !commander.</p>
        </div>

        <form method="POST" action="{{ route('business.profile.save') }}" class="pile-sm">
            @csrf
            <div class="grille-2" style="gap: 10px;">
                <div>
                    <label class="champ-nom">Nom commercial</label>
                    <input type="text" name="brand_name" value="{{ $profile['brand_name'] }}" required>
                </div>
                <div>
                    <label class="champ-nom">Lien agenda externe (optionnel)</label>
                    <input type="url" name="booking_url" value="{{ $profile['booking_url'] }}" placeholder="https://cal.com/...">
                </div>
            </div>
            <div>
                <label class="champ-nom">Accroche principale</label>
                <input type="text" name="headline" value="{{ $profile['headline'] }}" required>
            </div>
            <div>
                <label class="champ-nom">Bio / Présentation courte</label>
                <textarea name="bio" rows="2">{{ $profile['bio'] }}</textarea>
            </div>
            <div class="grille-2" style="gap: 10px;">
                <div>
                    <label class="champ-nom">Numéro MTN MoMo</label>
                    <input type="text" name="mtn_number" value="{{ $profile['mtn_number'] }}" class="mono" placeholder="2290160698085">
                </div>
                <div>
                    <label class="champ-nom">Numéro Moov Money</label>
                    <input type="text" name="moov_number" value="{{ $profile['moov_number'] }}" class="mono" placeholder="2290195...">
                </div>
            </div>
            <div>
                <label class="champ-nom">Instructions de paiement manuelles</label>
                <textarea name="payment_instructions" rows="2">{{ $profile['payment_instructions'] }}</textarea>
            </div>
            <label class="ligne" style="cursor: pointer;">
                <input type="checkbox" name="ai_pitch_enabled" value="1" {{ !empty($profile['ai_pitch_enabled']) ? 'checked' : '' }} class="inter-check">
                <span>Autoriser l'IA à présenter mes offres quand un contact demande mes services/tarifs</span>
            </label>
            <div style="display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-principal btn-mini">Enregistrer Profil &amp; Paiement</button>
            </div>
        </form>
    </div>
</div>

<!-- Commandes, Devis & Rendez-vous -->
<div class="carte pile-sm">
    <div class="ligne-entre">
        <div>
            <h3>Commandes, Devis &amp; Appels Clients ({{ count($orders) }})</h3>
            <p class="aide">Passe une commande à « Payé » en indiquant le montant encaissé pour suivre ton chiffre d'affaires.</p>
        </div>
    </div>

    @forelse($orders as $order)
        <div class="carte carte-compact pile-sm" style="background: var(--fond);">
            <div class="ligne-entre">
                <div class="ligne">
                    <strong class="mono mot-braise">{{ $order->reference }}</strong>
                    <span class="pastille {{ $order->order_type === 'booking' ? 'pastille-eclat' : '' }}">
                        {{ $order->order_type === 'booking' ? 'RDV / Appel' : 'Devis' }}
                    </span>
                    <span class="pastille {{ in_array($order->status, ['paid', 'delivered'], true) ? 'pastille-ok' : '' }}">
                        {{ $order->statusLabel() }}
                    </span>
                    <span class="aide" style="margin: 0;">{{ $order->source }} · {{ $order->created_at?->format('d/m H:i') }}</span>
                </div>
                <form method="POST" action="{{ route('business.orders.destroy', $order) }}" onsubmit="return confirm('Supprimer cette demande ?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-mini">Supprimer</button>
                </form>
            </div>

            <div>
                <strong>{{ $order->client_name }}</strong>
                <span class="mono aide" style="margin-left: 8px;">+{{ $order->client_phone }}</span>
                @if($order->client_email)
                    <span class="aide" style="margin-left: 8px;">· {{ $order->client_email }}</span>
                @endif
                @if($order->offer)
                    <span class="aide" style="margin-left: 8px;">· Offre : <strong>{{ $order->offer->title }}</strong></span>
                @endif
            </div>

            @if($order->preferred_slot)
                <div class="aide" style="margin: 0;">Créneau demandé : <strong>{{ $order->preferred_slot }}</strong></div>
            @endif
            <div style="font-size: 0.92rem; white-space: pre-wrap;">{{ $order->brief }}</div>

            <form method="POST" action="{{ route('business.orders.update', $order) }}" class="grille-3" style="gap: 8px; align-items: end;">
                @csrf
                @method('PUT')
                <div>
                    <label class="champ-nom">Statut</label>
                    <select name="status">
                        @foreach($statusLabels as $sKey => $sLabel)
                            <option value="{{ $sKey }}" {{ $order->status === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="champ-nom">Devis (FCFA)</label>
                    <input type="number" name="quoted_amount_fcfa" value="{{ $order->quoted_amount_fcfa ?? 0 }}" min="0">
                </div>
                <div>
                    <label class="champ-nom">Montant encaissé (FCFA)</label>
                    <input type="number" name="paid_amount_fcfa" value="{{ $order->paid_amount_fcfa }}" min="0">
                </div>
                <div>
                    <label class="champ-nom">Moyen (MTN/Moov/Autre)</label>
                    <input type="text" name="payment_method" value="{{ $order->payment_method }}" placeholder="mtn_momo">
                </div>
                <div>
                    <label class="champ-nom">Note privée</label>
                    <input type="text" name="owner_notes" value="{{ $order->owner_notes }}" placeholder="Ex: Acompte 50% reçu">
                </div>
                <div class="ligne">
                    <button type="submit" class="btn btn-principal btn-mini">Mettre à jour</button>
                    <a href="{{ route('messages.index', ['chat' => $order->chat_jid ?: (preg_replace('/\D+/', '', $order->client_phone) . '@s.whatsapp.net')]) }}" class="btn btn-discret btn-mini">
                        Ouvrir chat
                    </a>
                </div>
            </form>
        </div>
    @empty
        <p class="aide" style="margin: 6px 0;">Aucune demande client pour le moment. Partage <span class="mono">/offres</span> ou utilise <span class="mono">!services</span> sur WhatsApp !</p>
    @endforelse
</div>

<!-- Gestion des Offres / Compétences -->
<div class="pile">
    <h3>Mes Offres &amp; Compétences ({{ count($offers) }})</h3>

    @foreach($offers as $offer)
        <div class="carte carte-compact pile-sm">
            <div class="ligne-entre">
                <div class="ligne">
                    <strong>{{ $offer->title }}</strong>
                    <span class="pastille mono">{{ $offer->slug }}</span>
                    <span class="pastille {{ $offer->is_active ? 'pastille-ok' : '' }}">{{ $offer->is_active ? 'Visible' : 'Masquée' }}</span>
                </div>
                <form method="POST" action="{{ route('business.offers.destroy', $offer) }}" onsubmit="return confirm('Supprimer cette offre ?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-mini">Supprimer</button>
                </form>
            </div>

            <form method="POST" action="{{ route('business.offers.update', $offer) }}" class="pile-sm">
                @csrf
                @method('PUT')
                <div class="grille-3" style="gap: 10px;">
                    <div>
                        <label class="champ-nom">Titre</label>
                        <input type="text" name="title" value="{{ $offer->title }}" required>
                    </div>
                    <div>
                        <label class="champ-nom">Catégorie</label>
                        <input type="text" name="category" value="{{ $offer->category }}" required>
                    </div>
                    <div>
                        <label class="champ-nom">Délai</label>
                        <input type="text" name="delivery_days" value="{{ $offer->delivery_days }}" placeholder="3 à 5 jours">
                    </div>
                </div>
                <div class="grille-3" style="gap: 10px;">
                    <div>
                        <label class="champ-nom">Prix de base (FCFA)</label>
                        <input type="number" name="price_fcfa" value="{{ $offer->price_fcfa }}" min="0">
                    </div>
                    <div>
                        <label class="champ-nom">Libellé prix</label>
                        <input type="text" name="price_label" value="{{ $offer->price_label }}" placeholder="À partir de 75 000 FCFA">
                    </div>
                    <div>
                        <label class="champ-nom">Action</label>
                        <select name="cta_type">
                            <option value="order" {{ $offer->cta_type === 'order' ? 'selected' : '' }}>Commande / Devis</option>
                            <option value="booking" {{ $offer->cta_type === 'booking' ? 'selected' : '' }}>Réserver appel / RDV</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="champ-nom">Phrase d'accroche</label>
                    <input type="text" name="tagline" value="{{ $offer->tagline }}">
                </div>
                <div class="grille-2" style="gap: 10px;">
                    <div>
                        <label class="champ-nom">Description</label>
                        <textarea name="description" rows="3">{{ $offer->description }}</textarea>
                    </div>
                    <div>
                        <label class="champ-nom">Livrables inclus (1 par ligne)</label>
                        <textarea name="deliverables_raw" rows="3">{{ implode("\n", $offer->deliverables ?? []) }}</textarea>
                    </div>
                </div>
                <div class="ligne-entre">
                    <div class="ligne">
                        <label class="ligne" style="cursor: pointer;">
                            <input type="checkbox" name="is_active" value="1" {{ $offer->is_active ? 'checked' : '' }} class="inter-check">
                            <span>Visible</span>
                        </label>
                        <label class="ligne" style="cursor: pointer;">
                            <input type="checkbox" name="is_featured" value="1" {{ $offer->is_featured ? 'checked' : '' }} class="inter-check">
                            <span>Populaire</span>
                        </label>
                        <input type="number" name="sort_order" value="{{ $offer->sort_order }}" style="width: 82px;" title="Ordre">
                    </div>
                    <button type="submit" class="btn btn-discret btn-mini">Enregistrer l'offre</button>
                </div>
            </form>
        </div>
    @endforeach

    <!-- Ajouter une nouvelle offre -->
    <div class="carte pile-sm" style="border-style: dashed;">
        <h3>+ Ajouter une nouvelle compétence / offre</h3>
        <form method="POST" action="{{ route('business.offers.store') }}" class="pile-sm">
            @csrf
            <div class="grille-3" style="gap: 10px;">
                <input type="text" name="title" placeholder="Titre (ex: Intégration Paiement Mobile Money)" required>
                <input type="text" name="slug" placeholder="Code court (ex: mobile-money)" class="mono">
                <input type="text" name="category" value="Développement Web" placeholder="Catégorie" required>
            </div>
            <div class="grille-3" style="gap: 10px;">
                <input type="number" name="price_fcfa" value="50000" min="0" placeholder="Prix FCFA">
                <input type="text" name="price_label" placeholder="Ex: À partir de 50 000 FCFA">
                <input type="text" name="delivery_days" placeholder="Délai (ex: 3 jours)">
            </div>
            <div class="grille-2" style="gap: 10px;">
                <input type="text" name="tagline" placeholder="Phrase d'accroche courte">
                <select name="cta_type">
                    <option value="order">Commande / Devis</option>
                    <option value="booking">Réserver appel / RDV</option>
                </select>
            </div>
            <textarea name="description" rows="2" placeholder="Description détaillée de la prestation..."></textarea>
            <textarea name="deliverables_raw" rows="2" placeholder="Livrables inclus (1 par ligne)..."></textarea>
            <div class="ligne-entre">
                <label class="ligne" style="cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" checked class="inter-check">
                    <span>Publier tout de suite</span>
                </label>
                <button type="submit" class="btn btn-principal btn-mini">+ Publier l'offre</button>
            </div>
        </form>
    </div>
</div>
@endsection
