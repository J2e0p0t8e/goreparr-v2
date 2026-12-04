@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-navy">Journal des Demandes WhatsApp & Mouvements de Stock</h1>
        <p class="text-sm text-slate-600">Historique en temps réel des requêtes clients et de la traçabilité des quantités.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 font-semibold text-navy text-sm">Requêtes WhatsApp récentes</div>
            <div class="divide-y divide-slate-100">
                @forelse($inquiries as $inq)
                    <div class="p-4 space-y-1.5 text-sm">
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <span class="font-mono font-medium text-slate-700">{{ $inq->phone_wa }} {{ $inq->sender_name ? "({$inq->sender_name})" : '' }}</span>
                            <span>{{ $inq->created_at->format('d/m/Y H:i:s') }} · {{ $inq->response_time_ms }}ms</span>
                        </div>
                        <div class="font-semibold text-navy">Client : « {{ $inq->query_text }} »</div>
                        <div class="text-xs bg-slate-50 border border-slate-200 rounded-lg p-2.5 whitespace-pre-line text-slate-700">{{ $inq->reply_text }}</div>
                    </div>
                @empty
                    <div class="p-6 text-center text-sm text-slate-500">Aucune requête enregistrée.</div>
                @endforelse
            </div>
            <div class="p-4">{{ $inquiries->links() }}</div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 font-semibold text-navy text-sm">Derniers mouvements de stock</div>
            <div class="divide-y divide-slate-100">
                @forelse($movements as $mv)
                    <div class="p-3.5 text-xs space-y-1">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-navy">{{ $mv->product?->sku ?? 'Produit supprimé' }}</span>
                            <span class="px-2 py-0.5 rounded font-semibold
                                {{ $mv->type === 'in' ? 'bg-emerald-100 text-emerald-800' : ($mv->type === 'out' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-800') }}">
                                {{ strtoupper($mv->type) }} ({{ $mv->previous_qty }} → {{ $mv->new_qty }})
                            </span>
                        </div>
                        <div class="text-slate-600">{{ $mv->reason }}</div>
                        <div class="text-slate-400">{{ $mv->created_at->diffForHumans() }}</div>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-slate-500">Aucun mouvement enregistré.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
