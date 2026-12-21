<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Document\UploadDocumentRequest;
use App\Models\Application;
use App\Models\ApplicationDocument;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationDocumentController extends Controller
{
    public function index(Request $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $application->load(['personalInfo', 'academicBackground', 'documents.verifier:id,name', 'documents.histories.actor:id,name']);

        return response()->json([
            'message' => 'Application documents retrieved successfully.',
            'data' => [
                'documents' => $application->documents->map(fn (ApplicationDocument $doc) => $this->formatDocument($doc))->values(),
                'slots' => $this->buildSlots($application),
                'progress' => $application->getStepProgress(),
            ],
        ]);
    }

    public function store(UploadDocumentRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $documentType = $request->validated('document_type');
        $isStandardSlot = in_array($documentType, ApplicationDocument::SINGLETON_TYPES, true);

        $existing = $isStandardSlot
            ? $application->documents()->where('document_type', $documentType)->first()
            : null;

        $canReplaceFlagged = $existing && in_array($existing->status, [
            ApplicationDocument::STATUS_REJECTED,
            ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
        ], true);

        if (! $application->isEditable() && ! $canReplaceFlagged) {
            return response()->json([
                'message' => "Documents cannot be uploaded while the application status is '{$application->statusLabel()}'.",
            ], 422);
        }

        $file = $request->file('file');
        $disk = (string) config('filesystems.documents_disk', 'local');
        $storedPath = $file->store("applications/{$application->id}/documents", $disk);
        $oldFilePath = $existing?->file_path;
        $oldDisk = $existing?->disk ?? $disk;

        $document = DB::transaction(function () use ($request, $application, $existing, $documentType, $file, $disk, $storedPath) {
            $previousStatus = $existing?->status;

            if ($existing) {
                $existing->update([
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $storedPath,
                    'disk' => $disk,
                    'mime_type' => $file->getClientMimeType() ?: $file->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $file->getSize(),
                    'status' => ApplicationDocument::STATUS_PENDING,
                    'review_note' => null,
                    'rejection_reason' => null,
                    'verified_by' => null,
                    'verified_at' => null,
                ]);
                $doc = $existing->refresh();
                $action = 'Document replaced by applicant';
                $comment = 'Replacement file uploaded and queued for verification.';
            } else {
                $doc = $application->documents()->create([
                    'document_type' => $documentType,
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $storedPath,
                    'disk' => $disk,
                    'mime_type' => $file->getClientMimeType() ?: $file->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $file->getSize(),
                    'status' => ApplicationDocument::STATUS_PENDING,
                ]);
                $action = 'Document uploaded by applicant';
                $comment = 'Queued for verification.';
            }

            $doc->histories()->create([
                'action' => $action,
                'previous_status' => $previousStatus,
                'new_status' => ApplicationDocument::STATUS_PENDING,
                'actor_id' => $request->user()->id,
                'comment' => $comment,
            ]);

            if ($documentType === ApplicationDocument::TYPE_PAYMENT_RECEIPT && $application->payment_reference) {
                $application->update([
                    'payment_status' => Application::PAYMENT_SUBMITTED,
                    'payment_submitted_at' => $application->payment_submitted_at ?? now(),
                ]);
            }

            return $doc;
        });

        if ($oldFilePath && $oldFilePath !== $storedPath && Storage::disk($oldDisk)->exists($oldFilePath)) {
            Storage::disk($oldDisk)->delete($oldFilePath);
        }

        $document->load(['verifier:id,name', 'histories.actor:id,name']);
        $application->load(['personalInfo', 'academicBackground', 'documents']);

        return response()->json([
            'message' => $existing ? 'Document replaced successfully.' : 'Document uploaded successfully.',
            'data' => $this->formatDocument($document),
            'progress' => $application->getStepProgress(),
        ], $existing ? 200 : 201);
    }

    public function download(Request $request, Application $application, ApplicationDocument $document): StreamedResponse|JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ((int) $document->application_id !== (int) $application->id) {
            return response()->json([
                'message' => 'The requested document does not belong to this application.',
            ], 404);
        }

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($document->disk);

        if (! $storage->exists($document->file_path)) {
            return response()->json([
                'message' => 'The document file could not be found in storage.',
            ], 404);
        }

        return $storage->download($document->file_path, $document->original_name);
    }

    public function destroy(Request $request, Application $application, ApplicationDocument $document): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ((int) $document->application_id !== (int) $application->id) {
            return response()->json([
                'message' => 'The requested document does not belong to this application.',
            ], 404);
        }

        if (! $application->isEditable()) {
            return response()->json([
                'message' => "Documents cannot be deleted while the application status is '{$application->statusLabel()}'.",
            ], 422);
        }

        if ($document->status === ApplicationDocument::STATUS_VERIFIED) {
            return response()->json([
                'message' => 'Verified documents cannot be deleted.',
            ], 422);
        }

        $filePath = $document->file_path;
        $disk = $document->disk;

        $document->delete();

        if ($filePath && Storage::disk($disk)->exists($filePath)) {
            Storage::disk($disk)->delete($filePath);
        }

        $application->load(['personalInfo', 'academicBackground', 'documents']);

        return response()->json([
            'message' => 'Document deleted successfully.',
            'progress' => $application->getStepProgress(),
        ]);
    }

    private function ensureOwner(Request $request, Application $application): ?JsonResponse
    {
        if ((int) $application->user_id !== (int) $request->user()->id) {
            return response()->json([
                'message' => 'You are not authorized to access this application.',
            ], 403);
        }

        return null;
    }

    private function buildSlots(Application $application): array
    {
        $byType = $application->documents->keyBy('document_type');
        $slots = [];

        foreach (ApplicationDocument::STANDARD_TYPES as $type) {
            $definition = ApplicationDocument::slotDefinitions()[$type];
            $doc = $byType->get($type);

            $slots[] = [
                'document_type' => $type,
                'title' => $definition['title'],
                'required' => $definition['required'],
                'accepted_mimes' => $definition['accepted_mimes'],
                'max_size_kb' => $definition['max_size_kb'],
                'uploaded' => $doc !== null,
                'status' => $doc ? $doc->status : 'missing',
                'status_label' => $doc ? $doc->statusLabel() : 'Missing',
                'document' => $doc ? $this->formatDocument($doc) : null,
            ];
        }

        return $slots;
    }

    private function formatDocument(ApplicationDocument $document): array
    {
        $payload = $document->toArray();
        $payload['type_label'] = $document->typeLabel();
        $payload['status_label'] = $document->statusLabel();
        $payload['formatted_file_size'] = $document->formattedFileSize();

        return $payload;
    }
}
