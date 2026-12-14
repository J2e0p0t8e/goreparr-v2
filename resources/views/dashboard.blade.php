@extends('layouts.app')

@section('content')
<div class="vue-tete">
    <div>
        <h2>Tour de <span class="mot-braise">Contrôle</span></h2>
        <p class="aide">Vue Unique · Anti-Delete · IA Humaine · Planificateur</p>
    </div>
    <div class="ligne">
        <a href="{{ route('messages.index') }}" class="btn btn-braise btn-mini">Messagerie &amp; Réponses</a>
        <a href="{{ route('events.index', ['type' => 'view_once']) }}" class="btn btn-discret btn-mini">Vues Uniques</a>
        <form method="POST" action="{{ route('ai.test') }}">
            @csrf
            <button type="submit" class="btn btn-principal btn-mini">
                Tester l'IA ({{ strtoupper($botConfig['aiProvider']) }})
            </button>
        </form>
        <form method="POST" action="{{ route('auto-ping.trigger') }}">
            @csrf
            <button type="submit" class="btn btn-discret btn-mini">
                Vérifier le service
            </button>
        </form>
    </div>
</div>

<!-- KPIs -->
<div class="grille-kpi">
    <div class="carte carte-compact">
        <div class="kpi-lbl">Vues Uniques</div>
        <div class="kpi-val">{{ $viewOnceCount }}</div>
        <div style="margin-top: 8px;"><a href="{{ route('events.index', ['type' => 'view_once']) }}" class="aide">Ouvrir</a></div>
    </div>
    <div class="carte carte-compact">
        <div class="kpi-lbl">Anti-Delete</div>
        <div class="kpi-val mot-braise">{{ $antiDeleteCount }}</div>
        <div style="margin-top: 8px;"><a href="{{ route('events.index', ['type' => 'anti_delete']) }}" class="aide">Ouvrir</a></div>
    </div>
    <div class="carte carte-compact">
        <div class="kpi-lbl">Réponses IA</div>
        <div class="kpi-val">{{ $aiRepliesCount }}</div>
        <div style="margin-top: 8px;"><a href="{{ route('personalities.index') }}" class="aide">Modèles</a></div>
    </div>
    <div class="carte carte-compact">
        <div class="kpi-lbl">Planifiés</div>
        <div class="kpi-val">{{ $pendingTasksCount }}</div>
        <div style="margin-top: 8px;"><a href="{{ route('scheduler.index') }}" class="aide">Gérer</a></div>
    </div>
</div>

