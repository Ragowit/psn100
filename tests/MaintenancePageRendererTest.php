<?php

declare(strict_types=1);

use PSN100\MaintenancePage;
use PSN100\MaintenancePageRenderer;

final class MaintenancePageRendererTest extends TestCase
{
    public function testRenderProducesTheMaintenancePage(): void
    {
        $html = new MaintenancePageRenderer()->render(MaintenancePage::createDefault());

        $this->assertStringContainsString('<!doctype html>', $html);
        $this->assertStringContainsString('<title>Maintenance ~ PSN 100%</title>', $html);
        $this->assertStringContainsString(
            '<meta name="description" content="Check your leaderboard position against other PlayStation trophy hunters!">',
            $html
        );
        $this->assertStringContainsString(
            '<link rel="stylesheet" href="/lib/bootstrap/5.3.9/css/bootstrap.min.css?v=',
            $html
        );
        $this->assertFalse(str_contains($html, 'integrity='));
        $this->assertFalse(str_contains($html, 'crossorigin='));
        $this->assertStringContainsString('The site is undergoing some maintenance. Should be back soon!', $html);
        $this->assertTrue(str_ends_with($html, "\n"), 'Rendered HTML should end with a newline.');
    }
}
