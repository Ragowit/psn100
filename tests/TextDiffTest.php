<?php

declare(strict_types=1);

use PSN100\History\TextDiff;

final class TextDiffTest extends TestCase
{
    public function testMarksTheWordsThatDiffer(): void
    {
        $this->assertDiff('Win -10- races', 'Win +20+ races', 'Win 10 races', 'Win 20 races');
        $this->assertDiff('Win -a- race', 'Win race', 'Win a race', 'Win race');
        $this->assertDiff('Win race', 'Win +a+ race', 'Win race', 'Win a race');
        $this->assertDiff('-Win-', '+Lose+', 'Win', 'Lose');
        $this->assertDiff('Win', 'Win', 'Win', 'Win');
    }

    public function testWordsBesideEachOtherShareAMark(): void
    {
        $this->assertDiff(
            "Win -the  first\nrace- today",
            'Win +every sprint+ today +and tomorrow+',
            "Win the  first\nrace today",
            'Win every sprint today and tomorrow'
        );
    }

    /**
     * A word that moved is marked where it was and where it is, if more words are the same without it.
     */
    public function testAsManyWordsAsPossibleAreTheSame(): void
    {
        $this->assertDiff('-a- b c d', 'b c d +a+', 'a b c d', 'b c d a');
        $this->assertDiff('-a b- c', 'c +d e+', 'a b c', 'c d e');
        $this->assertDiff('a b -x- c', '+y+ a b c +z+', 'a b x c', 'y a b c z');
        $this->assertDiff('a b -a b-', 'a b', 'a b a b', 'a b');
    }

    public function testSpacesAndLineBreaksAreKeptButNotMarked(): void
    {
        $this->assertDiff(" Win  a\r\nrace\n", 'Win a race', " Win  a\r\nrace\n", 'Win a race');
        $this->assertDiff('-Win-  ', "\n +Lose+", 'Win  ', "\n Lose");
    }

    public function testTheTextIsEscaped(): void
    {
        $this->assertSame(
            [
                'Win &lt;b&gt; &amp; <mark class="history-highlight history-highlight--removed">&quot;A&quot;</mark>',
                'Win &lt;b&gt; &amp; <mark class="history-highlight history-highlight--added">&lt;mark&gt;</mark>',
            ],
            TextDiff::render('Win <b> & "A"', 'Win <b> & <mark>')
        );
    }

    public function testLettersOfAnyLanguageMakeWords(): void
    {
        $this->assertDiff('-トロフィーを獲得- é', '+トロフィー+ é', 'トロフィーを獲得 é', 'トロフィー é');
    }

    /**
     * @param string $expectedPrevious with its marks as "-"
     * @param string $expectedCurrent with its marks as "+"
     */
    private function assertDiff(
        string $expectedPrevious,
        string $expectedCurrent,
        string $previous,
        string $current
    ): void {
        $signs = ['removed' => '-', 'added' => '+'];
        $texts = array_map(
            static fn (string $html): string => (string) preg_replace_callback(
                '/<mark class="history-highlight history-highlight--(removed|added)">(.+?)<\/mark>/su',
                static fn (array $match): string => $signs[$match[1]] . $match[2] . $signs[$match[1]],
                $html
            ),
            TextDiff::render($previous, $current)
        );

        $this->assertSame([$expectedPrevious, $expectedCurrent], $texts);
    }
}
