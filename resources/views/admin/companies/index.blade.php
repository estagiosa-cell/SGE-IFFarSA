@extends('layouts.auth')

@section('title', 'Gerenciar Partes Concedentes')

@section('main-content')
    <div class="container-fluid mt-4 mx-1">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h4 mb-0">Gerenciar Partes Concedentes</h2>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.companies.index', array_merge(request()->except('show_deleted'), ['show_deleted' => $showDeleted ? 0 : 1])) }}"
                    class="btn btn-outline-{{ $showDeleted ? 'secondary' : 'danger' }}">
                    <i class="bi bi-trash{{ $showDeleted ? '' : '-fill' }} me-2"></i>
                    {{ $showDeleted ? 'Ver Ativos' : 'Ver Deletados' }}
                </a>
                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#exportModal">
                    <i class="bi bi-filetype-csv me-2"></i>Exportar CSV
                </button>
                <a href="{{ route('admin.companies.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-circle me-2"></i>Nova Parte Concedente
                </a>
            </div>
        </div>

        {{-- Filtros de Pesquisa --}}
        <div class="d-md-none mb-2">
            <button class="btn btn-outline-primary btn-lg w-100 d-flex align-items-center justify-content-center gap-2"
                type="button" data-bs-toggle="collapse" data-bs-target="#filtersCollapse" aria-expanded="false"
                aria-controls="filtersCollapse">
                <i class="bi bi-funnel"></i>
                <span>Filtrar Partes Concedentes</span>
                @if ($activeFiltersCount > 0)
                    <span class="badge text-bg-primary">{{ $activeFiltersCount }}</span>
                @endif
            </button>
        </div>

        <div class="collapse d-md-block" id="filtersCollapse">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-3">
                    <form method="GET" action="{{ route('admin.companies.index') }}">
                        <div class="row m-0 g-2 align-items-end">
                            <div class="col-md-4 col-lg-4">
                                <label for="name" class="form-label mb-0 small">Nome / Razão Social</label>
                                <input type="text" class="form-control form-control-sm" id="name" name="name"
                                    value="{{ $searchName }}" placeholder="Nome ou parte do nome">
                            </div>

                            <div class="col-md-3 col-lg-3">
                                <label for="legal_identifier" class="form-label mb-0 small">CPF / CNPJ</label>
                                <input type="text" class="form-control form-control-sm" id="legal_identifier"
                                    name="legal_identifier" value="{{ $searchLegalIdentifier }}"
                                    placeholder="Número do documento">
                            </div>

                            <div class="col-md-3 col-lg-3">
                                <label for="address_city" class="form-label mb-0 small">Cidade</label>
                                <select class="form-select form-select-sm" id="address_city" name="address_city" data-searchable-select data-search-placeholder="Buscar cidade…">
                                    <option value="">Todas as cidades</option>
                                    @foreach($availableCities as $city)
                                        <option value="{{ $city }}" {{ $searchCity == $city ? 'selected' : '' }}>{{ $city }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2 col-lg-2">
                                <div class="d-flex gap-1">
                                    <button type="submit" class="btn btn-outline-primary btn-sm flex-fill">
                                        <i class="bi bi-funnel"></i> Filtrar
                                    </button>
                                    <a href="{{ route('admin.companies.index') }}"
                                        class="btn btn-outline-secondary btn-sm">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @if ($companies->isEmpty())
            <x-ui.empty-state 
                icon="{{ $showDeleted ? 'bi-trash' : (request()->hasAny(['name', 'legal_identifier', 'address_city']) ? 'bi-search' : 'bi-building-gear') }}"
                title="{{ $showDeleted ? 'Nenhuma parte concedente deletada' : (request()->hasAny(['name', 'legal_identifier', 'address_city']) ? 'Nenhuma parte concedente encontrada' : 'Nenhuma parte concedente cadastrada') }}"
                description="{!! $showDeleted ? 'Não há partes concedentes deletadas no momento.<br>Você pode alternar para ver as ativas.' : (request()->hasAny(['name', 'legal_identifier', 'address_city']) ? 'Não foram encontrados registros com os filtros aplicados.<br>Tente ajustar os critérios de busca.' : 'Ainda não existem partes concedentes na sua base de dados.<br>Comece adicionando o primeiro registro.') !!}"
            >
                @if ($showDeleted)
                    <a href="{{ route('admin.companies.index', array_merge(request()->except('show_deleted'), ['show_deleted' => 0])) }}"
                        class="btn btn-outline-primary">
                        <i class="bi bi-arrow-left me-2"></i>Ver Partes Concedentes Ativas
                    </a>
                @elseif (request()->hasAny(['name', 'legal_identifier', 'address_city']))
                    <a href="{{ route('admin.companies.index') }}" class="btn btn-outline-primary">
                        <i class="bi bi-arrow-left me-2"></i>Ver Todos os Registros
                    </a>
                @else
                    <a href="{{ route('admin.companies.create') }}" class="btn btn-primary btn-lg">
                        <i class="bi bi-plus-circle me-2"></i>Cadastrar Parte Concedente
                    </a>
                @endif
            </x-ui.empty-state>
        @else
            <div class="text-muted small mb-3">
                Mostrando de <strong>{{ $companies->firstItem() }}</strong> a <strong>{{ $companies->lastItem() }}</strong> de <strong>{{ $companies->total() }}</strong> resultados
            </div>
            @foreach ($companies as $company)
                <div class="card mb-3 shadow-sm border-0">
                    <div class="card-body py-3 px-4">
                        <div class="row m-0 align-items-center g-0">
                            <div class="col-md-5 fw-bold text-dark">{{ $company->name }}</div>
                            <div class="col-md-4 small text-muted">

                                @php
                                    // Remove apenas os separadores da máscara para contar os caracteres.
                                    // Preserva letras do CNPJ alfanumérico.
                                    $docClean = strtoupper(preg_replace('/[.\-\/\s]/', '', $company->legal_identifier));
                                @endphp
                                @if (strlen($docClean) === 11 && ctype_digit($docClean))
                                    <strong>CPF: </strong>{{ App\Utils\Formatter::formatCPF($docClean) }}
                                @elseif(strlen($docClean) === 14)
                                    <strong>CNPJ: </strong>{{ App\Utils\Formatter::formatCNPJ($docClean) }}
                                @else
                                    <strong>CPF/CNPJ: </strong>{{ $company->legal_identifier }}
                                @endif
                            </div>
                            <div class="col-md-3 text-end">
                                @if ($showDeleted)
                                    <form action="{{ route('admin.companies.restore', $company->id) }}" method="POST"
                                        class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-success btn-sm px-3 py-1">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i>Restaurar
                                        </button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.companies.edit', $company->id) }}"
                                        class="btn btn-secondary btn-sm px-3 py-1">
                                        <i class="bi bi-pencil me-1"></i>Editar
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach

            {{-- Paginação --}}
            <div class="mt-3">
                {{ $companies->withQueryString()->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Exportar CSV -->
    <div class="modal fade" id="exportModal" tabindex="-1" aria-labelledby="exportModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('admin.companies.export') }}" method="GET" class="no-spinner">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exportModalLabel"><i class="bi bi-filetype-csv me-2"></i>Exportar Empresas</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">Escolha o CSV de contatos ou os cadastros completos para importar no novo SGE. Apenas partes concedentes ativas serão exportadas.</p>
                        
                        <div class="form-floating mb-3">
                            <select class="form-select" name="format" id="export_format">
                                <option value="contacts">Contatos: nome, cidade, telefone e e-mail</option>
                                <option value="sge">Importar no novo SGE: cadastro completo</option>
                            </select>
                            <label for="export_format">Formato do CSV</label>
                        </div>
                        <p class="text-muted small">No formato novo SGE, até 500 empresas serão baixadas em um único CSV. Acima de 500, o download será um ZIP com os CSVs separados automaticamente em até 500 empresas por arquivo. Os CSVs usam UTF-8 e ponto e vírgula e respeitam o filtro de cidade.</p>
                        <div class="form-floating mb-3">
                            <select class="form-select" name="address_city" id="export_city" aria-label="Filtrar por Cidade" data-searchable-select data-search-placeholder="Buscar cidade…">
                                <option value="">Todas as Cidades</option>
                                @foreach($availableCities as $city)
                                    <option value="{{ $city }}" {{ request('address_city') == $city ? 'selected' : '' }}>{{ $city }}</option>
                                @endforeach
                            </select>
                            <label for="export_city">Filtrar por Cidade</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success">Exportar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
