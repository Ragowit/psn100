'use strict';

// Search boxes for the IGDB filter on /game (developers, publishers, series and franchises).
// A chosen value is added as a checked checkbox to the game list form.
(() => {
    const MIN_LENGTH = 2;
    const DELAY_MS = 250;

    const addOption = (key, option) => {
        const list = document.querySelector(`[data-igdb-options="${key}"]`);
        if (!list) {
            return;
        }

        const id = `igdb-${key}-${option.id}`;
        const existing = document.getElementById(id);
        if (existing instanceof HTMLInputElement) {
            existing.checked = true;
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'form-check';

        const input = document.createElement('input');
        input.className = 'form-check-input';
        input.type = 'checkbox';
        input.setAttribute('form', 'game-list-form');
        input.name = list.dataset.igdbField ?? `${key}[]`;
        input.value = String(option.id);
        input.id = id;
        input.checked = true;

        const label = document.createElement('label');
        label.className = 'form-check-label';
        label.htmlFor = id;
        label.textContent = `${option.name} `;

        const count = document.createElement('span');
        count.className = 'text-body-secondary';
        count.textContent = `(${Number(option.count).toLocaleString('en-US')})`;
        label.append(count);

        wrapper.append(input, label);
        list.prepend(wrapper);
    };

    const showMessage = (results, text) => {
        const message = document.createElement('div');
        message.className = 'list-group-item text-body-secondary px-0';
        message.textContent = text;
        results.replaceChildren(message);
    };

    const setUpSearch = (searchInput) => {
        const key = searchInput.dataset.igdbSearch ?? '';
        const results = document.querySelector(`[data-igdb-results="${key}"]`);
        if (key === '' || !results) {
            return;
        }

        let timerId = null;
        let controller = null;

        const choose = (option) => {
            addOption(key, option);
            searchInput.value = '';
            results.replaceChildren();
            searchInput.focus();
        };

        const render = (options) => {
            if (options.length === 0) {
                showMessage(results, 'No matches.');
                return;
            }

            results.replaceChildren(...options.map((option) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'list-group-item list-group-item-action px-1 py-1';
                button.textContent = `${option.name} (${Number(option.count).toLocaleString('en-US')})`;
                button.addEventListener('click', () => choose(option));
                return button;
            }));
        };

        const search = async (term) => {
            controller?.abort();
            controller = new AbortController();

            const url = new URL('/igdb_filter_options.php', window.location.origin);
            url.searchParams.set('relation', key);
            url.searchParams.set('q', term);

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                const payload = await response.json();
                if (term !== searchInput.value.trim()) {
                    return;
                }

                if (!response.ok || payload.status !== 'ok' || !Array.isArray(payload.options)) {
                    showMessage(results, typeof payload.message === 'string' ? payload.message : 'Search failed.');
                    return;
                }

                render(payload.options);
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                showMessage(results, 'Search failed.');
            }
        };

        searchInput.addEventListener('input', () => {
            // Results for an older term must not stay selectable while the new search waits.
            window.clearTimeout(timerId);
            controller?.abort();
            results.replaceChildren();
            const term = searchInput.value.trim();
            if (term.length < MIN_LENGTH) {
                return;
            }

            timerId = window.setTimeout(() => search(term), DELAY_MS);
        });

        searchInput.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            results.querySelector('button')?.click();
        });
    };

    const initialize = () => {
        document.querySelectorAll('[data-igdb-search]').forEach((searchInput) => setUpSearch(searchInput));
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
