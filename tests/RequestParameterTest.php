<?php

declare(strict_types=1);

use PSN100\GameListSort;
use PSN100\PlayerLogSort;
use PSN100\RequestParameter;

final class RequestParameterTest extends TestCase
{
    public function testFirstScalarReturnsScalarValue(): void
    {
        $this->assertSame('player', RequestParameter::firstScalar('player'));
    }

    public function testFirstScalarReturnsFirstArrayElement(): void
    {
        $this->assertSame('first', RequestParameter::firstScalar(['first', 'second']));
    }

    public function testFirstScalarReturnsNullForEmptyArray(): void
    {
        $this->assertSame(null, RequestParameter::firstScalar([]));
    }

    public function testLastScalarReturnsLastArrayElement(): void
    {
        $this->assertSame('second', RequestParameter::lastScalar(['first', 'second']));
    }

    public function testLastScalarReturnsNullForEmptyArray(): void
    {
        $this->assertSame(null, RequestParameter::lastScalar([]));
    }

    public function testToBoolTreatsCommonTruthyValuesAsTrue(): void
    {
        foreach ([true, 1, '1', 'true', 'yes', 'on', ' TRUE '] as $value) {
            $this->assertTrue(
                RequestParameter::toBool($value),
                sprintf('Expected %s to be truthy.', var_export($value, true))
            );
        }
    }

    public function testToBoolTreatsCommonFalsyValuesAsFalse(): void
    {
        foreach ([null, false, 0, '0', 'false', 'off', 'no', '', '  False  ', []] as $value) {
            $this->assertFalse(
                RequestParameter::toBool($value),
                sprintf('Expected %s to be falsy.', var_export($value, true))
            );
        }
    }

    public function testToTextIsTrimmedAndEmptyForAnythingButText(): void
    {
        $this->assertSame('God of War', RequestParameter::toText("  God of War\n"));
        $this->assertSame('0', RequestParameter::toText('0'));

        foreach ([null, '', ' ', ['Game'], 5, true] as $value) {
            $this->assertSame('', RequestParameter::toText($value));
        }
    }

    public function testToSortFindsTheOrderWithItsNewOrOldName(): void
    {
        $this->assertSame(GameListSort::ReleaseOldest, RequestParameter::toSort(GameListSort::class, ' Release-Oldest '));
        $this->assertSame(PlayerLogSort::Difficulty, RequestParameter::toSort(PlayerLogSort::class, 'difficulty'));
        $this->assertSame(PlayerLogSort::Difficulty, RequestParameter::toSort(PlayerLogSort::class, 'in-game-rarity'));
        $this->assertSame(PlayerLogSort::Difficulty, RequestParameter::toSort(PlayerLogSort::class, 'in_game_rarity'));

        foreach ([null, '', 'release-oldest', ['date']] as $value) {
            $this->assertSame(null, RequestParameter::toSort(PlayerLogSort::class, $value));
        }
    }

    public function testToPositiveIntAcceptsOnlyPositiveWholeNumbers(): void
    {
        foreach ([[5, 5], ['12', 12], [' 7 ', 7], ['007', 7]] as [$value, $expected]) {
            $this->assertSame($expected, RequestParameter::toPositiveInt($value));
        }

        foreach ([null, 0, -3, '0', '-3', '', '1.5', '1e3', 'abc', 2.0, true, ['4']] as $value) {
            $this->assertSame(null, RequestParameter::toPositiveInt($value));
        }
    }

    public function testToPageAcceptsValidPageNumbers(): void
    {
        $this->assertSame(1, RequestParameter::toPage('1'));
        $this->assertSame(7, RequestParameter::toPage('7'));
        $this->assertSame(7, RequestParameter::toPage(7));
        $this->assertSame(2, RequestParameter::toPage('2.9'));
        $this->assertSame(3, RequestParameter::toPage(['3', '4']));
    }

    public function testToPageFallsBackToFirstPageForInvalidValues(): void
    {
        foreach ([null, '', 'abc', '0', '-5', -5, '-1e400', [], true] as $value) {
            $this->assertSame(
                1,
                RequestParameter::toPage($value),
                sprintf('Expected %s to give page 1.', var_export($value, true))
            );
        }
    }

    public function testToPageClampsHugeValuesToMaximum(): void
    {
        foreach (['9223372036854775807', '99999999999999999999999', '1e400', PHP_INT_MAX] as $value) {
            $this->assertSame(
                RequestParameter::MAX_PAGE,
                RequestParameter::toPage($value),
                sprintf('Expected %s to be clamped.', var_export($value, true))
            );
        }
    }

    public function testClampPageKeepsPageWithinRange(): void
    {
        $this->assertSame(1, RequestParameter::clampPage(PHP_INT_MIN));
        $this->assertSame(42, RequestParameter::clampPage(42));
        $this->assertSame(RequestParameter::MAX_PAGE, RequestParameter::clampPage(PHP_INT_MAX));
    }
}
