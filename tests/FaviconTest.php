<?php

declare(strict_types=1);

require_once __DIR__ . '/TestCase.php';

/**
 * Browsers and crawlers request /favicon.ico without looking at the page's icon links.
 * Without a file in the web root, every such request starts PHP and renders the 404 page.
 */
final class FaviconTest extends TestCase
{
    public function testWebRootServesTheSameIconAsTheImageDirectory(): void
    {
        $rootIcon = __DIR__ . '/../wwwroot/favicon.ico';

        $this->assertTrue(is_file($rootIcon), 'wwwroot/favicon.ico should exist');
        $this->assertSame(
            hash_file('sha256', __DIR__ . '/../wwwroot/img/favicon.ico'),
            hash_file('sha256', $rootIcon)
        );
    }
}
