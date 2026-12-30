<?php

declare(strict_types=1);

use PSN100\PageMetaData;
use PSN100\PageMetaDataRenderer;

require_once __DIR__ . '/TestCase.php';

final class PageMetaDataRendererTest extends TestCase
{
    public function testDescribesThePageToSearchEnginesAndLinkPreviews(): void
    {
        $html = new PageMetaDataRenderer()->render(new PageMetaData(
            title: 'Title "special" & more',
            description: "Description with 'quote' & <tag>",
            image: 'https://example.com/image.png?foo=1&bar=2',
            url: '/game/1-example',
        ));

        $this->assertSame(
            implode("\n", [
                '<link rel="canonical" href="https://psn100.net/game/1-example" />',
                '<meta property="og:url" content="https://psn100.net/game/1-example">',
                '<meta property="og:description" content="Description with &#039;quote&#039; &amp; &lt;tag&gt;">',
                '<meta property="og:image" content="https://example.com/image.png?foo=1&amp;bar=2">',
                '<meta property="og:title" content="Title &quot;special&quot; &amp; more">',
                '<meta name="twitter:image:alt" content="Title &quot;special&quot; &amp; more">',
                '<meta property="og:site_name" content="PSN 100%">',
                '<meta property="og:type" content="article">',
                '<meta name="twitter:card" content="summary_large_image">',
            ]),
            $html
        );
    }

    public function testAddressesOnTheSiteAreAbsolute(): void
    {
        $html = new PageMetaDataRenderer()->render(new PageMetaData('Game', '', '/img/title/my icon.png', '/game/1-example'));

        $this->assertStringContainsString(
            '<meta property="og:image" content="https://psn100.net/img/title/my icon.png">',
            $html
        );
    }
}
