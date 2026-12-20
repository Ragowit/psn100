'use strict';

// Submits the form of any control marked data-auto-submit as soon as its value changes
// (sort menus, filter checkboxes, the country select). Kept out of inline onchange
// attributes so the Content-Security-Policy can forbid inline scripts.
document.addEventListener('change', (event) => {
    const control = event.target;
    if (!(control instanceof Element) || !control.hasAttribute('data-auto-submit')) {
        return;
    }

    control.form?.submit();
});
