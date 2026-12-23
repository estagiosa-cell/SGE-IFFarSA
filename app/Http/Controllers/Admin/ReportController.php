<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InternshipStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Internship;
use App\Services\InternshipReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ReportController extends Controller
{
    /**
     * Exibe o dashboard visual de relatórios gerenciais.
     */
    public function index(Request $request, InternshipReportService $reportService)
    {
        // Captura e sanitiza os filtros globais
        $startDate = $this->parseDateFilter($request->input('start_date'));
        $endDate = $this->parseDateFilter($request->input('end_date'));
        $rawCourseId = $request->input('course_id');
        $courseId = is_string($rawCourseId) && ctype_digit($rawCourseId) && (int) $rawCourseId > 0
            ? (int) $rawCourseId
            : (is_int($rawCourseId) && $rawCourseId > 0 ? $rawCourseId : null);
        $status = InternshipStatus::tryFrom((string) $request->input('status'))?->value;

        // Dados para filtros
        $courses = Course::orderBy('name')->get();
        $statusOptions = InternshipStatus::options();

        // Aba 1: Fluxo Documental
        $processingTimes = $reportService->getProcessingTimes($startDate, $endDate, $courseId, $status);
        $processingMetrics = $reportService->getProcessingTimeMetrics($startDate, $endDate, $courseId, $status, $processingTimes);
        $monthlyProcessing = $reportService->getMonthlyProcessingTimes($startDate, $endDate, $courseId, $status);
        $onTimeForwarding = $reportService->getOnTimeForwarding($startDate, $endDate, $courseId, $status, $processingTimes);
        $onTimeByCourse = $reportService->getOnTimeForwardingByCourse($startDate, $endDate, $courseId, $status, $processingTimes);
        $internshipStatuses = $reportService->getInternshipStatuses($startDate, $endDate, $courseId, $status);
        $cancellations = $reportService->getCancellationsByReason($startDate, $endDate, $courseId, $status);
        $cancellationReasons = $reportService->getDistinctCancellationReasons();

        // Aba 2: Acompanhamento da Prática
        $completionOnTime = $reportService->getCompletionOnTime($startDate, $endDate, $courseId, $status);
        $amendmentsCount = $reportService->getAmendmentsCount($startDate, $endDate, $courseId, $status);
        $amendmentsByReason = $reportService->getAmendmentsByReason($startDate, $endDate, $courseId, $status);

        // Aba 3: Desempenho
        $globalGradeMetrics = $reportService->getGlobalGradeMetrics($startDate, $endDate, $courseId, $status);
        $gradeDistribution = $reportService->getGradeDistribution($startDate, $endDate, $courseId, $status);

        // Aba 4: Relatórios por Curso
        $internshipsByCourse = $reportService->getInternshipsByCourse($startDate, $endDate, $courseId, $status);
        $supervisorsMetrics = $reportService->getSupervisorsMetrics($startDate, $endDate, $courseId, $status);
        $advisorsMetrics = $reportService->getAdvisorsMetrics($startDate, $endDate, $courseId, $status);
        $averageGrades = $reportService->getAverageGradesByCourse($startDate, $endDate, $courseId, $status);
        $topCompanies = $reportService->getTopCompanies($startDate, $endDate, 20, $courseId, $status);
        $companiesByCourse = $reportService->getGrantingCompaniesByCourse($startDate, $endDate, $courseId, $status);

        // Histórico Global (com paginação 50, respeitando os filtros ativos)
        $activitiesQuery = Activity::with('causer', 'subject')
            ->latest();

        if ($startDate) {
            $activitiesQuery->where('created_at', '>=', Carbon::parse($startDate)->startOfDay());
        }

        if ($endDate) {
            $activitiesQuery->where('created_at', '<=', Carbon::parse($endDate)->endOfDay());
        }

        if ($courseId !== null || $status !== null) {
            $internshipIds = Internship::query()
                ->when($courseId !== null, fn ($q) => $q->where('course_id', $courseId))
                ->when($status !== null, fn ($q) => $q->where('status', $status))
                ->select('id');

            $activitiesQuery
                ->where('subject_type', (new Internship)->getMorphClass())
                ->whereIn('subject_id', $internshipIds);
        }

        $globalActivities = $activitiesQuery
            ->paginate(50)
            ->withQueryString();

        return view('admin.reports.index', compact(
            'startDate',
            'endDate',
            'courseId',
            'status',
            'courses',
            'statusOptions',
            'processingTimes',
            'processingMetrics',
            'monthlyProcessing',
            'onTimeForwarding',
            'onTimeByCourse',
            'internshipStatuses',
            'cancellations',
            'cancellationReasons',
            'completionOnTime',
            'amendmentsCount',
            'amendmentsByReason',
            'globalGradeMetrics',
            'gradeDistribution',
            'internshipsByCourse',
            'supervisorsMetrics',
            'advisorsMetrics',
            'averageGrades',
            'topCompanies',
            'companiesByCourse',
            'globalActivities'
        ));
    }

    /**
     * Unifica um ou mais motivos de cancelamento em outro nos registros de atividade.
     */
    public function unifyCancellationReasons(Request $request, InternshipReportService $reportService)
    {
        $validated = $request->validate([
            'source_reasons' => ['required', 'array', 'min:1'],
            'source_reasons.*' => ['required', 'string', 'max:500'],
            'target_reason' => ['required', 'string', 'max:500'],
        ], [
            'source_reasons.required' => 'Selecione ao menos um motivo que deseja substituir.',
            'source_reasons.min' => 'Selecione ao menos um motivo que deseja substituir.',
            'source_reasons.*.required' => 'Os motivos selecionados não podem estar vazios.',
            'target_reason.required' => 'Informe ou selecione o motivo final.',
        ]);

        $target = trim($validated['target_reason']);
        $sources = collect($validated['source_reasons'])
            ->map(fn (string $reason): string => trim($reason))
            ->filter(fn (string $reason): bool => $reason !== '' && $reason !== $target)
            ->unique()
            ->values()
            ->all();

        if ($sources === []) {
            return redirect()
                ->back()
                ->with('message', 'Selecione ao menos um motivo de origem diferente do motivo final.')
                ->with('messageType', 'warning');
        }

        $updated = $reportService->unifyCancellationReasons($sources, $target);

        return redirect()
            ->route('admin.reports.index', $request->only(['start_date', 'end_date', 'course_id', 'status']))
            ->with('message', $updated > 0
                ? "Motivos unificados com sucesso ({$updated} registro(s) atualizado(s))."
                : 'Nenhum registro encontrado para os motivos selecionados.')
            ->with('messageType', $updated > 0 ? 'success' : 'warning');
    }

    /**
     * Valida e normaliza uma data de filtro no formato Y-m-d.
     */
    private function parseDateFilter(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', trim($value));

            return $parsed !== false && $parsed->format('Y-m-d') === trim($value)
                ? $parsed->format('Y-m-d')
                : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
