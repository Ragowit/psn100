'use strict';

// Asks for confirmation before a form marked data-confirm="Question?" is submitted.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
        return;
    }

    if (!window.confirm(form.dataset.confirm || 'Are you sure?')) {
        event.preventDefault();
    }
});
