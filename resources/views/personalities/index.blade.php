@extends('layouts.app')

@section('content')
<div class="vue-tete">
    <div>
        <h2>Modèles, Autorisations &amp; <span class="mot-braise">IA</span></h2>
        <p class="aide">Personnalités de discussion (PDG, Romantique, sur mesure), listes d'accès et mémoire conversationnelle.</p>
    </div>
</div>

<!-- Autorisation rapide en 1 clic (Groupes & Discussions) -->
<div class="carte pile">
    <div class="ligne-entre">
        <div>
            <h3>Autorisations en 1 clic · Groupes &amp; Discussions</h3>
            <p class="aide">Choisis directement les groupes ou contacts où le bot doit réagir automatiquement (synchronisé en temps réel avec Baileys).</p>
        </div>
        <span class="pastille {{ !empty($botConfig['aiAutoReply']) ? 'pastille-ok' : 'pastille-eclat' }}">
            {{ !empty($botConfig['aiAutoReply']) ? 'IA Auto Active' : 'IA Auto en veille (activée au 1er clic)' }}
        </span>
    </div>

    <div class="grille-2" style="align-items: start;">
        <!-- Groupes WhatsApp -->
        <div class="pile-sm">
            <strong>Groupes WhatsApp ({{ count($knownGroups) }})</strong>
            @forelse($knownGroups as $grp)
                @php
                    $grpAllowed = !empty($botConfig['aiRespondToGroups'])
                        || in_array($grp['jid'], $botConfig['aiAllowedGroups'] ?? [], true);
                @endphp
                <div class="rang">
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 700; font-size: 0.9rem;">👥 {{ $grp['label'] }}</div>
                        <div class="aide mono" style="margin: 0; overflow: hidden; text-overflow: ellipsis;">{{ $grp['jid'] }}</div>
                    </div>
                    <div class="ligne" style="gap: 6px;">
                        <a href="{{ route('messages.index', ['chat' => $grp['jid']]) }}" class="btn btn-discret btn-mini">Ouvrir</a>
                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $grp['jid'] }}">
                            <input type="hidden" name="action" value="toggle_group">
                            <button type="submit" class="btn btn-mini {{ $grpAllowed ? 'btn-principal' : 'btn-discret' }}">
                                {{ $grpAllowed ? 'Autorisé ✓' : 'Autoriser' }}
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="aide" style="margin: 0;">Connecte WhatsApp (QR) pour lister automatiquement tes groupes, ou ajoute un JID <code class="mono">&#64;g.us</code> ci-dessous.</p>
            @endforelse

            <form method="POST" action="{{ route('personalities.authorize-target') }}" class="ligne">
                @csrf
                <input type="hidden" name="action" value="toggle_group">
                <input type="text" name="target" placeholder="Ajouter JID groupe (120363...@g.us)" class="mono" style="flex: 1;" required>
                <button type="submit" class="btn btn-discret btn-mini">+ Groupe</button>
            </form>
        </div>

        <!-- Discussions privées récentes -->
        <div class="pile-sm">
            <strong>Discussions privées récentes ({{ count($knownContacts) }})</strong>
            @forelse($knownContacts as $c)
                @php
                    $isAllowedDm = in_array($c['phone'], $botConfig['aiAllowedNumbers'] ?? [], true);
                    $isBlockedDm = in_array($c['phone'], $botConfig['aiBlockedNumbers'] ?? [], true);
                    $isRomanticDm = in_array($c['phone'], $botConfig['aiRomanticNumbers'] ?? [], true);
                @endphp
                <div class="rang">
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 700; font-size: 0.9rem;">{{ $c['label'] }}</div>
                        <div class="aide mono" style="margin: 0;">+{{ $c['phone'] }}</div>
                    </div>
                    <div class="ligne" style="gap: 6px;">
                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $c['jid'] }}">
                            <input type="hidden" name="action" value="toggle_dm_allow">
                            <button type="submit" class="btn btn-mini {{ $isAllowedDm ? 'btn-principal' : 'btn-discret' }}">
                                {{ $isAllowedDm ? 'Autorisé ✓' : 'Autoriser' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $c['jid'] }}">
                            <input type="hidden" name="action" value="toggle_romantic">
                            <button type="submit" class="btn btn-mini btn-discret" title="Mode Romantique">
                                {{ $isRomanticDm ? '♥ ON' : '♥' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $c['jid'] }}">
                            <input type="hidden" name="action" value="toggle_dm_block">
                            <button type="submit" class="btn btn-mini {{ $isBlockedDm ? 'btn-braise' : 'btn-danger' }}">
                                {{ $isBlockedDm ? 'Bloqué' : 'Bloquer' }}
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="aide" style="margin: 0;">Les contacts avec qui tu échanges apparaîtront ici pour autorisation en 1 clic.</p>
            @endforelse
        </div>
    </div>
