function initializeQueueActionForms() {
    document.querySelectorAll('.js-queue-action-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.dataset.confirm || 'Are you sure?';

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeQueueActionForms);
} else {
    initializeQueueActionForms();
}
