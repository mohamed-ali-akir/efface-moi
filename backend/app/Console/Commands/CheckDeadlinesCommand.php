<?php

namespace App\Console\Commands;

use App\Enums\EventType;
use App\Enums\RequestStatus;
use App\Models\ErasureRequest;
use App\Notifications\DeadlinePassed;
use App\Notifications\ReceptionDateMissing;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Exécutée chaque jour (routes/console.php) : les demandes "sent" ou "extended"
 * dont l'échéance est dépassée passent en "overdue", et l'utilisateur est prévenu.
 * Un courrier sans date de réception n'a pas d'échéance : l'utilisateur reçoit un seul rappel pour la saisir.
 */
#[Signature('requests:check-deadlines')]
#[Description('Passe en "délai dépassé" les demandes sans réponse après l\'échéance légale')]
class CheckDeadlinesCommand extends Command
{
    /** Délai après l'envoi d'un courrier avant de rappeler de saisir l'accusé de réception. */
    public const RECEPTION_REMINDER_DAYS = 10;

    public function handle(): int
    {
        $count = 0;

        // lazyById : charge les demandes par paquets, sans tout mettre en mémoire.
        ErasureRequest::query()->pastDue()->with('user', 'organization')->lazyById()
            ->each(function (ErasureRequest $request) use (&$count) {
                $request->transitionTo(RequestStatus::Overdue, [], ['due_at' => $request->due_at->toIso8601String()]);
                if ($request->user->isActive()) {
                    $request->user->notify(new DeadlinePassed($request));
                }
                $count++;
            });

        $reminders = 0;
        ErasureRequest::query()->missingReceptionDate(self::RECEPTION_REMINDER_DAYS)
            ->whereDoesntHave('events', fn ($q) => $q->where('type', EventType::ReceptionReminder))
            ->with('user', 'organization')->lazyById()
            ->each(function (ErasureRequest $request) use (&$reminders) {
                $request->recordEvent(EventType::ReceptionReminder);
                if ($request->user->isActive()) {
                    $request->user->notify(new ReceptionDateMissing($request));
                }
                $reminders++;
            });

        // Pas de donnée personnelle dans la sortie (elle finit dans les logs du cron).
        $this->info("{$count} demande(s) passée(s) en délai dépassé, {$reminders} rappel(s) de date de réception.");

        return self::SUCCESS;
    }
}
