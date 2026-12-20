<?php

declare(strict_types=1);

namespace PSN100;

final readonly class ContentSecurityPolicy
{
    public const string HEADER_NAME = 'Content-Security-Policy';

    /**
     * Builds the policy. The nonce is not used by our own templates (they only load
     * same-origin files), but Cloudflare reads it from this header and adds it to the
     * scripts it injects at the edge (e.g. JavaScript detections), so they keep working
     * without 'unsafe-inline'.
     *
     * Cloudflare Web Analytics (enabled by default on free zones) loads its beacon from
     * static.cloudflareinsights.com and reports to cloudflareinsights.com.
     */
    #[\NoDiscard]
    public static function value(string $nonce): string
    {
        if (preg_match('/\A[A-Za-z0-9+\/]{16,}={0,2}\z/', $nonce) !== 1) {
            throw new \InvalidArgumentException('CSP nonce must be a base64 string of at least 16 characters.');
        }

        return "default-src 'self'; "
            . "script-src 'self' 'nonce-{$nonce}' https://static.cloudflareinsights.com; "
            . "style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https:; "
            . "font-src 'self'; "
            . "connect-src 'self' https://cloudflareinsights.com; "
            . "frame-ancestors 'self'; "
            . "base-uri 'self'; "
            . "form-action 'self'";
    }

    #[\NoDiscard]
    public static function generateNonce(): string
    {
        return base64_encode(random_bytes(18));
    }
}
