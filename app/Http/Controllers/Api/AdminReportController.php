<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\User;
use App\Support\DashboardCache;
use App\Support\RoleCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scopedFacultyId = RoleCache::scopedFacultyId($request->user());

        $academicYear = $request->query('academic_year');
        $applyYear = $academicYear && $academicYear !== 'ALL';
        $normalizedYear = $applyYear ? (string) $academicYear : 'ALL';

        $cacheKey = DashboardCache::key('reports:admin', $scopedFacultyId, $normalizedYear);

        $data = Cache::remember($cacheKey, 45, function () use ($scopedFacultyId, $applyYear, $academicYear, $normalizedYear): array {
            $appQuery = Application::query()
                ->where('status', '!=', Application::STATUS_DRAFT);
            if ($scopedFacultyId !== null) {
                $appQuery->where('faculty_id', $scopedFacultyId);
            }
            if ($applyYear) {
                $appQuery->where('academic_year', $academicYear);
            }

            $statusCounts = (clone $appQuery)
                ->selectRaw('status, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            $totalApps = (int) $statusCounts->sum();
            $approved = (int) ($statusCounts[Application::STATUS_APPROVED] ?? 0);
            $rejected = (int) ($statusCounts[Application::STATUS_REJECTED] ?? 0);
            $decidedTotal = $approved + $rejected;

            $roleCounts = User::query()
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->whereIn('roles.name', ['student', 'staff'])
                ->selectRaw('roles.name as role_name, COUNT(users.id) as aggregate')
                ->groupBy('roles.name')
                ->pluck('aggregate', 'role_name');

            $overview = [
                'total_applications' => $totalApps,
                'draft' => (int) ($statusCounts[Application::STATUS_DRAFT] ?? 0),
                'submitted' => (int) ($statusCounts[Application::STATUS_SUBMITTED] ?? 0),
                'under_review' => (int) ($statusCounts[Application::STATUS_UNDER_REVIEW] ?? 0),
                'need_correction' => (int) ($statusCounts[Application::STATUS_NEED_CORRECTION] ?? 0),
                'resubmitted' => (int) ($statusCounts[Application::STATUS_RESUBMITTED] ?? 0),
                'approved' => $approved,
                'rejected' => $rejected,
                'approval_rate' => $decidedTotal > 0 ? round(($approved / $decidedTotal) * 100, 1) : 0.0,
                'total_students' => (int) ($roleCounts['student'] ?? 0),
                'total_staff' => (int) ($roleCounts['staff'] ?? 0),
                'total_faculties' => Faculty::count(),
                'total_majors' => Major::count(),
            ];

            $facultiesQuery = Faculty::query()->orderBy('name');
            if ($scopedFacultyId !== null) {
                $facultiesQuery->where('id', $scopedFacultyId);
            }

            $facultyStatsRaw = (clone $appQuery)
                ->whereNotNull('faculty_id')
                ->selectRaw('faculty_id, status, COUNT(*) as aggregate')
                ->groupBy('faculty_id', 'status')
                ->get()
                ->groupBy('faculty_id');

            $byFaculty = $facultiesQuery->get(['id', 'name', 'short_name', 'slug'])->map(function (Faculty $faculty) use ($facultyStatsRaw) {
                $rows = $facultyStatsRaw->get($faculty->id, collect())->pluck('aggregate', 'status');
                $total = (int) $rows->sum();

                return [
                    'faculty_id' => $faculty->id,
                    'faculty_name' => $faculty->name,
                    'short_name' => $faculty->short_name,
                    'slug' => $faculty->slug,
                    'total' => $total,
                    'pending_review' => (int) ($rows[Application::STATUS_SUBMITTED] ?? 0)
                        + (int) ($rows[Application::STATUS_UNDER_REVIEW] ?? 0)
                        + (int) ($rows[Application::STATUS_RESUBMITTED] ?? 0),
                    'need_correction' => (int) ($rows[Application::STATUS_NEED_CORRECTION] ?? 0),
                    'approved' => (int) ($rows[Application::STATUS_APPROVED] ?? 0),
                    'rejected' => (int) ($rows[Application::STATUS_REJECTED] ?? 0),
                ];
            })->values()->all();

            $majorStatsRaw = (clone $appQuery)
                ->whereNotNull('major_id')
                ->selectRaw('major_id, status, COUNT(*) as aggregate')
                ->groupBy('major_id', 'status')
                ->get()
                ->groupBy('major_id');

            $majorsQuery = Major::query()->with('faculty:id,name')->orderBy('name');
            if ($scopedFacultyId !== null) {
                $majorsQuery->where('faculty_id', $scopedFacultyId);
            }

            $byMajor = $majorsQuery->get(['id', 'faculty_id', 'name', 'slug'])->map(function (Major $major) use ($majorStatsRaw) {
                $rows = $majorStatsRaw->get($major->id, collect())->pluck('aggregate', 'status');

                return [
                    'major_id' => $major->id,
                    'major_name' => $major->name,
                    'faculty_name' => $major->faculty?->name,
                    'total' => (int) $rows->sum(),
                    'approved' => (int) ($rows[Application::STATUS_APPROVED] ?? 0),
                    'rejected' => (int) ($rows[Application::STATUS_REJECTED] ?? 0),
                ];
            })->values()->all();

            $examQuery = Examination::query();
            if ($scopedFacultyId !== null) {
                $examQuery->where('faculty_id', $scopedFacultyId);
            }
            if ($applyYear) {
                $examQuery->where('academic_year', $academicYear);
            }

            $examCounts = (clone $examQuery)
                ->selectRaw('COUNT(*) as total_examinations, SUM(CASE WHEN results_published_at IS NOT NULL THEN 1 ELSE 0 END) as published_examinations')
                ->first();

            $assignmentQuery = ExaminationAssignment::query()
                ->whereNotNull('examination_assignments.graded_at');
            if ($scopedFacultyId !== null) {
                $assignmentQuery->join('applications', 'examination_assignments.application_id', '=', 'applications.id')
                    ->where('applications.faculty_id', $scopedFacultyId);
            }
            if ($applyYear) {
                $assignmentQuery->join('examinations', 'examination_assignments.examination_id', '=', 'examinations.id')
                    ->where('examinations.academic_year', $academicYear);
            }

            $examResultCounts = $assignmentQuery
                ->selectRaw('examination_assignments.result_status, COUNT(*) as aggregate')
                ->groupBy('examination_assignments.result_status')
                ->pluck('aggregate', 'result_status');

            $gradedCount = (int) $examResultCounts->sum();
            $examAccepted = (int) ($examResultCounts[ExaminationAssignment::RESULT_ACCEPTED] ?? 0);

            $examinations = [
                'total_examinations' => (int) ($examCounts?->total_examinations ?? 0),
                'published_examinations' => (int) ($examCounts?->published_examinations ?? 0),
                'graded_candidates' => $gradedCount,
                'accepted' => $examAccepted,
                'not_accepted' => (int) ($examResultCounts[ExaminationAssignment::RESULT_NOT_ACCEPTED] ?? 0),
                'pending' => (int) ($examResultCounts[ExaminationAssignment::RESULT_PENDING] ?? 0),
                'acceptance_rate' => $gradedCount > 0 ? round(($examAccepted / $gradedCount) * 100, 1) : 0.0,
            ];

            return [
                'scoped_faculty_id' => $scopedFacultyId,
                'academic_year' => $normalizedYear,
                'overview' => $overview,
                'by_faculty' => $byFaculty,
                'by_major' => $byMajor,
                'examinations' => $examinations,
            ];
        });

        return response()->json([
            'message' => 'University reports retrieved successfully.',
            'data' => $data,
        ]);
    }
}
