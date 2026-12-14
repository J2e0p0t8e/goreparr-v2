<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Panneau · J4Y3</title>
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
                <p class="sous">Espace privé · Messagerie, Vues Uniques, Anti-Delete &amp; IA</p>
            </div>
        </div>
    </header>

    <form method="POST" action="{{ route('login.submit') }}" class="carte connexion pile">
        @csrf
        <div>
            <label for="password" class="champ-nom">Mot de passe</label>
            <input
                id="password"
                type="password"
                name="password"
                required
                autofocus
                autocomplete="current-password"
                placeholder="Mot de passe d'accès"
            >
        </div>

        @if(session('success'))
            <div class="alerte alerte-ok">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="alerte alerte-err">{{ $errors->first() }}</div>
        @endif

        <button type="submit" class="btn btn-principal" style="width: 100%; min-height: 48px;">
            Entrer
        </button>
    </form>
</body>
</html>
