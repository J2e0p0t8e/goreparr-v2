<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title ?? 'Panneau · J4Y3 Bot' }}</title>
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
            <img src="/favicon.svg" alt="J" class="logo-j">
            <div>
                <h1><i class="lame"></i>Panneau</h1>
                <p class="sous">Contrôle privé · Gestion des messages &amp; médias</p>
            </div>
        </div>

        <div class="ligne">
            <button type="button" id="theme-toggle" class="btn btn-discret btn-mini">Clair / Sombre</button>
            <form method="POST" action="{{ route('logout') }}" class="inline">
                @csrf
                <button type="submit" class="btn btn-danger btn-mini">Se déconnecter</button>
            </form>
        </div>
    </header>

    <div class="panneau">
        <nav class="onglets" aria-label="Rubriques">
            @php
                $unreadChatCount = 0;
                try {
                    $unreadChatCount = \App\Models\WhatsappChatMessage::where('direction', 'in')->where('is_read', false)->count();
                } catch (\Throwable) {}
            @endphp
            <a href="{{ route('dashboard') }}" aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}">Tour de Contrôle</a>
            <a href="{{ route('messages.index') }}" aria-current="{{ request()->routeIs('messages.*') ? 'page' : 'false' }}" class="ligne-entre">
                <span>Messagerie &amp; Réponses</span>
                @if($unreadChatCount > 0)
                    <span id="nav-unread-badge" class="pastille pastille-eclat">{{ $unreadChatCount }}</span>
                @else
                    <span id="nav-unread-badge" class="pastille pastille-eclat" hidden>0</span>
                @endif
            </a>
            <a href="{{ route('events.index') }}" aria-current="{{ request()->routeIs('events.*') ? 'page' : 'false' }}">Vues Uniques &amp; Logs</a>
            <a href="{{ route('personalities.index') }}" aria-current="{{ request()->routeIs('personalities.*') ? 'page' : 'false' }}">Modèles, Auth &amp; IA</a>
            <a href="{{ route('business.index') }}" aria-current="{{ request()->routeIs('business.*') ? 'page' : 'false' }}">Offres &amp; Revenus</a>
            <div class="sep"></div>
            <a href="{{ route('scheduler.index') }}" aria-current="{{ request()->routeIs('scheduler.*') ? 'page' : 'false' }}">Planificateur</a>
        </nav>

        <main class="vue">
            @if(session('success'))
                <div class="alerte alerte-ok">{{ session('success') }}</div>
            @endif

            @if(session('warning'))
                <div class="alerte alerte-warn">{{ session('warning') }}</div>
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

            @yield('content')
        </main>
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
    </script>
</body>
</html>
