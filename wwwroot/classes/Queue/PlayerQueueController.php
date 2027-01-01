<?php

declare(strict_types=1);

namespace PSN100\Queue;

use PDO;
use PSN100\CsrfTokenManager;
use PSN100\HttpMethod;
use PSN100\IpAddressResolver;
use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;
use PSN100\PlayerRepository;
use PSN100\PsnOnlineIdValidator;
use PSN100\RequestParameter;
use PSN100\SessionManager;

/**
 * Lets the visitors of the front page have a player scanned, and follow how it goes.
 */
final readonly class PlayerQueueController
{
    /** The session has the names that the visitor has asked for. Only those can be followed. */
    private const string SESSION_KEY = 'queued_players';

    private const string SESSION_EXPIRED = 'Your session has expired. Please reload the page and try again.';

    private PlayerQueue $queue;

    private PlayerRepository $players;

    private IpRateLimitService $rateLimits;

    public function __construct(PDO $database)
    {
        $this->queue = new PlayerQueue($database);
        $this->players = new PlayerRepository($database);
        $this->rateLimits = new IpRateLimitService($database);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     */
    #[\NoDiscard]
    public function add(array $post, array $server): QueueReply
    {
        if (!HttpMethod::fromServer($server)->isPost()) {
            return QueueReply::message('Queue submissions must use POST.', 405);
        }

        if (!CsrfTokenManager::validate('public', $post['_csrf_token'] ?? null)) {
            return QueueReply::message(self::SESSION_EXPIRED, 403);
        }

        $ipAddress = IpAddressResolver::resolveFromServer($server);

        if (!$this->rateLimits->checkAndRecord($ipAddress, IpRateLimitBucket::QueueSubmit)) {
            return QueueReply::message('Too many queue submissions. Please wait a moment and try again.', 429);
        }

        $onlineId = RequestParameter::toText($post['q'] ?? null);

        if (!PsnOnlineIdValidator::isValidOnlineId($onlineId)) {
            return QueueReply::message(PsnOnlineIdValidator::INVALID_MESSAGE);
        }

        $player = $this->players->findByOnlineId($onlineId);

        if ($player !== null && $player->status->isFlagged()) {
            return QueueReply::flagged($player);
        }

        if (!$this->queue->add($onlineId, $ipAddress)) {
            return QueueReply::message(sprintf(
                'You have already entered %d players into the queue. Please wait a while.',
                PlayerQueue::MAX_PLAYERS_PER_IP_ADDRESS
            ));
        }

        $_SESSION[self::SESSION_KEY][$onlineId] = true;

        return $this->describeProgress($onlineId);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $server
     */
    #[\NoDiscard]
    public function follow(array $query, array $server): QueueReply
    {
        $ipAddress = IpAddressResolver::resolveFromServer($server);

        if (!$this->rateLimits->checkAndRecord($ipAddress, IpRateLimitBucket::QueuePoll)) {
            return QueueReply::message('Too many queue status requests. Please wait a moment and try again.', 429);
        }

        SessionManager::ensureStarted();
        $onlineId = RequestParameter::toText($query['q'] ?? null);

        return isset($_SESSION[self::SESSION_KEY][$onlineId])
            ? $this->describeProgress($onlineId)
            : QueueReply::message(self::SESSION_EXPIRED, 403);
    }

    private function describeProgress(string $onlineId): QueueReply
    {
        $progress = $this->queue->findScanProgress($onlineId);

        if ($progress !== null) {
            return QueueReply::scanning($onlineId, $progress);
        }

        $position = $this->queue->findPosition($onlineId);

        if ($position !== null) {
            return QueueReply::waiting($onlineId, $position);
        }

        $player = $this->players->findByOnlineId($onlineId);

        return match (true) {
            $player === null => QueueReply::notFound($onlineId),
            $player->status->isFlagged() => QueueReply::flagged($player),
            default => QueueReply::updated($player),
        };
    }
}
