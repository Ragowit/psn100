'use strict';

// The form on the front page that asks for a player to be scanned. It tells how it goes until the scan is done.

const POLL_INTERVAL_MS = 3000;
const REQUEST_TIMEOUT_MS = 15000;

const REQUEST_FAILED = {
    messageParts: [{ type: 'text', value: 'An error occurred while contacting the server. Please try again later.' }],
    shouldPoll: false,
};

async function fetchQueueReply(url, options = {}) {
    try {
        const response = await fetch(url, { ...options, signal: AbortSignal.timeout?.(REQUEST_TIMEOUT_MS) });
        const reply = await response.json();

        return Array.isArray(reply?.messageParts) ? reply : REQUEST_FAILED;
    } catch {
        return REQUEST_FAILED;
    }
}

function createMessagePart({ type, value, href, label, percentage }) {
    switch (type) {
        case 'link': {
            const link = document.createElement('a');
            link.className = 'link-underline link-underline-opacity-0 link-underline-opacity-100-hover';
            link.href = href;
            link.textContent = label;

            return link;
        }
        case 'emphasis': {
            const emphasis = document.createElement('strong');
            emphasis.textContent = value;

            return emphasis;
        }
        case 'progress': {
            const bar = document.createElement('div');
            bar.className = 'progress-bar';
            bar.style.width = `${percentage}%`;

            const progress = document.createElement('div');
            progress.className = 'progress mt-2';
            progress.setAttribute('role', 'progressbar');
            progress.setAttribute('aria-label', 'Scanned games');
            progress.setAttribute('aria-valuenow', String(percentage));
            progress.append(bar);

            return progress;
        }
        default:
            return document.createTextNode(value);
    }
}

function initializeQueueForm(form) {
    const message = document.getElementById('queue-message');
    const spinner = document.getElementById('queue-spinner');
    let shownMessage = '';
    let latestSubmission = 0;

    const show = ({ messageParts, shouldPoll }) => {
        const newMessage = JSON.stringify(messageParts);

        // Screen readers read a message aloud every time that it is put there.
        if (newMessage !== shownMessage) {
            message.replaceChildren(...messageParts.map(createMessagePart));
            shownMessage = newMessage;
        }

        spinner.hidden = !shouldPoll;
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submission = ++latestSubmission;
        const player = form.elements.player.value;
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        show({ messageParts: [], shouldPoll: true });
        let reply = await fetchQueueReply('/add_to_queue.php', {
            method: 'POST',
            body: new URLSearchParams({ q: player, _csrf_token: csrfToken }),
        });

        // When the visitor asks for another player, that submission is the one to show.
        while (submission === latestSubmission) {
            show(reply);

            if (!reply.shouldPoll) {
                return;
            }

            await new Promise((resolve) => setTimeout(resolve, POLL_INTERVAL_MS));
            reply = await fetchQueueReply(`/check_queue_position.php?${new URLSearchParams({ q: player })}`);
        }
    });
}

initializeQueueForm(document.getElementById('queue-form'));
