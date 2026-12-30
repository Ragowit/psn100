<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnHttpTransport;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/FakeSonyPlayer.php';
require_once __DIR__ . '/PsnTitleFixture.php';

/**
 * Sony as the scan workers see it, with the players and titles that a test gives it.
 *
 * In the tests, a request is the number of the worker that sends it and what the worker asks for: "1 login",
 * "1 name Hunter", "1 profile 7", "1 summary 7", "1 list 7", "1 trophies 7 NPWR10000_00", "2 title NPWR10000_00"
 * and "2 title trophies NPWR10000_00". Players are asked for by account, except in the second one.
 */
final class FakeSony implements PsnHttpTransport
{
    /** Times that a client sends a request before it gives up. */
    public const int ATTEMPTS = 3;

    /** What is asked for, by address. */
    private const array ADDRESSES = [
        'name %s' => '~^https://us-prof\.np\.community\.playstation\.net/userProfile/v1/users/([^/]+)/profile2$~',
        'profile %s' => '~^https://m\.np\.playstation\.com/api/userProfile/v1/internal/users/(\d+)/profiles$~',
        'summary %s' => self::TROPHIES . 'users/(\d+)/trophySummary$~',
        'list %s' => self::TROPHIES . 'users/(\d+)/trophyTitles$~',
        'trophies %s %s' => self::TROPHIES . 'users/(\d+)/npCommunicationIds/(\w+)/trophyGroups/all/trophies$~',
        'title %s' => self::TROPHIES . 'npCommunicationIds/(\w+)/trophyGroups$~',
        'title trophies %s' => self::TROPHIES . 'npCommunicationIds/(\w+)/trophyGroups/all/trophies$~',
    ];

    private const string TROPHIES = '~^https://m\.np\.playstation\.com/api/trophy/v1/';

    /** How many seconds a login is valid. */
    public int $loginLifetime = 3600;

    /** @var array<string, FakeSonyPlayer> by account id */
    private array $players = [];

    /** @var array<string, PsnTitleFixture> by id */
    private array $titles = [];

    /** @var array<string, list<PsnHttpResponse|PsnConnectionException|Closure|null>> by request, see answer() */
    private array $answers = [];

    /** @var list<string> */
    private array $requests = [];

    public function addPlayer(string $accountId, string $onlineId): FakeSonyPlayer
    {
        return $this->players[$accountId] = new FakeSonyPlayer($accountId, $onlineId);
    }

    public function removePlayer(string $accountId): void
    {
        unset($this->players[$accountId]);
    }

    /**
     * @param array<array-key, list<string>> $types trophy types by group id
     */
    public function addTitle(string $npCommunicationId, array $types = ['default' => ['bronze', 'gold']]): PsnTitleFixture
    {
        $title = new PsnTitleFixture($npCommunicationId, $types);
        $title->groups['trophyTitleName'] = 'Game ' . $npCommunicationId;

        return $this->titles[$npCommunicationId] = $title;
    }

    public function title(string $npCommunicationId): PsnTitleFixture
    {
        return $this->titles[$npCommunicationId];
    }

    /**
     * Gives a request other answers than the usual one, each of them once.
     *
     * @param PsnHttpResponse|PsnConnectionException|Closure(): (PsnHttpResponse|null)|null ...$answers null, also
     *     from a closure, is the usual answer
     */
    public function answer(string $request, PsnHttpResponse|PsnConnectionException|Closure|null ...$answers): void
    {
        $this->answers[$request] = [...($this->answers[$request] ?? []), ...array_values($answers)];
    }

    /**
     * Gives a request the same answer as many times as the client asks, so that it gives up.
     */
    public function fail(string $request, PsnHttpResponse|PsnConnectionException $answer, int $times = 1): void
    {
        $this->answer($request, ...array_fill(0, self::ATTEMPTS * $times, $answer));
    }

    /**
     * @return list<string> since the last time
     */
    public function takeRequests(): array
    {
        $requests = $this->requests;
        $this->requests = [];

        return $requests;
    }

