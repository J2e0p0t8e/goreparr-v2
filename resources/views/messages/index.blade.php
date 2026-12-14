@extends('layouts.app')

@section('content')
<div class="vue-tete">
    <div>
        <h2>Messagerie &amp; <span class="mot-braise">Réponses</span></h2>
        <p class="aide">Lis tes messages, Vues Uniques et médias Cloudinary, et réponds ou envoie en direct sur WhatsApp.</p>
    </div>
    <div class="ligne">
        <span class="pastille {{ $botStatus->status === 'connected' ? 'pastille-ok' : 'pastille-eclat' }}">
            {{ $botStatus->status === 'connected' ? 'WhatsApp Connecté' : 'WhatsApp Non Connecté' }}
        </span>
        <form method="POST" action="{{ route('whatsapp.revoke-and-disconnect') }}" class="inline" onsubmit="return confirm('Supprimer POUR TOUT LE MONDE tous les messages envoyés par le bot puis déconnecter le compte ?')">
            @csrf
            <button type="submit" class="btn btn-danger btn-mini">Supprimer ses envois &amp; Déconnecter</button>
        </form>
        <a href="{{ route('events.index', ['type' => 'view_once']) }}" class="btn btn-discret btn-mini">Vues Uniques</a>
    </div>
</div>

