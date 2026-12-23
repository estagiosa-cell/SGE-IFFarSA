<?php

namespace App\Services;

use App\Enums\InternshipStatus;
use App\Models\Course;
use App\Models\Internship;
use App\Models\InternshipAmendment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Service responsável pelas queries analíticas do módulo de relatórios gerenciais.
 *
 * Extrai dados de auditoria da tabela activity_log (Spatie v5), da tabela
 * internship_amendments e agregações acadêmicas (por curso, notas, concedentes)
 * para gerar métricas de gestão de estágios.
 */
class InternshipReportService
{
    private const PROCESSING_START_DATE = '2026-07-14';

    /**
     * Calcula o tempo de tramitação (em dias) entre a criação do estágio
     * e a primeira mudança de status para "Liberado" ou "Em Andamento".
     *
     * Estágios que ainda não atingiram nenhum desses status não são incluídos.
     *
     * @param  string|null  $startDate  Data inicial do filtro (internships.created_at / emissão do aditivo).
     * @param  string|null  $endDate  Data final do filtro (internships.created_at / emissão do aditivo).
     * @param  int|null  $courseId  Filtro opcional por curso.
     * @param  string|null  $status  Filtro opcional por situação atual do estágio.
     * @return Collection Coleção com id, student_name, course_id, course_name, created_at, start_date, released_at, days_to_release e document_type.
     */
    public function getProcessingTimes(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $minStart = Carbon::parse(self::PROCESSING_START_DATE)->startOfDay();
        $startCarbon = $this->parseStartDate($startDate);
        $endCarbon = $this->parseEndDate($endDate);
        $effectiveStart = $startCarbon && $startCarbon->gt($minStart) ? $startCarbon : $minStart;

        // 1. Processamento de TCEs (Normal)
        $subquery = Activity::query()
            ->select('subject_id', DB::raw('MIN(created_at) as released_at'))
            ->where('subject_type', (new Internship)->getMorphClass())
            ->where('log_name', 'internships')
            ->where(function ($q) {
                $q->whereRaw("attribute_changes->'attributes'->>'status' = ?", [InternshipStatus::RELEASED->value])
                    ->orWhereRaw("attribute_changes->'attributes'->>'status' = ?", [InternshipStatus::IN_PROGRESS->value]);
            })
            ->groupBy('subject_id');

        $tceQuery = Internship::query()
            ->select([
                'internships.id',
                'internships.student_name',
                'internships.course_id',
                'courses.name as course_name',
                'internships.created_at',
                'internships.start_date',
                'log_data.released_at',
                DB::raw('ROUND(CAST(EXTRACT(EPOCH FROM (log_data.released_at - internships.created_at)) / 86400 AS numeric), 2) as days_to_release'),
            ])
            ->leftJoin('courses', 'courses.id', '=', 'internships.course_id')
            ->joinSub($subquery, 'log_data', function ($join) {
                $join->on('internships.id', '=', 'log_data.subject_id');
            })
            ->where('internships.created_at', '>=', $effectiveStart);

        if ($endCarbon) {
            $tceQuery->where('internships.created_at', '<=', $endCarbon);
        }

        if ($courseId !== null) {
            $tceQuery->where('internships.course_id', $courseId);
        }

        if ($status !== null && $status !== '') {
            $tceQuery->where('internships.status', $status);
        }

        $tceResults = $tceQuery->get()->map(function ($item) {
            $item->days_to_release = (float) $item->days_to_release;
            $item->document_type = 'TCE';

            return $item;
        });

        // 2. Processamento de Aditivos
        // A lógica captura a geração exata do documento do aditivo, permitindo múltiplos aditivos simultâneos.
        $logs = Activity::query()
            ->select(
                'subject_id',
                'created_at',
                'description',
                DB::raw("properties->>'document_type' as doc_type"),
                DB::raw("attribute_changes->'attributes'->>'status' as status")
            )
            ->where('log_name', 'internships')
            ->where('subject_type', (new Internship)->getMorphClass())
            ->where(function ($q) {
                // Emissão do Aditivo
                $q->where(function ($q2) {
                    $q2->where('description', 'Documento gerado')
                        ->whereRaw("properties->>'document_type' LIKE ?", ['%aditivo%']);
                })
                    // Assinatura (Mudança de status)
                    ->orWhere(function ($q2) {
                        $q2->whereRaw("attribute_changes->'attributes'->>'status' = ?", [InternshipStatus::RELEASED->value])
                            ->orWhereRaw("attribute_changes->'attributes'->>'status' = ?", [InternshipStatus::IN_PROGRESS->value]);
                    });
            })
            ->where('created_at', '>=', $minStart)
            ->orderBy('subject_id')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $aditivoResults = collect();
        $subjectIds = $logs->pluck('subject_id')->unique()->filter()->values();

        $internshipsQuery = Internship::query()
            ->with('course:id,name')
            ->whereIn('id', $subjectIds);

        if ($courseId !== null) {
            $internshipsQuery->where('course_id', $courseId);
        }

        if ($status !== null && $status !== '') {
            $internshipsQuery->where('status', $status);
        }

        $internships = $subjectIds->isEmpty() ? collect() : $internshipsQuery->get()->keyBy('id');

        foreach ($logs->groupBy('subject_id') as $subjectId => $subjectLogs) {
            $internship = $internships->get($subjectId);
            if (! $internship) {
                continue;
            }

            $emittedAt = null; // Mantém apenas a emissão mais recente (descarta as anteriores não assinadas)
            foreach ($subjectLogs as $log) {
                if ($log->description === 'Documento gerado' && str_contains($log->doc_type ?? '', 'aditivo')) {
                    $emittedAt = $log->created_at; // Sobrescreve a emissão anterior
                } elseif (
                    ($log->status === InternshipStatus::RELEASED->value || $log->status === InternshipStatus::IN_PROGRESS->value)
                    && $emittedAt
                ) {
                    $emittedCarbon = Carbon::parse($emittedAt);
                    $isValidDate = $emittedCarbon->gte($effectiveStart);
                    if ($endCarbon && $emittedCarbon->gt($endCarbon)) {
                        $isValidDate = false;
                    }

                    if ($isValidDate) {
                        $aditivoResults->push((object) [
                            'id' => $internship->id,
                            'student_name' => $internship->student_name,
                            'course_id' => $internship->course_id,
                            'course_name' => $internship->course?->name,
                            'created_at' => $emittedCarbon,
                            'start_date' => $internship->start_date,
                            'released_at' => $log->created_at,
                            'days_to_release' => round($emittedCarbon->floatDiffInDays($log->created_at), 2),
                            'document_type' => 'Aditivo',
                        ]);
                    }
                    $emittedAt = null; // Reseta após a liberação
                }
            }
        }

        // 3. Mesclar e ordenar
        return $tceResults->concat($aditivoResults)->sortByDesc('days_to_release')->values();
    }

