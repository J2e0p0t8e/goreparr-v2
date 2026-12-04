<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'GoRéparr V2 — Stock & Bot WhatsApp' }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: '#0B253A',
                        tealbrand: '#0D7A6F',
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen antialiased">
    <nav class="bg-navy text-white border-b border-slate-800 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <div class="flex items-center gap-6">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 font-bold tracking-tight text-lg">
                        <span class="w-8 h-8 rounded-lg bg-tealbrand flex items-center justify-center text-white text-sm font-extrabold">GR</span>
                        <span>GoRéparr <span class="text-emerald-400 font-semibold">V2</span></span>
                    </a>
                    <div class="hidden md:flex items-center gap-1 text-sm">
                        <a href="{{ route('dashboard') }}" class="px-3 py-1.5 rounded-md {{ request()->routeIs('dashboard') ? 'bg-white/15 text-white font-medium' : 'text-slate-300 hover:text-white hover:bg-white/10' }}">Tour de Contrôle</a>
                        <a href="{{ route('products.index') }}" class="px-3 py-1.5 rounded-md {{ request()->routeIs('products.*') ? 'bg-white/15 text-white font-medium' : 'text-slate-300 hover:text-white hover:bg-white/10' }}">Stock & Pièces</a>
                        <a href="{{ route('wholesalers.index') }}" class="px-3 py-1.5 rounded-md {{ request()->routeIs('wholesalers.*') ? 'bg-white/15 text-white font-medium' : 'text-slate-300 hover:text-white hover:bg-white/10' }}">Grossistes (6 Zones)</a>
                        <a href="{{ route('inquiries.index') }}" class="px-3 py-1.5 rounded-md {{ request()->routeIs('inquiries.*') ? 'bg-white/15 text-white font-medium' : 'text-slate-300 hover:text-white hover:bg-white/10' }}">Journal WhatsApp</a>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 text-xs">
                    <span class="hidden lg:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/10 text-slate-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        Auto-Ping Render actif
                    </span>
                    <a href="{{ route('guide.pdf') }}" class="px-2.5 py-1 rounded bg-tealbrand hover:bg-teal-700 text-white font-medium">Guide PDF</a>
                    <a href="{{ route('health') }}" target="_blank" class="px-2.5 py-1 rounded bg-white/10 hover:bg-white/20 text-slate-200">/health</a>
                    <form method="POST" action="{{ route('logout') }}" class="inline">
                        @csrf
                        <button type="submit" class="px-2.5 py-1 rounded bg-rose-600/90 hover:bg-rose-600 text-white font-medium">Verrouiller</button>
                    </form>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @if(session('success'))
            <div class="mb-5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 text-sm flex items-center justify-between">
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('warning'))
            <div class="mb-5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 text-sm">
                {{ session('warning') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-5 rounded-lg bg-rose-50 border border-rose-200 text-rose-900 px-4 py-3 text-sm">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
