<?php

declare(strict_types=1);

use PSN100\CountryFilterOptions;
use PSN100\CountryFilterRenderer;
use PSN100\CountryFilterRepository;
use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayer;
use PSN100\Game\GamePlayerList;
use PSN100\Game\GamePlayerListService;
use PSN100\GameNavigationRenderer;
use PSN100\Html;
use PSN100\PaginationRenderer;
use PSN100\PlayerListFilter;
use PSN100\RequestParameter;
use PSN100\RouteName;

/**
 * The leaderboard of a game, or the ones who played it last.
 *
 * @var PDO $database
 * @var PaginationRenderer $paginationRenderer
 * @var RouteName $route
 * @var GameDetails $game
 * @var GamePlayer|null $gamePlayer whose trophies the header shows
 */

$list = GamePlayerList::fromQuery($route, $_GET);
$filter = PlayerListFilter::fromArray($_GET, $list->getQuery());
$listService = new GamePlayerListService($database);
$paginator = $listService->createPaginator($game, $list, $filter, RequestParameter::toPage($_GET['page'] ?? null));
$rows = $listService->getRows($game, $list, $filter, $paginator);
$showsTime = $list === GamePlayerList::Fastest;
$rank = $paginator->getOffset();

$pageName = $list->isRanking() ? 'Leaderboard' : 'Recent Players';
$title = "{$game->name} {$pageName} ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <?php
    require_once("game_header.php");
    ?>

    <div class="p-3 mb-3 text-center">
        <?= new GameNavigationRenderer()->render($route, $game->getSlug(), $gamePlayer?->onlineId); ?>
    </div>

    <div class="bg-body-tertiary p-3 rounded">
        <div class="row">
            <div class="col-12 mb-3 d-flex flex-wrap justify-content-center align-items-center gap-3">
                <div class="btn-group btn-group-sm" role="group" aria-label="<?= $pageName; ?> list">
                    <?php
                    foreach (GamePlayerList::onPage($route) as $choice) {
                        $choiceQuery = http_build_query(
                            PlayerListFilter::fromArray($_GET, $choice->getQuery())->getFilterParameters()
                        );
                        ?>
                        <a class="btn <?= $choice === $list ? 'btn-primary active' : 'btn-outline-primary'; ?>"
                            href="?<?= Html::escape($choiceQuery); ?>"><?= $choice->getLabel(); ?></a>
                        <?php
                    }
                    ?>
                </div>
                <?= new CountryFilterRenderer()->render(
                    CountryFilterOptions::fromCountryCodes(
                        new CountryFilterRepository($database)->findCountryCodes(),
                        $filter->getCountry()
                    ),
                    $filter->withCountry(null)
                ); ?>
            </div>

            <div class="col-12">
                <div class="table-responsive-xxl">
                    <table class="table">
                        <thead>
                            <tr class="text-uppercase">
                                <th scope="col"><?= $list->isRanking() ? 'Rank' : ''; ?></th>
                                <th scope="col">User</th>
                                <?php if ($showsTime) { ?>
                                    <th scope="col" class="text-center">Time</th>
                                <?php } ?>
                                <th scope="col" class="text-center"><?=
                                    $list->isOfCompleted() ? 'Completed' : 'Date';
                                ?></th>
                                <th scope="col" class="text-center">Progress</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php
                            foreach ($rows as $row) {
                                $listedPlayer = $row->player;
                                $playerPath = $game->getPath($listedPlayer->onlineId);
                                $playerMark = $listedPlayer->renderHiddenMark();
                                $isShownPlayer = $listedPlayer->accountId === $gamePlayer?->accountId;
                                ?>
                                <tr<?= $isShownPlayer ? ' class="table-primary"' : ''; ?>>
                                    <th class="align-middle" style="width: 2rem;" scope="row"><?= ++$rank; ?></th>

                                    <td><?php require 'player_cell.php'; ?></td>

                                    <?php if ($showsTime) { ?>
                                        <td class="align-middle text-center"><?=
                                            Html::escape((string) $row->completionTime);
                                        ?></td>
                                    <?php } ?>

                                    <td class="align-middle text-center" style="white-space: nowrap; width: 5rem;">
                                        <span class="js-localized-date" data-line-break="1"
                                            data-timestamp="<?= Html::escape($row->date); ?>"></span>
                                    </td>

                                    <td class="align-middle text-center" style="white-space: nowrap; width: 10rem;">
                                        <div class="vstack gap-1">
                                            <div><?= $row->progress->trophies->render(); ?></div>
                                            <div><?= $row->progress->renderBar(); ?></div>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            }

                            if ($rows === []) {
                                ?>
                                <tr>
                                    <td colspan="<?= $showsTime ? 5 : 4; ?>" class="text-center"><?=
                                        $list->isOfCompleted()
                                            ? 'No players have reached 100% yet.'
                                            : 'No players yet.';
                                    ?></td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?= !$list->isRanking() ? '' : $paginationRenderer->renderListFooter(
        $paginator,
        $filter->getFilterParameters(),
        'Game Leaderboard page navigation'
    ); ?>
</main>

<?php
require_once("footer.php");
?>
