<?php

declare(strict_types=1);

use PSN100\Html;

require_once __DIR__ . '/TestCase.php';

final class HtmlTest extends TestCase
{
    public function testEscapeUsesHtmlspecialcharsWithUtf8(): void
    {
        $this->assertSame('&lt;script&gt;', Html::escape('<script>'));
    }
}
