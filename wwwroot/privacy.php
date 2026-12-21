<?php

declare(strict_types=1);

use PSN100\Html;

$title = 'Privacy ~ PSN 100%';
$contactEmail = 'ragowit@grh.se';

require_once("header.php");
?>

<main class="container">
    <div class="row">
        <div class="col-12">
            <h1>Privacy</h1>
            <p class="text-body-secondary">Last updated: 21 December 2026</p>
        </div>
    </div>

    <div class="row">
        <div class="col-12 col-lg-6 mb-3">
            <div class="vstack gap-3">
                <div class="bg-body-tertiary p-3 rounded">
                    <h2>Who is responsible</h2>
                    <p>
                        PSN 100% (psn100.net) is run by Markus "Ragowit" Persson, who is responsible for the
                        processing of personal data described on this page. Questions and requests:
                        <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="mailto:<?= Html::escape($contactEmail); ?>"><?= Html::escape($contactEmail); ?></a>.
                    </p>
                </div>

                <div class="bg-body-tertiary p-3 rounded">
                    <h2>What we process</h2>
                    <ul class="mb-0">
                        <li>
                            <strong>Public PlayStation Network data.</strong> When a player is added through the
                            update form, we read their public PSN profile from Sony: online ID, account ID, avatar,
                            country, and trophy lists with timestamps. The site has no user accounts and no
                            sign-in for visitors.
                        </li>
                        <li>
                            <strong>IP address.</strong> Stored when you add a player to the update queue, report a
                            player, or suggest a game link, so that we can limit abuse.
                        </li>
                        <li>
                            <strong>Report text.</strong> What you write when you report a player.
                        </li>
                        <li>
                            <strong>Server logs.</strong> IP address, requested URL, referrer and browser user
                            agent, used for security and troubleshooting.
                        </li>
                    </ul>
                </div>

                <div class="bg-body-tertiary p-3 rounded">
                    <h2>Why, and on what legal basis</h2>
                    <p class="mb-0">
                        We process this data based on our legitimate interest (GDPR Art. 6(1)(f)) in running
                        leaderboards and statistics built from publicly available trophy data, and in keeping the
                        site secure and free from abuse. We do not sell data, show ads or build visitor profiles.
                    </p>
                </div>

                <div class="bg-body-tertiary p-3 rounded">
                    <h2>Cookies and local storage</h2>
                    <p>We only use what is strictly necessary for the site to work, so no consent banner is
                        needed:</p>
                    <ul class="mb-0">
                        <li>
                            <code>PHPSESSID</code>: a session cookie that protects our forms against cross-site
                            request forgery. It is deleted when you close your browser.
                        </li>
                        <li>
                            <code>__cf_bm</code> and <code>cf_clearance</code>: set by Cloudflare to detect bots
                            and protect the site.
                        </li>
                        <li>
                            Session storage: one value that keeps your scroll position after you filter the
                            popular games list. It is removed right after use.
                        </li>
                        <li>
                            Cloudflare Web Analytics: privacy-friendly visitor statistics that use no cookies and
                            no local storage.
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6 mb-3">
            <div class="vstack gap-3">
                <div class="bg-body-tertiary p-3 rounded">
                    <h2>How long we keep it</h2>
                    <ul class="mb-0">
                        <li>Update queue entries, including the IP address: until the scan is finished.</li>
                        <li>Player reports and game link suggestions, including the IP address: until they have
                            been handled.</li>
                        <li>Web server logs: about 10 days.</li>
                        <li>System logs: at most 90 days.</li>
                        <li>Encrypted database backups: about 5 weeks.</li>
                        <li>Public PSN data: as long as the player is listed on the site.</li>
                    </ul>
                </div>

                <div class="bg-body-tertiary p-3 rounded">
                    <h2>Who else handles data</h2>
                    <ul class="mb-0">
                        <li>
                            <strong>Cloudflare</strong> delivers and protects the site (CDN, bot protection,
                            Web Analytics). Cloudflare may process data outside the EU under its data protection
                            safeguards.
                        </li>
                        <li>
                            <strong>Hetzner</strong> hosts the server and stores our encrypted backups in the EU.
                        </li>
                        <li>
                            <strong>Sony Interactive Entertainment</strong> is the source of the public PSN data.
                            PSN 100% is not affiliated with Sony or PlayStation.
                        </li>
                    </ul>
                </div>

                <div class="bg-body-tertiary p-3 rounded">
                    <h2>Your rights</h2>
                    <p>
                        You have the right to access, correct and delete your personal data, to restrict its
                        processing and to object to it.
                    </p>
                    <p>
                        We cannot link a visitor or an IP address to a PSN profile, and we will not collect extra
                        data just to do so (GDPR Art. 11).
                    </p>
                    <p>
                        If you own a PSN profile and want it removed from the site, email
                        <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="mailto:<?= Html::escape($contactEmail); ?>"><?= Html::escape($contactEmail); ?></a>.
                        We will ask you to prove ownership, for example by adding a code we give you to the
                        "About Me" text of your PSN profile.
                    </p>
                    <p class="mb-0">
                        You can also lodge a complaint with the Swedish Authority for Privacy Protection
                        (<a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://www.imy.se/en/">IMY</a>) or the data protection authority where you live.
                    </p>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
