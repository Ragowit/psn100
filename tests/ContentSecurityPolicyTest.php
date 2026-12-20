<?php

declare(strict_types=1);

use PSN100\ContentSecurityPolicy;

final class ContentSecurityPolicyTest extends TestCase
{
    public function testHeaderNameIsEnforcedPolicy(): void
    {
        $this->assertSame('Content-Security-Policy', ContentSecurityPolicy::HEADER_NAME);
    }

    public function testValueAllowsSelfHostedAssetsAndInlineStylesButNoInlineScripts(): void
    {
        $policy = ContentSecurityPolicy::value('AAAAAAAAAAAAAAAAAAAAAAAA');

        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString(
            "script-src 'self' 'nonce-AAAAAAAAAAAAAAAAAAAAAAAA' https://static.cloudflareinsights.com; ",
            $policy
        );
        $this->assertSame(1, substr_count($policy, "'unsafe-inline'"));
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringContainsString("img-src 'self' data: https:", $policy);
        $this->assertStringContainsString("connect-src 'self' https://cloudflareinsights.com; ", $policy);
        $this->assertFalse(str_contains($policy, 'cdn.jsdelivr.net'));
        $this->assertFalse(str_contains($policy, 'Report-Only'));
    }

    public function testGeneratedNoncesAreAcceptedAndUnique(): void
    {
        $first = ContentSecurityPolicy::generateNonce();
        $second = ContentSecurityPolicy::generateNonce();

        $this->assertSame(24, strlen($first));
        $this->assertFalse($first === $second);
        $this->assertStringContainsString("'nonce-{$first}'", ContentSecurityPolicy::value($first));
    }

    public function testRejectsNonceThatCouldBreakOutOfTheHeader(): void
    {
        foreach (['', 'short', "AAAAAAAAAAAAAAAA'; script-src *", "AAAAAAAAAAAAAAAA\r\nX: y"] as $nonce) {
            try {
                (void) ContentSecurityPolicy::value($nonce);
                $this->fail('Expected InvalidArgumentException for nonce: ' . $nonce);
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    /**
     * script-src has no 'unsafe-inline', so the browser would ignore inline event handlers
     * and inline scripts. Pages use data-auto-submit / data-confirm and files under js/ instead.
     */
    public function testTemplatesHaveNoInlineScripts(): void
    {
        $root = dirname(__DIR__) . '/wwwroot';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        $offenders = [];

        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->getExtension() !== 'php' || str_contains($path, '/vendor/') || str_contains($path, '/lib/')) {
                continue;
            }

            $source = (string) file_get_contents($path);
            $relative = substr($path, strlen($root) + 1);

            if (preg_match('/\son(?:change|click|submit|input|load|error|keyup|keydown)\s*=\s*["\']/i', $source) === 1) {
                $offenders[] = $relative . ': inline event handler';
            }

            if (preg_match_all('/<script\b[^>]*>/i', $source, $matches) > 0) {
                foreach ($matches[0] as $tag) {
                    if (!str_contains($tag, 'src=') && !str_contains($tag, 'application/json')) {
                        $offenders[] = $relative . ': inline <script>';
                    }
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
