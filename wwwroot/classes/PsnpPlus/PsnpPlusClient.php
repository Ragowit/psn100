<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

use ErrorException;
use JsonException;
use PSN100\HttpResponseHeaders;
use PSN100\PhpWarningCapture;
use RuntimeException;

/**
 * Downloads the Unobtainable Trophies Master List of PSNP+.
 */
final readonly class PsnpPlusClient
{
    private const string LIST_URL = 'https://psnp-plus.huskycode.dev/list.json';

    private const int TIMEOUT_SECONDS = 15;

    public function __construct(private string $url = self::LIST_URL)
    {
    }

    /**
     * @return non-empty-list<PsnpPlusGame>
     * @throws RuntimeException with a message for the admin
     */
    #[\NoDiscard]
    public function fetchList(): array
    {
        try {
            $list = json_decode($this->download(), true, flags: JSON_THROW_ON_ERROR)['list'] ?? null;
        } catch (JsonException $exception) {
            throw new RuntimeException("PSNP+ didn't send JSON: {$exception->getMessage()}.", 0, $exception);
        }

        if (!is_array($list) || $list === []) {
            throw new RuntimeException('PSNP+ sent a list without games.');
        }

        $games = [];

        foreach ($list as $psnprofilesId => $entry) {
            $trophies = $entry['trophies'] ?? null;
            $note = $entry['note'] ?? null;
            // The list has HTML entities, such as &#34; for a quotation mark.
            $note = is_string($note) ? trim(html_entity_decode($note, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
            $games[] = new PsnpPlusGame(
                (int) $psnprofilesId,
                is_array($trophies) ? array_map(intval(...), array_values($trophies)) : [],
                $note === '' ? null : $note
            );
        }

        return $games;
    }

    private function download(): string
    {
        $context = stream_context_create(['http' => ['timeout' => self::TIMEOUT_SECONDS, 'ignore_errors' => true]]);
        http_clear_last_response_headers();

        try {
            $json = PhpWarningCapture::run(fn (): string|false => file_get_contents($this->url, false, $context));
        } catch (ErrorException $exception) {
            throw new RuntimeException("Unable to download the list: {$exception->getMessage()}", 0, $exception);
        }

        $headers = http_get_last_response_headers();

        if ($json === false || !HttpResponseHeaders::isFinalStatusSuccessful($headers)) {
            throw new RuntimeException(
                'Unable to download the list: PSNP+ answered '
                . (HttpResponseHeaders::finalStatusLine($headers) ?? 'nothing') . '.'
            );
        }

        return $json;
    }
}
