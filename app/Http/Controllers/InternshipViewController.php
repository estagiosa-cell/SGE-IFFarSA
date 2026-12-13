<?php

namespace App\Http\Controllers;

use App\Enums\InternshipStatus;
use App\Http\Requests\UpdateAdvisorGradesRequest;
use App\Models\Course;
use App\Models\Internship;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controlador para visualização de estágios por parte de orientadores e coordenadores.
 *
 * Este controlador lida com a listagem e visualização de estágios,
 * aplicando filtros e regras de permissão com base no perfil do usuário logado.
 */
class InternshipViewController extends Controller
{
    use AuthorizesRequests;

    /**
     * Exibe uma lista de estágios com base no perfil do usuário (orientador ou coordenador).
     *
     * Aplica filtros de pesquisa, status, orientador e matrícula.
     * A ordenação prioriza os status que requerem mais atenção.
     *
     * @return View
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Internship::class);

        $user = Auth::user();
        $advisors = collect();
        $courses = collect();
        $statusOptions = InternshipStatus::options();
        $orderBy = $request->get('order_by', 'status_priority'); // Padrão: ordenação por prioridade de status

        if ($user->can('is-orientador')) {
            // Orientadores veem apenas os estágios que eles orientam.
            $query = $user->advisedInternships();

            // Aplica os filtros padrão da requisição na query.
            $query->applyStandardFilters($request, [
                'skip_name_search' => true,
            ]);

            // Aplica ordenação
            $query = $query->select([
                'id', 'student_name', 'student_email', 'student_registration_number',
                'status', 'start_date', 'end_date',
                'advisor_id', 'course_id', 'company_name',
                'company_legal_identifier', 'updated_at', 'supervisor_name',
                'evaluation_grade', 'internship_type_weight', 'report_weight', 'presentation_weight',
                'report_grade', 'presentation_grade', 'consolidated_grade',
            ])
                ->with(['course:id,name', 'advisor:id,name']);
            $query->applyStandardOrdering($orderBy);

            $internships = $query->search($request->input('search'), ['student_name'], ! $request->filled('order_by'))
                ->paginate(100)
                ->withQueryString();
        } elseif ($user->can('is-coordenador')) {
            // Coordenadores veem estágios dos cursos que coordenam ou que eles próprios orientam.
            $courses = Course::where('coordinator_id', $user->id)
                ->orWhere('secondary_coordinator_id', $user->id)
                ->orderBy('name')
                ->get(['id', 'name']);
            $courseIds = $courses->pluck('id');

            $query = Internship::where(function ($q) use ($courseIds, $user) {
                $q->whereIn('course_id', $courseIds)
                    ->orWhere('advisor_id', $user->id);
            });

            // Aplica os filtros padrão da requisição na query.
            $query->applyStandardFilters($request, [
                'allow_advisor_filter' => true,
                'allow_course_filter' => true,
                'skip_name_search' => true,
            ]);

            // Aplica ordenação
            $query = $query->select([
                'id', 'student_name', 'student_email', 'student_registration_number',
                'status', 'start_date', 'end_date',
                'advisor_id', 'course_id', 'company_name',
                'company_legal_identifier', 'updated_at', 'supervisor_name',
                'evaluation_grade', 'internship_type_weight', 'report_weight', 'presentation_weight',
                'report_grade', 'presentation_grade', 'consolidated_grade',
            ])
                ->with(['course:id,name', 'advisor:id,name']);
            $query->applyStandardOrdering($orderBy);

            $internships = $query->search($request->input('search'), ['student_name'], ! $request->filled('order_by'))
                ->paginate(100)
                ->withQueryString();

            // Busca orientadores que orientam estágios dos cursos coordenados para popular o filtro.
            $advisorIds = Internship::whereIn('course_id', $courseIds)
                ->distinct()
                ->pluck('advisor_id');

            $advisors = User::whereIn('id', $advisorIds)
                ->whereIn('role', ['orientador', 'coordenador'])
                ->whereNull('deactivated_at')
                ->orderBy('name')
                ->get(['id', 'name']);
        } else {
            // Se o usuário não for orientador nem coordenador, bloqueia o acesso.
            abort(403);
        }

        $activeFilters = collect([
            request('search'),
            request('registration'),
            request('status'),
            request('end_date_from'),
            request('end_date_to'),
        ]);
        if (auth()->user()->can('is-coordenador')) {
            $activeFilters->push(request('advisor'));
            $activeFilters->push(request('course_id'));
        }
        if ($orderBy && $orderBy !== 'status_priority') {
            $activeFilters->push($orderBy);
        }
        $activeFiltersCount = $activeFilters->filter(fn ($v) => filled($v))->count();

        return view('internship-view.index', compact('internships', 'advisors', 'courses', 'statusOptions', 'orderBy', 'activeFiltersCount'));
    }

    /**
     * Exibe os detalhes de um estágio específico.
     *
     * Garante que o usuário (orientador ou coordenador) tenha permissão
     * para visualizar o estágio solicitado.
     *
     * @param  Internship  $internship  O estágio a ser exibido.
     * @return View
     */
    public function show(Internship $internship)
    {
        $this->authorize('view', $internship);

        // Carrega os relacionamentos para evitar N+1 queries na view.
        $internship->load(['advisor:id,name', 'course:id,name,coordinator_id,secondary_coordinator_id']);

        return view('internship-view.show', compact('internship'));
    }

    /**
     * Registra as notas do relatório e da apresentação pelo orientador responsável.
     */
    public function updateAdvisorGrades(UpdateAdvisorGradesRequest $request, Internship $internship): RedirectResponse
    {
        $data = $request->validated();
        if ($internship->report_weight === 0) {
            $data['report_grade'] = 0.0;
        }
        if ($internship->presentation_weight === 0) {
            $data['presentation_grade'] = 0.0;
        }
        $data['consolidated_grade'] = $internship->calculateConsolidatedGrade($data);

        $internship->update($data);

        activity('internships')
            ->performedOn($internship)
            ->causedBy($request->user())
            ->withProperties([
                'report_grade' => $internship->report_grade,
                'presentation_grade' => $internship->presentation_grade,
                'consolidated_grade' => $internship->consolidated_grade,
            ])
            ->log('Notas do relatório e da apresentação atualizadas');

        return redirect()
            ->route('internship-view.show', $internship)
            ->with('message', 'Notas atualizadas com sucesso!')
            ->with('messageType', 'success');
    }
}
