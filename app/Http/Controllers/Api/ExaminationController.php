<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ExaminationAssignment;
use App\Support\QuerySearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExaminationController extends Controller
{
    public function publicResults(Request $request): JsonResponse
    {
        $query = ExaminationAssignment::query()
            ->whereNotNull('published_at')
            ->with([
                'examination:id,name,academic_year,exam_date,results_published_at',
                'application:id,user_id,reference_number,academic_year,faculty_id,major_id,degree_level',
                'application.user:id,name',
                'application.personalInfo:id,application_id,full_name_english,full_name_khmer',
                'application.faculty:id,name,slug',
                'application.major:id,name,slug',
            ])
            ->latest('published_at')
            ->latest('id');

        if ($reference = trim((string) $request->query('reference_number', ''))) {
            $query->whereHas('application', fn (Builder $q) => QuerySearch::whereLike($q, 'reference_number', $reference));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('application', function (Builder $q) use ($search) {
                QuerySearch::whereLike($q, 'reference_number', $search);
                $q->orWhereHas('personalInfo', fn (Builder $pq) => QuerySearch::whereLike($pq, 'full_name_english', $search))
                    ->orWhereHas('user', fn (Builder $uq) => QuerySearch::whereLike($uq, 'name', $search));
            });
        }

        if ($academicYear = $request->query('academic_year')) {
            if ($academicYear !== 'ALL') {
                $query->whereHas('examination', fn (Builder $q) => $q->where('academic_year', $academicYear));
            }
        }

        if ($facultyParam = $request->query('faculty_id')) {
            if ($facultyParam !== 'ALL') {
                $query->whereHas('application', function (Builder $q) use ($facultyParam) {
                    if (is_numeric($facultyParam)) {
                        $q->where('faculty_id', (int) $facultyParam);
                    } else {
                        $q->whereHas('faculty', fn (Builder $fq) => $fq->where('slug', $facultyParam));
                    }
                });
            }
        }

        if ($majorParam = $request->query('major_id')) {
            if ($majorParam !== 'ALL') {
                $query->whereHas('application', function (Builder $q) use ($majorParam) {
                    if (is_numeric($majorParam)) {
                        $q->where('major_id', (int) $majorParam);
                    } else {
                        $q->whereHas('major', fn (Builder $mq) => $mq->where('slug', $majorParam));
                    }
                });
            }
        }

        if ($resultStatus = $request->query('result_status')) {
            if ($resultStatus !== 'ALL') {
                $query->where('result_status', $resultStatus);
            }
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $items = collect($paginator->items())->map(function (ExaminationAssignment $assignment) {
            $app = $assignment->application;
            $exam = $assignment->examination;

            return [
                'id' => $assignment->id,
                'reference_number' => $app?->reference_number,
                'applicant_name' => $app?->personalInfo?->full_name_english ?: $app?->user?->name,
                'applicant_name_khmer' => $app?->personalInfo?->full_name_khmer,
                'academic_year' => $exam?->academic_year ?? $app?->academic_year,
                'examination_name' => $exam?->name,
                'faculty' => $app?->faculty,
                'major' => $app?->major,
                'total_score' => $assignment->total_score,
                'max_total_score' => $assignment->max_total_score,
                'percentage' => $assignment->percentage,
                'overall_grade' => $assignment->overall_grade,
                'result_status' => $assignment->result_status,
                'result_status_label' => $assignment->resultStatusLabel(),
                'published_at' => $assignment->published_at?->toIso8601String(),
            ];
        })->values();

        return response()->json([
            'message' => 'Published examination results retrieved successfully.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ])->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }

    public function studentExamination(Request $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $application->load([
            'user:id,name,email',
            'personalInfo:id,application_id,full_name_english,full_name_khmer',
            'faculty:id,name,slug',
            'major:id,name,slug,degree_level',
            'examinationAssignment.examination',
        ]);

        $assignment = $application->examinationAssignment;

        if (! $assignment || ! $assignment->examination) {
            return response()->json([
                'message' => 'Examination schedule is not yet assigned for this application.',
                'data' => [
                    'scheduled' => false,
                    'status' => 'not_yet_scheduled',
                    'status_label' => 'Not Yet Scheduled',
                    'exam_code' => $application->exam_code,
                    'application_reference_number' => $application->reference_number,
                    'schedule' => null,
                    'admission_card' => null,
                ],
            ]);
        }

        $exam = $assignment->examination;
        $room = $assignment->room_number ?: $exam->room_number;
        $studentName = $application->personalInfo?->full_name_english ?: $application->user?->name;

        return response()->json([
            'message' => 'Examination schedule retrieved successfully.',
            'data' => [
                'scheduled' => true,
                'status' => $exam->status,
                'status_label' => $exam->statusLabel(),
                'attendance_status' => $assignment->attendance_status,
                'exam_code' => $application->exam_code,
                'application_reference_number' => $application->reference_number,
                'schedule' => [
                    'examination_id' => $exam->id,
                    'examination_name' => $exam->name,
                    'academic_year' => $exam->academic_year,
                    'exam_date' => $exam->exam_date?->toDateString(),
                    'start_time' => $exam->start_time,
                    'end_time' => $exam->end_time,
                    'session_name' => $exam->session_name,
                    'center_name' => $exam->center_name,
                    'building' => $exam->building,
                    'room_number' => $room,
                    'seat_number' => $assignment->seat_number,
                    'center_address' => $exam->center_address,
                ],
                'admission_card' => [
                    'student_name' => $studentName,
                    'student_name_khmer' => $application->personalInfo?->full_name_khmer,
                    'exam_code' => $application->exam_code,
                    'application_reference_number' => $application->reference_number,
                    'examination_center' => $exam->center_name,
                    'exam_date' => $exam->exam_date?->toDateString(),
                    'start_time' => $exam->start_time,
                    'end_time' => $exam->end_time,
                    'building' => $exam->building,
                    'room_number' => $room,
                    'seat_number' => $assignment->seat_number,
                    'faculty_name' => $application->faculty?->name,
                    'major_name' => $application->major?->name,
                    'degree_level' => $application->degree_level ?: $application->major?->degree_level,
                    'academic_year' => $application->academic_year,
                ],
            ],
        ]);
    }

    public function studentResult(Request $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $application->load([
            'faculty:id,name,slug',
            'major:id,name,slug',
            'examinationAssignment.examination',
        ]);

        $assignment = $application->examinationAssignment;

        if (! $assignment || ! $assignment->examination || $assignment->published_at === null) {
            return response()->json([
                'message' => 'Examination results are not yet published for this application.',
                'data' => [
                    'results_available' => false,
                    'application_reference_number' => $application->reference_number,
                    'result_status' => ExaminationAssignment::RESULT_PENDING,
                    'result_status_label' => 'Pending',
                    'scores' => [],
                    'summary' => null,
                ],
            ]);
        }

        $exam = $assignment->examination;

        return response()->json([
            'message' => 'Examination results retrieved successfully.',
            'data' => [
                'results_available' => true,
                'application_reference_number' => $application->reference_number,
                'examination_name' => $exam->name,
                'academic_year' => $exam->academic_year,
                'published_at' => $assignment->published_at?->toIso8601String(),
                'faculty' => $application->faculty,
                'major' => $application->major,
                'result_status' => $assignment->result_status,
                'result_status_label' => $assignment->resultStatusLabel(),
                'scores' => $assignment->scores ?? [],
                'summary' => [
                    'total_score' => $assignment->total_score,
                    'max_total_score' => $assignment->max_total_score,
                    'percentage' => $assignment->percentage,
                    'overall_grade' => $assignment->overall_grade,
                    'remarks' => $assignment->remarks,
                ],
            ],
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
}
