<?php

declare(strict_types=1);

use PSN100\NotFoundPage;

final class NotFoundPageTest extends TestCase
{
    public function testCreateDefaultProvidesExpectedValues(): void
    {
        $page = NotFoundPage::createDefault();

        $this->assertSame('404 ~ PSN 100%', $page->getTitle());
        $this->assertSame('404', $page->getHeading());
        $this->assertSame('There are no trophies here.', $page->getMessage());
    }
}
