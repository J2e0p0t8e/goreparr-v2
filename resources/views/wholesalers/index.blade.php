@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-navy">Grossistes Partenaires (6 Micro-Zones Grand Nokoué)</h1>
        <p class="text-sm text-slate-600">Réseau d'approvisionnement pour le retrait de pièces par QR Code & OTP.</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 class="font-semibold text-navy text-sm mb-3">+ Ajouter un grossiste partenaire</h2>
        <form method="POST" action="{{ route('wholesalers.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
            @csrf
            <input type="text" name="business_name" placeholder="Raison sociale" class="rounded-lg border border-slate-300 px-3 py-2" required>
            <select name="sector_zone" class="rounded-lg border border-slate-300 px-3 py-2" required>
                @foreach(config('goreparr.micro_zones') as $zone)
                    <option value="{{ $zone }}">{{ $zone }}</option>
                @endforeach
            </select>
            <input type="text" name="phone_wa" placeholder="Téléphone WhatsApp (ex: 22997000000)" class="rounded-lg border border-slate-300 px-3 py-2">
            <input type="text" name="gps_coords" placeholder="GPS (lat,lng)" class="rounded-lg border border-slate-300 px-3 py-2">
            <input type="text" name="scanner_pin" placeholder="PIN Scanner comptoir" class="rounded-lg border border-slate-300 px-3 py-2">
            <button type="submit" class="px-4 py-2 rounded-lg bg-tealbrand hover:bg-teal-800 text-white font-medium">Ajouter Grossiste</button>
        </form>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($wholesalers as $w)
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex flex-col justify-between gap-3">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-teal-50 text-tealbrand">{{ $w->sector_zone }}</span>
                        <span class="text-xs text-slate-500">{{ $w->products_count }} produit(s)</span>
                    </div>
                    <h3 class="mt-2 font-bold text-navy">{{ $w->business_name }}</h3>
                    <div class="mt-1 text-xs text-slate-600 space-y-0.5">
                        <div>WhatsApp : <span class="font-mono">{{ $w->phone_wa ?: '—' }}</span></div>
                        <div>GPS : <span class="font-mono">{{ $w->gps_coords ?: '—' }}</span></div>
                        <div>Remise arrière : {{ number_format($w->discount_rate * 100, 0) }}%</div>
                    </div>
                </div>
                <div class="flex justify-end pt-2 border-t border-slate-100">
                    <form method="POST" action="{{ route('wholesalers.destroy', $w) }}" onsubmit="return confirm('Supprimer ce grossiste et ses produits ?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-xs text-rose-600 hover:underline">Supprimer</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
