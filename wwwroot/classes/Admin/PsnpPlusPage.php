<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\PsnpPlus\PsnpPlusClient;
use PSN100\PsnpPlus\PsnpPlusList;
use RuntimeException;

/**
 * Shows which trophies are unobtainable on PSNP+ but not here, and the other way around.
 */
final readonly class PsnpPlusPage
{
    public function __construct(private PsnpPlusClient $client, private PsnpPlusList $list)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new PsnpPlusClient(), new PsnpPlusList($database));
    }

    public function handle(AdminRequest $request): PsnpPlusPageResult
    {
        $notice = $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => AdminNotice::success($this->handleAction($request)))
            : null;

        return new PsnpPlusPageResult($this->list->compare(), $notice);
    }

    private function handleAction(AdminRequest $request): string
    {
        return match (true) {
            $request->getPostValue('refresh') !== null => $this->refresh(),
            $request->getPostValue('hide') !== null => $this->hide($request->requirePostId('hide', 'PSNProfiles ID')),
            $request->getPostValue('show') !== null => $this->show($request->requirePostId('show', 'PSNProfiles ID')),
            default => throw new RuntimeException('Invalid request.'),
        };
    }

    private function refresh(): string
    {
        $games = $this->client->fetchList();
        $this->list->replace($games);

        return sprintf('The list is refreshed. It has %s games.', number_format(count($games)));
    }

    private function hide(int $psnprofilesId): string
    {
        $this->list->hideMissingGame($psnprofilesId);

        return sprintf('PSNProfiles ID %d is hidden until we have the game.', $psnprofilesId);
    }

    private function show(int $psnprofilesId): string
    {
        $this->list->showMissingGame($psnprofilesId);

        return sprintf('PSNProfiles ID %d is no longer hidden.', $psnprofilesId);
    }
}
