<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PageMetaDataRenderer
{
    #[\NoDiscard]
    public function render(PageMetaData $metaData): string
    {
        $title = Html::escape($metaData->title);
        $description = Html::escape($metaData->description);
        $image = Html::escape(SiteUrl::absolute($metaData->image));
        $url = Html::escape(SiteUrl::absolute($metaData->url));

        return <<<HTML
            <link rel="canonical" href="{$url}" />
            <meta property="og:url" content="{$url}">
            <meta property="og:description" content="{$description}">
            <meta property="og:image" content="{$image}">
            <meta property="og:title" content="{$title}">
            <meta name="twitter:image:alt" content="{$title}">
            <meta property="og:site_name" content="PSN 100%">
            <meta property="og:type" content="article">
            <meta name="twitter:card" content="summary_large_image">
            HTML;
    }
}
