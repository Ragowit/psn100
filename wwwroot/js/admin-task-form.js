'use strict';

// A form marked data-task-form asks for something that can take minutes. The page that it is sent to answers with one
// JSON object per line, see AdminTaskStream.php. This shows them in #task-status as they come.

class AdminTaskView {
    constructor(container) {
        this.progress = AdminTaskView.create('div', 'progress');
        this.progress.setAttribute('role', 'progressbar');
        this.progress.setAttribute('aria-label', 'Progress');
        this.bar = AdminTaskView.create('div', 'progress-bar progress-bar-striped progress-bar-animated');
        this.progress.append(this.bar);
        this.message = AdminTaskView.create('p', 'text-body-secondary small mt-2');
        this.log = AdminTaskView.create('div', 'border rounded p-2 small font-monospace bg-body-tertiary');
        this.log.style.maxHeight = '15rem';
        this.log.style.overflowY = 'auto';
        this.log.hidden = true;
        this.result = AdminTaskView.create('div', 'mt-3');
        this.result.setAttribute('aria-live', 'polite');
        container.replaceChildren(this.progress, this.message, this.log, this.result);
    }

    static create(tag, className, text = '') {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;

        return element;
    }

    showProgress(percent, message) {
        this.progress.setAttribute('aria-valuenow', String(percent));
        this.bar.style.width = `${percent}%`;
        this.bar.textContent = `${percent}%`;
        this.message.textContent = message;
    }

    addLogLine(message) {
        this.log.hidden = false;
        this.log.append(AdminTaskView.create('div', '', message));
        this.log.scrollTop = this.log.scrollHeight;
    }

    showResult({ message, notes, changes }) {
        this.finish('success', message);

        if (notes.length > 0) {
            const list = AdminTaskView.create('ul', 'mb-0');
            list.append(...notes.map((note) => AdminTaskView.create('li', '', note)));
            const alert = AdminTaskView.create('div', 'alert alert-warning', 'Look at these:');
            alert.append(list);
            this.result.append(alert);
        }

        if (changes.length > 0) {
            this.result.append(AdminTaskView.createChangesTable(changes));
        }
    }

    showError(message) {
        this.finish('danger', message);
    }

    finish(kind, message) {
        this.showProgress(100, '');
        this.bar.classList.remove('progress-bar-striped', 'progress-bar-animated');
        this.bar.classList.add(`bg-${kind}`);
        this.result.append(AdminTaskView.create('div', `alert alert-${kind}`, message));
    }

    static createChangesTable(changes) {
        const createRow = (cellTag, texts) => {
            const row = document.createElement('tr');
            row.append(...texts.map((text) => {
                const cell = AdminTaskView.create(cellTag, 'text-break', text ?? '—');
                cell.style.whiteSpace = 'pre-wrap';

                return cell;
            }));

            return row;
        };
        const table = AdminTaskView.create('table', 'table table-sm align-top');
        table.createTHead().append(createRow('th', ['Changed', 'Previous', 'Updated']));
        const body = table.createTBody();

        for (const [context, fields] of Map.groupBy(changes, (change) => change.context)) {
            const heading = createRow('th', [context]);
            heading.className = 'table-active';
            heading.firstElementChild.colSpan = 3;
            body.append(heading, ...fields.map(
                ({ field, previous, current }) => createRow('td', [field, previous, current])
            ));
        }

        return table;
    }
}

async function* readTaskEvents(response) {
    const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
    let rest = '';

    while (true) {
        const { done, value } = await reader.read();
        const lines = (rest + (value ?? '')).split('\n');
        rest = done ? '' : lines.pop();

        for (const line of lines) {
            if (line.trim() !== '') {
                yield JSON.parse(line);
            }
        }

        if (done) {
            return;
        }
    }
}

async function runTask(form, view) {
    const response = await fetch(form.action, { method: 'POST', body: new URLSearchParams(new FormData(form)) });

    if (!(response.headers.get('Content-Type') ?? '').startsWith('application/x-ndjson')) {
        const reason = response.redirected
            ? 'You are no longer signed in.'
            : `The server answered with the error ${response.status}.`;
        view.showError(`${reason} Reload the page and try again.`);

        return;
    }

    for await (const event of readTaskEvents(response)) {
        switch (event.type) {
            case 'progress':
                view.showProgress(event.percent, event.message);
                break;
            case 'log':
                view.addLogLine(event.message);
                break;
            case 'complete':
                view.showResult(event);

                return;
            case 'error':
                view.showError(event.message);

                return;
        }
    }

    throw new Error('The answer ended too early.');
}

document.addEventListener('submit', async (submitEvent) => {
    const form = submitEvent.target;

    if (!form.matches('[data-task-form]')) {
        return;
    }

    submitEvent.preventDefault();
    const view = new AdminTaskView(document.getElementById('task-status'));
    const buttons = document.querySelectorAll('[data-task-form] button');
    buttons.forEach((button) => { button.disabled = true; });

    try {
        await runTask(form, view);
    } catch (error) {
        console.error(error);
        view.showError(
            'The connection was lost. The server may still be working on it, so look at the game before you try again.'
        );
    } finally {
        buttons.forEach((button) => { button.disabled = false; });
    }
});
