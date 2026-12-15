<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class WorkerCredentialMasker
{
    private const string MASK_CHAR = '•';
    private const int MASK_LENGTH = 8;
    private const int VISIBLE_SUFFIX_LENGTH = 4;

    public static function mask(#[\SensitiveParameter] string $secret): string
    {
        if ($secret === '') {
            return 'Not configured';
        }

        if (strlen($secret) <= self::VISIBLE_SUFFIX_LENGTH) {
            return str_repeat(self::MASK_CHAR, self::MASK_LENGTH);
        }

        return str_repeat(self::MASK_CHAR, self::MASK_LENGTH)
            . substr($secret, -self::VISIBLE_SUFFIX_LENGTH);
    }

    #[\NoDiscard('Check whether a worker credential is configured before treating it as usable.')]
    public static function isConfigured(#[\SensitiveParameter] string $secret): bool
    {
        return $secret !== '';
    }
}
