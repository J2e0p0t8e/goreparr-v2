<?php

namespace App\Http\Controllers;

use App\Models\BotEvent;
use App\Services\CloudinaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BotEventController extends Controller
{
    public function index(Request $request): View
    {
        $type = $request->query('type', '');
        $search = trim((string) $request->query('q', ''));

        $query = BotEvent::latest();

        if (in_array($type, ['view_once', 'anti_delete', 'ai_reply', 'command'], true)) {
            $query->where('event_type', $type);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('sender_phone', 'like', "%{$search}%")
                    ->orWhere('sender_name', 'like', "%{$search}%")
                    ->orWhere('source_label', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('reply_text', 'like', "%{$search}%");
            });
        }

        $events = $query->paginate(25)->withQueryString();

        $counts = [
            'all' => BotEvent::count(),
            'view_once' => BotEvent::where('event_type', 'view_once')->count(),
            'anti_delete' => BotEvent::where('event_type', 'anti_delete')->count(),
            'ai_reply' => BotEvent::where('event_type', 'ai_reply')->count(),
        ];

        return view('events.index', compact('events', 'type', 'search', 'counts'));
    }

    public function media(BotEvent $event): StreamedResponse|RedirectResponse
    {
        if ($event->media_url) {
            return redirect()->away($event->media_url);
        }

        abort_unless(
            $event->media_path && Storage::disk('local')->exists($event->media_path),
            404,
            'Média non disponible.'
        );

        return Storage::disk('local')->response(
            $event->media_path,
            null,
            ['Content-Type' => $event->media_mime ?: 'application/octet-stream']
        );
    }

    public function destroy(BotEvent $event, CloudinaryService $cloudinary): RedirectResponse
    {
        if ($event->cloudinary_public_id) {
            $cloudinary->deleteAsset($event->cloudinary_public_id, $event->cloudinary_resource_type);
        }
        if ($event->media_path && Storage::disk('local')->exists($event->media_path)) {
            Storage::disk('local')->delete($event->media_path);
        }
        $event->delete();

        return back()->with('success', 'Événement supprimé.');
    }

    public function purge(Request $request, CloudinaryService $cloudinary): RedirectResponse
    {
        $type = $request->input('type');
        $query = BotEvent::query();

        if (in_array($type, ['view_once', 'anti_delete', 'ai_reply', 'command'], true)) {
            $query->where('event_type', $type);
        }

        foreach ($query->get(['media_path', 'cloudinary_public_id', 'cloudinary_resource_type']) as $row) {
            if ($row->cloudinary_public_id) {
                $cloudinary->deleteAsset($row->cloudinary_public_id, $row->cloudinary_resource_type);
            }
            if ($row->media_path && Storage::disk('local')->exists($row->media_path)) {
                Storage::disk('local')->delete($row->media_path);
            }
        }

        $deleted = $query->delete();

        return back()->with('success', "{$deleted} événement(s) purgé(s).");
    }
}
