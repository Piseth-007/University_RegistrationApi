<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ExaminationAssignment;
use App\Models\PortalNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NotificationService
{
    public function notifyApplicationSubmitted(Application $application, bool $isResubmission = false): void
    {
        $application->loadMissing(['user', 'personalInfo', 'faculty', 'major']);

        $studentName = $application->personalInfo?->full_name_english
            ?: $application->user?->name
            ?: 'Applicant';
        $ref = $application->reference_number;
        $majorName = $application->major?->name ?? 'your selected program';

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => $isResubmission
                ? 'Your corrected application has been resubmitted.'
                : 'Your application has been successfully submitted.',
            'short_description' => $isResubmission
                ? "Your updated dossier ({$ref}) has been resubmitted for officer review."
                : "Your admission dossier ({$ref}) has been received and queued for review.",
            'full_message' => $isResubmission
                ? "Dear {$studentName}, your corrected admission application ({$ref}) for {$majorName} has been received and returned to the review queue."
                : "Dear {$studentName}, your online admission application ({$ref}) for {$majorName} ({$application->academic_year}) has been officially submitted. Admissions officers will review your information and documents shortly.",
            'sender_office' => 'Office of Admissions & Academic Records',
            'action_label' => 'Track Application Status',
            'action_route' => '/application-status',
        ]);

        // Notify relevant officers (staff assigned to this faculty or unassigned staff + admins)
        $officers = User::query()
            ->whereHas('role', fn (Builder $q) => $q->whereIn('name', ['admin', 'staff']))
            ->where(function (Builder $q) use ($application) {
                $q->whereHas('role', fn (Builder $rq) => $rq->where('name', 'admin'))
                    ->orWhereNull('faculty_id');

                if ($application->faculty_id !== null) {
                    $q->orWhere('faculty_id', $application->faculty_id);
                }
            })
            ->get(['id']);

        $now = now();
        $rows = $officers->map(fn (User $officer) => [
            'user_id' => $officer->id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => $isResubmission
                ? "Application {$ref} has been resubmitted."
                : "New application {$ref} submitted for review.",
            'short_description' => "{$studentName} submitted an application for {$majorName}.",
            'full_message' => $isResubmission
                ? "Applicant {$studentName} has updated and resubmitted application {$ref} for {$majorName}. Please review the updated information and documents."
                : "Applicant {$studentName} has submitted a new application ({$ref}) for {$majorName}. It is now ready for review in the applications queue.",
            'sender_office' => 'University Registration System',
            'action_label' => 'Review Application',
            'action_route' => '/officer-applications',
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        if (! empty($rows)) {
            PortalNotification::insert($rows);
        }
    }

    public function notifyApplicationUnderReview(Application $application): void
    {
        $ref = $application->reference_number;

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => 'Your application is now under review.',
            'short_description' => "An Admission Officer has started reviewing application {$ref}.",
            'full_message' => "Your admission application ({$ref}) is currently under review by the Office of Admissions. We will notify you once the review is complete or if any additional information is required.",
            'sender_office' => 'Office of Admissions & Academic Records',
            'action_label' => 'View Application Status',
            'action_route' => '/application-status',
        ]);
    }

    public function notifyCorrectionRequested(Application $application): void
    {
        $ref = $application->reference_number;
        $reason = $application->correction_reason ?: 'Please review officer feedback and update your application.';
        $deadlineNote = $application->correction_deadline
            ? ' Please submit your corrections by '.$application->correction_deadline->toDateString().'.'
            : '';

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => 'Action required: corrections requested for your application.',
            'short_description' => $reason,
            'full_message' => "An Admission Officer has requested corrections for application {$ref}: {$reason}{$deadlineNote}",
            'sender_office' => 'Office of Admissions & Academic Records',
            'action_label' => 'Update Application',
            'action_route' => '/application-status',
        ]);
    }

    public function notifyAdmissionDecision(Application $application): void
    {
        $application->loadMissing(['user', 'personalInfo', 'examinationAssignment.examination']);

        $ref = $application->reference_number;
        $isApproved = $application->status === Application::STATUS_APPROVED;
        $feedback = $application->officer_feedback;
        $examCode = $application->exam_code;
        $assignment = $application->examinationAssignment;
        $exam = $assignment?->examination;

        $examDetailsText = '';
        if ($isApproved && $examCode) {
            $examDetailsText = " Your Official Exam Code is {$examCode}.";
            if ($exam) {
                $room = $assignment->room_number ?: $exam->room_number;
                $date = $exam->exam_date?->toDateString() ?? 'TBA';
                $examDetailsText .= " Exam Schedule: {$date} ({$exam->start_time} - {$exam->end_time}) at {$exam->center_name}, {$exam->building}, {$room}, Seat {$assignment->seat_number}.";
            }
        }

        $fullMessage = $feedback
            ? "{$feedback}{$examDetailsText}"
            : ($isApproved
                ? "Your admission application ({$ref}) has been officially approved.{$examDetailsText} Present your Exam Pass & Exam Code on examination day."
                : "Your admission application ({$ref}) has been reviewed and was not approved for this intake. Please contact the Office of Admissions if you have any questions.");

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_RESULTS,
            'title' => $isApproved
                ? ($examCode
                    ? "Application Approved — Exam Code: {$examCode}"
                    : 'Congratulations! Your admission application has been approved.')
                : 'Admission decision update for your application.',
            'short_description' => $isApproved
                ? ($examCode
                    ? "Application {$ref} approved. Your Exam Code is {$examCode}."
                    : "Application {$ref} has been officially approved by the Office of Admissions.")
                : "Application {$ref} was not approved for this intake.",
            'full_message' => $fullMessage,
            'sender_office' => 'Office of Admissions & Academic Records',
            'action_label' => $isApproved ? 'View Exam Code & Pass' : 'View Application Status',
            'action_route' => '/apply',
        ]);

        $recipientEmail = $application->personalInfo?->email ?: $application->user?->email;
        if ($isApproved && $recipientEmail) {
            try {
                $studentName = $application->personalInfo?->full_name_english
                    ?: $application->user?->name
                    ?: 'Applicant';
                Mail::raw(
                    "Dear {$studentName},\n\n{$fullMessage}\n\nOffice of Admissions",
                    function ($message) use ($recipientEmail, $ref, $examCode) {
                        $subject = $examCode
                            ? "Application Approved ({$ref}) — Exam Code {$examCode}"
                            : "Application Approved ({$ref})";
                        $message->to($recipientEmail)->subject($subject);
                    }
                );
            } catch (Throwable) {
                // Best-effort email delivery (logged via MAIL_MAILER=log in local dev)
            }
        }
    }

    public function notifyDocumentVerified(ApplicationDocument $document): void
    {
        $document->loadMissing('application');
        $application = $document->application;

        if (! $application) {
            return;
        }

        $docLabel = $document->typeLabel();
        $ref = $application->reference_number;

        if ($document->status === ApplicationDocument::STATUS_VERIFIED) {
            $title = "Your {$docLabel} has been verified.";
            $short = "Your uploaded {$docLabel} for application {$ref} passed verification.";
            $full = "The Document Verification Unit has verified your uploaded {$docLabel} ({$document->original_name}) for application {$ref}.";
            $actionLabel = 'View Documents';
        } else {
            $reason = $document->rejection_reason ?: 'Please upload a clearer or valid replacement document.';
            $title = $document->status === ApplicationDocument::STATUS_NEEDS_REPLACEMENT
                ? "Replacement requested for your {$docLabel}."
                : "Your {$docLabel} was rejected.";
            $short = $reason;
            $full = "During verification for application {$ref}, your {$docLabel} ({$document->original_name}) requires attention: {$reason}";
            $actionLabel = 'Update Uploaded Documents';
        }

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_DOCUMENTS,
            'title' => $title,
            'short_description' => $short,
            'full_message' => $full,
            'sender_office' => 'Document Verification Unit — Registrar Office',
            'action_label' => $actionLabel,
            'action_route' => '/documents',
        ]);
    }

    public function notifyExaminationScheduled(ExaminationAssignment $assignment): void
    {
        $assignment->loadMissing(['examination', 'application']);
        $exam = $assignment->examination;
        $application = $assignment->application;

        if (! $exam || ! $application) {
            return;
        }

        $room = $assignment->room_number ?: $exam->room_number;
        $date = $exam->exam_date?->toDateString() ?? 'TBA';

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_EXAMINATION,
            'title' => 'Your examination schedule is now available.',
            'short_description' => "Assigned to {$exam->building}, {$room}, {$assignment->seat_number} on {$date}.",
            'full_message' => "You have been scheduled for {$exam->name} on {$date} ({$exam->start_time} - {$exam->end_time}) at {$exam->center_name}, {$exam->building}, {$room}, {$assignment->seat_number}. Please download and print your Examination Admission Card before examination day.",
            'sender_office' => 'University Entrance Examination Board',
            'action_label' => 'View Examination Schedule',
            'action_route' => '/examination',
        ]);
    }

    public function notifyExaminationResultsPublished(ExaminationAssignment $assignment): void
    {
        $assignment->loadMissing(['examination', 'application']);
        $exam = $assignment->examination;
        $application = $assignment->application;

        if (! $exam || ! $application) {
            return;
        }

        PortalNotification::create([
            'user_id' => $application->user_id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_RESULTS,
            'title' => 'Your examination results have been published.',
            'short_description' => "Official scores and admission decision for {$exam->name} are now available.",
            'full_message' => "Official entrance examination scores ({$assignment->overall_grade}, {$assignment->percentage}%) and your admission decision ({$assignment->resultStatusLabel()}) for {$exam->name} have been published on the Student Portal.",
            'sender_office' => 'Academic Senate & Examination Committee',
            'action_label' => 'View Examination Results',
            'action_route' => '/examination-results',
        ]);
    }
}
