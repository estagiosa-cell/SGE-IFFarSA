@props([
    'icon' => '',
    'active' => false,
    'route' => null,
])

@php
    $isActive = $active;
    if ($route) {
        $isActive = request()->routeIs($route);

        // Para rotas de recurso (como admin.courses.index), também ativa nos sub-recursos
        if (!$isActive && str_contains($route, '.index')) {
            $routeBase = substr($route, 0, strrpos($route, '.index')) . '.*';
            $isActive = request()->routeIs($routeBase);
        }
    }
    $url = $route ? route($route) : '#';
@endphp

<li class="nav-item">
    <a class="sge-sidebar-link nav-link {{ $isActive ? 'active' : '' }}"
        href="{{ $url }}"
        @if($isActive) aria-current="page" @endif>
        @if ($icon)
            <i class="bi bi-{{ $icon }} sge-sidebar-icon" aria-hidden="true"></i>
        @endif
        <span class="sge-sidebar-label">{{ $slot }}</span>
    </a>
</li>
