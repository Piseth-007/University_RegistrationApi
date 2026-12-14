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

class NotifyExamScheduledJob implements ShouldQueue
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

        $date = $exam->exam_date?->toDateString() ?? 'TBA';
        $now = now();

        foreach (array_chunk($this->assignmentIds, 500) as $idChunk) {
            $assignments = ExaminationAssignment::query()
                ->whereIn('id', $idChunk)
                ->with('application:id,user_id')
                ->get(['id', 'application_id', 'room_number', 'seat_number']);

            $rows = [];
            foreach ($assignments as $assignment) {
                $application = $assignment->application;
                if (! $application) {
                    continue;
                }

                $room = $assignment->room_number ?: $exam->room_number;
                $rows[] = [
                    'user_id' => $application->user_id,
                    'application_id' => $application->id,
                    'category' => PortalNotification::CATEGORY_EXAMINATION,
                    'title' => 'Your examination schedule is now available.',
                    'short_description' => "Assigned to {$exam->building}, {$room}, {$assignment->seat_number} on {$date}.",
                    'full_message' => "You have been scheduled for {$exam->name} on {$date} ({$exam->start_time} - {$exam->end_time}) at {$exam->center_name}, {$exam->building}, {$room}, {$assignment->seat_number}. Please download and print your Examination Admission Card before examination day.",
                    'sender_office' => 'University Entrance Examination Board',
                    'action_label' => 'View Examination Schedule',
                    'action_route' => '/examination',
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