    /**
     * Busca os cancelamentos a partir dos estágios com status "Cancelado",
     * associando o último motivo registrado no activity_log (ou "Sem motivo informado").
     *
     * Garante que a soma dos motivos seja sempre idêntica à contagem de
     * estágios cancelados em getInternshipStatuses().
     *
     * @param  string|null  $startDate  Data inicial do filtro (internships.start_date).
     * @param  string|null  $endDate  Data final do filtro (internships.start_date).
     * @param  int|null  $courseId  Filtro opcional por curso.
     * @param  string|null  $status  Filtro opcional por situação.
     * @return Collection Coleção com motivo e total.
     */
    public function getCancellationsByReason(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        if ($status !== null && $status !== '' && $status !== InternshipStatus::CANCELLED->value) {
            return collect();
        }

        $latestReasons = DB::table('activity_log')
            ->selectRaw("DISTINCT ON (subject_id) subject_id, NULLIF(TRIM(COALESCE(properties->>'motivo', properties->'attributes'->>'motivo')), '') as motivo")
            ->where('log_name', 'internships')
            ->where('subject_type', (new Internship)->getMorphClass())
            ->where('description', 'Estágio cancelado com motivo')
            ->orderBy('subject_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $query = Internship::query()
            ->select([
                DB::raw("COALESCE(latest_cancel.motivo, 'Sem motivo informado') as motivo"),
                DB::raw('COUNT(*) as total'),
            ])
            ->leftJoinSub($latestReasons, 'latest_cancel', function ($join) {
                $join->on('internships.id', '=', 'latest_cancel.subject_id');
            })
            ->where('internships.status', InternshipStatus::CANCELLED->value);

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, null);

        return $query
            ->groupByRaw("COALESCE(latest_cancel.motivo, 'Sem motivo informado')")
            ->orderByDesc('total')
            ->orderBy('motivo')
            ->get();
    }

