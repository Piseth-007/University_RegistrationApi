<?php

namespace App\Jobs;

use App\Models\PortalNotification;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotifyApplicationSubmittedOfficersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $applicationId,
        public readonly ?int $facultyId,
        public readonly string $referenceNumber,
        public readonly string $studentName,
        public readonly string $majorName,
        public readonly bool $isResubmission,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $now = now();

        User::query()
            ->select(['users.id'])
            ->whereHas('role', fn (Builder $q) => $q->whereIn('name', ['admin', 'staff']))
            ->where(function (Builder $q): void {
                $q->whereHas('role', fn (Builder $rq) => $rq->where('name', 'admin'))
                    ->orWhereNull('faculty_id');

                if ($this->facultyId !== null) {
                    $q->orWhere('faculty_id', $this->facultyId);
                }
            })
            ->chunkById(500, function ($officers) use ($now): void {
                $rows = [];
                foreach ($officers as $officer) {
                    $rows[] = [
                        'user_id' => $officer->id,
                        'application_id' => $this->applicationId,
                        'category' => PortalNotification::CATEGORY_ADMISSION,
                        'title' => $this->isResubmission
                            ? "Application {$this->referenceNumber} has been resubmitted."
                            : "New application {$this->referenceNumber} submitted for review.",
                        'short_description' => "{$this->studentName} submitted an application for {$this->majorName}.",
                        'full_message' => $this->isResubmission
                            ? "Applicant {$this->studentName} has updated and resubmitted application {$this->referenceNumber} for {$this->majorName}. Please review the updated information and documents."
                            : "Applicant {$this->studentName} has submitted a new application ({$this->referenceNumber}) for {$this->majorName}. It is now ready for review in the applications queue.",
                        'sender_office' => 'University Registration System',
                        'action_label' => 'Review Application',
                        'action_route' => '/officer-applications',
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows !== []) {
                    PortalNotification::insert($rows);
                }
            });
    }
}
