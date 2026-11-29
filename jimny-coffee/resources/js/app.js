

import Alpine from '@alpinejs/csp';
import Swal from 'sweetalert2';
import { registerQrisComponents } from './jimny-qris-components.js';
import { registerSmartAssistantComponents } from './jimny-smart-assistant.js';
import { registerPosComponents } from './jimny-pos-components.js';
import { registerUiComponents } from './jimny-ui-components.js';

// Preserve the existing global dialog API for POS, QRIS and native actions.
window.Swal = Swal;
window.Alpine = Alpine;

registerUiComponents(Alpine);
registerPosComponents(Alpine);
registerQrisComponents(Alpine);
registerSmartAssistantComponents(Alpine);
Alpine.start();
