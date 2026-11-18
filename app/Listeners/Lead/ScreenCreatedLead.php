<?php

declare(strict_types=1);

namespace App\Listeners\Lead;

use App\Events\Lead\LeadCreated;
use App\Services\LeadScreeningService;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * FB-033: Prueft jeden neuen Lead in der Warteschlange.
 *
 * Bewusst nicht im Request: Die Pruefung soll die oeffentliche Strecke nicht
 * aufhalten -- der Endkunde hat seine Anfrage abgeschickt, alles Weitere ist
 * nicht sein Problem. Faellt die Warteschlange aus, bleibt der Lead in `neu`
 * liegen und wird nachgeholt, statt verloren zu gehen.
 *
 * Duenner Aufruf: die Entscheidung steht im LeadScreeningService.
 *
 * **Erst nach dem Commit eingereiht** (`ShouldQueueAfterCommit`).
 * LeadCreated wird in CreateLeadFromSession innerhalb der anlegenden
 * Transaktion ausgeloest. Ohne diese Zusage landete der Job sofort in Redis,
 * der Worker zog ihn, bevor der Lead sichtbar war, und scheiterte mit
 * ModelNotFoundException -- so blieben Lead 2089 (17.10.) und Lead 2688
 * (05.11.) ungeprueft in `neu` liegen, beide Male in derselben Sekunde
 * gescheitert, in der sie angelegt wurden (Ticket #5).
 *
 * **Drei Versuche mit Abstand** statt des einen aus dem Supervisor: Die
 * Pruefung ist wiederholbar (LeadScreeningService::screen() uebergeht jeden
 * Lead, der nicht mehr in `neu` steht), ein zweiter Anlauf kann also nichts
 * doppelt tun. Am Geld haengt hier nichts -- `tries=1` bleibt die Vorgabe
 * fuer alle anderen Jobs.
 */
class ScreenCreatedLead implements ShouldQueueAfterCommit
{
    /** Versuche, bevor der Job in `failed_jobs` landet. */
    public int $tries = 3;

    /**
     * Sekunden bis zum zweiten und dritten Versuch.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120];

    public function __construct(private readonly LeadScreeningService $screening) {}

    public function handle(LeadCreated $event): void
    {
        $this->screening->screen($event->lead);
    }
}
