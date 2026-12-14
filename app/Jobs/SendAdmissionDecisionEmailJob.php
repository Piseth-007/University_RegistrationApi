<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendAdmissionDecisionEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly string $recipientEmail,
        public readonly string $studentName,
        public readonly string $referenceNumber,
        public readonly ?string $examCode,
        public readonly string $fullMessage,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        try {
            $subject = $this->examCode
                ? "Application Approved ({$this->referenceNumber}) — Exam Code {$this->examCode}"
                : "Application Approved ({$this->referenceNumber})";

            Mail::raw(
                "Dear {$this->studentName},\n\n{$this->fullMessage}\n\nOffice of Admissions",
                function ($message) use ($subject): void {
                    $message->to($this->recipientEmail)->subject($subject);
                }
            );
        } catch (Throwable $e) {
            Log::warning('Failed to send admission decision email.', [
                'email' => $this->recipientEmail,
                'reference_number' => $this->referenceNumber,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
