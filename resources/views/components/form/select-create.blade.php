@props([
    'name',
    'label' => null,
    'id' => null,
    'options' => [],
    'value' => null,
    'placeholder' => 'Selecione ou digite uma opção...',
    'searchPlaceholder' => 'Buscar ou digitar uma nova opção…',
    'empty' => 'Nenhuma opção encontrada.',
    'required' => false,
    'disabled' => false,
    'maxlength' => 500,
    'icon' => null,
    'feedback' => null,
    'labelClass' => 'form-label fw-semibold',
])

@php
    $inputId = $id ?? $name;
    $currentValue = (string) old($name, $value ?? '');
    $optionsArray = $options instanceof \Illuminate\Support\Collection ? $options->all() : (is_iterable($options) ? iterator_to_array($options) : (array) $options);
    $isList = array_is_list($optionsArray);
    $normalizedOptions = [];

    foreach ($optionsArray as $optKey => $optVal) {
        if ($isList) {
            $normalizedOptions[(string) $optVal] = (string) $optVal;
        } else {
            $normalizedOptions[(string) $optKey] = (string) $optVal;
        }
    }

    $currentLabel = $normalizedOptions[$currentValue] ?? $currentValue;
    $hasError = $errors->has($name);
    $labelText = $label !== null ? rtrim($label, ' *') : null;
@endphp

<div
    class="select-create {{ $attributes->get('class') }}"
    data-select-create
    data-placeholder="{{ $placeholder }}"
    data-empty="{{ $empty }}"
    data-maxlength="{{ $maxlength }}"
>
    @if($labelText)
        <label for="{{ $inputId }}" class="{{ $labelClass }}">
            @if($icon)
                <i class="bi {{ $icon }} me-1"></i>
            @endif
            {{ $labelText }}@if($required) <span class="text-danger">*</span>@endif
        </label>
    @endif

    <input
        type="text"
        name="{{ $name }}"
        value="{{ $currentValue }}"
        class="visually-hidden select-create-native"
        data-select-create-native
        tabindex="-1"
        aria-hidden="true"
        autocomplete="off"
        @if($maxlength) maxlength="{{ $maxlength }}" @endif
        @required($required)
        @disabled($disabled)
    >

    <button
        type="button"
        id="{{ $inputId }}"
        class="form-select select-create-trigger {{ $hasError ? 'is-invalid' : '' }}"
        data-select-create-trigger
        aria-haspopup="listbox"
        aria-expanded="false"
        aria-controls="{{ $inputId }}-list"
        @if($hasError) aria-invalid="true" aria-describedby="{{ $inputId }}-feedback" @endif
        @disabled($disabled)
    >
        <span
            class="select-create-label {{ $currentLabel === '' ? 'is-placeholder' : '' }}"
            data-select-create-label
        >{{ $currentLabel !== '' ? $currentLabel : $placeholder }}</span>
        <i class="bi bi-chevron-down select-create-chevron" aria-hidden="true"></i>
    </button>

    <div
        class="select-create-panel"
        data-select-create-panel
        popover="manual"
        hidden
    >
        <div class="select-create-search" data-select-create-search>
            <i class="bi bi-search select-create-search-icon" aria-hidden="true"></i>
            <input
                type="text"
                class="form-control form-control-sm select-create-input"
                data-select-create-input
                placeholder="{{ $searchPlaceholder }}"
                aria-label="Buscar {{ mb_strtolower($labelText ?? 'opção') }}"
                role="combobox"
                aria-autocomplete="list"
                aria-expanded="false"
                aria-controls="{{ $inputId }}-list"
                autocomplete="off"
                @if($maxlength) maxlength="{{ $maxlength }}" @endif
            >
        </div>

        <div
            id="{{ $inputId }}-list"
            class="select-create-options"
            data-select-create-list
            role="listbox"
            aria-label="{{ $labelText ?? 'Opções' }}"
            tabindex="-1"
        >
            @foreach($normalizedOptions as $optValue => $optLabel)
                <button
                    type="button"
                    role="option"
                    tabindex="-1"
                    id="{{ $inputId }}-option-{{ $loop->index }}"
                    class="select-create-option {{ $currentValue === $optValue ? 'is-selected' : '' }}"
                    data-select-create-option
                    data-value="{{ $optValue }}"
                    data-label="{{ $optLabel }}"
                    aria-selected="{{ $currentValue === $optValue ? 'true' : 'false' }}"
                >
                    <span class="select-create-option-text">{{ $optLabel }}</span>
                    <i class="bi bi-check-lg select-create-check" aria-hidden="true"></i>
                </button>
            @endforeach

            <button
                type="button"
                role="option"
                tabindex="-1"
                id="{{ $inputId }}-create"
                class="select-create-option select-create-option-new"
                data-select-create-option
                data-select-create-new
                data-value=""
                data-label=""
                aria-selected="false"
                hidden
            >
                <i class="bi bi-plus-lg select-create-new-icon" aria-hidden="true"></i>
                <span class="select-create-option-text">Usar “<span data-select-create-new-label></span>”</span>
            </button>

            <div class="select-create-empty" data-select-create-empty role="status" hidden>{{ $empty }}</div>
        </div>
    </div>

    <div id="{{ $inputId }}-feedback" class="invalid-feedback" data-select-create-feedback>
        @error($name)
            {{ $message }}
        @else
            {{ $feedback ?? ($required ? 'Este campo é obrigatório.' : 'Campo inválido.') }}
        @enderror
    </div>
</div>
