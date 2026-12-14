<?php

namespace App\Http\Controllers;

use App\Models\ScheduledTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SchedulerController extends Controller
{
    public function index(): View
    {
        $tasks = ScheduledTask::orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('run_at')
            ->limit(100)
            ->get();

        return view('scheduler.index', compact('tasks'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:message,status'],
            'target_phone' => ['nullable', 'string', 'max:60'],
            'run_at' => ['required', 'date'],
            'payload_text' => ['required', 'string', 'max:4000'],
        ]);

        $runAt = Carbon::parse($validated['run_at']);
        if ($runAt->isPast()) {
            return back()->withErrors(['run_at' => 'La date/heure choisie est déjà passée.'])->withInput();
        }

        $targetJid = null;
        if ($validated['type'] === 'message') {
            $digits = preg_replace('/\D+/', '', (string) ($validated['target_phone'] ?? ''));
            if (strlen($digits) < 6) {
                return back()->withErrors(['target_phone' => 'Numéro destinataire invalide pour un message programmé.'])->withInput();
            }
            $targetJid = $digits . '@s.whatsapp.net';
        }

        ScheduledTask::create([
            'type' => $validated['type'],
            'target_jid' => $targetJid,
            'schedule_label' => $runAt->format('d/m/Y H:i'),
            'run_at' => $runAt,
            'payload_text' => $validated['payload_text'],
            'status' => 'pending',
        ]);

        return back()->with('success', 'Tâche WhatsApp programmée avec succès.');
    }

    public function cancel(ScheduledTask $task): RedirectResponse
    {
        if ($task->status === 'pending') {
            $task->update(['status' => 'cancelled']);
        }

        return back()->with('success', "Tâche #{$task->id} annulée.");
    }

    public function destroy(ScheduledTask $task): RedirectResponse
    {
        $task->delete();

        return back()->with('success', 'Tâche supprimée.');
    }
}
