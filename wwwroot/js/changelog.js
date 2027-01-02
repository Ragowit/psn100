'use strict';

// The changelog has its dates and times in UTC. This shows them in the visitor's time zone, where a change can
// belong to another date, and puts a heading wherever the date changes.

const changelog = document.getElementById('changelog');
const headings = Array.from(changelog.querySelectorAll('h2'));
let latestDate = null;

changelog.querySelectorAll('time').forEach((time) => {
    const [date, clock] = new Date(time.dateTime).toLocaleString('sv-SE').split(' ');
    time.textContent = clock;

    if (date !== latestDate) {
        const heading = headings[0].cloneNode();
        heading.textContent = date;
        time.before(heading);
        latestDate = date;
    }
});

headings.forEach((heading) => heading.remove());