    #[\Override]
    public function get(string $url, array $headers): PsnHttpResponse
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        [$name, $parameters] = self::findAddress((string) strtok($url, '?'));
        $worker = str_replace('Bearer access-', '', $headers['Authorization']);

        return $this->respond(
            $worker . ' ' . vsprintf($name, $parameters),
            fn (): PsnHttpResponse => $this->answerAsUsual($name, $parameters, $query)
        );
    }

    #[\Override]
    public function post(string $url, array $headers, array $form): PsnHttpResponse
    {
        $worker = str_replace('refresh-', '', $form['refresh_token']);

        return $this->respond($worker . ' login', fn (): PsnHttpResponse => FakePsnHttpTransport::json([
            'access_token' => 'access-' . $worker,
            'refresh_token' => 'refresh-' . $worker,
            'expires_in' => $this->loginLifetime,
        ]));
    }

    /**
     * @param Closure(): PsnHttpResponse $answerAsUsual
     */
    private function respond(string $request, Closure $answerAsUsual): PsnHttpResponse
    {
        $this->requests[] = $request;
        $answer = isset($this->answers[$request]) ? array_shift($this->answers[$request]) : null;

        if ($answer instanceof PsnConnectionException) {
            throw $answer;
        }

        return ($answer instanceof Closure ? $answer() : $answer) ?? $answerAsUsual();
    }

    /**
     * @return array{string, list<string>} what is asked for, and about whom or what
     */
    private static function findAddress(string $address): array
    {
        foreach (self::ADDRESSES as $name => $pattern) {
            if (preg_match($pattern, $address, $matches) === 1) {
                return [$name, array_map(rawurldecode(...), array_slice($matches, 1))];
            }
        }

        throw new LogicException('Unexpected request: ' . $address);
    }

    /**
     * @param list<string> $parameters
     * @param array<array-key, mixed> $query
     */
    private function answerAsUsual(string $name, array $parameters, array $query): PsnHttpResponse
    {
        if (str_starts_with($name, 'title')) {
            $title = $this->titles[$parameters[0]] ?? null;

            return $title === null ? self::notFound() : $title->responses()[$name === 'title %s' ? 0 : 1];
        }

        $player = $name === 'name %s'
            ? array_find($this->players, static fn (FakeSonyPlayer $player): bool => $player->hasName($parameters[0]))
            : $this->players[$parameters[0]] ?? null;

        if ($player === null) {
            return self::notFound();
        }

        if ($name === 'name %s' || $name === 'profile %s') {
            return FakePsnHttpTransport::json($name === 'name %s' ? $player->describeByName() : $player->describe());
        }

        if ($player->isPrivate) {
            return new PsnHttpResponse(403, [], '{}');
        }

        return match ($name) {
            'summary %s' => FakePsnHttpTransport::json($player->summarize($this->titles)),
            'list %s' => $this->answerWithTitles($player, (int) $query['offset'], (int) $query['limit']),
            'trophies %s %s' => self::answerWithTrophies($player, $this->titles[$parameters[1]]),
        };
    }

    private function answerWithTitles(FakeSonyPlayer $player, int $offset, int $limit): PsnHttpResponse
    {
        $titles = $player->listTitles($this->titles);
        $total = count($titles);

        return FakePsnHttpTransport::json(
            ['trophyTitles' => array_slice($titles, $offset, $limit), 'totalItemCount' => $total]
            + ($offset + $limit < $total ? ['nextOffset' => $offset + $limit] : [])
        );
    }

    private static function answerWithTrophies(FakeSonyPlayer $player, PsnTitleFixture $title): PsnHttpResponse
    {
        $trophies = $player->listTrophies($title);

        return $trophies === null ? self::notFound() : FakePsnHttpTransport::json(['trophies' => $trophies]);
    }

    private static function notFound(): PsnHttpResponse
    {
        return new PsnHttpResponse(404, [], '{}');
    }
}