<div class="chat-layout">
    <!-- Colonne gauche : Discussions + Nouveau message -->
    <div class="pile">
        <div class="carte carte-compact pile-sm">
            <form method="GET" action="{{ route('messages.index') }}" class="ligne">
                @if($activeChat !== '')
                    <input type="hidden" name="chat" value="{{ $activeChat }}">
                @endif
                <input type="text" name="q" value="{{ $search }}" placeholder="Rechercher contact ou groupe..." style="flex: 1;">
                <button type="submit" class="btn btn-principal btn-mini">OK</button>
            </form>

            <div class="chat-threads" id="chat-threads">
                @forelse($threads as $t)
                    <a href="{{ route('messages.index', ['chat' => $t['chat_jid'], 'q' => $search]) }}"
                       class="chat-thread"
                       aria-current="{{ $activeChat === $t['chat_jid'] ? 'true' : 'false' }}">
                        <div class="ligne-entre">
                            <strong style="font-size: 0.9rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 72%;">
                                {{ $t['is_group'] ? '👥 ' : '' }}{{ $t['label'] }}
                            </strong>
                            @if($t['unread'] > 0)
                                <span class="pastille pastille-eclat">{{ $t['unread'] }}</span>
                            @endif
                        </div>
                        <div class="ligne-entre" style="font-size: 0.78rem;">
                            <span class="aide" style="margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 70%;">
                                @if($t['is_view_once'])👁️ @endif{{ $t['last_direction'] === 'out' ? 'Moi : ' : '' }}{{ $t['last_body'] }}
                            </span>
                            <span class="aide" style="margin: 0;">{{ $t['last_at_human'] }}</span>
                        </div>
                    </a>
                @empty
                    <p class="aide" style="margin: 6px 0;">Aucune discussion enregistrée. Envoie un premier message ci-dessous.</p>
                @endforelse
            </div>
        </div>

        <!-- Nouveau message direct (Numéro ou Groupe) -->
        <div class="carte carte-compact pile-sm">
            <strong>Nouveau message</strong>
            <form method="POST" action="{{ route('messages.send') }}" enctype="multipart/form-data" class="pile-sm">
                @csrf
                <input type="text" name="recipient" value="{{ old('recipient') }}" placeholder="Numéro (229...) ou JID groupe" list="wa-groups-list" required>
                @if(!empty($groups))
                    <datalist id="wa-groups-list">
                        @foreach($groups as $g)
                            <option value="{{ $g['jid'] }}">{{ $g['subject'] }}</option>
                        @endforeach
                    </datalist>
                @endif
                <textarea name="body" rows="2" placeholder="Ton message WhatsApp...">{{ old('body') }}</textarea>
                <input type="file" name="media" accept="image/*,video/*,audio/*,.pdf,.doc,.docx">
                <button type="submit" class="btn btn-principal btn-mini">Envoyer</button>
            </form>
        </div>
    </div>

    <!-- Colonne droite : Fil de discussion + Répondre -->
    <div class="carte carte-compact pile">
        @if($activeChat !== '')
            @php
                $isActiveGroup = ($activeMeta['is_group'] ?? str_ends_with($activeChat, '@g.us'));
                $activeDigits = preg_replace('/\D+/', '', explode('@', $activeChat)[0]);
                $isGroupAllowed = $isActiveGroup && (
                    !empty($botConfig['aiRespondToGroups'])
                    || in_array($activeChat, $botConfig['aiAllowedGroups'] ?? [], true)
                );
                $isDmBlocked = !$isActiveGroup && in_array($activeDigits, $botConfig['aiBlockedNumbers'] ?? [], true);
                $isDmWhitelisted = !$isActiveGroup && in_array($activeDigits, $botConfig['aiAllowedNumbers'] ?? [], true);
                $isDmRomantic = !$isActiveGroup && in_array($activeDigits, $botConfig['aiRomanticNumbers'] ?? [], true);
                $assignedSlug = !$isActiveGroup ? ($botConfig['contactPersonalities'][$activeDigits] ?? '') : '';
            @endphp
            <div class="pile-sm" style="padding-bottom: 10px; border-bottom: 1px solid var(--trait);">
                <div class="ligne-entre">
                    <div>
                        <strong style="font-size: 1.05rem;">
                            {{ $isActiveGroup ? '👥 ' : '' }}{{ $activeMeta['label'] ?? explode('@', $activeChat)[0] }}
                        </strong>
                        <div class="aide mono" style="margin: 0;">{{ $activeChat }}</div>
                    </div>
                    <div class="ligne" style="gap: 8px;">
                        <form method="POST" action="{{ route('messages.revoke-sent') }}" class="inline" onsubmit="return confirm('Supprimer POUR TOUT LE MONDE tes messages envoyés dans cette discussion ?')">
                            @csrf
                            <input type="hidden" name="chat_jid" value="{{ $activeChat }}">
                            <button type="submit" class="btn btn-discret btn-mini">Supprimer mes envois (pour tous)</button>
                        </form>
                        <form method="POST" action="{{ route('messages.thread.destroy') }}" class="inline" onsubmit="return confirm('Supprimer cette discussion du journal web ?')">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="chat_jid" value="{{ $activeChat }}">
                            <button type="submit" class="btn btn-danger btn-mini">Effacer le fil</button>
                        </form>
                    </div>
                </div>

                <!-- Autorisations rapides du bot dans cette discussion / ce groupe -->
                <div class="ligne" style="gap: 8px;">
                    @if($isActiveGroup)
                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $activeChat }}">
                            <input type="hidden" name="action" value="toggle_group">
                            <button type="submit" class="btn btn-mini {{ $isGroupAllowed ? 'btn-principal' : 'btn-discret' }}">
                                {{ $isGroupAllowed ? 'IA active dans ce groupe ✓ (Retirer)' : '+ Autoriser le bot dans ce groupe' }}
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $activeChat }}">
                            <input type="hidden" name="action" value="toggle_dm_allow">
                            <button type="submit" class="btn btn-mini {{ $isDmWhitelisted ? 'btn-principal' : 'btn-discret' }}">
                                {{ $isDmWhitelisted ? 'Autorisé (Whitelist ✓)' : '+ Autoriser IA (Whitelist)' }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $activeChat }}">
                            <input type="hidden" name="action" value="toggle_dm_block">
                            <button type="submit" class="btn btn-mini {{ $isDmBlocked ? 'btn-braise' : 'btn-danger' }}">
                                {{ $isDmBlocked ? 'Bloqué ✓ (Débloquer)' : 'Bloquer IA' }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target" value="{{ $activeChat }}">
                            <input type="hidden" name="action" value="toggle_romantic">
                            <button type="submit" class="btn btn-mini btn-discret">
                                {{ $isDmRomantic ? 'Romantique ON ✓' : 'Mode Romantique' }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('personalities.authorize-target') }}" class="ligne" style="gap: 4px;">
                            @csrf
                            <input type="hidden" name="target" value="{{ $activeChat }}">
                            <input type="hidden" name="action" value="set_personality">
                            <select name="personality_slug" onchange="this.form.submit()" style="width: auto; padding: 6px 10px; font-size: 0.8rem;">
                                <option value="">Style : Auto</option>
                                @foreach($personalities as $p)
                                    <option value="{{ $p->slug }}" {{ $assignedSlug === $p->slug ? 'selected' : '' }}>Style : {{ $p->name }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                </div>
            </div>

            <div class="chat-feed" id="chat-feed" data-last-id="{{ $messages->last()?->id ?? 0 }}">
                @forelse($messages as $m)
                    @php $mediaSrc = $m->media_url ?: ($m->media_path ? route('messages.media', $m) : null); @endphp
                    <div class="bulle {{ $m->direction === 'out' ? 'bulle-out' : 'bulle-in' }}">
                        <div class="ligne-entre" style="gap: 10px; font-size: 0.76rem;">
                            <strong>{{ $m->direction === 'out' ? 'Moi' : ($m->sender_name ?: ($m->sender_phone ? '+' . $m->sender_phone : 'Contact')) }}</strong>
                            <div class="ligne" style="gap: 6px;">
                                @if($m->is_view_once)
                                    <span class="pastille pastille-eclat">Vue Unique</span>
                                @endif
                                <span class="aide" style="margin: 0;">{{ ($m->sent_at ?? $m->created_at)?->format('d/m H:i') }}</span>
                            </div>
                        </div>

                        @if($mediaSrc)
                            @if(str_starts_with((string) $m->media_mime, 'image/') || in_array($m->message_type, ['image', 'sticker'], true))
                                <a href="{{ $mediaSrc }}" target="_blank" rel="noopener">
                                    <img src="{{ $mediaSrc }}" alt="Média" class="capture-media" loading="lazy">
                                </a>
                            @elseif(str_starts_with((string) $m->media_mime, 'video/') || in_array($m->message_type, ['video', 'ptv'], true))
                                <video controls playsinline preload="metadata" class="capture-media">
                                    <source src="{{ $mediaSrc }}" type="{{ $m->media_mime ?: 'video/mp4' }}">
                                </video>
                            @elseif(str_starts_with((string) $m->media_mime, 'audio/') || $m->message_type === 'audio')
                                <audio controls style="max-width: 100%;">
                                    <source src="{{ $mediaSrc }}" type="{{ $m->media_mime ?: 'audio/ogg' }}">
                                </audio>
                            @else
                                <a href="{{ $mediaSrc }}" target="_blank" rel="noopener" class="btn btn-discret btn-mini">
                                    Ouvrir le média ↗
                                </a>
                            @endif
                        @endif

                        @if($m->body)
                            <div style="white-space: pre-line; font-size: 0.92rem;">{{ $m->body }}</div>
                        @endif
                    </div>
                @empty
                    <p class="aide" style="margin: auto;">Aucun message dans cette conversation pour le moment.</p>
                @endforelse
            </div>

            <!-- Formulaire de réponse directe -->
            <form method="POST" action="{{ route('messages.send') }}" enctype="multipart/form-data" class="pile-sm">
                @csrf
                <input type="hidden" name="recipient" value="{{ $activeChat }}">
                <input type="hidden" name="chat_name" value="{{ $activeMeta['label'] ?? '' }}">
                <textarea id="reply-body" name="body" rows="3" placeholder="Répondre à {{ $activeMeta['label'] ?? $activeChat }}...">{{ old('body') }}</textarea>
                <div class="ligne-entre">
                    <div class="ligne">
                        <input type="file" name="media" accept="image/*,video/*,audio/*,.pdf,.doc,.docx" style="max-width: 240px;">
                        <select id="ai-mode-select" style="width: auto;">
                            <option value="">IA : Auto</option>
                            @foreach($personalities as $p)
                                <option value="{{ $p->slug }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" id="suggest-ai-btn" class="btn btn-discret btn-mini">Suggérer IA</button>
                    </div>
                    <button type="submit" class="btn btn-principal">Envoyer</button>
                </div>
            </form>
        @else
            <div style="padding: 32px; text-align: center;">
                <h3>Aucune discussion sélectionnée</h3>
                <p class="aide">Dès que tu recevras un message ou une Vue Unique, ou quand tu enverras un message via « Nouveau message », le fil apparaîtra ici.</p>
            </div>
        @endif
    </div>
</div>

<script>
    (function () {
        const feed = document.getElementById('chat-feed');
        if (feed) {
            feed.scrollTop = feed.scrollHeight;
        }

        const suggestBtn = document.getElementById('suggest-ai-btn');
        const replyInput = document.getElementById('reply-body');
        const modeSelect = document.getElementById('ai-mode-select');

        suggestBtn?.addEventListener('click', async function () {
            const activeChat = @json($activeChat);
            if (!activeChat) return;
            suggestBtn.disabled = true;
            suggestBtn.textContent = 'Rédaction...';
            try {
                const res = await fetch(@json(route('messages.suggest-ai')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({
                        chat_jid: activeChat,
                        mode: modeSelect ? modeSelect.value : '',
                    }),
                });
                const data = await res.json();
                if (data?.ok && data?.reply && replyInput) {
                    replyInput.value = data.reply;
                    replyInput.focus();
                } else if (data?.error) {
                    alert(data.error);
                }
            } catch (e) {}
            suggestBtn.disabled = false;
            suggestBtn.textContent = 'Suggérer IA';
        });

        function escHtml(str) {
            const d = document.createElement('div');
            d.textContent = str || '';
            return d.innerHTML;
        }

        function appendBubble(m) {
            if (!feed) return;
            const div = document.createElement('div');
            div.className = 'bulle ' + (m.direction === 'out' ? 'bulle-out' : 'bulle-in');
            let mediaHtml = '';
            if (m.media_src) {
                const mime = m.media_mime || '';
                if (mime.startsWith('image/') || m.message_type === 'image' || m.message_type === 'sticker') {
                    mediaHtml = `<a href="${escHtml(m.media_src)}" target="_blank" rel="noopener"><img src="${escHtml(m.media_src)}" class="capture-media" loading="lazy"></a>`;
                } else if (mime.startsWith('video/') || m.message_type === 'video' || m.message_type === 'ptv') {
                    mediaHtml = `<video controls playsinline preload="metadata" class="capture-media"><source src="${escHtml(m.media_src)}" type="${escHtml(mime || 'video/mp4')}"></video>`;
                } else if (mime.startsWith('audio/') || m.message_type === 'audio') {
                    mediaHtml = `<audio controls style="max-width:100%"><source src="${escHtml(m.media_src)}" type="${escHtml(mime || 'audio/ogg')}"></audio>`;
                } else {
                    mediaHtml = `<a href="${escHtml(m.media_src)}" target="_blank" rel="noopener" class="btn btn-discret btn-mini">Ouvrir le média ↗</a>`;
                }
            }
            const voBadge = m.is_view_once ? '<span class="pastille pastille-eclat">Vue Unique</span>' : '';
            const bodyHtml = m.body ? `<div style="white-space: pre-line; font-size: 0.92rem;">${escHtml(m.body)}</div>` : '';
            div.innerHTML = `
                <div class="ligne-entre" style="gap: 10px; font-size: 0.76rem;">
                    <strong>${escHtml(m.direction === 'out' ? 'Moi' : m.sender_name)}</strong>
                    <div class="ligne" style="gap: 6px;">${voBadge}<span class="aide" style="margin: 0;">${escHtml(m.time)}</span></div>
                </div>
                ${mediaHtml}
                ${bodyHtml}
            `;
            feed.appendChild(div);
            feed.setAttribute('data-last-id', String(m.id));
            feed.scrollTop = feed.scrollHeight;
        }

        setInterval(async () => {
            try {
                const lastId = feed ? Number(feed.getAttribute('data-last-id') || 0) : 0;
                const url = @json(route('messages.poll')) + '?chat=' + encodeURIComponent(@json($activeChat)) + '&after_id=' + lastId;
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                if (Array.isArray(data.messages)) {
                    for (const m of data.messages) {
                        appendBubble(m);
                    }
                }
                const navBadge = document.getElementById('nav-unread-badge');
                if (navBadge && typeof data.total_unread === 'number') {
                    navBadge.textContent = String(data.total_unread);
                    navBadge.hidden = data.total_unread <= 0;
                }
            } catch (e) {}
        }, 4000);
    })();
</script>
@endsection
