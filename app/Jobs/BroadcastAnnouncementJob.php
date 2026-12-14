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

class BroadcastAnnouncementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<int, int>|null  $userIds
     * @param  array{
     *   category: string,
     *   title: string,
     *   short_description: string,
     *   full_message: string,
     *   sender_office: string,
     *   action_label: ?string,
     *   action_route: ?string,
     * }  $payload
     */
    public function __construct(
        public readonly ?array $userIds,
        public readonly ?int $facultyId,
        public readonly array $payload,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $targetQuery = User::query()
            ->select(['users.id'])
            ->whereHas('role', fn (Builder $q) => $q->where('name', 'student'));

        if (! empty($this->userIds)) {
            $targetQuery->whereIn('users.id', $this->userIds);
        } elseif ($this->facultyId !== null) {
            $targetQuery->whereHas('applications', fn (Builder $q) => $q->where('faculty_id', $this->facultyId));
        }

        $now = now();

        // Chunk by 500 so each INSERT stays well below PostgreSQL's 65,535 bind parameter limit (500 * 12 = 6,000)
        $targetQuery->chunkById(500, function ($users) use ($now): void {
            $rows = [];
            foreach ($users as $user) {
                $rows[] = [
                    'user_id' => $user->id,
                    'application_id' => null,
                    'category' => $this->payload['category'],
                    'title' => $this->payload['title'],
                    'short_description' => $this->payload['short_description'],
                    'full_message' => $this->payload['full_message'],
                    'sender_office' => $this->payload['sender_office'],
                    'action_label' => $this->payload['action_label'],
                    'action_route' => $this->payload['action_route'],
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