</div>

<!-- Clés API & Config IA + Listes de contacts -->
<div class="grille-2" style="align-items: start;">
    <div class="carte pile-sm">
        <h3>Clés API Détectées (.env)</h3>
        @foreach($providersStatus as $key => $info)
            <div class="rang" style="padding: 10px 12px;">
                <div>
                    <div style="font-weight: 700;">{{ $info['label'] }} <span class="aide mono" style="margin: 0;">({{ $key }})</span></div>
                    <div class="aide mono" style="margin: 0;">{{ $info['default_model'] }}</div>
                </div>
                @if($info['configured'])
                    <span class="pastille pastille-ok">OK</span>
                @else
                    <span class="pastille">Absent</span>
                @endif
            </div>
        @endforeach
    </div>

    <div class="carte pile">
        <h3>Paramètres IA &amp; Autorisations</h3>
        <form method="POST" action="{{ route('personalities.settings') }}" class="pile-sm">
            @csrf
            <div>
                <label class="champ-nom">Provider principal</label>
                <select name="ai_provider">
                    @foreach($providersStatus as $key => $info)
                        <option value="{{ $key }}" {{ $botConfig['aiProvider'] === $key ? 'selected' : '' }}>
                            {{ $info['label'] }} {{ $info['configured'] ? '(OK)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grille-2" style="gap: 10px;">
                <div>
                    <label class="champ-nom">Modèle personnalisé</label>
                    <input type="text" name="ai_model" value="{{ $botConfig['aiModel'] }}" placeholder="Défaut du provider" class="mono">
                </div>
                <div>
                    <label class="champ-nom">Mémoire (tours)</label>
                    <input type="number" name="ai_max_context_messages" min="1" max="30" value="{{ $botConfig['aiMaxContextMessages'] }}">
                </div>
            </div>

            <div>
                <label class="champ-nom">Groupes WhatsApp autorisés (!aigroup)</label>
                <textarea name="ai_allowed_groups" rows="2" placeholder="120363xxxxxxxxxx@g.us" class="mono">{{ implode("\n", $botConfig['aiAllowedGroups'] ?? []) }}</textarea>
            </div>

            <div>
                <label class="champ-nom">Mode Romantique (!romantique)</label>
                <textarea name="ai_romantic_numbers" rows="2" placeholder="2290160698085" class="mono">{{ implode("\n", $botConfig['aiRomanticNumbers']) }}</textarea>
            </div>

            <div>
                <label class="champ-nom">Assignation personnalisée (numéro=slug)</label>
                @php
                    $mapLines = [];
                    foreach ($botConfig['contactPersonalities'] as $pNum => $pSlug) {
                        $mapLines[] = "{$pNum}={$pSlug}";
                    }
                @endphp
                <textarea name="contact_personalities_raw" rows="2" placeholder="22997000001=romantic" class="mono">{{ implode("\n", $mapLines) }}</textarea>
            </div>

            <div class="grille-2" style="gap: 10px;">
                <div>
                    <label class="champ-nom">Whitelist IA (vide = tous)</label>
                    <textarea name="ai_allowed_numbers" rows="2" class="mono">{{ implode("\n", $botConfig['aiAllowedNumbers']) }}</textarea>
                </div>
                <div>
                    <label class="champ-nom">Blacklist IA (ignorés)</label>
                    <textarea name="ai_blocked_numbers" rows="2" class="mono">{{ implode("\n", $botConfig['aiBlockedNumbers']) }}</textarea>
                </div>
            </div>

            <div>
                <label class="champ-nom">Utilisateurs autorisés aux commandes DM (!authorize)</label>
                <textarea name="authorized_users" rows="2" class="mono">{{ implode("\n", $botConfig['authorizedUsers']) }}</textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; margin-top: 6px;">
                <button type="submit" class="btn btn-principal">Sauvegarder Configuration</button>
            </div>
        </form>
    </div>
</div>

<!-- Personnalités CRUD -->
<div class="pile">
    <h3>Modèles de Discussion (Personnalités)</h3>

    @foreach($personalities as $p)
        <div class="carte pile-sm">
            <div class="ligne-entre">
                <div class="ligne">
                    <strong>{{ $p->name }}</strong>
                    <span class="pastille mono">{{ $p->slug }}</span>
                    @if($p->is_default)
                        <span class="pastille pastille-ok">Par défaut</span>
                    @endif
                    <span class="aide" style="margin: 0;">{{ is_array($p->examples) ? count($p->examples) : 0 }} exemples</span>
                </div>
                @if($p->slug !== 'default' && !$p->is_default)
                    <form method="POST" action="{{ route('personalities.destroy', $p) }}" onsubmit="return confirm('Supprimer ce modèle ?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-mini">Supprimer</button>
                    </form>
                @endif
            </div>

            <form method="POST" action="{{ route('personalities.update', $p) }}" class="pile-sm">
                @csrf
                @method('PUT')
                <div class="grille-3" style="gap: 12px; align-items: center;">
                    <div>
                        <label class="champ-nom">Nom</label>
                        <input type="text" name="name" value="{{ $p->name }}" required>
                    </div>
                    <label class="ligne" style="padding-top: 18px; cursor: pointer;">
                        <input type="checkbox" name="is_active" value="1" {{ $p->is_active ? 'checked' : '' }} class="inter-check">
                        <span>Actif</span>
                    </label>
                    <label class="ligne" style="padding-top: 18px; cursor: pointer;">
                        <input type="checkbox" name="is_default" value="1" {{ $p->is_default ? 'checked' : '' }} class="inter-check">
                        <span>Par défaut</span>
                    </label>
                </div>

                <div>
                    <label class="champ-nom">System Prompt (Règles d'or)</label>
                    <textarea name="system_prompt" rows="3">{{ $p->system_prompt }}</textarea>
                </div>

                <div>
                    <label class="champ-nom">Description &amp; Comportement</label>
                    <textarea name="description" rows="4" class="mono">{{ $p->description }}</textarea>
                </div>

                <details class="groupe">
                    <summary style="cursor: pointer; font-weight: 700; font-size: 0.875rem;">
                        Exemples JSON ({{ is_array($p->examples) ? count($p->examples) : 0 }} paires)
                    </summary>
                    <textarea name="examples_json" rows="7" class="mono">{{ json_encode(is_array($p->examples) ? $p->examples : [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</textarea>
                </details>

                <div style="display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-discret btn-mini">Mettre à jour « {{ $p->name }} »</button>
                </div>
            </form>
        </div>
    @endforeach

    <!-- Nouveau modèle -->
    <div class="carte pile-sm" style="border-style: dashed;">
        <h3>+ Créer un nouveau modèle de discussion</h3>
        <form method="POST" action="{{ route('personalities.store') }}" class="pile-sm">
            @csrf
            <div class="grille-3" style="gap: 10px;">
                <input type="text" name="name" placeholder="Nom (ex: Business Pro)" required>
                <input type="text" name="slug" placeholder="Slug (ex: business)" class="mono">
                <label class="ligne" style="cursor: pointer;">
                    <input type="checkbox" name="is_default" value="1" class="inter-check">
                    <span>Définir par défaut</span>
                </label>
            </div>
            <textarea name="system_prompt" rows="2" placeholder="System prompt..."></textarea>
            <textarea name="description" rows="3" placeholder="Description détaillée, ton, règles..."></textarea>
            <textarea name="examples_json" rows="2" placeholder='[{"user":"Bonjour","assistant":"Salut, comment puis-je aider ?"}]' class="mono"></textarea>
            <div>
                <button type="submit" class="btn btn-principal btn-mini">Créer le modèle</button>
            </div>
        </form>
    </div>
</div>

<!-- Mémoire Conversations IA -->
<div class="carte pile-sm">
    <div class="ligne-entre">
        <div>
            <h3>Mémoire des Discussions IA</h3>
            <p class="aide">Historique stocké en base de données par contact ou groupe.</p>
        </div>
        <form method="POST" action="{{ route('personalities.clear') }}" onsubmit="return confirm('Vider toute la mémoire des conversations ?')">
            @csrf
            <button type="submit" class="btn btn-danger btn-mini">Tout réinitialiser</button>
        </form>
    </div>

    <div class="tableau-wrap">
        <table class="journal">
            <thead>
                <tr>
                    <th>Contact / Groupe</th>
                    <th>Modèle</th>
                    <th>Messages</th>
                    <th>Dernier échange</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($conversations as $conv)
                    <tr>
                        <td class="mono">{{ $conv->phone_wa }}</td>
                        <td><span class="pastille">{{ $conv->mode }}</span></td>
                        <td>{{ $conv->message_count }}</td>
                        <td class="aide">{{ \Carbon\Carbon::parse($conv->last_message_at)->diffForHumans() }}</td>
                        <td style="text-align: right;">
                            <form method="POST" action="{{ route('personalities.clear') }}">
                                @csrf
                                <input type="hidden" name="phone" value="{{ $conv->phone_wa }}">
                                <button type="submit" class="btn btn-danger btn-mini">Oublier</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="aide" style="text-align: center; padding: 18px;">Aucune conversation mémorisée.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
