<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — GoRéparr V2</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#0B253A] min-h-screen flex items-center justify-center p-4 antialiased">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 p-8 space-y-6">
        <div class="text-center space-y-2">
            <div class="inline-flex w-12 h-12 rounded-xl bg-[#0D7A6F] text-white font-extrabold text-lg items-center justify-center shadow">
                GR
            </div>
            <h1 class="text-xl font-bold text-[#0B253A]">GoRéparr V2 — Tour de Contrôle</h1>
            <p class="text-xs text-slate-500">Accès protégé · Gestion de Stock &amp; Bot WhatsApp</p>
        </div>

        @if(session('success'))
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 px-3.5 py-2.5 text-xs">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-lg bg-rose-50 border border-rose-200 text-rose-900 px-3.5 py-2.5 text-xs">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.submit') }}" class="space-y-4">
            @csrf
            <div>
                <label for="password" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Mot de passe administrateur
                </label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autofocus
                    autocomplete="current-password"
                    placeholder="Entrez le mot de passe d'accès"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#0D7A6F]"
                >
            </div>
            <button
                type="submit"
                class="w-full py-2.5 px-4 rounded-lg bg-[#0D7A6F] hover:bg-teal-800 text-white font-semibold text-sm shadow-sm transition"
            >
                Accéder au tableau de bord
            </button>
        </form>
    </div>
</body>
</html>
