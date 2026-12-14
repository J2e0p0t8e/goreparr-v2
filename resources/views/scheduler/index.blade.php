@extends('layouts.app')

@section('content')
<div class="vue-tete">
    <div>
        <h2><span class="mot-braise">Planificateur</span> WhatsApp</h2>
        <p class="aide">Messages privés et statuts programmés (exécutés automatiquement par Baileys).</p>
    </div>
</div>

<div class="carte pile-sm">
    <h3>+ Programmer un envoi</h3>
    <form method="POST" action="{{ route('scheduler.store') }}" class="pile-sm">
        @csrf
        <div class="grille-3" style="gap: 10px;">
            <div>
                <label class="champ-nom">Type</label>
                <select name="type">
                    <option value="message">Message privé</option>
                    <option value="status">Statut WhatsApp</option>
                </select>
            </div>
            <div>
                <label class="champ-nom">Numéro (si message privé)</label>
                <input type="text" name="target_phone" placeholder="22960698085" class="mono">
            </div>
            <div>
                <label class="champ-nom">Date &amp; heure</label>
                <input type="datetime-local" name="run_at" required>
            </div>
        </div>
        <div class="ligne">
            <input type="text" name="payload_text" placeholder="Contenu du message ou statut..." required style="flex: 1;">
            <button type="submit" class="btn btn-principal">Programmer</button>
        </div>
    </form>
</div>

<div class="carte">
    <div class="tableau-wrap">
        <table class="journal">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>Cible</th>
                    <th>Prévu pour</th>
                    <th>Contenu</th>
                    <th>Statut</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tasks as $task)
                    <tr>
                        <td class="mono">#{{ $task->id }}</td>
                        <td>{{ $task->type === 'status' ? 'Statut' : 'Message' }}</td>
                        <td class="mono">{{ $task->target_jid ?: 'Contacts' }}</td>
                        <td>{{ $task->schedule_label }}</td>
                        <td style="max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            {{ $task->payload_text ?: ($task->media_type ? "[Média: {$task->media_type}]" : '·') }}
                        </td>
                        <td>
                            @if($task->status === 'pending')
                                <span class="pastille pastille-eclat">En attente</span>
                            @elseif($task->status === 'sent')
                                <span class="pastille pastille-ok">Envoyé</span>
                            @elseif($task->status === 'failed')
                                <span class="pastille pastille-braise" title="{{ $task->last_error }}">Échec</span>
                            @else
                                <span class="pastille">Annulé</span>
                            @endif
                        </td>
                        <td style="text-align: right;">
                            <div class="ligne" style="justify-content: flex-end;">
                                @if($task->status === 'pending')
                                    <form method="POST" action="{{ route('scheduler.cancel', $task) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-discret btn-mini">Annuler</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('scheduler.destroy', $task) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-mini">Supprimer</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="aide" style="text-align: center; padding: 18px;">Aucune tâche programmée.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