    /**
     * Retorna os motivos distintos de cancelamento já registrados, ordenados por frequência.
     *
     * @return Collection<int, string>
     */
    public function getDistinctCancellationReasons(): Collection
    {
        return Activity::query()
            ->select([
                DB::raw("TRIM(COALESCE(properties->>'motivo', properties->'attributes'->>'motivo')) as motivo"),
                DB::raw('COUNT(*) as total'),
            ])
            ->where('log_name', 'internships')
            ->where('description', 'Estágio cancelado com motivo')
            ->whereRaw("NULLIF(TRIM(COALESCE(properties->>'motivo', properties->'attributes'->>'motivo')), '') IS NOT NULL")
            ->groupByRaw("TRIM(COALESCE(properties->>'motivo', properties->'attributes'->>'motivo'))")
            ->orderByDesc('total')
            ->orderByRaw("TRIM(COALESCE(properties->>'motivo', properties->'attributes'->>'motivo')) ASC")
            ->pluck('motivo');
    }

    /**
     * Unifica um ou mais motivos de cancelamento em outro nos logs de atividade existentes.
     *
     * @param  string|array<int, string>  $sourceReasons
     * @return int Quantidade de registros atualizados.
     */
    public function unifyCancellationReasons(string|array $sourceReasons, string $targetReason): int
    {
        $target = trim($targetReason);
        $sources = collect(is_array($sourceReasons) ? $sourceReasons : [$sourceReasons])
            ->map(fn (mixed $reason): string => trim((string) $reason))
            ->filter(fn (string $reason): bool => $reason !== '' && $reason !== $target)
            ->unique()
            ->values()
            ->all();

        if ($target === '' || $sources === []) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($sources), '?'));

        $activities = Activity::query()
            ->where('log_name', 'internships')
            ->where('description', 'Estágio cancelado com motivo')
            ->whereRaw("TRIM(COALESCE(properties->>'motivo', properties->'attributes'->>'motivo')) IN ({$placeholders})", $sources)
            ->get();

        $updated = 0;

        foreach ($activities as $activity) {
            $properties = $activity->properties ? $activity->properties->toArray() : [];

            if (array_key_exists('motivo', $properties)) {
                $properties['motivo'] = $target;
            } elseif (isset($properties['attributes']) && is_array($properties['attributes']) && array_key_exists('motivo', $properties['attributes'])) {
                $properties['attributes']['motivo'] = $target;
            } else {
                $properties['motivo'] = $target;
            }

            $activity->properties = collect($properties);
            $activity->save();
            $updated++;
        }

        return $updated;
    }

    /**
     * Conta quantos estágios únicos (não excluídos) possuem aditivos.
     *
     * @param  string|null  $startDate  Data inicial do filtro (internships.start_date).
     * @param  string|null  $endDate  Data final do filtro (internships.start_date).
     * @param  int|null  $courseId  Filtro opcional por curso.
     * @param  string|null  $status  Filtro opcional por situação.
     * @return int Quantidade de estágios distintos com pelo menos um aditivo.
     */
    public function getAmendmentsCount(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): int {
        $query = InternshipAmendment::query()
            ->join('internships', 'internships.id', '=', 'internship_amendments.internship_id')
            ->whereNull('internships.deleted_at');

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, $status);

        return (int) $query->distinct()->count('internship_amendments.internship_id');
    }

    // =========================================================================
    // Queries Acadêmicas e de Curso
    // =========================================================================

    /**
     * Retorna a contagem de estágios por curso, agrupada por status.
     *
     * Usa agregação condicional (CASE WHEN) para retornar todos os status
     * em uma única query eficiente, sem múltiplas subqueries.
     *
     * @param  string|null  $startDate  Filtro por internships.start_date.
     * @param  string|null  $endDate  Filtro por internships.start_date.
     * @param  int|null  $courseId  Filtro opcional por curso.
     * @param  string|null  $status  Filtro opcional por situação.
     * @return Collection Coleção com course_name e contagens por status.
     */
    public function getInternshipsByCourse(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = Course::query()
            ->select('courses.id', 'courses.name as course_name')
            ->leftJoin('internships', function (JoinClause $join) use ($startDate, $endDate, $status) {
                $join->on('courses.id', '=', 'internships.course_id')
                    ->whereNull('internships.deleted_at');

                $this->applyJoinInternshipFilters($join, $startDate, $endDate, $status);
            });

        if ($courseId !== null) {
            $query->where('courses.id', $courseId);
        }

        foreach (InternshipStatus::cases() as $internshipStatus) {
            $query->selectRaw(
                "COUNT(CASE WHEN internships.status = ? THEN 1 END) as total_{$this->normalizeStatusKey($internshipStatus)}",
                [$internshipStatus->value]
            );
        }

        $query->selectRaw('COUNT(internships.id) as total_geral');

        return $query
            ->groupBy('courses.id', 'courses.name')
            ->orderBy('courses.name')
            ->get();
    }

    /**
     * Calcula a nota média de avaliação (percentual) dos estágios concluídos, agrupada por curso.
     *
     * Considera apenas estágios concluídos que possuem evaluation_grade e great_value > 0.
     *
     * @param  string|null  $startDate  Filtro por internships.start_date.
     * @param  string|null  $endDate  Filtro por internships.start_date.
     * @param  int|null  $courseId  Filtro opcional por curso.
     * @param  string|null  $status  Filtro opcional por situação.
     * @return Collection Coleção com course_name, nota_media, nota_minima, nota_maxima e total_avaliados.
     */
    public function getAverageGradesByCourse(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        if ($status !== null && $status !== '' && $status !== InternshipStatus::COMPLETED->value) {
            return collect();
        }

        $query = Course::query()
            ->select([
                'courses.id',
                'courses.name as course_name',
                DB::raw('ROUND(AVG((internships.evaluation_grade / internships.great_value) * 100), 2) as nota_media'),
                DB::raw('ROUND(MIN((internships.evaluation_grade / internships.great_value) * 100), 2) as nota_minima'),
                DB::raw('ROUND(MAX((internships.evaluation_grade / internships.great_value) * 100), 2) as nota_maxima'),
                DB::raw('COUNT(internships.evaluation_grade) as total_avaliados'),
            ])
            ->leftJoin('internships', function (JoinClause $join) use ($startDate, $endDate) {
                $join->on('courses.id', '=', 'internships.course_id')
                    ->whereNull('internships.deleted_at')
                    ->whereNotNull('internships.evaluation_grade')
                    ->where('internships.great_value', '>', 0)
                    ->where('internships.status', InternshipStatus::COMPLETED->value);

                $this->applyJoinInternshipFilters($join, $startDate, $endDate, null);
            });

        if ($courseId !== null) {
            $query->where('courses.id', $courseId);
        }

        return $query
            ->groupBy('courses.id', 'courses.name')
            ->orderBy('courses.name')
            ->get();
    }

    /**
     * Lista as empresas concedentes com mais estagiários vinculados.
     *
     * Agrupa pelo identificador legal e pelo nome da concedente. O CNPJ/CPF
     * sozinho não identifica uma unidade neste sistema: escolas estaduais
     * diferentes podem compartilhar o CNPJ da Secretaria de Educação.
     *
     * @param  string|null  $startDate  Filtro por internships.start_date.
     * @param  string|null  $endDate  Filtro por internships.start_date.
     * @param  int  $limit  Número máximo de resultados (padrão: 20).
     * @param  int|null  $courseId  Filtro opcional por curso.
     * @param  string|null  $status  Filtro opcional por situação.
     * @return Collection Coleção com company_name, company_legal_identifier e total_estagios.
     */
    public function getTopCompanies(
        ?string $startDate = null,
        ?string $endDate = null,
        int $limit = 20,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = Internship::query()
            ->select([
                'company_legal_identifier',
                'company_name',
                DB::raw('COUNT(*) as total_estagios'),
            ])
            ->whereNotNull('company_legal_identifier')
            ->where('company_legal_identifier', '!=', '');

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, $status);

        return $query
            ->groupBy('company_legal_identifier', 'company_name')
            ->orderByDesc('total_estagios')
            ->orderBy('company_name')
            ->limit($limit)
            ->get();
    }

    /**
     * Calcula as métricas agregadas do tempo de tramitação documental.
     *
     * @return array{avg: float|int, min: float|int, max: float|int, median: float|int}
     */
    public function getProcessingTimeMetrics(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
        ?Collection $processingTimes = null,
    ): array {
        $times = ($processingTimes ?? $this->getProcessingTimes($startDate, $endDate, $courseId, $status))
            ->pluck('days_to_release')
            ->filter(fn ($val) => ! is_null($val))
            ->map(fn ($val) => (float) $val);

        if ($times->isEmpty()) {
            return ['avg' => 0, 'min' => 0, 'max' => 0, 'median' => 0];
        }

        $sorted = $times->sort()->values();
        $count = $sorted->count();
        $median = $count % 2 === 0
            ? ($sorted[$count / 2 - 1] + $sorted[$count / 2]) / 2
            : $sorted[(int) floor($count / 2)];

        return [
            'avg' => round((float) $times->average(), 1),
            'min' => $sorted->first(),
            'max' => $sorted->last(),
            'median' => round((float) $median, 1),
        ];
    }

    /**
     * Calcula a taxa de estágios encaminhados dentro do prazo (data de liberação <= data de início).
     *
     * @return array{on_time: int, late: int, total: int, percent: float|int}
     */
    public function getOnTimeForwarding(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
        ?Collection $processingTimes = null,
    ): array {
        $times = $processingTimes ?? $this->getProcessingTimes($startDate, $endDate, $courseId, $status);
        if ($times->isEmpty()) {
            return ['on_time' => 0, 'late' => 0, 'total' => 0, 'percent' => 0];
        }

        $onTime = 0;
        $late = 0;
        foreach ($times as $item) {
            if (isset($item->document_type) && $item->document_type === 'Aditivo') {
                continue; // Aditivos não se aplicam à regra de início do estágio
            }

            if ($this->isForwardedOnTime($item->released_at, $item->start_date)) {
                $onTime++;
            } else {
                $late++;
            }
        }

        $total = $onTime + $late;

        return [
            'on_time' => $onTime,
            'late' => $late,
            'total' => $total,
            'percent' => $total > 0 ? round(($onTime / $total) * 100, 1) : 0,
        ];
    }

    /**
     * Retorna a contagem de estágios agrupados pela situação atual.
     *
     * Filtra o período pela data de início do estágio (internships.start_date)
     * para manter consistência com as demais abas de estágios.
     */
    public function getInternshipStatuses(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = Internship::query()
            ->select('status', DB::raw('COUNT(*) as total'));

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, $status);

        return $query
            ->groupBy('status')
            ->orderByRaw(InternshipStatus::orderSql())
            ->get();
    }

    /**
     * Retorna a contagem de supervisores e total de estagiários supervisionados por curso.
     */
    public function getSupervisorsMetrics(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = Course::query()
            ->select([
                'courses.id',
                'courses.name as course_name',
                DB::raw("COUNT(DISTINCT NULLIF(TRIM(internships.supervisor_name), '')) as total_supervisores"),
                DB::raw('COUNT(internships.id) as total_estagiarios'),
            ])
            ->leftJoin('internships', function (JoinClause $join) use ($startDate, $endDate, $status) {
                $join->on('courses.id', '=', 'internships.course_id')
                    ->whereNull('internships.deleted_at')
                    ->whereRaw("NULLIF(TRIM(internships.supervisor_name), '') IS NOT NULL");

                $this->applyJoinInternshipFilters($join, $startDate, $endDate, $status);
            });

        if ($courseId !== null) {
            $query->where('courses.id', $courseId);
        }

        return $query
            ->groupBy('courses.id', 'courses.name')
            ->orderBy('courses.name')
            ->get();
    }

    /**
     * Retorna a contagem de estagiários por professor orientador.
     */
    public function getAdvisorsMetrics(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = Internship::query()
            ->select([
                'users.name as advisor_name',
                DB::raw('COUNT(*) as total_estagiarios'),
            ])
            ->join('users', 'internships.advisor_id', '=', 'users.id')
            ->whereNotNull('internships.advisor_id');

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, $status);

        return $query
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total_estagiarios')
            ->orderBy('users.name')
            ->get();
    }

    // =========================================================================
    // Painel Gerencial Completo
    // =========================================================================

    /**
     * Retorna o tempo médio de tramitação (em dias, com precisão decimal) por mês para gráfico de linha.
     */
    public function getMonthlyProcessingTimes(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $minStart = Carbon::parse(self::PROCESSING_START_DATE)->startOfDay();
        $startCarbon = $this->parseStartDate($startDate);
        $endCarbon = $this->parseEndDate($endDate);
        $effectiveStart = $startCarbon && $startCarbon->gt($minStart) ? $startCarbon : $minStart;

        $subquery = Activity::query()
            ->select('subject_id', DB::raw('MIN(created_at) as released_at'))
            ->where('subject_type', (new Internship)->getMorphClass())
            ->where('log_name', 'internships')
            ->where(function ($q) {
                $q->whereRaw("attribute_changes->'attributes'->>'status' = ?", [InternshipStatus::RELEASED->value])
                    ->orWhereRaw("attribute_changes->'attributes'->>'status' = ?", [InternshipStatus::IN_PROGRESS->value]);
            })
            ->groupBy('subject_id');

        $query = Internship::query()
            ->select([
                DB::raw("TO_CHAR(internships.created_at, 'YYYY-MM') as month"),
                DB::raw('ROUND(AVG(CAST(EXTRACT(EPOCH FROM (log_data.released_at - internships.created_at)) / 86400 AS numeric)), 1) as avg_days'),
                DB::raw('COUNT(*) as total'),
            ])
            ->joinSub($subquery, 'log_data', function ($join) {
                $join->on('internships.id', '=', 'log_data.subject_id');
            })
            ->where('internships.created_at', '>=', $effectiveStart);

        if ($endCarbon) {
            $query->where('internships.created_at', '<=', $endCarbon);
        }

        if ($courseId !== null) {
            $query->where('internships.course_id', $courseId);
        }

        if ($status !== null && $status !== '') {
            $query->where('internships.status', $status);
        }

        return $query
            ->groupByRaw("TO_CHAR(internships.created_at, 'YYYY-MM')")
            ->orderByRaw("TO_CHAR(internships.created_at, 'YYYY-MM')")
            ->get();
    }

    /**
     * Retorna a taxa de encaminhamento dentro/fora do prazo por curso.
     */
    public function getOnTimeForwardingByCourse(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
        ?Collection $processingTimes = null,
    ): Collection {
        $times = $processingTimes ?? $this->getProcessingTimes($startDate, $endDate, $courseId, $status);

        $byCourse = [];
        foreach ($times as $item) {
            if (isset($item->document_type) && $item->document_type === 'Aditivo') {
                continue; // Aditivos não entram no cálculo de atraso
            }

            $itemCourseId = $item->course_id ?? 0;
            $courseName = $item->course_name ?? 'Sem Curso';

            if (! isset($byCourse[$itemCourseId])) {
                $byCourse[$itemCourseId] = ['course_name' => $courseName, 'on_time' => 0, 'late' => 0];
            }

            if ($this->isForwardedOnTime($item->released_at, $item->start_date)) {
                $byCourse[$itemCourseId]['on_time']++;
            } else {
                $byCourse[$itemCourseId]['late']++;
            }
        }

        return collect(array_values($byCourse))
            ->sortBy('course_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Retorna métricas de conclusão dentro vs fora do prazo (concluído sem vs com aditivo).
     *
     * @return array{on_time: int, late: int, total: int, percent: float|int}
     */
    public function getCompletionOnTime(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): array {
        if ($status !== null && $status !== '' && $status !== InternshipStatus::COMPLETED->value) {
            return ['on_time' => 0, 'late' => 0, 'total' => 0, 'percent' => 0];
        }

        $hasAmendmentSql = 'EXISTS (SELECT 1 FROM internship_amendments WHERE internship_amendments.internship_id = internships.id AND internship_amendments.deleted_at IS NULL)';

        $query = Internship::query()
            ->where('internships.status', InternshipStatus::COMPLETED->value);

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, null);

        $result = $query
            ->selectRaw("COUNT(*) FILTER (WHERE NOT {$hasAmendmentSql}) as on_time")
            ->selectRaw("COUNT(*) FILTER (WHERE {$hasAmendmentSql}) as late")
            ->toBase()
            ->first();

        $onTime = (int) ($result->on_time ?? 0);
        $late = (int) ($result->late ?? 0);
        $total = $onTime + $late;

        return [
            'on_time' => $onTime,
            'late' => $late,
            'total' => $total,
            'percent' => $total > 0 ? round(($onTime / $total) * 100, 1) : 0,
        ];
    }

    /**
     * Retorna o total de termos aditivos registrados (excluindo estágios soft-deleted).
     */
    public function getAmendmentsByReason(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = InternshipAmendment::query()
            ->join('internships', 'internships.id', '=', 'internship_amendments.internship_id')
            ->whereNull('internships.deleted_at');

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, $status);

        $total = (int) $query->count('internship_amendments.id');

        if ($total === 0) {
            return collect();
        }

        return collect([['reason' => 'Aditivo de Prorrogação', 'total' => $total]]);
    }

    /**
     * Retorna a distribuição de notas (percentual) por faixas para histograma.
     */
    public function getGradeDistribution(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        if ($status !== null && $status !== '' && $status !== InternshipStatus::COMPLETED->value) {
            return collect();
        }

        $percentageSql = '(internships.evaluation_grade / internships.great_value) * 100';
        $bucketSql = "CASE
            WHEN {$percentageSql} >= 90 THEN '90-100%'
            WHEN {$percentageSql} >= 80 THEN '80-89%'
            WHEN {$percentageSql} >= 70 THEN '70-79%'
            WHEN {$percentageSql} >= 60 THEN '60-69%'
            ELSE '< 60%'
        END";

        $query = Internship::query()
            ->select([
                DB::raw("{$bucketSql} as faixa"),
                DB::raw('COUNT(*) as total'),
            ])
            ->whereNotNull('internships.evaluation_grade')
            ->where('internships.great_value', '>', 0)
            ->where('internships.status', InternshipStatus::COMPLETED->value);

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, null);

        return $query
            ->groupByRaw($bucketSql)
            ->orderByRaw("MIN({$percentageSql}) DESC")
            ->get();
    }

    /**
     * Retorna métricas globais de notas (percentual) de estágios concluídos.
     *
     * @return array{avg: float|null, min: float|null, max: float|null, total: int}
     */
    public function getGlobalGradeMetrics(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): array {
        if ($status !== null && $status !== '' && $status !== InternshipStatus::COMPLETED->value) {
            return ['avg' => null, 'min' => null, 'max' => null, 'total' => 0];
        }

        $percentageSql = '(internships.evaluation_grade / internships.great_value) * 100';

        $query = Internship::query()
            ->whereNotNull('internships.evaluation_grade')
            ->where('internships.great_value', '>', 0)
            ->where('internships.status', InternshipStatus::COMPLETED->value);

        $this->applyInternshipFilters($query, $startDate, $endDate, $courseId, null);

        $result = $query
            ->selectRaw("ROUND(AVG({$percentageSql}), 2) as avg_grade")
            ->selectRaw("ROUND(MIN({$percentageSql}), 2) as min_grade")
            ->selectRaw("ROUND(MAX({$percentageSql}), 2) as max_grade")
            ->selectRaw('COUNT(*) as total')
            ->toBase()
            ->first();

        $total = (int) ($result->total ?? 0);

        if ($total === 0) {
            return ['avg' => null, 'min' => null, 'max' => null, 'total' => 0];
        }

        return [
            'avg' => (float) $result->avg_grade,
            'min' => (float) $result->min_grade,
            'max' => (float) $result->max_grade,
            'total' => $total,
        ];
    }

    /**
     * Retorna a contagem de concedentes e estagiários por curso.
     */
    public function getGrantingCompaniesByCourse(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $courseId = null,
        ?string $status = null,
    ): Collection {
        $query = Course::query()
            ->select([
                'courses.id',
                'courses.name as course_name',
                DB::raw('COUNT(DISTINCT (internships.company_legal_identifier, internships.company_name)) FILTER (WHERE internships.id IS NOT NULL) as total_concedentes'),
                DB::raw('COUNT(internships.id) as total_estagiarios'),
            ])
            ->leftJoin('internships', function (JoinClause $join) use ($startDate, $endDate, $status) {
                $join->on('courses.id', '=', 'internships.course_id')
                    ->whereNull('internships.deleted_at')
                    ->whereNotNull('internships.company_legal_identifier')
                    ->where('internships.company_legal_identifier', '!=', '');

                $this->applyJoinInternshipFilters($join, $startDate, $endDate, $status);
            });

        if ($courseId !== null) {
            $query->where('courses.id', $courseId);
        }

        return $query
            ->groupBy('courses.id', 'courses.name')
            ->orderBy('courses.name')
            ->get();
    }

    /**
     * Aplica filtros comuns de período (start_date), curso e situação em queries de estágio.
     */
    private function applyInternshipFilters(
        Builder $query,
        ?string $startDate,
        ?string $endDate,
        ?int $courseId,
        ?string $status,
    ): void {
        if ($startDate) {
            $query->where('internships.start_date', '>=', Carbon::parse($startDate)->toDateString());
        }
        if ($endDate) {
            $query->where('internships.start_date', '<=', Carbon::parse($endDate)->toDateString());
        }
        if ($courseId !== null) {
            $query->where('internships.course_id', $courseId);
        }
        if ($status !== null && $status !== '') {
            $query->where('internships.status', $status);
        }
    }

    /**
     * Aplica filtros comuns de período (start_date) e situação em cláusulas LEFT JOIN de estágio.
     */
    private function applyJoinInternshipFilters(
        JoinClause $join,
        ?string $startDate,
        ?string $endDate,
        ?string $status,
    ): void {
        if ($startDate) {
            $join->where('internships.start_date', '>=', Carbon::parse($startDate)->toDateString());
        }
        if ($endDate) {
            $join->where('internships.start_date', '<=', Carbon::parse($endDate)->toDateString());
        }
        if ($status !== null && $status !== '') {
            $join->where('internships.status', $status);
        }
    }

    /**
     * Compara se a liberação ocorreu até o dia de início do estágio (inclusive).
     */
    private function isForwardedOnTime(mixed $releasedAt, mixed $startDate): bool
    {
        if (! $releasedAt || ! $startDate) {
            return false;
        }

        return Carbon::parse($releasedAt)->startOfDay()->lte(Carbon::parse($startDate)->startOfDay());
    }

    private function parseStartDate(?string $date): ?Carbon
    {
        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    private function parseEndDate(?string $date): ?Carbon
    {
        return $date ? Carbon::parse($date)->endOfDay() : null;
    }

    /**
     * Normaliza o nome do status do enum para uso como chave de coluna.
     *
     * Ex: InternshipStatus::AWAITING_SIGNATURE ("Aguardando Assinatura") → "aguardando_assinatura"
     */
    private function normalizeStatusKey(InternshipStatus $status): string
    {
        return Str::slug($status->value, '_');
    }
}
