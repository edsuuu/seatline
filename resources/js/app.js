import tableDrag from './table-drag.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('tableDrag', tableDrag);
});
