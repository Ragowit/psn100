'use strict';

// Keeps the scan log on the About page up to date, as long as the page can be seen.

const REFRESH_INTERVAL_MS = 5000;
const REQUEST_TIMEOUT_MS = 15000;

async function fetchScanLog() {
    try {
        const response = await fetch('/scan_log_poll.php', { signal: AbortSignal.timeout?.(REQUEST_TIMEOUT_MS) });

        return response.ok ? await response.text() : null;
    } catch {
        return null;
    }
}

function showScanLog(scanLog, html) {
    const latest = new DOMParser().parseFromString(html, 'text/html').getElementById('scan-log');
    const dateFormatter = new LocalizedDateFormatter();
    latest.querySelectorAll('.js-localized-date').forEach((cell) => dateFormatter.formatElement(cell));

    const shownScans = new Set(Array.from(scanLog.querySelectorAll('[data-scan]'), (row) => row.dataset.scan));
    const newRows = Array.from(latest.querySelectorAll('[data-scan]')).filter(
        (row) => !shownScans.has(row.dataset.scan)
    );

    // The rest stays, since the visitor may have scrolled the table sideways.
    ['p', 'tbody'].forEach((part) => scanLog.querySelector(part).replaceWith(latest.querySelector(part)));

    newRows.forEach((row) => row.animate(
        { opacity: [0, 1], transform: ['translateY(-10px)', 'none'] },
        { duration: 400, easing: 'ease-out' }
    ));
}

function keepScanLogFresh(scanLog) {
    let isFetching = false;

    const refresh = async () => {
        // A slow server doesn't get another request before it has answered.
        if (document.hidden || isFetching) {
            return;
        }

        isFetching = true;
        const html = await fetchScanLog();
        isFetching = false;

        if (html !== null) {
            showScanLog(scanLog, html);
        }
    };

    setInterval(refresh, REFRESH_INTERVAL_MS);
    document.addEventListener('visibilitychange', refresh);
}

keepScanLogFresh(document.getElementById('scan-log'));
