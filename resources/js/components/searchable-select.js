function normalizeText(text) {
  return String(text ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLocaleLowerCase('pt-BR');
}

let uidCounter = 0;

function enhanceSearchableSelect(select) {
  if (select.dataset.searchableReady === 'true' || select.multiple) return;
  select.dataset.searchableReady = 'true';

  const uid = select.id ? `searchable-${select.id}` : `searchable-select-${++uidCounter}`;
  const isSmall = select.classList.contains('form-select-sm');
  const isLarge = select.classList.contains('form-select-lg');
  const isFloating = Boolean(select.closest('.form-floating'));
  const searchPlaceholder = select.dataset.searchPlaceholder || 'Buscar opção…';
  const emptyText = select.dataset.empty || 'Nenhuma opção encontrada.';

  const wrapper = document.createElement('div');
  wrapper.className = 'select-create select-searchable';
  if (isFloating) wrapper.classList.add('select-searchable-floating');

  const trigger = document.createElement('button');
  trigger.type = 'button';
  trigger.className = [
    'form-select',
    'select-create-trigger',
    isSmall ? 'form-select-sm' : '',
    isLarge ? 'form-select-lg' : '',
    select.classList.contains('is-invalid') ? 'is-invalid' : '',
  ]
    .filter(Boolean)
    .join(' ');
  trigger.disabled = select.disabled;
  trigger.setAttribute('aria-haspopup', 'listbox');
  trigger.setAttribute('aria-expanded', 'false');
  trigger.setAttribute('aria-controls', `${uid}-list`);

  const labelEl = document.createElement('span');
  labelEl.className = 'select-create-label';

  const chevron = document.createElement('i');
  chevron.className = 'bi bi-chevron-down select-create-chevron';
  chevron.setAttribute('aria-hidden', 'true');

  trigger.append(labelEl, chevron);

  const panel = document.createElement('div');
  panel.className = 'select-create-panel';
  panel.setAttribute('popover', 'manual');
  panel.hidden = true;

  const searchWrap = document.createElement('div');
  searchWrap.className = 'select-create-search';

  const searchIcon = document.createElement('i');
  searchIcon.className = 'bi bi-search select-create-search-icon';
  searchIcon.setAttribute('aria-hidden', 'true');

  const searchInput = document.createElement('input');
  searchInput.type = 'text';
  searchInput.className = 'form-control form-control-sm select-create-input';
  searchInput.placeholder = searchPlaceholder;
  searchInput.setAttribute('aria-label', searchPlaceholder);
  searchInput.setAttribute('role', 'combobox');
  searchInput.setAttribute('aria-autocomplete', 'list');
  searchInput.setAttribute('aria-expanded', 'false');
  searchInput.setAttribute('aria-controls', `${uid}-list`);
  searchInput.autocomplete = 'off';

  searchWrap.append(searchIcon, searchInput);

  const listEl = document.createElement('div');
  listEl.id = `${uid}-list`;
  listEl.className = 'select-create-options';
  listEl.setAttribute('role', 'listbox');
  listEl.tabIndex = -1;

  const emptyEl = document.createElement('div');
  emptyEl.className = 'select-create-empty';
  emptyEl.setAttribute('role', 'status');
  emptyEl.textContent = emptyText;
  emptyEl.hidden = true;

  panel.append(searchWrap, listEl);
  wrapper.append(trigger, panel);

  select.classList.add('visually-hidden', 'select-searchable-native');
  select.tabIndex = -1;
  select.setAttribute('aria-hidden', 'true');
  select.insertAdjacentElement('afterend', wrapper);

  // Vincula o clique da label original ao botão customizado
  if (select.id) {
    const escapedId = CSS.escape(select.id);
    const labelFor = document.querySelector(`label[for="${escapedId}"]`);
    if (labelFor) {
      labelFor.addEventListener('click', (event) => {
        if (!trigger.disabled) {
          event.preventDefault();
          trigger.focus({ preventScroll: true });
        }
      });
      if (!listEl.getAttribute('aria-label')) {
        listEl.setAttribute('aria-label', labelFor.textContent.replace('*', '').trim());
      }
    }
  }

  let optionButtons = [];
  let isOpen = false;
  let activeOption = null;
  let repositionHandler = null;

  function isPlaceholderOption(opt) {
    if (!opt || opt.value !== '') return false;
    return opt.disabled || select.required || /^selecione\b/i.test(opt.textContent.trim());
  }

  function buildOptions() {
    listEl.innerHTML = '';
    optionButtons = [];

    Array.from(select.options).forEach((opt, index) => {
      // Pula placeholders (ex.: "Selecione o curso") — ficam visíveis só antes da escolha
      if (isPlaceholderOption(opt)) return;

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.role = 'option';
      btn.tabIndex = -1;
      btn.id = `${uid}-option-${index}`;
      btn.className = 'select-create-option';
      btn.dataset.value = opt.value;
      btn.dataset.label = opt.textContent.trim().replace(/\s+/g, ' ');
      btn.disabled = opt.disabled;

      const textSpan = document.createElement('span');
      textSpan.className = 'select-create-option-text';
      textSpan.textContent = btn.dataset.label;

      const checkIcon = document.createElement('i');
      checkIcon.className = 'bi bi-check-lg select-create-check';
      checkIcon.setAttribute('aria-hidden', 'true');

      btn.append(textSpan, checkIcon);
      btn.addEventListener('mouseenter', () => setActiveOption(btn));
      btn.addEventListener('focus', () => setActiveOption(btn));
      btn.addEventListener('click', () => chooseOption(btn));

      listEl.appendChild(btn);
      optionButtons.push(btn);
    });

    listEl.appendChild(emptyEl);
  }

  function getVisibleOptions() {
    return optionButtons.filter((btn) => !btn.hidden && !btn.disabled);
  }

  function setActiveOption(option, { focus = false, scroll = false } = {}) {
    activeOption = option || null;
    for (const btn of optionButtons) {
      btn.classList.toggle('is-active', btn === activeOption);
    }

    const activeId = activeOption?.id || '';
    listEl.setAttribute('aria-activedescendant', activeId);
    searchInput.setAttribute('aria-activedescendant', activeId);

    if (activeOption) {
      if (scroll) activeOption.scrollIntoView({ block: 'nearest' });
      if (focus) activeOption.focus({ preventScroll: true });
    }
  }

  function updateSelectedUI() {
    const selectedOpt = select.options[select.selectedIndex];
    const displayText = selectedOpt
      ? selectedOpt.textContent.trim().replace(/\s+/g, ' ')
      : '';
    const isPlaceholder = !selectedOpt || isPlaceholderOption(selectedOpt);

    labelEl.textContent = displayText;
    labelEl.classList.toggle('is-placeholder', isPlaceholder);

    const currentValue = String(select.value ?? '');
    for (const btn of optionButtons) {
      const selected = btn.dataset.value === currentValue;
      btn.classList.toggle('is-selected', selected);
      btn.setAttribute('aria-selected', selected ? 'true' : 'false');
    }

    trigger.disabled = select.disabled;
  }

  function applyFilter() {
    const normalizedQuery = normalizeText(searchInput.value.trim());
    let visibleCount = 0;

    for (const btn of optionButtons) {
      const matches = !normalizedQuery || normalizeText(btn.dataset.label).includes(normalizedQuery);
      btn.hidden = !matches;
      if (matches) visibleCount++;
    }

    emptyEl.hidden = visibleCount > 0;

    const visible = getVisibleOptions();
    if (!visible.includes(activeOption)) {
      const selectedVisible = visible.find((btn) => btn.dataset.value === String(select.value ?? ''));
      setActiveOption(selectedVisible || visible[0] || null);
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
    const searchHeight = searchWrap.offsetHeight + 8;
    const upwards = spaceBelow < 260 && spaceAbove > spaceBelow;
    const available = upwards ? spaceAbove : spaceBelow;
    const maxList = Math.max(120, Math.min(280, available - searchHeight - 12));

    listEl.style.maxHeight = `${maxList}px`;

    const width = Math.max(rect.width, 220);
    const clampedWidth = Math.min(width, viewportWidth - 16);
    const left = Math.max(8, Math.min(rect.left, viewportWidth - clampedWidth - 8));

    panel.style.left = `${left}px`;
    panel.style.width = `${clampedWidth}px`;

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

    document.querySelectorAll('.select-create.is-open').forEach((other) => {
      if (other !== wrapper && typeof other._closeSelectCreate === 'function') {
        other._closeSelectCreate(false);
      }
    });

    buildOptions();
    isOpen = true;
    wrapper.classList.add('is-open');
    trigger.setAttribute('aria-expanded', 'true');
    searchInput.setAttribute('aria-expanded', 'true');

    panel.hidden = false;
    positionPanel();

    try {
      if (typeof panel.showPopover === 'function' && !panel.matches(':popover-open')) {
        panel.showPopover();
      }
    } catch {
      // Fallback via position: fixed + z-index
    }

    searchInput.value = '';
    applyFilter();
    positionPanel();
    attachListeners();

    requestAnimationFrame(() => {
      if (!isOpen) return;
      positionPanel();
      searchInput.focus({ preventScroll: true });

      const selected = getVisibleOptions().find((btn) => btn.dataset.value === String(select.value ?? ''));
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
    wrapper.classList.remove('is-open');
    trigger.setAttribute('aria-expanded', 'false');
    searchInput.setAttribute('aria-expanded', 'false');

    if (refocus && !trigger.disabled) {
      trigger.focus({ preventScroll: true });
    }
  }

  function chooseOption(btn) {
    if (!btn || btn.disabled) return;
    const newValue = String(btn.dataset.value ?? '');
    const changed = select.value !== newValue;

    select.value = newValue;
    select.classList.remove('is-invalid');
    trigger.classList.remove('is-invalid');
    wrapper.classList.remove('is-invalid');
    trigger.removeAttribute('aria-invalid');
    updateSelectedUI();
    closePanel(true);

    if (changed) {
      select.dispatchEvent(new Event('input', { bubbles: true }));
      select.dispatchEvent(new Event('change', { bubbles: true }));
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

  wrapper._closeSelectCreate = closePanel;

  trigger.addEventListener('click', () => {
    if (isOpen) closePanel(true);
    else openPanel();
  });

  searchInput.addEventListener('input', () => {
    activeOption = null;
    applyFilter();
  });

  wrapper.addEventListener('keydown', (event) => {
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
        } else {
          setActiveOption(null);
          searchInput.focus({ preventScroll: true });
        }
      } else {
        closePanel(false);
      }
    }
  });

  document.addEventListener('pointerdown', (event) => {
    if (!isOpen) return;
    if (!wrapper.contains(event.target)) {
      closePanel(false);
    }
  });

  select.addEventListener('change', updateSelectedUI);

  select.addEventListener('invalid', (event) => {
    event.preventDefault();
    trigger.classList.add('is-invalid');
    wrapper.classList.add('is-invalid');
    trigger.setAttribute('aria-invalid', 'true');
    trigger.focus({ preventScroll: true });
  });

  const parentModal = select.closest('.modal');
  if (parentModal) {
    parentModal.addEventListener('hide.bs.modal', () => closePanel(false));
  }

  buildOptions();
  updateSelectedUI();
}

export function initializeSearchableSelects() {
  document.querySelectorAll('select[data-searchable-select]').forEach(enhanceSearchableSelect);
}
