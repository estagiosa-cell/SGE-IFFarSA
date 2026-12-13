@extends('layouts.auth')

@section('title', 'Criar Tipo de Estágio')

@section('main-content')
    <div class="container-fluid mt-4 mx-1">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h4 mb-0">Cadastrar Tipo de Estágio</h2>
            <a href="{{ route('admin.internship-types.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left-circle me-2"></i>Voltar
            </a>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <form class="needs-validation" action="{{ route('admin.internship-types.store') }}" method="POST" novalidate>
                    @csrf

                    <div class="row m-0">
                        {{-- Nome do Tipo de Estágio --}}
                        <div class="col-md-4 mb-3">
                            <div class="form-floating">
                                <input type="text" class="form-control @error('name') is-invalid @enderror"
                                    id="name" name="name" value="{{ old('name') }}" placeholder="Ex: Obrigatório"
                                    required>
                                <label for="name"><i class="bi bi-briefcase me-2"></i>Nome do Tipo de Estágio *</label>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">O campo nome do tipo de estágio é obrigatório.</div>
                                @enderror
                            </div>
                        </div>

                        {{-- Carga Horária --}}
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" min="1" max="9999"
                                    class="form-control @error('required_hours') is-invalid @enderror" id="required_hours"
                                    name="required_hours" value="{{ old('required_hours') }}" placeholder="Ex: 400"
                                    required>
                                <label for="required_hours"><i class="bi bi-clock me-2"></i>Carga Horária *</label>
                                @error('required_hours')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">Informe a Carga Horária.</div>
                                @enderror
                            </div>
                        </div>

                        {{-- Margem de Segurança --}}
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" min="0" max="365"
                                    class="form-control @error('safety_margin_days') is-invalid @enderror" id="safety_margin_days"
                                    name="safety_margin_days" value="{{ old('safety_margin_days', '7') }}" placeholder="Ex: 7"
                                    required>
                                <label for="safety_margin_days"><i class="bi bi-calendar-plus me-2"></i>Dias extras *</label>
                                @error('safety_margin_days')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">Informe os dias extras (margem de segurança).</div>
                                @enderror
                            </div>
                        </div>

                        {{-- Curso --}}
                        <div class="col-md-4 mb-3">
                            <div class="form-floating">
                                <select class="form-select @error('course_id') is-invalid @enderror" id="course_id"
                                    name="course_id" data-searchable-select data-search-placeholder="Buscar curso…" required>
                                    <option value="" disabled hidden {{ old('course_id') ? '' : 'selected' }}>Selecione o curso</option>
                                    @foreach ($courses as $course)
                                        <option value="{{ $course->id }}"
                                            {{ old('course_id') == $course->id ? 'selected' : '' }}>
                                            {{ $course->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <label for="course_id"><i class="bi bi-book me-2"></i>Curso *</label>
                                @error('course_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">Selecione o curso.</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <h5 class="mb-3 pt-3 border-bottom pb-2">Pesos das Avaliações</h5>
                    <div class="row m-0">
                        <div class="col-md-4 mb-3">
                            <div class="form-floating">
                                <input type="number" min="0" max="10"
                                    class="form-control @error('weight') is-invalid @enderror" id="weight" name="weight"
                                    value="{{ old('weight', '6') }}" placeholder="Ex: 6" required>
                                <label for="weight"><i class="bi bi-percent me-2"></i>Concedente *</label>
                                @error('weight')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">Informe o peso.</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="form-floating">
                                <input type="number" min="0" max="10"
                                    class="form-control @error('report_weight') is-invalid @enderror" id="report_weight"
                                    name="report_weight" value="{{ old('report_weight', '2') }}" placeholder="Ex: 2" required>
                                <label for="report_weight"><i class="bi bi-file-earmark-text me-2"></i>Relatório *</label>
                                @error('report_weight')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">Informe o peso do relatório.</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="form-floating">
                                <input type="number" min="0" max="10"
                                    class="form-control @error('presentation_weight') is-invalid @enderror" id="presentation_weight"
                                    name="presentation_weight" value="{{ old('presentation_weight', '2') }}" placeholder="Ex: 2" required>
                                <label for="presentation_weight"><i class="bi bi-easel me-2"></i>Apresentação *</label>
                                @error('presentation_weight')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="invalid-feedback">Informe o peso da apresentação.</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <h5 class="mb-3 pt-3 border-bottom pb-2">Valores das Avaliações</h5>
                    <div class="row m-0">
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" step="0.1"
                                    class="form-control @error('great_value') is-invalid @enderror" id="great_value"
                                    name="great_value" value="{{ old('great_value', '0') }}" placeholder="Ótimo"
                                    min="0" required>
                                <label for="great_value">Ótimo *</label>
                                @error('great_value')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" step="0.1"
                                    class="form-control @error('very_good_value') is-invalid @enderror" id="very_good_value"
                                    name="very_good_value" min="0" value="{{ old('very_good_value', '0') }}"
                                    placeholder="Muito Bom" required>
                                <label for="very_good_value">Muito Bom *</label>
                                @error('very_good_value')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" step="0.1"
                                    class="form-control @error('good_value') is-invalid @enderror" id="good_value"
                                    name="good_value" value="{{ old('good_value', '0') }}" placeholder="Bom" min="0"
                                    required>
                                <label for="good_value">Bom *</label>
                                @error('good_value')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" step="0.1"
                                    class="form-control @error('satisfactory_value') is-invalid @enderror"
                                    id="satisfactory_value" name="satisfactory_value" min="0"
                                    value="{{ old('satisfactory_value', '0') }}" placeholder="Satisfatório" required>
                                <label for="satisfactory_value">Satisfatório *</label>
                                @error('satisfactory_value')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="form-floating">
                                <input type="number" step="0.1"
                                    class="form-control @error('unsatisfactory_value') is-invalid @enderror"
                                    id="unsatisfactory_value" name="unsatisfactory_value" min="0"
                                    value="{{ old('unsatisfactory_value', '0') }}" placeholder="Insatisfatório" required>
                                <label for="unsatisfactory_value">Insatisfatório *</label>
                                @error('unsatisfactory_value')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <x-form-info-alert>
                        <li>A carga horária deve ser definida em horas</li>
                        <li>Os pesos da concedente, do relatório e da apresentação devem somar 10</li>
                        <li>Cada curso pode ter múltiplos tipos de estágio</li>
                    </x-form-info-alert>

                    {{-- Botões --}}
                    <div class="d-flex justify-content-between">
                        <a href="{{ route('admin.internship-types.index') }}" class="btn btn-secondary">
                            <i class="bi bi-x-circle me-2"></i>Cancelar
                        </a>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check-circle me-2"></i>Cadastrar Tipo de Estágio
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
