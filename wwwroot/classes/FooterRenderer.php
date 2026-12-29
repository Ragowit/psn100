<?php

declare(strict_types=1);

namespace PSN100;

final readonly class FooterRenderer
{
    #[\NoDiscard]
    public function render(FooterViewModel $viewModel): string
    {
        $yearRangeLabel = Html::escape($viewModel->getYearRangeLabel());
        $releaseUrl = Html::escape($viewModel->getReleaseUrl());
        $versionLabel = Html::escape($viewModel->getVersionLabel());
        $changelogUrl = Html::escape($viewModel->getChangelogUrl());
        $issuesUrl = Html::escape($viewModel->getIssuesUrl());
        $creatorProfileUrl = Html::escape($viewModel->getCreatorProfileUrl());
        $creatorName = Html::escape($viewModel->getCreatorName());
        $contributorsUrl = Html::escape($viewModel->getContributorsUrl());
        $privacyUrl = Html::escape($viewModel->getPrivacyUrl());

        return <<<HTML
        <footer class="container">
            <hr>
            <div class="row gy-3 text-center">
                <div class="col-12 col-md-3 text-md-start">
                    &copy; {$yearRangeLabel}<br>
                    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                        href="{$releaseUrl}">{$versionLabel}</a> -
                    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                        href="{$changelogUrl}">Changelog</a>
                </div>
                <div class="col-12 col-md-6">
                    PSN100 is not affiliated with Sony or PlayStation in any way.<br>
                    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                        href="{$issuesUrl}">Issues</a> -
                    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                        href="{$privacyUrl}">Privacy</a>
                </div>
                <div class="col-12 col-md-3 text-md-end">
                    Created and maintained by
                    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                        href="{$creatorProfileUrl}">{$creatorName}</a>.<br>
                    Development by
                    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                        href="{$contributorsUrl}">PSN100 Contributors</a>.
                </div>
            </div>
        </footer>
        HTML;
    }
}
