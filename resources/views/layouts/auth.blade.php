@extends('layouts.app')

@section('content')
    {{-- Header para telas pequenas --}}
    <header class="navbar navbar-dark bg-primary d-lg-none shadow-sm sticky-top">
        <div class="container-fluid">
            <button class="navbar-toggler border-0 p-2" type="button" data-bs-toggle="offcanvas"
                data-bs-target="#sidebarOffcanvas" aria-controls="sidebarOffcanvas" aria-label="Abrir menu">
                <i class="bi bi-layout-sidebar-inset fs-5" aria-hidden="true"></i>
            </button>
            <span class="navbar-brand fw-semibold fs-5 position-absolute start-50 translate-middle-x mb-0">
                SGE-IFFarSA
            </span>
        </div>
    </header>

    <div class="sge-shell">
        <x-sidebar />

        <main class="sge-main pb-3">
            @yield('main-content')
        </main>
    </div>
@endsection
