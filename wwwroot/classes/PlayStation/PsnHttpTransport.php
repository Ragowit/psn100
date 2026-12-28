<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

interface PsnHttpTransport
{
    /**
     * Sends one GET request and returns the response whatever its status code is.
     *
     * @param array<string, string> $headers
     * @throws PsnConnectionException When no complete response was received.
     */
    public function get(string $url, array $headers): PsnHttpResponse;

    /**
     * Like get(), but sends a form with POST.
     *
     * @param array<string, string> $headers
     * @param array<string, string> $form
     * @throws PsnConnectionException When no complete response was received.
     */
    public function post(string $url, array $headers, array $form): PsnHttpResponse;
}
