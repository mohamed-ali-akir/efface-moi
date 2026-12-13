<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use App\Services\SecurityLog;
use App\Support\CsvCell;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Journal de sécurité, pour les admins : consultation (filtrable) et export CSV.
 * La consultation et l'export sont eux-mêmes journalisés.
 */
class SecurityEventController extends Controller
{
    private const COLUMNS = ['id', 'created_at', 'type', 'user_id', 'subject_type', 'subject_id', 'ip_hash', 'context'];

    public function __construct(private readonly SecurityLog $log) {}

    public function index(Request $request): JsonResponse
    {
        $events = $this->filtered($request)->latest('id')->paginate(100);
        $this->log->record(SecurityLog::EXPORTED, $request->user(), null, ['what' => 'security_log_view']);

        return response()->json([
            'data' => $events->getCollection()->map(fn (SecurityEvent $e) => $this->row($e))->values(),
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->orderBy('id');
        $this->log->record(SecurityLog::EXPORTED, $request->user(), null, ['what' => 'security_log_export']);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);
            $query->lazyById()->each(function (SecurityEvent $event) use ($out) {
                $row = $this->row($event);
                $row['context'] = json_encode($row['context'], JSON_UNESCAPED_UNICODE);
                fputcsv($out, CsvCell::row($row));
            });
            fclose($out);
        }, 'journal-securite-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return Builder<SecurityEvent> */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', 'max:40'],
            'user_id' => ['nullable', 'integer'],
            'since' => ['nullable', 'date'],
        ]);

        return SecurityEvent::query()
            ->when($data['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($data['user_id'] ?? null, fn (Builder $q, int $id) => $q->where('user_id', $id))
            ->when($data['since'] ?? null, fn (Builder $q, string $since) => $q->where('created_at', '>=', $since));
    }

    /** @return array<string, mixed> */
    private function row(SecurityEvent $event): array
    {
        return [
            'id' => $event->id,
            'created_at' => $event->created_at->toIso8601String(),
            'type' => $event->type,
            'user_id' => $event->user_id,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
            'ip_hash' => $event->ip_hash,
            'context' => $event->context,
        ];
    }
}
