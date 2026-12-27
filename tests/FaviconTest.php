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

    public function testEveryAdminPageLinksTheAdminIcon(): void
    {
        $adminIcon = __DIR__ . '/../wwwroot/img/favicon-admin.ico';
        $this->assertTrue(is_file($adminIcon), 'wwwroot/img/favicon-admin.ico should exist');
        $this->assertFalse(
            hash_file('sha256', __DIR__ . '/../wwwroot/favicon.ico') === hash_file('sha256', $adminIcon),
            'The admin icon should differ from the public icon'
        );

        $pages = 0;
        foreach (glob(__DIR__ . '/../wwwroot/admin/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            if (!str_contains($source, '</head>')) {
                continue;
            }

            $pages++;
            $this->assertSame(
                1,
                substr_count($source, '<link rel="icon" href="/img/favicon-admin.ico">'),
                basename($file) . ' should link the admin icon once'
            );
        }

        $this->assertTrue($pages > 0, 'No admin pages were found');
    }
}
