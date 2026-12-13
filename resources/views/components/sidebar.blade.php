{{-- Sidebar para telas grandes --}}
<aside class="sge-sidebar d-none d-lg-flex flex-column vh-100 p-3 border-end position-sticky top-0">
    <div class="d-flex align-items-center gap-2 sge-sidebar-pad py-1 mb-3">
        <img src="{{ Vite::asset('resources/images/favicon.svg') }}" alt="Logo IFFarSA" style="height: 24px; width: auto;">
        <span class="fw-semibold fs-6 text-dark">SGE-IFFarSA</span>
    </div>
    <div class="flex-grow-1 overflow-y-auto overflow-x-hidden">
        <x-sidebar-nav />
    </div>
    <div class="mt-auto pt-3 border-top">
        <div class="d-flex align-items-center gap-2 sge-sidebar-pad mb-2 text-muted small">
            <i class="bi bi-person-circle fs-6"></i>
            <span class="text-truncate fw-medium text-dark">{{ Auth::user()->name }}</span>
        </div>
        <form action="{{ route('logout') }}" method="post">
            @csrf
            <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                <i class="bi bi-box-arrow-right me-1"></i>
                Sair
            </button>
        </form>
    </div>
</aside>

{{-- Offcanvas para telas pequenas --}}
<div class="offcanvas offcanvas-start" tabindex="-1" id="sidebarOffcanvas">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title d-flex align-items-center" id="sidebarOffcanvasLabel">
            <img src="{{ Vite::asset('resources/images/favicon.svg') }}" alt="Logo IFFarSA" class="me-2" style="height: 24px; width: auto;">
            SGE-IFFarSA
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body sge-sidebar d-flex flex-column p-3">
        <div class="flex-grow-1 overflow-y-auto overflow-x-hidden">
            <x-sidebar-nav />
        </div>
        <div class="mt-auto pt-3 border-top">
            <div class="d-flex align-items-center gap-2 sge-sidebar-pad mb-2 text-muted small">
                <i class="bi bi-person-circle fs-6"></i>
                <span class="text-truncate fw-medium text-dark">{{ Auth::user()->name }}</span>
            </div>
            <form action="{{ route('logout') }}" method="post">
                @csrf
                <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                    <i class="bi bi-box-arrow-right me-1"></i>
                    Sair
                </button>
            </form>
        </div>
    </div>
</div>
