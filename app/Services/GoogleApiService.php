<?php

namespace App\Services;

use Google_Client;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

/**
 * Serviço para gerenciar a integração com as APIs do Google.
 *
 * Responsável por inicializar o cliente da API do Google, gerenciar tokens de acesso
 * (incluindo renovação automática via sessão ou refresh_token criptografado do admin)
 * e fornecer o cliente configurado para uso em outras partes do sistema.
 */
class GoogleApiService
{
    /**
     * Instância do cliente da API do Google.
     */
    public Google_Client $client;

    /**
     * Inicializa o cliente Google com configuração e token da sessão
     * (ou restaura a partir do refresh_token criptografado do administrador).
     */
    public function __construct(?Google_Client $client = null)
    {
        $this->client = $client ?? new Google_Client;
        $this->client->setClientId(config('services.google.client_id'));
        $this->client->setClientSecret(config('services.google.client_secret'));
        $this->client->setRedirectUri(config('services.google.redirect'));

        if (Session::has('google_oauth_token')) {
            $token = Session::get('google_oauth_token');
            $this->client->setAccessToken($token);

            if ($this->client->isAccessTokenExpired()) {
                $this->refreshToken($this->client->getRefreshToken() ?: $this->storedAdminRefreshToken());
            }

            return;
        }

        // Quando a sessão expira mas o admin volta autenticado via "Lembrar de mim",
        // restaura o access_token usando o refresh_token criptografado no banco.
        $storedRefreshToken = $this->storedAdminRefreshToken();
        if ($storedRefreshToken !== null) {
            $this->refreshToken($storedRefreshToken);
        }
    }

    /**
     * Renova o token de acesso usando o refresh_token.
     */
    protected function refreshToken(?string $refreshToken = null): void
    {
        $refreshToken = $refreshToken ?: $this->client->getRefreshToken();

        if (! $refreshToken) {
            $this->handleTokenFailure();
        }

        $newToken = $this->client->fetchAccessTokenWithRefreshToken($refreshToken);

        if (! is_array($newToken) || isset($newToken['error'])) {
            $this->handleTokenFailure();
        }

        // Preserva o refresh_token (ou atualiza se o Google rotacionou).
        $effectiveRefreshToken = ! empty($newToken['refresh_token'])
            ? $newToken['refresh_token']
            : $refreshToken;

        $newToken['refresh_token'] = $effectiveRefreshToken;
        $this->client->setAccessToken($newToken);
        Session::put('google_oauth_token', $newToken);

        if (Auth::user()?->can('is-admin')) {
            Auth::user()->storeGoogleRefreshToken($effectiveRefreshToken);
        }
    }

    /**
     * Retorna o refresh_token criptografado do administrador autenticado, se existir.
     */
    protected function storedAdminRefreshToken(): ?string
    {
        $user = Auth::user();

        if ($user === null || ! $user->can('is-admin')) {
            return null;
        }

        return filled($user->google_refresh_token) ? $user->google_refresh_token : null;
    }

    /**
     * Lida com falhas na renovação do token.
     *
     * Remove o refresh_token persistido, desloga o usuário, invalida a sessão
     * e redireciona para a página de login.
     */
    protected function handleTokenFailure(): never
    {
        Auth::user()?->clearGoogleRefreshToken();

        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        throw new HttpResponseException(
            redirect()->route('login')
                ->with('message', 'Sua sessão do Google expirou. Faça login novamente.')
                ->with('messageType', 'warning')
        );
    }

    /**
     * Retorna a instância do cliente Google configurado.
     *
     * @return Google_Client A instância do cliente da API do Google.
     */
    public function getClient(): Google_Client
    {
        return $this->client;
    }
}
