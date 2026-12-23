<?php

namespace Database\Seeders;

use App\Enums\InternshipStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Internship;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;

/**
 * Popula dados realistas e verificáveis para validar todos os filtros,
 * cálculos e casos de borda do módulo de Relatórios do Sistema (/reports).
 *
 * Executar com: ./vendor/bin/sail artisan db:seed --class=ReportsDemoSeeder
 */
class ReportsDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $admin = User::firstOrCreate(
                ['email' => 'admin@teste.com'],
                [
                    'name' => 'Administrador',
                    'role' => UserRole::ADMIN,
                    'password' => Hash::make('123'),
                ]
            );

            $advisorOne = User::firstOrCreate(
                ['email' => 'orientador.demo1@teste.com'],
                [
                    'name' => 'Prof. Ana Orientadora (Demo)',
                    'role' => UserRole::ORIENTADOR,
                    'password' => Hash::make('123'),
                ]
            );

            $advisorTwo = User::firstOrCreate(
                ['email' => 'orientador.demo2@teste.com'],
                [
                    'name' => 'Prof. Bruno Orientador (Demo)',
                    'role' => UserRole::ORIENTADOR,
                    'password' => Hash::make('123'),
                ]
            );

            $courses = [
                'computacao' => Course::firstOrCreate(['name' => 'Licenciatura em Computação']),
                'agropecuaria' => Course::firstOrCreate(['name' => 'Técnico em Agropecuária']),
                'administracao' => Course::firstOrCreate(['name' => 'Técnico em Administração']),
                'alimentos' => Course::firstOrCreate(['name' => 'Tecnologia em Alimentos']),
            ];

            // Remove execuções anteriores deste seeder para manter idempotência
            $previousIds = Internship::withTrashed()
                ->where('student_registration_number', 'like', 'DEMO-RPT-%')
                ->pluck('id');

            if ($previousIds->isNotEmpty()) {
                Activity::query()
                    ->where('subject_type', (new Internship)->getMorphClass())
                    ->whereIn('subject_id', $previousIds)
                    ->delete();

                DB::table('internship_amendments')->whereIn('internship_id', $previousIds)->delete();
                Internship::withTrashed()->whereIn('id', $previousIds)->forceDelete();
            }

            $seq = 1;
            $makeInternship = function (array $overrides) use (&$seq, $advisorOne): Internship {
                $num = str_pad((string) $seq++, 3, '0', STR_PAD_LEFT);
                $createdAt = $overrides['created_at'] ?? Carbon::parse('2026-08-01 10:00:00');
                $updatedAt = $overrides['updated_at'] ?? $createdAt;
                unset($overrides['created_at'], $overrides['updated_at']);

                $attributes = array_merge([
                    'advisor_id' => $advisorOne->id,
                    'student_name' => "Estagiário Demo {$num}",
                    'student_email' => "demo.{$num}@aluno.iffar.edu.br",
                    'student_registration_number' => "DEMO-RPT-{$num}",
                    'student_year_semester' => '2026/2',
                    'student_birth_date' => '2004-05-10',
                    'student_is_adult' => true,
                    'student_rg' => "100000{$num}",
                    'student_rg_issuer' => 'SSP/RS',
                    'student_rg_issue_date' => '2020-01-15',
                    'student_cpf' => "000.000.000-{$num[1]}{$num[2]}",
                    'student_phone' => '(55) 99999-0000',
                    'student_address_street' => 'Rua Demo',
                    'student_address_number' => $num,
                    'student_address_neighborhood' => 'Centro',
                    'student_address_city' => 'Santo Augusto',
                    'student_address_state' => 'RS',
                    'student_address_zip' => '98590-000',
                    'company_legal_identifier' => '11.111.111/0001-11',
                    'company_name' => 'Empresa Alpha Ltda',
                    'supervisor_name' => 'Supervisor Alpha',
                    'supervisor_phone' => '(55) 3333-0000',
                    'supervisor_email' => 'sup@alpha.com',
                    'supervisor_role' => 'Coordenador Técnico',
                    'supervisor_qualification' => 'Ensino Superior',
                    'activities' => 'Atividades de estágio supervisionado (demo).',
                    'start_date' => '2026-08-15',
                    'end_date' => '2026-12-15',
                    'status' => InternshipStatus::IN_PROGRESS,
                    'internship_type_weight' => 10,
                    'great_value' => 10.0,
                    'very_good_value' => 8.0,
                    'good_value' => 6.0,
                    'satisfactory_value' => 4.0,
                    'unsatisfactory_value' => 2.0,
                ], $overrides);

                return activity()->withoutLogging(function () use ($attributes, $createdAt, $updatedAt) {
                    $internship = Internship::create($attributes);
                    DB::table('internships')
                        ->where('id', $internship->id)
                        ->update([
                            'created_at' => $createdAt,
                            'updated_at' => $updatedAt,
                        ]);

                    return $internship->fresh();
                });
            };

            $logStatus = function (Internship $internship, string $status, string $at) use ($admin): void {
                $activity = activity('internships')
                    ->performedOn($internship)
                    ->causedBy($admin)
                    ->event('updated')
                    ->log('updated');

                // Garante que o JSON salvo contenha attribute_changes corretamente no PostgreSQL
                DB::table('activity_log')
                    ->where('id', $activity->id)
                    ->update([
                        'attribute_changes' => json_encode(['attributes' => ['status' => $status]]),
                        'created_at' => Carbon::parse($at),
                        'updated_at' => Carbon::parse($at),
                    ]);
            };

            $logCancelReason = function (Internship $internship, string $reason, string $at) use ($admin): void {
                $activity = activity('internships')
                    ->performedOn($internship)
                    ->causedBy($admin)
                    ->withProperties(['motivo' => $reason])
                    ->log('Estágio cancelado com motivo');

                DB::table('activity_log')
                    ->where('id', $activity->id)
                    ->update([
                        'created_at' => Carbon::parse($at),
                        'updated_at' => Carbon::parse($at),
                    ]);
            };

            $logDocGenerated = function (Internship $internship, string $docType, string $at) use ($admin): void {
                $activity = activity('internships')
                    ->performedOn($internship)
                    ->causedBy($admin)
                    ->withProperties(['document_type' => $docType])
                    ->log('Documento gerado');

                DB::table('activity_log')
                    ->where('id', $activity->id)
                    ->update([
                        'created_at' => Carbon::parse($at),
                        'updated_at' => Carbon::parse($at),
                    ]);
            };

            // --- Licenciatura em Computação ---
            // Concluído no prazo, nota 95%
            $i1 = $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Alice Computação (No Prazo)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-08-10',
                'created_at' => Carbon::parse('2026-08-01 09:00:00'),
                'evaluation_grade' => 9.5,
                'company_legal_identifier' => '00.000.001/0001-01',
                'company_name' => 'Escola Estadual Norte',
                'supervisor_name' => 'Carlos Mendes',
            ]);
            $logStatus($i1, InternshipStatus::RELEASED->value, '2026-08-06 14:00:00'); // 5.21 dias, no prazo

            // Concluído no mesmo dia do start_date às 15:00 (deve contar como NO PRAZO)
            $i2 = $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Bruno Computação (Mesmo Dia)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-08-20',
                'created_at' => Carbon::parse('2026-08-10 10:00:00'),
                'evaluation_grade' => 8.5,
                'company_legal_identifier' => '00.000.001/0001-01',
                'company_name' => 'Escola Estadual Sul', // Mesmo CNPJ, nome diferente
                'supervisor_name' => 'Diana Silva',
            ]);
            $logStatus($i2, InternshipStatus::RELEASED->value, '2026-08-20 15:00:00'); // 10.21 dias, no prazo

            // Concluído COM 2 aditivos (1 estágio com aditivo, 2 termos aditivos)
            $i3 = $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorTwo->id,
                'student_name' => 'Carla Computação (2 Aditivos)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-09-01',
                'created_at' => Carbon::parse('2026-08-20 08:00:00'),
                'evaluation_grade' => 7.2,
                'supervisor_name' => 'Carlos Mendes',
            ]);
            $logStatus($i3, InternshipStatus::RELEASED->value, '2026-09-05 08:00:00'); // Fora do prazo (16 dias)
            $i3->amendments()->create();
            $logDocGenerated($i3, 'aditivo_prorrogacao', '2026-10-01 10:00:00');
            $logStatus($i3, InternshipStatus::RELEASED->value, '2026-10-04 10:00:00'); // Aditivo: 3 dias
            $i3->amendments()->create();

            // Pendente e Aguardando Assinatura (para testar coursesChart com todos os 6 status)
            $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Diego Computação (Pendente)',
                'status' => InternshipStatus::PENDING,
                'start_date' => '2026-11-10',
                'created_at' => Carbon::parse('2026-11-01 11:00:00'),
            ]);
            $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Eva Computação (Aguardando)',
                'status' => InternshipStatus::AWAITING_SIGNATURE,
                'start_date' => '2026-11-15',
                'created_at' => Carbon::parse('2026-11-05 11:00:00'),
            ]);

            // Cancelados: 1 com 2 motivos (deve usar o último), 1 sem motivo
            $iCancel1 = $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Fábio Computação (Cancelado Motivo)',
                'status' => InternshipStatus::CANCELLED,
                'start_date' => '2026-09-10',
                'created_at' => Carbon::parse('2026-09-01 09:00:00'),
            ]);
            $logCancelReason($iCancel1, 'Desistencia', '2026-09-12 09:00:00');
            $logCancelReason($iCancel1, 'Sipac Pendente', '2026-09-15 14:00:00');

            $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Gisele Computação (Cancelado Sem Motivo)',
                'status' => InternshipStatus::CANCELLED,
                'start_date' => '2026-09-20',
                'created_at' => Carbon::parse('2026-09-10 09:00:00'),
            ]);

            // --- Técnico em Agropecuária ---
            $a1 = $makeInternship([
                'course_id' => $courses['agropecuaria']->id,
                'advisor_id' => $advisorTwo->id,
                'student_name' => 'Henrique Agro (Concluído 65%)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-08-31',
                'created_at' => Carbon::parse('2026-08-25 18:30:00'), // No último dia do mês após 00:00
                'evaluation_grade' => 6.5,
                'company_legal_identifier' => '22.222.222/0001-22',
                'company_name' => 'Cooperativa Rural Beta',
                'supervisor_name' => 'Marcos Souza',
            ]);
            $logStatus($a1, InternshipStatus::IN_PROGRESS->value, '2026-08-28 18:30:00'); // 3 dias, no prazo

            // Concluído com great_value = 0 (não deve distorcer média nem dividir por zero)
            $makeInternship([
                'course_id' => $courses['agropecuaria']->id,
                'advisor_id' => $advisorTwo->id,
                'student_name' => 'Igor Agro (Great Value Zero)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-09-12',
                'created_at' => Carbon::parse('2026-09-01 10:00:00'),
                'evaluation_grade' => 5.0,
                'great_value' => 0.0,
                'supervisor_name' => '   ', // Espaço em branco: não deve contar como supervisor
            ]);

            // Cancelado com motivo + cancelado que foi reaberto (não pode contar em cancelamentos)
            $aCancel = $makeInternship([
                'course_id' => $courses['agropecuaria']->id,
                'advisor_id' => $advisorTwo->id,
                'student_name' => 'Julia Agro (Cancelado)',
                'status' => InternshipStatus::CANCELLED,
                'start_date' => '2026-10-05',
                'created_at' => Carbon::parse('2026-10-01 09:00:00'),
            ]);
            $logCancelReason($aCancel, 'Fora do prazo', '2026-10-03 10:00:00');

            $aReopened = $makeInternship([
                'course_id' => $courses['agropecuaria']->id,
                'advisor_id' => $advisorTwo->id,
                'student_name' => 'Lucas Agro (Reaberto)',
                'status' => InternshipStatus::IN_PROGRESS,
                'start_date' => '2026-10-10',
                'created_at' => Carbon::parse('2026-10-02 09:00:00'),
            ]);
            $logCancelReason($aReopened, 'Cancelamento antigo', '2026-10-04 10:00:00');
            $logStatus($aReopened, InternshipStatus::IN_PROGRESS->value, '2026-10-08 10:00:00');

            // --- Técnico em Administração ---
            $adm1 = $makeInternship([
                'course_id' => $courses['administracao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Marina Admin (Concluído 50%)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-10-15',
                'created_at' => Carbon::parse('2026-10-01 08:00:00'),
                'evaluation_grade' => 5.0,
                'company_legal_identifier' => '33.333.333/0001-33',
                'company_name' => 'Prefeitura Municipal Demo',
                'supervisor_name' => 'Paula Costa',
            ]);
            $logStatus($adm1, InternshipStatus::RELEASED->value, '2026-10-11 08:00:00'); // 10 dias

            // --- Tecnologia em Alimentos ---
            // Registro antes de 14/07/2026 (não deve entrar na tramitação, mas deve entrar nos demais relatórios)
            $makeInternship([
                'course_id' => $courses['alimentos']->id,
                'advisor_id' => $advisorTwo->id,
                'student_name' => 'Nelson Alimentos (Pré-2026-07-14)',
                'status' => InternshipStatus::COMPLETED,
                'start_date' => '2026-06-15',
                'created_at' => Carbon::parse('2026-06-01 09:00:00'),
                'evaluation_grade' => 9.0,
                'company_legal_identifier' => '44.444.444/0001-44',
                'company_name' => 'Indústria Alimentos Gamma',
                'supervisor_name' => 'Renata Oliveira',
            ]);

            // Liberado (para cobrir o status Liberado)
            $makeInternship([
                'course_id' => $courses['alimentos']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Olívia Alimentos (Liberado)',
                'status' => InternshipStatus::RELEASED,
                'start_date' => '2026-12-01',
                'created_at' => Carbon::parse('2026-11-20 09:00:00'),
                'supervisor_name' => 'Renata Oliveira',
            ]);

            // Soft-deleted com aditivo e motivo de cancelamento (não pode entrar em nenhuma métrica)
            $deleted = $makeInternship([
                'course_id' => $courses['computacao']->id,
                'advisor_id' => $advisorOne->id,
                'student_name' => 'Pedro Excluído (Soft Delete)',
                'status' => InternshipStatus::CANCELLED,
                'start_date' => '2026-09-01',
                'created_at' => Carbon::parse('2026-08-25 09:00:00'),
            ]);
            $deleted->amendments()->create();
            $logCancelReason($deleted, 'Registro excluído', '2026-08-28 09:00:00');
            $deleted->delete();
        });
    }
}
