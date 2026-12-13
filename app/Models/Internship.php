<?php

namespace App\Models;

use App\Enums\InternshipStatus;
use App\Traits\Searchable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Model que representa um estágio.
 *
 * Gerencia todas as informações relacionadas a um estágio, incluindo dados do estudante,
 * empresa concedente, supervisor, orientador, carga horária, avaliações e status.
 */
class Internship extends Model
{
    use HasActivity;
    use Searchable;
    use SoftDeletes;

    public const MINIMUM_AGE_YEARS = 16;

    /**
     * Configura as opções de log de atividade para o Spatie ActivityLog.
     *
     * Rastreia automaticamente mudanças nas colunas de status, orientador e datas críticas.
     * Apenas alterações efetivas (dirty) são registradas.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'advisor_id', 'start_date', 'end_date'])
            ->logOnlyDirty()
            ->useLogName('internships');
    }

    /**
     * Os atributos que podem ser atribuídos em massa.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        // Chaves Estrangeiras
        'advisor_id',
        'course_id',

        // Dados do Aluno
        'student_name',
        'student_email',
        'student_registration_number',
        'student_year_semester',
        'student_birth_date',
        'student_is_adult',
        'student_rg',
        'student_rg_issuer',
        'student_rg_issue_date',
        'student_cpf',
        'student_phone',
        'student_address_street',
        'student_address_number',
        'student_address_complement',
        'student_address_neighborhood',
        'student_address_city',
        'student_address_state',
        'student_address_zip',

        // Dados da Concedente
        'company_legal_identifier',
        'company_name',
        'company_phone',
        'company_email',
        'company_address_street',
        'company_address_number',
        'company_address_complement',
        'company_address_neighborhood',
        'company_address_city',
        'company_address_state',
        'company_address_zip',
        'company_representative_name',
        'company_representative_role',
        'field_of_activity',
        'professional_council',
        'council_registration_number',
        'process_number',

        // Dados do Responsável Legal
        'legal_guardian_name',
        'legal_guardian_cpf',
        'legal_guardian_kinship',
        'legal_guardian_email',

        // Dados do Supervisor
        'supervisor_name',
        'supervisor_phone',
        'supervisor_email',
        'supervisor_role',
        'supervisor_qualification',
        'supervisor_training',
        'supervisor_experience',

        // Dados do Estágio
        'internship_type_name',
        'activities',
        'start_date',
        'end_date',
        'status',
        'notes',
        'internship_sector',
        'required_hours',
        'internship_type_weight',
        'report_weight',
        'presentation_weight',
        'has_workload_exception',

        // Carga Horária
        'hours_sunday',
        'hours_monday',
        'hours_tuesday',
        'hours_wednesday',
        'hours_thursday',
        'hours_friday',
        'hours_saturday',

        // Remuneração
        'is_remunerated',
        'grant_value',
        'transportation_allowance',

        // Avaliação
        'evaluation_grade',
        'report_grade',
        'presentation_grade',
        'consolidated_grade',
        'great_value',
        'very_good_value',
        'good_value',
        'satisfactory_value',
        'unsatisfactory_value',

        // Google Docs
        'google_docs_id',

        // Avaliação do Supervisor
        'evaluation_supervisor_email',
        'evaluation_supervisor_name',
        'evaluation_has_academic_background',
        'evaluation_completed_workload',
        'evaluation_training_course',
        'evaluation_education_level',
        'evaluation_job_role',
        'evaluation_experience_time',
        'evaluation_performance',
        'evaluation_comprehension',
        'evaluation_technical_knowledge',
        'evaluation_organization',
        'evaluation_initiative',
        'evaluation_attendance',
        'evaluation_discipline',
        'evaluation_sociability',
        'evaluation_cooperation',
        'evaluation_responsibility',
        'evaluation_considerations',
        'evaluation_suggestions_to_institution',
        'evaluation_performance_issues',
        'evaluation_other_observations',
    ];

    /**
     * Os atributos que devem ser convertidos para tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'student_birth_date' => 'date',
        'student_is_adult' => 'boolean',
        'student_rg_issue_date' => 'date',
        'start_date' => 'date',
        'end_date' => 'date',
        'status' => InternshipStatus::class,
        'is_remunerated' => 'boolean',
        'has_workload_exception' => 'boolean',
        'grant_value' => 'decimal:2',
        'transportation_allowance' => 'decimal:2',
        'evaluation_grade' => 'decimal:1',
        'report_grade' => 'decimal:1',
        'presentation_grade' => 'decimal:1',
        'consolidated_grade' => 'decimal:1',
        'internship_type_weight' => 'integer',
        'report_weight' => 'integer',
        'presentation_weight' => 'integer',
        'hours_sunday' => 'integer',
        'hours_monday' => 'integer',
        'hours_tuesday' => 'integer',
        'hours_wednesday' => 'integer',
        'hours_thursday' => 'integer',
        'hours_friday' => 'integer',
        'hours_saturday' => 'integer',
    ];

    /**
     * Relacionamento: retorna o orientador responsável pelo estágio.
     */
    public function advisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advisor_id');
    }

    /**
     * Relacionamento: retorna o curso ao qual o estágio pertence.
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Relacionamento: retorna os aditivos do estágio.
     */
    public function amendments(): HasMany
    {
        return $this->hasMany(InternshipAmendment::class);
    }

    /**
     * Relacionamento: retorna os períodos de pausa do estágio.
     */
    public function pauses(): HasMany
    {
        return $this->hasMany(InternshipPause::class);
    }

    /**
     * Aplica filtros padrão de listagem de estágios na query.
     *
     * @param  Builder  $query
     * @param  array<string, mixed>  $options
     * @return Builder
     */
    public function scopeApplyStandardFilters($query, Request $request, array $options = [])
    {
        $allowAdvisorFilter = (bool) ($options['allow_advisor_filter'] ?? false);
        $allowCourseFilter = (bool) ($options['allow_course_filter'] ?? false);
        $skipNameSearch = (bool) ($options['skip_name_search'] ?? false);

        if (! $skipNameSearch && $request->filled('search')) {
            $query->search($request->search, 'student_name');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($allowAdvisorFilter && $request->filled('advisor')) {
            $query->where('advisor_id', $request->advisor);
        }

        if ($allowCourseFilter && $request->filled('course_id')) {
            $query->where('course_id', $request->course_id);
        }

        if ($request->filled('registration')) {
            $query->where('student_registration_number', 'like', '%'.$request->registration.'%');
        }

        if ($request->filled('end_date_from')) {
            $query->whereDate('end_date', '>=', $request->end_date_from);
        }

        if ($request->filled('end_date_to')) {
            $query->whereDate('end_date', '<=', $request->end_date_to);
        }

        return $query;
    }

    /**
     * Aplica ordenação padrão na query.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeApplyStandardOrdering($query, ?string $orderBy = 'status_priority')
    {
        switch ($orderBy) {
            case 'name_asc':
                $query->orderBy('student_name', 'asc');
                break;
            case 'name_desc':
                $query->orderBy('student_name', 'desc');
                break;
            case 'start_date_asc':
                $query->orderBy('start_date', 'asc');
                break;
            case 'start_date_desc':
                $query->orderBy('start_date', 'desc');
                break;
            case 'end_date_asc':
                $query->orderBy('end_date', 'asc');
                break;
            case 'end_date_desc':
                $query->orderBy('end_date', 'desc');
                break;
            case 'status_priority':
            default:
                $statusOrderSql = InternshipStatus::orderSql();
                $query->orderByRaw($statusOrderSql)
                    ->latest('end_date')
                    ->latest('updated_at');
                break;
        }

        return $query;
    }

    /**
     * Calcula o total de horas semanais do estágio.
     *
     * @return int Total de horas semanais.
     */
    public function getTotalWeeklyHours(): int
    {
        return collect([
            $this->hours_sunday,
            $this->hours_monday,
            $this->hours_tuesday,
            $this->hours_wednesday,
            $this->hours_thursday,
            $this->hours_friday,
            $this->hours_saturday,
        ])->filter()->sum();
    }

    /**
     * Verifica se o estudante precisa de responsável legal.
     *
     * @return bool True se o estudante for menor de idade, false caso contrário.
     */
    public function needsLegalGuardian(): bool
    {
        return ! $this->student_is_adult;
    }

    /**
     * Calcula a nota da avaliação baseando-se nos valores guardados nos atributos e
     * eventuais dados atualizados (via form ou memória).
     *
     * @param  array  $data  Dados adicionais/sobrescritos (ex: do request)
     * @return float A nota final calculada.
     */
    public function calculateEvaluationGrade(array $data = []): ?float
    {
        $criteria = [
            'evaluation_performance',
            'evaluation_comprehension',
            'evaluation_technical_knowledge',
            'evaluation_organization',
            'evaluation_initiative',
            'evaluation_attendance',
            'evaluation_discipline',
            'evaluation_sociability',
            'evaluation_cooperation',
            'evaluation_responsibility',
        ];

        $totalScore = 0.0;
        $count = 0;

        foreach ($criteria as $criterion) {
            $text = $data[$criterion] ?? $this->{$criterion};
            if (! empty($text)) {
                $totalScore += $this->getEvaluationNumericValue($text, $data);
                $count++;
            }
        }

        return $count > 0 ? round($totalScore / $count, 1) : null;
    }

    /**
     * Verifica se os pesos das três componentes de avaliação foram definidos
     * e totalizam a nota máxima de 10 pontos.
     *
     * @param  array<string, mixed>  $data
     */
    public function hasGradeWeightsConfigured(array $data = []): bool
    {
        $weights = [
            $this->valueFor('internship_type_weight', $data),
            $this->valueFor('report_weight', $data),
            $this->valueFor('presentation_weight', $data),
        ];

        if (in_array(null, $weights, true)) {
            return false;
        }

        return round(array_sum(array_map('floatval', $weights)), 2) === 10.0;
    }

    /**
     * Calcula a nota consolidada a partir das notas da concedente, do relatório
     * e da apresentação. Cada nota já é lançada na escala do seu peso.
     *
     * @param  array<string, mixed>  $data
     */
    public function calculateConsolidatedGrade(array $data = []): ?float
    {
        if (! $this->hasGradeWeightsConfigured($data)) {
            return null;
        }

        $supervisorWeight = (int) $this->valueFor('internship_type_weight', $data);
        $reportWeight = (int) $this->valueFor('report_weight', $data);
        $presentationWeight = (int) $this->valueFor('presentation_weight', $data);

        $grades = [
            $supervisorWeight === 0 ? 0.0 : $this->valueFor('evaluation_grade', $data),
            $reportWeight === 0 ? 0.0 : $this->valueFor('report_grade', $data),
            $presentationWeight === 0 ? 0.0 : $this->valueFor('presentation_grade', $data),
        ];

        if (in_array(null, $grades, true)) {
            return null;
        }

        return round(array_sum(array_map('floatval', $grades)), 1);
    }

    /**
     * Retorna o valor informado para uma atualização ou, quando ausente,
     * o valor persistido no estágio.
     *
     * @param  array<string, mixed>  $data
     */
    private function valueFor(string $attribute, array $data): mixed
    {
        return array_key_exists($attribute, $data) ? $data[$attribute] : $this->{$attribute};
    }

    /**
     * Retorna o valor de uma nota textual (Ótimo, Bom...) respeitando os pesos do estágio.
     */
    public function getEvaluationNumericValue(?string $value, array $data = []): float
    {
        $defaults = [
            'Ótimo' => 2.0,
            'Muito Bom' => 1.5,
            'Bom' => 1.0,
            'Satisfatório' => 0.5,
            'Insatisfatório' => 0.0,
        ];

        if (empty($value)) {
            return 0.0;
        }

        $map = [
            'Ótimo' => 'great_value',
            'Muito Bom' => 'very_good_value',
            'Bom' => 'good_value',
            'Satisfatório' => 'satisfactory_value',
            'Insatisfatório' => 'unsatisfactory_value',
        ];

        $key = $map[$value] ?? null;

        if ($key && isset($data[$key]) && is_numeric($data[$key])) {
            return (float) $data[$key];
        }

        if ($key && isset($this->{$key})) {
            return (float) $this->{$key};
        }

        return $defaults[$value] ?? 0.0;
    }

    /**
     * Retorna a primeira data em que o estudante completa a idade mínima legal para estagiar.
     */
    public static function minimumStartDateForBirthDate(Carbon $birthDate): Carbon
    {
        return $birthDate->copy()->startOfDay()->addYears(self::MINIMUM_AGE_YEARS);
    }

    /**
     * Verifica se o estudante terá pelo menos a idade mínima na data de início do estágio.
     */
    public static function meetsMinimumAgeAtStart(Carbon $birthDate, Carbon $startDate): bool
    {
        return $startDate->copy()->startOfDay()->gte(self::minimumStartDateForBirthDate($birthDate));
    }
}
