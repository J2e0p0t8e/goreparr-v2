@extends('layouts.app')

@section('content')
<div class="vue-tete">
    <div>
        <h2>Vues Uniques, Anti-Delete &amp; <span class="mot-braise">Logs</span></h2>
        <p class="aide">Médias capturés (Cloudinary / local) et historique des échanges IA.</p>
    </div>
    <form method="POST" action="{{ route('events.purge') }}" onsubmit="return confirm('Purger les événements filtrés ?')">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <button type="submit" class="btn btn-danger btn-mini">
            Purger {{ $type ? "({$type})" : 'tout le journal' }}
        </button>
    </form>
</div>

<div class="carte carte-compact ligne-entre">
    <div class="filtres">
        <a href="{{ route('events.index') }}" class="filtre-puce" aria-current="{{ $type === '' ? 'true' : 'false' }}">
            Tout ({{ $counts['all'] }})
        </a>
        <a href="{{ route('events.index', ['type' => 'view_once']) }}" class="filtre-puce" aria-current="{{ $type === 'view_once' ? 'true' : 'false' }}">
            Vues Uniques ({{ $counts['view_once'] }})
        </a>
        <a href="{{ route('events.index', ['type' => 'anti_delete']) }}" class="filtre-puce" aria-current="{{ $type === 'anti_delete' ? 'true' : 'false' }}">
            Anti-Delete ({{ $counts['anti_delete'] }})
        </a>
        <a href="{{ route('events.index', ['type' => 'ai_reply']) }}" class="filtre-puce" aria-current="{{ $type === 'ai_reply' ? 'true' : 'false' }}">
            Discussions IA ({{ $counts['ai_reply'] }})
        </a>
    </div>

    <form method="GET" action="{{ route('events.index') }}" class="ligne">
        @if($type !== '')
            <input type="hidden" name="type" value="{{ $type }}">
        @endif
        <input type="text" name="q" value="{{ $search }}" placeholder="Numéro, nom, texte..." style="width: 220px;">
        <button type="submit" class="btn btn-principal btn-mini">Filtrer</button>
    </form>
</div>

<div class="pile">
    @forelse($events as $ev)
        <div class="carte carte-compact pile-sm">
            <div class="ligne-entre">
                <div class="ligne">
                    @if($ev->event_type === 'view_once')
                        <span class="pastille pastille-prevu">Vue Unique</span>
                    @elseif($ev->event_type === 'anti_delete')
                        <span class="pastille pastille-braise">Anti-Delete</span>
                    @elseif($ev->event_type === 'ai_reply')
                        <span class="pastille pastille-ok">IA · {{ $ev->ai_mode }} ({{ $ev->ai_provider }})</span>
                    @else
                        <span class="pastille">{{ $ev->event_type }}</span>
                    @endif

                    <strong>{{ $ev->sender_name ?: 'Inconnu' }}</strong>
                    @if($ev->sender_phone)
                        <span class="aide mono" style="margin: 0;">+{{ $ev->sender_phone }}</span>
                    @endif
                    @if($ev->source_label)
                        <span class="aide" style="margin: 0;">· {{ $ev->source_label }}</span>
                    @endif
                </div>

                <div class="ligne">
                    <span class="aide" style="margin: 0;">{{ $ev->created_at->format('d/m/Y H:i:s') }}</span>
                    @if($ev->chat_jid)
                        <a href="{{ route('messages.index', ['chat' => $ev->chat_jid]) }}" class="btn btn-principal btn-mini">
                            Répondre
                        </a>
                    @endif
                    <form method="POST" action="{{ route('events.destroy', $ev) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-mini">Supprimer</button>
                    </form>
                </div>
            </div>

            @if($ev->content)
                <div class="groupe" style="background: var(--fond); white-space: pre-line;">{{ $ev->content }}</div>
            @endif

            @if($ev->reply_text)
                <div class="groupe" style="border-color: color-mix(in srgb, var(--acquis) 40%, transparent);">
                    <span class="aide" style="margin: 0; font-weight: 700; color: var(--acquis);">Réponse envoyée :</span>
                    <div style="white-space: pre-line;">{{ $ev->reply_text }}</div>
                </div>
            @endif

            @if($ev->media_url || $ev->media_path)
                @php $mediaSrc = $ev->media_url ?: route('events.media', $ev); @endphp
                <div class="pile-sm" style="margin-top: 4px;">
                    <div class="ligne" style="gap: 8px;">
                        @if($ev->media_url)
                            <span class="pastille pastille-eclat">Cloudinary</span>
                        @else
                            <span class="pastille">Stockage local</span>
                        @endif
                        <a href="{{ $mediaSrc }}" target="_blank" rel="noopener" class="aide" style="margin: 0; font-weight: 700;">
                            Ouvrir dans un onglet ↗
                        </a>
                    </div>
                    @if(str_starts_with((string) $ev->media_mime, 'image/') || in_array($ev->media_type, ['image', 'sticker'], true))
                        <a href="{{ $mediaSrc }}" target="_blank" rel="noopener" style="display: inline-block; width: fit-content;">
                            <img src="{{ $mediaSrc }}" alt="Média capturé" class="capture-media" loading="lazy">
                        </a>
                    @elseif(str_starts_with((string) $ev->media_mime, 'video/') || in_array($ev->media_type, ['video', 'ptv'], true))
                        <video controls playsinline preload="metadata" class="capture-media">
                            <source src="{{ $mediaSrc }}" type="{{ $ev->media_mime ?: 'video/mp4' }}">
                        </video>
                    @elseif(str_starts_with((string) $ev->media_mime, 'audio/') || $ev->media_type === 'audio')
                        <audio controls style="width: 100%; max-width: 420px;">
                            <source src="{{ $mediaSrc }}" type="{{ $ev->media_mime ?: 'audio/ogg' }}">
                        </audio>
                    @else
                        <div>
                            <a href="{{ $mediaSrc }}" target="_blank" rel="noopener" class="btn btn-discret btn-mini">
                                Ouvrir le média ({{ $ev->media_type }})
                            </a>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @empty
        <div class="carte" style="text-align: center;">
            <p class="aide" style="margin: 0;">Aucun événement enregistré pour ce filtre.</p>
        </div>
    @endforelse
</div>

<div>{{ $events->links() }}</div>
@endsection
