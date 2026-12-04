@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-navy">Tour de Contrôle — Stock & Bot WhatsApp</h1>
            <p class="text-sm text-slate-600">Grand Nokoué (6 Micro-Zones) · Réponses automatiques Baileys + Laravel · Keep-alive Render</p>
        </div>
        <form method="POST" action="{{ route('auto-ping.trigger') }}">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-navy hover:bg-slate-800 text-white text-sm font-medium shadow-sm transition">
                <span>Tester Auto-Ping Render</span>
            </button>
        </form>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-medium text-slate-500 uppercase tracking-wider">Références Actives</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-navy tabular-nums">{{ $totalProducts }}</span>
                <span class="text-xs font-medium text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full">{{ $inStockCount }} en stock</span>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-medium text-slate-500 uppercase tracking-wider">Alertes Rupture / Seuil</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold {{ $lowOrOutCount > 0 ? 'text-amber-600' : 'text-navy' }} tabular-nums">{{ $lowOrOutCount }}</span>
                <a href="{{ route('products.index', ['stock' => 'low']) }}" class="text-xs text-tealbrand hover:underline">Voir →</a>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-medium text-slate-500 uppercase tracking-wider">Grossistes Partenaires</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-navy tabular-nums">{{ $wholesalersCount }}</span>
                <span class="text-xs text-slate-500">6 micro-zones</span>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-medium text-slate-500 uppercase tracking-wider">Demandes WhatsApp (24h)</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-tealbrand tabular-nums">{{ $todayInquiriesCount }}</span>
                <a href="{{ route('inquiries.index') }}" class="text-xs text-tealbrand hover:underline">Journal →</a>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- WhatsApp Baileys Pairing & Status -->
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-navy">Connexion WhatsApp (Baileys)</h2>
                <span id="wa-badge" class="px-2.5 py-0.5 rounded-full text-xs font-semibold
                    {{ $botStatus->status === 'connected' ? 'bg-emerald-100 text-emerald-800' : ($botStatus->status === 'qr_ready' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700') }}">
                    {{ strtoupper($botStatus->status) }}
                </span>
            </div>

            <div id="wa-qr-container" class="{{ $botStatus->qr_code ? '' : 'hidden' }} flex flex-col items-center p-4 bg-slate-50 rounded-lg border border-dashed border-slate-300">
                <p class="text-xs text-slate-600 mb-3 text-center">Scannez ce QR Code avec WhatsApp → <strong>Appareils connectés</strong></p>
                <div id="wa-qrcode" class="bg-white p-2 rounded"></div>
            </div>

            <div id="wa-connected-info" class="{{ $botStatus->status === 'connected' ? '' : 'hidden' }} rounded-lg bg-emerald-50 border border-emerald-200 p-3 text-sm text-emerald-900">
                <div class="font-semibold">Bot WhatsApp opérationnel</div>
                <div class="text-xs mt-1">Numéro : <span id="wa-phone" class="font-mono">{{ $botStatus->connected_phone ?? '—' }}</span></div>
                <div class="text-xs">Heartbeat : <span id="wa-heartbeat">{{ $botStatus->last_heartbeat_at?->diffForHumans() ?? '—' }}</span></div>
            </div>

            <div id="wa-disconnected-info" class="{{ ($botStatus->status !== 'connected' && !$botStatus->qr_code) ? '' : 'hidden' }} rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs text-slate-600">
                Démarrez le service Baileys (<code class="bg-slate-200 px-1 rounded">baileys-bot</code>) pour afficher automatiquement le QR Code ici.
            </div>

            <form method="POST" action="{{ route('whatsapp.disconnect') }}" onsubmit="return confirm('Déconnecter le compte WhatsApp et supprimer tous les fichiers/clés de session ?')">
                @csrf
                <button type="submit" class="w-full px-3 py-2 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-800 text-xs font-semibold transition">
                    Déconnecter le compte &amp; purger la session
                </button>
            </form>

            <!-- Auto-Ping Telemetry -->
            <div class="pt-3 border-t border-slate-100 space-y-2">
                <div class="text-xs font-semibold text-slate-500 uppercase">Télémétrie Auto-Ping Render</div>
                @if($lastPing)
                    <div class="text-xs space-y-1">
                        <div class="text-slate-600">Dernière exécution : <span class="font-medium text-slate-900">{{ \Carbon\Carbon::parse($lastPing['ran_at'])->diffForHumans() }}</span></div>
                        @foreach($lastPing['targets'] as $t)
                            <div class="flex items-center justify-between bg-slate-50 px-2.5 py-1.5 rounded">
                                <span class="font-mono truncate max-w-[180px]" title="{{ $t['url'] }}">{{ $t['service'] }}</span>
                                <span class="{{ $t['ok'] ? 'text-emerald-700' : 'text-rose-700' }} font-semibold">
                                    {{ $t['ok'] ? "OK {$t['status']} ({$t['latency_ms']}ms)" : 'ÉCHEC' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500">Aucun ping manuel/planifié enregistré depuis le démarrage. Intervalle configuré : {{ config('goreparr.auto_ping.interval_seconds') }}s.</p>
                @endif
            </div>
        </div>

        <!-- Interactive Simulator -->
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div>
                <h2 class="font-semibold text-navy">Simulateur de Requête Client WhatsApp</h2>
                <p class="text-xs text-slate-500">Testez le moteur de réponse stock GoRéparr V2 avant même de connecter un téléphone.</p>
            </div>

            <form method="POST" action="{{ route('simulate') }}" class="flex flex-col sm:flex-row gap-2">
                @csrf
                <input type="text" name="phone" value="22997000099" placeholder="Téléphone client" class="sm:w-44 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-tealbrand">
                <input type="text" name="message" value="{{ session('sim_result.query') ?? 'Bonjour, vous avez du gaz R410 disponible ?' }}" placeholder="Ex: Dispo disjoncteur 32A à Akpakpa ?" class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-tealbrand" required>
                <button type="submit" class="px-4 py-2 rounded-lg bg-tealbrand hover:bg-teal-800 text-white text-sm font-medium whitespace-nowrap">
                    Envoyer au Bot
                </button>
            </form>

            <div class="flex flex-wrap gap-1.5 text-xs">
                @foreach(['Est-ce que vous avez du gaz R410 ?', 'Dispo disjoncteur 32A Akpakpa', 'Tube multicouche 20', '!catalogue', '!zones'] as $sample)
                    <button type="button" onclick="document.querySelector('input[name=message]').value = @js($sample)" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-700 transition">
                        {{ $sample }}
                    </button>
                @endforeach
            </div>

            @if(session('sim_result'))
                <div class="rounded-xl bg-[#e5ddd5] p-4 border border-slate-200 space-y-2">
                    <div class="flex items-center justify-between text-[11px] text-slate-600">
                        <span>Simulation WhatsApp</span>
                        <span class="px-2 py-0.5 rounded-full font-semibold {{ session('sim_result.ai_used') ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                            {{ session('sim_result.ai_used') ? 'IA Autonome NVIDIA' : 'Mode Statique (Fallback)' }}
                        </span>
                    </div>
                    <div class="flex justify-end">
                        <div class="bg-[#dcf8c6] text-slate-900 text-sm px-3.5 py-2 rounded-lg max-w-md shadow-sm">
                            {{ session('sim_result.query') }}
                        </div>
                    </div>
                    <div class="flex justify-start">
                        <div class="bg-white text-slate-900 text-sm px-3.5 py-2.5 rounded-lg max-w-xl shadow-sm whitespace-pre-line font-sans leading-relaxed">{{ session('sim_result.reply') }}</div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- NVIDIA AI Status Card (.env) -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <h2 class="font-semibold text-navy">Cerveau IA Autonome — NVIDIA Nemotron (.env)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $nvidiaStatus['active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $nvidiaStatus['active'] ? 'IA ACTIVE' : 'MODE STATIQUE' }}
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Modèle : <code class="bg-slate-100 px-1.5 py-0.5 rounded font-mono text-slate-800">{{ $nvidiaStatus['model'] }}</code>
                    · Clé `.env` (`NVIDIA_API_KEY`) :
                    @if($nvidiaStatus['masked_key'])
                        <code class="bg-emerald-50 text-emerald-800 px-1.5 py-0.5 rounded font-mono">{{ $nvidiaStatus['masked_key'] }}</code>
                    @else
                        <span class="text-amber-700 font-medium">non définie dans .env</span>
                    @endif
                </p>
            </div>
            <form method="POST" action="{{ route('nvidia.test') }}">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-lg bg-navy hover:bg-slate-800 text-white text-xs font-semibold transition">
                    Tester l'IA NVIDIA
                </button>
            </form>
        </div>
    </div>

    <!-- Recent Inquiries + Low Stock -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold text-navy">Dernières demandes clients</h2>
                <a href="{{ route('inquiries.index') }}" class="text-xs text-tealbrand hover:underline">Tout voir</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($recentInquiries as $inq)
                    <div class="py-2.5 text-sm">
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <span class="font-mono">{{ $inq->phone_wa }} {{ $inq->sender_name ? "({$inq->sender_name})" : '' }}</span>
                            <span>{{ $inq->created_at->diffForHumans() }} · {{ $inq->response_time_ms }}ms</span>
                        </div>
                        <div class="font-medium text-slate-800 mt-0.5">{{ $inq->query_text }}</div>
                        <div class="text-xs text-slate-500 mt-0.5">
                            {{ $inq->matched_count }} produit(s) trouvé(s)
                            {{ $inq->detected_zone ? "· Zone: {$inq->detected_zone}" : '' }}
                            · <span class="{{ $inq->ai_used ? 'text-emerald-700 font-medium' : 'text-slate-500' }}">{{ $inq->ai_used ? 'IA NVIDIA' : 'Statique' }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500 py-4 text-center">Aucune demande enregistrée pour l'instant.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold text-navy">Ruptures & Seuils critiques</h2>
                <a href="{{ route('products.index') }}" class="text-xs text-tealbrand hover:underline">Gérer le stock</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($lowStockProducts as $prod)
                    <div class="py-2.5 flex items-center justify-between gap-3 text-sm">
                        <div>
                            <div class="font-medium text-slate-900">{{ $prod->name }}</div>
                            <div class="text-xs text-slate-500">{{ $prod->sku }} · {{ $prod->wholesaler?->sector_zone }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold tabular-nums {{ $prod->stock_qty === 0 ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                {{ $prod->stock_qty }} {{ $prod->unit }}
                            </span>
                            <form method="POST" action="{{ route('products.adjust', $prod) }}">
                                @csrf
                                <input type="hidden" name="delta" value="5">
                                <input type="hidden" name="reason" value="Réapprovisionnement rapide (+5)">
                                <button type="submit" class="px-2 py-1 text-xs rounded bg-emerald-600 hover:bg-emerald-700 text-white">+5</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500 py-4 text-center">Tous les stocks sont au-dessus du seuil d'alerte.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    let lastQrRendered = @json($botStatus->qr_code);

    function renderQr(qrString) {
        const container = document.getElementById('wa-qr-container');
        const target = document.getElementById('wa-qrcode');
        if (!qrString) {
            container.classList.add('hidden');
            target.innerHTML = '';
            return;
        }
        container.classList.remove('hidden');
        target.innerHTML = '';
        new QRCode(target, {
            text: qrString,
            width: 240,
            height: 240,
            correctLevel: QRCode.CorrectLevel.L
        });
    }

    if (lastQrRendered) {
        renderQr(lastQrRendered);
    }

    setInterval(async () => {
        try {
            const res = await fetch('{{ route('whatsapp.status') }}');
            if (!res.ok) return;
            const data = await res.json();

            const badge = document.getElementById('wa-badge');
            badge.textContent = (data.status || 'disconnected').toUpperCase();
            badge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold ' + (
                data.status === 'connected' ? 'bg-emerald-100 text-emerald-800' :
                data.status === 'qr_ready' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'
            );

            const connBox = document.getElementById('wa-connected-info');
            const discBox = document.getElementById('wa-disconnected-info');

            if (data.status === 'connected') {
                connBox.classList.remove('hidden');
                discBox.classList.add('hidden');
                document.getElementById('wa-phone').textContent = data.connected_phone || '—';
                document.getElementById('wa-heartbeat').textContent = data.last_heartbeat_at ? new Date(data.last_heartbeat_at).toLocaleTimeString() : '—';
                renderQr(null);
                lastQrRendered = null;
            } else if (data.qr_code) {
                connBox.classList.add('hidden');
                discBox.classList.add('hidden');
                if (data.qr_code !== lastQrRendered) {
                    lastQrRendered = data.qr_code;
                    renderQr(data.qr_code);
                }
            } else {
                connBox.classList.add('hidden');
                discBox.classList.remove('hidden');
                renderQr(null);
                lastQrRendered = null;
            }
        } catch (e) {}
    }, 2000);
</script>
@endsection
