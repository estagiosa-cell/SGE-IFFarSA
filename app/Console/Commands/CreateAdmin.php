<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRules;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:create';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cria um usuário Administrador no sistema.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Este comando precisa de um terminal interativo.');

            return self::FAILURE;
        }

        try {
            $name = $this->askText(
                'Nome completo',
                'name',
                ['required', 'string', 'max:255'],
                transform: static fn (string $value): string => trim($value),
            );

            $email = $this->askEmail('E-mail do administrador');

            $plainPassword = password(
                label: 'Senha (8–64 caracteres, maiúscula, minúscula, número e símbolo)',
                required: true,
                validate: fn (string $value): ?string => $this->validationError(
                    'password',
                    $value,
                    ['required', PasswordRules::min(8)->max(64)->mixedCase()->numbers()->symbols()->uncompromised()],
                ),
            );

            password(
                label: 'Confirme a senha',
                required: true,
                validate: fn (string $value): ?string => $value !== $plainPassword
                    ? 'As senhas não conferem.'
                    : null,
            );

            $this->newLine();
            $this->table(['Campo', 'Valor'], [
                ['Nome', $name],
                ['E-mail', $email],
                ['Perfil', UserRole::ADMIN->label()],
            ]);

            if (! confirm('Criar esta conta de Administrador?', default: false)) {
                $this->comment('Criação cancelada. Nenhum registro foi criado.');

                return self::FAILURE;
            }

            User::create([
                'name' => $name,
                'email' => $email,
                'role' => UserRole::ADMIN,
                'password' => $plainPassword,
            ]);
        } catch (Throwable) {
            $this->error('Não foi possível criar o administrador. Nenhum novo registro foi mantido.');

            return self::FAILURE;
        }

        $this->info('Conta de Administrador criada com sucesso. No primeiro login, o sistema solicitará a autorização da conta Google configurada.');

        return self::SUCCESS;
    }

    /**
     * Prompt for a text value and validate it before accepting the response.
     *
     * @param  array<int, mixed>  $rules
     */
    private function askText(string $label, string $attribute, array $rules, ?Closure $transform = null): string
    {
        $value = text(
            $label,
            required: true,
            validate: fn (string $value): ?string => $this->validationError(
                $attribute,
                $transform === null ? $value : $transform($value),
                $rules
            ),
            transform: $transform,
        );

        return $transform === null ? $value : $transform($value);
    }

    private function askEmail(string $label): string
    {
        $value = text(
            $label,
            required: true,
            validate: function (string $value): ?string {
                $email = mb_strtolower(trim($value));
                $error = $this->validationError('email', $email, [
                    'required',
                    'string',
                    'email:rfc',
                    'regex:/^[^@\s]+@[^@\s.]+(?:\.[^@\s.]+)+$/',
                    'max:255',
                ]);

                if ($error !== null) {
                    return $error;
                }

                return User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->exists()
                    ? 'Este e-mail já está cadastrado.'
                    : null;
            },
            transform: static fn (string $value): string => mb_strtolower(trim($value)),
        );

        return mb_strtolower(trim($value));
    }

    /**
     * @param  array<int, mixed>  $rules
     */
    private function validationError(string $attribute, string $value, array $rules): ?string
    {
        $message = Validator::make([$attribute => $value], [$attribute => $rules])
            ->errors()
            ->first($attribute);

        return $message === '' ? null : $message;
    }
}
