<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\RarityScale;
use PSN100\ScanLog\ScanLog;
use PSN100\StaticAsset;

require_once __DIR__ . '/init.php';

$scanLog = new ScanLog($database);

$title = 'About ~ PSN 100%';
require_once("header.php");
?>

<main class="container">
    <div class="row">
        <div class="col-12">
            <h1>About</h1>
        </div>
    </div>

    <div class="row">
        <div class="col-12 col-lg-6 mb-3">
            <div class="vstack gap-3">
                <!-- What is... -->
                <div class="bg-body-tertiary p-3 rounded">
                    <h2>What is PSN 100%?</h2>
                    <p>
                        PSN 100% is a trophy tracking platform dedicated to creating the ultimate 'clean' trophy list.
                            By merging game stacks and filtering out unobtainable trophies, we provide a unified list of
                            unique, earnable trophies. This ensures every user competes on a level playing field,
                            without the need to replay titles or miss out due to technical issues or retired
                            services.<br>
                        <br>
                        To maintain a competitive edge, PSN 100% calculates statistics exclusively from the top 10,000
                            players, offering more accurate benchmarks for dedicated hunters. Built by trophy hunters,
                            for trophy hunters.
                    </p>
                </div>

                <!-- What isn't... -->
                <div class="bg-body-tertiary p-3 rounded">
                    <h2>What isn't PSN 100%?</h2>
                    <p>
                        PSN 100% is not a community for discussion (forum), gaming/boosting sessions or trophy guides.
                            Other sites already handle this with greatness, please use them.
                    </p>
                    <ul>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://psnprofiles.com/">PSNProfiles</a></li>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://www.playstationtrophies.org/">PlayStation Trophies</a></li>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://psntrophyleaders.com/">PSN Trophy Leaders</a></li>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://www.truetrophies.com/">TrueTrophies</a></li>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://www.exophase.com/">Exophase</a></li>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://pocketpsn.com/">Pocket PSN</a></li>
                    </ul>
                </div>

                <!-- Merge Guideline -->
                <div class="bg-body-tertiary p-3 rounded">
                    <h2>Merge Guideline Priorities</h2>
                    <p>
                        <ol>
                            <li>Available > Delisted</li>
                            <li>English language > Other language</li>
                            <li>Digital > Physical</li>
                            <li>Remaster/Remake > Original</li>
                            <li>PS5 > PS4 > PS3 > PSVITA</li>
                            <li>Collection/Bundle > Single entry</li>
                        </ol>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6 mb-3">
            <div class="vstack gap-3">
                <?php require __DIR__ . '/scan_log.php'; ?>
                <script src="<?= Html::escape(StaticAsset::url('/js/scan-log.js')); ?>" defer></script>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 col-lg-6 mb-3">
            <!-- Main Leaderboard -->
            <div class="bg-body-tertiary p-3 rounded">
                <h2>Trophy Leaderboard</h2>
                <p>
                    The trophy leaderboard uses the official point system:
                </p>
                <ul>
                    <li><img src="/img/trophy-platinum.svg" alt="Platinum" height="18" /><span class="trophy-platinum">
                        ~ 300 points</span></li>
                    <li><img src="/img/trophy-gold.svg" alt="Gold" height="18" /><span class="trophy-gold"> ~ 90
                        points</span></li>
                    <li><img src="/img/trophy-silver.svg" alt="Silver" height="18" /><span class="trophy-silver"> ~ 30
                        points</span></li>
                    <li><img src="/img/trophy-bronze.svg" alt="Bronze" height="18" /><span class="trophy-bronze"> ~ 15
                        points</span></li>
                </ul>
                <p>
                    These are the requirements for each level:
                </p>
                <ul>
                    <li>1-100 ~ 60 points (4 bronze trophies)</li>
                    <li>101-200 ~ 90 points (6 bronze trophies)</li>
                    <li>201-300 ~ 450 points (30 bronze trophies)</li>
                    <li>301-400 ~ 900 points (60 bronze trophies)</li>
                    <li>401-500 ~ 1350 points (90 bronze trophies)</li>
                    <li>501-600 ~ 1800 points (120 bronze trophies)</li>
                    <li>601-700 ~ 2250 points (150 bronze trophies)</li>
                    <li>701-800 ~ 2700 points (180 bronze trophies)</li>
                    <li>801-900 ~ 3150 points (210 bronze trophies)</li>
                    <li>901-1000 ~ 3600 points (240 bronze trophies)</li>
                    <li>...and so on, every 100th level increases the level requirement with 450 points.</li>
                </ul>
            </div>
        </div>

        <div class="col-12 col-lg-6 mb-3">
            <!-- Rarity Leaderboard -->
            <div class="bg-body-tertiary p-3 rounded">
                <h2 class="mb-3">Rarity Leaderboard</h2>
                <p>Points are awarded based on trophy rarity using the following formula:</p>
                <div class="mb-3 text-center">
                    <kbd class="fs-5">1 / x - 1</kbd> <span class="text-muted">(rounded down)</span>
                </div>

                <div class="row">
                    <div class="col-md-12">
                        <strong>Examples:</strong><br>
                        <ul class="list-unstyled mb-2">
                            <li>• <strong>50% (0.5):</strong> 1 person has it, 1 doesn't = <strong>1
                                point</strong></li>
                            <li>• <strong>10% (0.1):</strong> 1 person has it, 9 don't = <strong>9
                                points</strong></li>
                            <li>• <strong>1% (0.01):</strong> 1 person has it, 99 don't = <strong>99
                                points</strong></li>
                            <li>• <strong>0.1% (0.001):</strong> 1 person has it, 999 don't = <strong>999
                                points</strong></li>
                        </ul>
                        <small class="text-muted">
                            Thanks to <a class="link-underline link-underline-opacity-0
                                link-underline-opacity-100-hover" href="/player/dmland12">dmland12</a>
                            for this formula (<a class="link-underline link-underline-opacity-0
                                link-underline-opacity-100-hover"
                                href="<?=
                                    'https://forum.psnprofiles.com/topic/46506-rarity-leaderboard/'
                                    . '?page=8#comment-1852921'
                                ?>"
                                target="_blank">source</a>).
                        </small>
                    </div>
                </div>

                <hr>

                <h3 class="h4">Rarity Tiers</h3>
                <p>We use two distinct rarity scales based on player data from the top 10,000 players.</p>

                <div class="row">
                    <?php
                    foreach (
                        [
                            [RarityScale::Rarity, 'Calculated against the entire top 10,000 player pool.'],
                            [
                                RarityScale::Difficulty,
                                'Calculated against owners of the specific game within the top 10,000.',
                            ],
                        ] as [$rarityScale, $explanation]
                    ) {
                        ?>
                        <div class="col-md-6">
                            <h4 class="h5 text-decoration-underline"><?= $rarityScale->getLabel(); ?> %</h4>
                            <p class="small text-muted"><?= $explanation; ?></p>
                            <ul class="list-unstyled">
                                <?php
                                $lowestPercent = 0;
                                foreach ($rarityScale->getLimits() as [$rarityName, $highestPercent]) {
                                    printf(
                                        '<li><span class="%s">%.2F - %.2F%% ~ %s</span></li>',
                                        $rarityName->cssClass(),
                                        $lowestPercent,
                                        $highestPercent,
                                        $rarityName->label()
                                    );
                                    $lowestPercent = $highestPercent + 0.01;
                                }
                                ?>
                            </ul>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <!-- Thanks -->
            <div class="bg-body-tertiary p-3 rounded">
                <h2>Thanks</h2>
                <p>
                    <ul>
                        <li><a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://psnp-plus.huskycode.dev/">PSNP+</a> (<a class="link-underline
                            link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://forum.psnprofiles.com/profile/229685-husky/">HusKy</a>) for allowing PSN100 to
                            use the "Unobtainable Trophies Master List" data.</li>
                    </ul>
                </p>
            </div>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
