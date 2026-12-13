function normalizeText(text) {
  return String(text ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLocaleLowerCase('pt-BR');
}

function setupSelectCreate(root) {
  if (root.dataset.selectCreateReady === 'true') return;
  root.dataset.selectCreateReady = 'true';

  const nativeInput = root.querySelector('[data-select-create-native]');
  const trigger = root.querySelector('[data-select-create-trigger]');
  const labelEl = root.querySelector('[data-select-create-label]');
  const panel = root.querySelector('[data-select-create-panel]');
  const searchWrap = root.querySelector('[data-select-create-search]');
  const searchInput = root.querySelector('[data-select-create-input]');
  const listEl = root.querySelector('[data-select-create-list]');
  const createOption = root.querySelector('[data-select-create-new]');
  const createOptionLabel = root.querySelector('[data-select-create-new-label]');
  const emptyEl = root.querySelector('[data-select-create-empty]');
  const feedbackEl = root.querySelector('[data-select-create-feedback]');

  if (!nativeInput || !trigger || !labelEl || !panel || !listEl) return;

  const placeholder = root.dataset.placeholder || 'Selecione ou digite uma opção...';
  const staticOptions = Array.from(
    listEl.querySelectorAll('[data-select-create-option]:not([data-select-create-new])')
  );

  let isOpen = false;
  let activeOption = null;
  let repositionHandler = null;

  function canCreate(rawQuery) {
    if (!createOption) return false;
    const trimmed = rawQuery.trim();
    if (!trimmed) return false;
    const normalized = normalizeText(trimmed);

    return !staticOptions.some(
      (opt) =>
        normalizeText(opt.dataset.value) === normalized ||
        normalizeText(opt.dataset.label) === normalized
    );
  }

  function getVisibleOptions() {
    const visible = [];
    for (const opt of staticOptions) {
      if (!opt.hidden && !opt.disabled) visible.push(opt);
    }
    if (createOption && !createOption.hidden && !createOption.disabled) {
      visible.push(createOption);
    }
    return visible;
  }

  function setActiveOption(option, { focus = false, scroll = false } = {}) {
    activeOption = option || null;
    const allOptions = createOption ? [...staticOptions, createOption] : staticOptions;
    for (const opt of allOptions) {
      opt.classList.toggle('is-active', opt === activeOption);
    }

    const activeId = activeOption?.id || '';
    listEl.setAttribute('aria-activedescendant', activeId);
    if (searchInput) {
      searchInput.setAttribute('aria-activedescendant', activeId);
    }

    if (activeOption) {
      if (scroll) activeOption.scrollIntoView({ block: 'nearest' });
      if (focus) activeOption.focus({ preventScroll: true });
    }
  }

  function updateSelectedUI() {
    const currentValue = String(nativeInput.value ?? '');
    const matched = staticOptions.find((opt) => opt.dataset.value === currentValue);
    const displayText = matched ? matched.dataset.label : currentValue;

    labelEl.textContent = displayText !== '' ? displayText : placeholder;
    labelEl.classList.toggle('is-placeholder', displayText === '');

    for (const opt of staticOptions) {
      const selected = opt.dataset.value === currentValue;
      opt.classList.toggle('is-selected', selected);
      opt.setAttribute('aria-selected', selected ? 'true' : 'false');
    }

    if (createOption) {
      const isCustomSelected = currentValue !== '' && !matched && createOption.dataset.value === currentValue;
      createOption.classList.toggle('is-selected', isCustomSelected);
      createOption.setAttribute('aria-selected', isCustomSelected ? 'true' : 'false');
    }
  }

  function applyFilter() {
    const rawQuery = searchInput ? searchInput.value : '';
    const normalizedQuery = normalizeText(rawQuery.trim());
    let visibleCount = 0;

    for (const opt of staticOptions) {
      const matches = !normalizedQuery || normalizeText(opt.dataset.label).includes(normalizedQuery);
      opt.hidden = !matches;
      if (matches) visibleCount++;
    }

    if (createOption) {
      const showCreate = canCreate(rawQuery);
      createOption.hidden = !showCreate;
      if (showCreate) {
        const trimmed = rawQuery.trim();
        createOption.dataset.value = trimmed;
        createOption.dataset.label = trimmed;
        if (createOptionLabel) createOptionLabel.textContent = trimmed;
        visibleCount++;
      } else {
        createOption.dataset.value = '';
        createOption.dataset.label = '';
        if (createOptionLabel) createOptionLabel.textContent = '';
      }
    }

    if (emptyEl) {
      emptyEl.hidden = visibleCount > 0;
    }

    const visibleOptions = getVisibleOptions();
    if (!visibleOptions.includes(activeOption)) {
      const currentValue = String(nativeInput.value ?? '');
      const selectedVisible = visibleOptions.find((opt) => opt.dataset.value === currentValue);
      setActiveOption(selectedVisible || visibleOptions[0] || null);
    }
  }

  function positionPanel() {
    const rect = trigger.getBoundingClientRect();
    const gap = 4;
    const margin = 12;
    const viewportHeight = window.innerHeight;
    const viewportWidth = window.innerWidth;
    const spaceBelow = Math.max(0, viewportHeight - rect.bottom - margin - gap);
    const spaceAbove = Math.max(0, rect.top - margin - gap);
    const searchHeight = searchWrap ? searchWrap.offsetHeight + 8 : 0;
    const upwards = spaceBelow < 260 && spaceAbove > spaceBelow;
    const available = upwards ? spaceAbove : spaceBelow;
    const maxList = Math.max(120, Math.min(280, available - searchHeight - 12));

    listEl.style.maxHeight = `${maxList}px`;

    const width = Math.min(rect.width, viewportWidth - 16);
    const left = Math.max(8, Math.min(rect.left, viewportWidth - width - 8));

    panel.style.left = `${left}px`;
    panel.style.width = `${width}px`;

    if (upwards) {
      const bottom = Math.max(margin, viewportHeight - rect.top + gap);
      panel.style.bottom = `${bottom}px`;
      panel.style.top = 'auto';
    } else {
      const top = Math.max(margin, rect.bottom + gap);
      panel.style.top = `${top}px`;
      panel.style.bottom = 'auto';
    }
  }

  function attachListeners() {
    detachListeners();
    repositionHandler = () => {
      if (isOpen) positionPanel();
    };
    window.addEventListener('resize', repositionHandler, { passive: true });
    window.addEventListener('scroll', repositionHandler, { passive: true, capture: true });
  }

  function detachListeners() {
    if (!repositionHandler) return;
    window.removeEventListener('resize', repositionHandler);
    window.removeEventListener('scroll', repositionHandler, { capture: true });
    repositionHandler = null;
  }

  function openPanel() {
    if (trigger.disabled || isOpen) return;

    // Fecha outros select-create abertos
    document.querySelectorAll('[data-select-create].is-open').forEach((other) => {
      if (other !== root && typeof other._closeSelectCreate === 'function') {
        other._closeSelectCreate(false);
      }
    });

    isOpen = true;
    root.classList.add('is-open');
    trigger.setAttribute('aria-expanded', 'true');
    if (searchInput) searchInput.setAttribute('aria-expanded', 'true');

    panel.hidden = false;
    positionPanel();

    try {
      if (typeof panel.showPopover === 'function' && !panel.matches(':popover-open')) {
        panel.showPopover();
      }
    } catch {
      // Fallback via position: fixed + z-index
    }

    applyFilter();
    positionPanel();
    attachListeners();

    requestAnimationFrame(() => {
      if (!isOpen) return;
      positionPanel();
      if (searchInput) {
        searchInput.focus({ preventScroll: true });
      } else {
        listEl.focus({ preventScroll: true });
      }

      const currentValue = String(nativeInput.value ?? '');
      const selected = getVisibleOptions().find((opt) => opt.dataset.value === currentValue);
      if (selected) {
        setActiveOption(selected, { scroll: true });
      }
    });
  }

  function closePanel(refocus = true) {
    if (!isOpen) return;
    isOpen = false;
    detachListeners();

    try {
      if (typeof panel.hidePopover === 'function' && panel.matches(':popover-open')) {
        panel.hidePopover();
      }
    } catch {
      // noop
    }

    panel.hidden = true;
    root.classList.remove('is-open');
    trigger.setAttribute('aria-expanded', 'false');
    if (searchInput) searchInput.setAttribute('aria-expanded', 'false');

    if (refocus && !trigger.disabled) {
      trigger.focus({ preventScroll: true });
    }
  }

  function clearValidation() {
    nativeInput.classList.remove('is-invalid');
    trigger.classList.remove('is-invalid');
    trigger.removeAttribute('aria-invalid');
    root.classList.remove('is-invalid');
  }

  function chooseOption(option) {
    if (!option || option.disabled) return;
    const newValue = String(option.dataset.value ?? '');
    const changed = nativeInput.value !== newValue;

    nativeInput.value = newValue;
    if (searchInput) searchInput.value = '';
    clearValidation();
    updateSelectedUI();
    closePanel(true);

    if (changed) {
      nativeInput.dispatchEvent(new Event('input', { bubbles: true }));
      nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  function moveActive(direction) {
    if (!isOpen) {
      openPanel();
      return;
    }
    const visible = getVisibleOptions();
    if (!visible.length) return;

    const currentIndex = visible.indexOf(activeOption);
    const nextIndex =
      currentIndex === -1
        ? direction > 0
          ? 0
          : visible.length - 1
        : Math.max(0, Math.min(currentIndex + direction, visible.length - 1));

    setActiveOption(visible[nextIndex], { focus: true, scroll: true });
  }

  root._closeSelectCreate = closePanel;

  trigger.addEventListener('click', () => {
    if (isOpen) {
      closePanel(true);
    } else {
      openPanel();
    }
  });

  if (searchInput) {
    searchInput.addEventListener('input', () => {
      activeOption = null;
      applyFilter();
    });
  }

  const allOptions = createOption ? [...staticOptions, createOption] : staticOptions;
  for (const opt of allOptions) {
    opt.addEventListener('mouseenter', () => setActiveOption(opt));
    opt.addEventListener('focus', () => setActiveOption(opt));
    opt.addEventListener('click', () => chooseOption(opt));
  }

  root.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && isOpen) {
      event.preventDefault();
      event.stopPropagation();
      closePanel(true);
      return;
    }

    if (event.key === 'ArrowDown') {
      event.preventDefault();
      moveActive(1);
      return;
    }

    if (event.key === 'ArrowUp') {
      event.preventDefault();
      moveActive(-1);
      return;
    }

    if (event.key === 'Home' && isOpen && event.target !== searchInput) {
      const visible = getVisibleOptions();
      if (visible.length) {
        event.preventDefault();
        setActiveOption(visible[0], { focus: true, scroll: true });
      }
      return;
    }

    if (event.key === 'End' && isOpen && event.target !== searchInput) {
      const visible = getVisibleOptions();
      if (visible.length) {
        event.preventDefault();
        setActiveOption(visible[visible.length - 1], { focus: true, scroll: true });
      }
      return;
    }

    if (event.key === ' ' && !isOpen && event.target === trigger) {
      event.preventDefault();
      openPanel();
      return;
    }

    if (event.key === 'Enter' && isOpen) {
      event.preventDefault();
      event.stopPropagation();
      const visible = getVisibleOptions();
      const target = visible.includes(activeOption) ? activeOption : visible[0];
      if (target) chooseOption(target);
      return;
    }

    if (event.key === 'Tab' && isOpen) {
      const visible = getVisibleOptions();
      const idx = visible.indexOf(event.target);

      if (!event.shiftKey && idx >= 0 && idx < visible.length - 1) {
        event.preventDefault();
        setActiveOption(visible[idx + 1], { focus: true, scroll: true });
      } else if (event.shiftKey && idx >= 0) {
        event.preventDefault();
        if (idx > 0) {
          setActiveOption(visible[idx - 1], { focus: true, scroll: true });
        } else if (searchInput) {
          setActiveOption(null);
          searchInput.focus({ preventScroll: true });
        } else {
          closePanel(true);
        }
      } else {
        closePanel(false);
      }
    }
  });

  document.addEventListener('pointerdown', (event) => {
    if (!isOpen) return;
    if (!root.contains(event.target)) {
      closePanel(false);
    }
  });

  nativeInput.addEventListener('invalid', (event) => {
    event.preventDefault();
    trigger.classList.add('is-invalid');
    trigger.setAttribute('aria-invalid', 'true');
    root.classList.add('is-invalid');

    if (feedbackEl) {
      if (nativeInput.validity.valueMissing) {
        feedbackEl.textContent = 'Este campo é obrigatório.';
      } else {
        feedbackEl.textContent = nativeInput.validationMessage || 'Campo inválido.';
      }
    }

    trigger.focus({ preventScroll: true });
  });

  const parentModal = root.closest('.modal');
  if (parentModal) {
    parentModal.addEventListener('hide.bs.modal', () => closePanel(false));
  }

  updateSelectedUI();
}

export function initializeSelectCreate() {
  document.querySelectorAll('[data-select-create]').forEach(setupSelectCreate);
}
