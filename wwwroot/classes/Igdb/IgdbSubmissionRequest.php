<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PSN100\CsrfTokenManager;
use PSN100\IpAddressResolver;

final readonly class IgdbSubmissionRequest
{
    public const string FIELD = 'igdb_reference';

    private function __construct(
        public bool $submitted,
        public string $reference,
        public string $ipAddress,
        #[\SensitiveParameter]
        private string $csrfToken,
    ) {
    }

    /**
     * @param array<string, mixed> $postParameters
     * @param array<string, mixed> $serverParameters
     */
    #[\NoDiscard]
    public static function fromArrays(array $postParameters, array $serverParameters): self
    {
        $reference = $postParameters[self::FIELD] ?? null;
        $csrfToken = $postParameters['_csrf_token'] ?? null;

        return new self(
            array_key_exists(self::FIELD, $postParameters),
            is_scalar($reference) ? trim((string) $reference) : '',
            IpAddressResolver::resolveFromServer($serverParameters),
            is_scalar($csrfToken) ? trim((string) $csrfToken) : '',
        );
    }

    public function hasValidCsrfToken(): bool
    {
        return CsrfTokenManager::validate('public', $this->csrfToken);
    }
}
