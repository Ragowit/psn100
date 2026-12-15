<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Html;

final readonly class TrophyStatusUpdateResultPresenter
{
    #[\NoDiscard]
    public function renderToHtml(TrophyStatusUpdateResult $result): string
    {
        $html = '<p>';

        foreach ($result->getTrophyNames() as $trophyName) {
            $html .= 'Trophy ID ' . Html::escape($trophyName) . '<br>';
        }

        $html .= 'is now set as ' . Html::escape($result->getStatusText()) . '</p>';

        return $html;
    }
}