<div class="grille-2" style="align-items: start;">
    <!-- WhatsApp Pairing & Cloudinary -->
    <div class="carte pile">
        <div class="ligne-entre">
            <h3>Connexion WhatsApp</h3>
            <span id="wa-badge" class="pastille {{ $botStatus->status === 'connected' ? 'pastille-ok' : ($botStatus->status === 'qr_ready' ? 'pastille-eclat' : '') }}">
                {{ $botStatus->status === 'connected' ? 'Connecté' : ($botStatus->status === 'qr_ready' ? 'QR Prêt' : 'Déconnecté') }}
            </span>
        </div>

        <div id="wa-qr-container" class="qr-cadre {{ $botStatus->qr_code ? '' : '' }}" @if(!$botStatus->qr_code) hidden @endif>
            <p class="aide" style="margin-bottom: 10px; text-align: center;">Scanne avec WhatsApp : Appareils connectés</p>
            <div id="wa-qrcode" class="qr-boite"></div>
        </div>

        <div id="wa-connected-info" class="alerte alerte-ok" @if($botStatus->status !== 'connected') hidden @endif>
            <div>Compte connecté : <span id="wa-phone" class="mono">{{ $botStatus->connected_phone ?? '—' }}</span></div>
            <div class="aide" style="color: inherit;">Activité : <span id="wa-heartbeat">{{ $botStatus->last_heartbeat_at?->diffForHumans() ?? '—' }}</span></div>
        </div>

        <div id="wa-disconnected-info" class="groupe" @if($botStatus->status === 'connected' || $botStatus->qr_code) hidden @endif>
            <span class="aide" style="margin: 0;">En attente du QR Code WhatsApp...</span>
        </div>

        <div class="pile-sm">
            <form method="POST" action="{{ route('whatsapp.revoke-and-disconnect') }}" onsubmit="return confirm('Supprimer POUR TOUT LE MONDE les messages envoyés par le bot, puis déconnecter le compte WhatsApp ?')">
                @csrf
                <button type="submit" class="btn btn-braise btn-mini" style="width: 100%;">
                    Supprimer ses envois (pour tous) &amp; Déconnecter
                </button>
            </form>
            <form method="POST" action="{{ route('whatsapp.disconnect') }}" onsubmit="return confirm('Déconnecter le compte WhatsApp et purger la session ?')">
                @csrf
                <button type="submit" class="btn btn-danger btn-mini" style="width: 100%;">
                    Déconnecter &amp; purger la session
                </button>
            </form>
        </div>

        <div style="padding-top: 12px; border-top: 1px solid var(--trait);" class="pile-sm">
            <div class="aide" style="margin: 0;">
                Cloudinary :
                @if(!empty($cloudinaryStatus['configured']))
                    <strong style="color: var(--acquis);">Connecté ({{ $cloudinaryStatus['cloud_name'] }})</strong>
                @else
                    <strong style="color: var(--encours);">Non configuré (fallback local)</strong>
                @endif
            </div>
            <div class="aide" style="margin: 0;">
                Owner : <span class="mono">+{{ $botConfig['ownerNumber'] }}</span>
            </div>
            @if($lastPing)
                <div class="aide" style="margin: 0;">
                    Auto-Ping : {{ \Carbon\Carbon::parse($lastPing['ran_at'])->diffForHumans() }} ·
                    <strong>{{ $lastPing['ok'] ? 'Opérationnel' : 'Hors ligne' }}</strong>
                </div>
            @endif
        </div>
    </div>

    <!-- Simulateur IA -->
    <div class="carte pile">
        <div>
            <h3>Simulateur de Discussion IA</h3>
            <p class="aide">Teste un modèle de personnalité (PDG, Romantique ou personnalisé) directement ici.</p>
        </div>

        <form method="POST" action="{{ route('simulate') }}" class="pile-sm">
            @csrf
            <div class="grille-2" style="gap: 10px;">
                <input type="text" name="phone" value="{{ session('sim_result.phone') ?? '22997000099' }}" placeholder="Numéro">
                <select name="mode">
                    <option value="">Auto (selon contact)</option>
                    @foreach($personalities as $p)
                        <option value="{{ $p->slug }}" {{ session('sim_result.mode') === $p->slug ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ligne">
                <input type="text" name="message" value="{{ session('sim_result.query') ?? 'Salut, tu fais quoi ?' }}" placeholder="Message à tester..." style="flex: 1;" required>
                <button type="submit" class="btn btn-principal btn-mini">Tester</button>
            </div>
        </form>

        <div class="filtres">
            @foreach(['Tu es qui ?', 'Tu fais quoi ?', 'Tu me manques', 'Envoie ton numéro Moov ?', 'Propose un sujet'] as $sample)
                <button type="button" onclick="document.querySelector('input[name=message]').value = @js($sample)" class="filtre-puce" style="cursor: pointer;">
                    {{ $sample }}
                </button>
            @endforeach
        </div>

        @if(session('sim_result'))
            @php $sim = session('sim_result'); @endphp
            <div class="groupe" style="background: var(--fond);">
                <div class="aide" style="margin: 0;">
                    Mode : <strong>{{ $sim['mode'] }}</strong> · Provider : {{ $sim['provider'] ?? '—' }} ({{ $sim['model'] ?? '—' }})
                </div>
                <div style="white-space: pre-line; font-weight: 700;">{{ $sim['reply'] }}</div>
            </div>
        @endif
    </div>
</div>

<!-- Quick Switches -->
<div class="carte pile">
    <div class="ligne-entre">
        <div>
            <h3>Modules du Bot (Temps Réel)</h3>
            <p class="aide">Synchronisés en base de données et avec la passerelle Baileys.</p>
        </div>
        <span class="pastille mono">Préfixe : {{ $botConfig['prefix'] }}</span>
    </div>

    <form method="POST" action="{{ route('toggles.update') }}" class="pile">
        @csrf
        <div class="grille-2" style="gap: 12px;">
            @php
                $toggles = [
                    ['capture_all_vv', 'captureAllVV', 'Capture auto Vue Unique', 'Transfère toute Vue Unique en DM + Cloudinary'],
                    ['anti_delete_enabled', 'antiDeleteEnabled', 'Anti-Delete (Messages)', 'Récupère les messages supprimés'],
                    ['anti_delete_status_enabled', 'antiDeleteStatusEnabled', 'Anti-Delete (Statuts)', 'Récupère les statuts supprimés'],
                    ['ai_auto_reply', 'aiAutoReply', 'Chatbot IA Auto (DM)', 'Répond selon la personnalité du contact'],
                    ['ai_respond_to_groups', 'aiRespondToGroups', 'IA dans TOUS les groupes', 'Sinon seuls les groupes !aigroup répondent'],
                    ['anti_spam_enabled', 'antiSpamEnabled', 'Anti-Spam Groupe', 'Verrouille le groupe si flood'],
                    ['enable_human_delays', 'enableHumanDelays', 'Délais humains anti-ban', 'Simule frappe et cadence humaine'],
                    ['allow_self_response', 'allowSelfResponse', 'Auto-réponse commandes', 'Permet de tester avec ton propre compte'],
                ];
            @endphp

            @foreach($toggles as [$formKey, $cfgKey, $label, $desc])
                <label class="inter-label">
                    <div>
                        <div style="font-weight: 700; font-size: 0.92rem;">{{ $label }}</div>
                        <div class="aide" style="margin: 0;">{{ $desc }}</div>
                    </div>
                    <input type="checkbox" name="{{ $formKey }}" value="1" class="inter-check" {{ !empty($botConfig[$cfgKey]) ? 'checked' : '' }}>
                </label>
            @endforeach
        </div>

        <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="btn btn-principal">Enregistrer &amp; Synchroniser</button>
        </div>
    </form>
</div>

<!-- Activité récente + Commandes -->
<div class="grille-2" style="align-items: start;">
    <div class="carte pile">
        <div class="ligne-entre">
            <h3>Activité récente</h3>
            <a href="{{ route('events.index') }}" class="aide">Tout voir</a>
        </div>
        <div class="pile-sm">
            @forelse($recentEvents as $ev)
                <div class="rang">
                    <div class="pile-sm" style="min-width: 0; flex: 1;">
                        <div class="ligne" style="font-size: 0.8rem;">
                            <span class="pastille {{ $ev->event_type === 'anti_delete' ? 'pastille-braise' : ($ev->event_type === 'view_once' ? 'pastille-prevu' : 'pastille-ok') }}">
                                {{ $ev->event_type }}
                            </span>
                            <strong>{{ $ev->sender_name ?: ('+' . $ev->sender_phone) }}</strong>
                            <span class="aide" style="margin: 0;">{{ $ev->created_at->diffForHumans() }}</span>
                        </div>
                        <div class="aide" style="margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            {{ $ev->content ?: ($ev->media_type ? "[Média: {$ev->media_type}]" : '·') }}
                        </div>
                    </div>
                </div>
            @empty
                <p class="aide">Aucune capture ou discussion enregistrée.</p>
            @endforelse
        </div>
    </div>

    <div class="carte pile">
        <h3>Commandes WhatsApp clés</h3>
        <div class="pile-sm aide" style="margin: 0;">
            <div><code class="mono">!vv</code> / <code class="mono">!vv2</code> : décoder une Vue Unique</div>
            <div><code class="mono">!vv on|off</code> / <code class="mono">!sendvv</code> : capture auto &amp; envoi VU</div>
            <div><code class="mono">!antidelete</code> / <code class="mono">!deleted</code> : récupération suppressions</div>
            <div><code class="mono">!chatbot on|off</code> / <code class="mono">!ai &lt;q&gt;</code> : discussion IA</div>
            <div><code class="mono">!aigroup add|remove|list</code> : autoriser un groupe pour l'IA</div>
            <div><code class="mono">!romantique</code> / <code class="mono">!whitelist</code> / <code class="mono">!blacklist</code></div>
            <div><code class="mono">!planmsg</code> / <code class="mono">!planstatus</code> / <code class="mono">!planlist</code></div>
        </div>
    </div>
</div>

<!-- Stockage Médias Cloudinary -->
<div class="carte pile">
    <div class="ligne-entre">
        <div>
            <h3>Stockage Médias · Cloudinary (Images &amp; Vidéos)</h3>
            <p class="aide">Stocke automatiquement les vues uniques et médias récupérés sur Cloudinary pour lecture directe sur la page web.</p>
        </div>
        <div class="ligne">
            <span class="pastille {{ !empty($cloudinaryStatus['configured']) ? 'pastille-ok' : 'pastille-eclat' }}">
                {{ !empty($cloudinaryStatus['configured']) ? 'Cloudinary Actif' : 'À configurer' }}
            </span>
            <form method="POST" action="{{ route('cloudinary.test') }}">
                @csrf
                <button type="submit" class="btn btn-discret btn-mini">Tester Cloudinary</button>
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('cloudinary.save') }}" class="pile-sm">
        @csrf
        <div>
            <label class="champ-nom">CLOUDINARY_URL (option rapide tout-en-un)</label>
            <input type="text" name="cloudinary_url" value="" placeholder="cloudinary://api_key:api_secret@cloud_name">
        </div>
        <div class="grille-2" style="gap: 10px;">
            <div>
                <label class="champ-nom">Cloud Name</label>
                <input type="text" name="cloudinary_cloud_name" value="{{ $cloudinaryStatus['cloud_name'] }}" placeholder="ex: dxyz123abc">
            </div>
            <div>
                <label class="champ-nom">API Key</label>
                <input type="text" name="cloudinary_api_key" value="{{ $cloudinaryStatus['api_key'] ?? '' }}" placeholder="API Key Cloudinary">
            </div>
            <div>
                <label class="champ-nom">API Secret</label>
                <input type="password" name="cloudinary_api_secret" value="" placeholder="Laisser vide pour conserver l'actuel">
            </div>
            <div>
                <label class="champ-nom">Dossier Cloudinary</label>
                <input type="text" name="cloudinary_folder" value="{{ $cloudinaryStatus['folder'] }}" placeholder="j4y3-bot">
            </div>
        </div>
        <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="btn btn-principal btn-mini">Enregistrer Cloudinary</button>
        </div>
    </form>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    let lastQrCode = @json($botStatus->qr_code);

    function drawQrCode(qrString) {
        const container = document.getElementById('wa-qr-container');
        const target = document.getElementById('wa-qrcode');
        if (!qrString) {
            container.hidden = true;
            target.innerHTML = '';
            return;
        }
        container.hidden = false;
        target.innerHTML = '';
        new QRCode(target, {
            text: qrString,
            width: 220,
            height: 220,
            correctLevel: QRCode.CorrectLevel.L
        });
    }

    if (lastQrCode) drawQrCode(lastQrCode);

    setInterval(async () => {
        try {
            const res = await fetch('{{ route('whatsapp.status') }}');
            if (!res.ok) return;
            const data = await res.json();

            const badge = document.getElementById('wa-badge');
            badge.textContent = data.status === 'connected' ? 'Connecté' : (data.status === 'qr_ready' ? 'QR Prêt' : 'Déconnecté');
            badge.className = 'pastille ' + (
                data.status === 'connected' ? 'pastille-ok' :
                data.status === 'qr_ready' ? 'pastille-eclat' : ''
            );

            const connBox = document.getElementById('wa-connected-info');
            const discBox = document.getElementById('wa-disconnected-info');

            if (data.status === 'connected') {
                connBox.hidden = false;
                discBox.hidden = true;
                document.getElementById('wa-phone').textContent = data.connected_phone || '—';
                document.getElementById('wa-heartbeat').textContent = data.last_heartbeat_at ? new Date(data.last_heartbeat_at).toLocaleTimeString() : '—';
                drawQrCode(null);
                lastQrCode = null;
            } else if (data.qr_code) {
                connBox.hidden = true;
                discBox.hidden = true;
                if (data.qr_code !== lastQrCode) {
                    lastQrCode = data.qr_code;
                    drawQrCode(data.qr_code);
                }
            } else {
                connBox.hidden = true;
                discBox.hidden = false;
                drawQrCode(null);
                lastQrCode = null;
            }
        } catch (e) {}
    }, 2500);
</script>
@endsection
