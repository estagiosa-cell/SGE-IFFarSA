import './bootstrap';
import * as bootstrap from 'bootstrap';
import.meta.glob([
  '../images/**'
]);

// Disponibiliza o bootstrap globalmente para ser usado por outros scripts
window.bootstrap = bootstrap;

import { initializeToast } from './components/toast.js';
import { initializeSpinner, showSpinner, hideSpinner } from './components/spinner.js';
import { initializeFormValidation } from './components/form-validation.js';
import { initializeSelectCreate } from './components/select-create.js';
import { initializeSearchableSelects } from './components/searchable-select.js';

// Disponibiliza as funções do spinner globalmente
window.showSpinner = showSpinner;
window.hideSpinner = hideSpinner;

document.addEventListener('DOMContentLoaded', () => {
  // Inicializa os toasts
  initializeToast();
  
  // Inicializa o spinner
  initializeSpinner();

  // Inicializa a validação global de formulários
  initializeFormValidation();

  // Inicializa os selects com busca e criação de opções
  initializeSelectCreate();

  // Inicializa os selects com busca no cliente
  initializeSearchableSelects();
});