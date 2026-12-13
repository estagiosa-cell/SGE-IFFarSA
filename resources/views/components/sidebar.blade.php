@php
    $user = Auth::user();
    $userName = $user?->name ?? 'Usuário';
    $userEmail = $user?->email ?? '';
    $userRoleLabel = $user?->role instanceof \App\Enums\UserRole
        ? $user->role->label()
        : ($user?->role ? \App\Enums\UserRole::tryFrom((string) $user->role)?->label() : null);
    $initials = collect(preg_split('/\s+/', trim($userName)))
        ->filter()
        ->take(2)
        ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp

<aside
    class="sge-sidebar offcanvas-lg offcanvas-start border-end"
    tabindex="-1"
    id="sidebarOffcanvas"
    aria-labelledby="sidebarOffcanvasLabel"
>
    <div class="sge-sidebar-inner d-flex flex-column w-100">
        {{-- Cabeçalho / Marca --}}
        <div class="sge-sidebar-header d-flex align-items-center justify-content-between gap-2">
            <a href="{{ auth()->user()->can('is-admin') ? route('admin.dashboard') : (auth()->user()->can('is-direcao-ensino') ? route('teaching-director.index') : route('internship-view.index')) }}"
                class="sge-sidebar-brand d-flex align-items-center gap-2 text-decoration-none min-w-0"
                id="sidebarOffcanvasLabel">
                <img src="{{ Vite::asset('resources/images/favicon.svg') }}" alt="Logo IFFarSA" class="sge-sidebar-logo">
                <span class="fw-semibold text-truncate">SGE-IFFarSA</span>
            </a>
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas"
                data-bs-target="#sidebarOffcanvas" aria-label="Fechar menu"></button>
        </div>

        {{-- Navegação --}}
        <div class="sge-sidebar-scroll flex-grow-1">
            <x-sidebar-nav />
        </div>

        {{-- Rodapé / Perfil + Sair --}}
        <div class="sge-sidebar-footer border-top">
            <div class="sge-sidebar-profile d-flex flex-column gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="sge-sidebar-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : 'U' }}</span>
                    <div class="sge-sidebar-profile-info min-w-0 flex-grow-1">
                        <div class="sge-sidebar-profile-name text-truncate">{{ $userName }}</div>
                        @if($userEmail !== '')
                            <div class="sge-sidebar-profile-email text-truncate">{{ $userEmail }}</div>
                        @endif
                    </div>
                </div>
                @if($userRoleLabel)
                    <div class="sge-sidebar-profile-role-row">
                        <span class="sge-sidebar-profile-role">{{ $userRoleLabel }}</span>
                    </div>
                @endif
            </div>

            <form action="{{ route('logout') }}" method="post">
                @csrf
                <button type="submit" class="btn btn-outline-danger btn-sm w-100 sge-sidebar-logout">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                    <span>Sair</span>
                </button>
            </form>
        </div>
    </div>
</aside>
