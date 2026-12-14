<?php

namespace App\Jobs;

use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\PortalNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotifyExamResultsPublishedJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<int, int>  $assignmentIds
     */
    public function __construct(
        public readonly int $examinationId,
        public readonly array $assignmentIds,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        if ($this->assignmentIds === []) {
            return;
        }

        $exam = Examination::find($this->examinationId);
        if (! $exam) {
            return;
        }

        $now = now();

        foreach (array_chunk($this->assignmentIds, 500) as $idChunk) {
            $assignments = ExaminationAssignment::query()
                ->whereIn('id', $idChunk)
                ->with('application:id,user_id')
                ->get(['id', 'application_id', 'overall_grade', 'percentage', 'result_status']);

            $rows = [];
            foreach ($assignments as $assignment) {
                $application = $assignment->application;
                if (! $application) {
                    continue;
                }

                $rows[] = [
                    'user_id' => $application->user_id,
                    'application_id' => $application->id,
                    'category' => PortalNotification::CATEGORY_RESULTS,
                    'title' => 'Your examination results have been published.',
                    'short_description' => "Official scores and admission decision for {$exam->name} are now available.",
                    'full_message' => "Official entrance examination scores ({$assignment->overall_grade}, {$assignment->percentage}%) and your admission decision ({$assignment->resultStatusLabel()}) for {$exam->name} have been published on the Student Portal.",
                    'sender_office' => 'Academic Senate & Examination Committee',
                    'action_label' => 'View Examination Results',
                    'action_route' => '/examination-results',
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                PortalNotification::insert($rows);
            }
        }
    }
}
