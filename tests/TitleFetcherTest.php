<?php

declare(strict_types=1);

use PSN100\Catalog\TitleFetcher;
use PSN100\Catalog\UnusableTitleException;
use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnTitle;

require_once __DIR__ . '/PsnTitleFixture.php';
require_once __DIR__ . '/TestCase.php';

final class TitleFetcherTest extends TestCase
{
    private const string NP = 'NPWR10000_00';

    private PsnTitleFixture $sony;

    /** @var list<int> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->sony = new PsnTitleFixture(self::NP);
        $this->sleeps = [];
    }

    public function testATitleIsFetchedByTwoWorkers(): void
    {
        $title = $this->fetchVerified([$this->sony], [$this->sony]);

        $this->assertSame($this->sony->read()->toArray(), $title->toArray());
        $this->assertSame([], $this->sleeps);
    }

    public function testBothWorkersAreAskedAgainWhenTheyGetDifferentTitles(): void
    {
        $other = clone $this->sony;
        $other->trophies['trophies'][1]['trophyName'] = 'From another title';

        $title = $this->fetchVerified([$this->sony, $this->sony], [$other, $this->sony]);

        $this->assertSame('Trophy 1', $title->groups[0]->trophies[1]->name);
        $this->assertSame([5], $this->sleeps);
    }

    public function testATitleThatTheWorkersNeverAgreeOnIsRefused(): void
    {
        $other = clone $this->sony;
        $other->trophies['trophies'][1]['trophyName'] = 'From another title';

        try {
            $this->fetchVerified(array_fill(0, 3, $this->sony), array_fill(0, 3, $other));
            $this->fail('Expected the title to be refused.');
        } catch (UnusableTitleException $exception) {
            $this->assertStringContainsString(
                'Two workers got different data for Example Game (NPWR10000_00). Differences in the last of 3 '
                    . 'attempts: groups.default.trophies.1.name: "Trophy 1" vs "From another title". Responses to the '
                    . 'first worker: npCommunicationIds/NPWR10000_00/trophyGroups: ',
                $exception->getMessage()
            );
        }

        $this->assertSame([5, 5], $this->sleeps);
    }

    public function testTrophiesOfAnotherTitleAreNeverAccepted(): void
    {
        $wrong = clone $this->sony;
        $wrong->trophies = new PsnTitleFixture('NPWR99999_00')->trophies;

        // The right answer comes on the second try.
        $this->assertSame(
            $this->sony->read()->toArray(),
            $this->fetchVerified([$wrong, $this->sony], [$this->sony])->toArray()
        );
        $this->assertSame([2], $this->sleeps);

        try {
            $this->fetchVerified([$wrong, $wrong, $wrong], []);
            $this->fail('Expected the title to be refused.');
        } catch (UnusableTitleException $exception) {
            $this->assertSame(
                'Sony gave the trophies of NPWR99999_00 for Example Game (NPWR10000_00).',
                $exception->getMessage()
            );
        }
    }

    public function testADoubtfulTitleIsAcceptedWhenSonyInsists(): void
    {
        $doubtful = clone $this->sony;
        // PS5 titles have another kind of address, and nobody knows if they can share pictures.
        $doubtful->groups['trophyTitleIconUrl'] = 'https://psnobj.prod.dl.playstation.net/psnobj/NPWR99999_00/icon.png';

        $title = $this->fetchVerified([$doubtful, $doubtful, $doubtful], [$doubtful, $doubtful, $doubtful]);

        $this->assertSame($doubtful->groups['trophyTitleIconUrl'], $title->iconUrl);
        $this->assertSame([2, 2, 2, 2], $this->sleeps);

        // A group without trophies used to stop every scan of a player who has the title.
        $empty = clone $this->sony;
        $empty->addGroup('001', []);
        $title = $this->fetchVerified([$empty, $empty, $empty], [$empty, $empty, $empty]);

        $this->assertSame(['default'], array_column($title->groups, 'id'));
    }

    public function testAnIncompleteAnswerIsAskedForAgain(): void
    {
        $incomplete = clone $this->sony;
        unset($incomplete->groups['trophyTitleName']);

        $this->assertSame(
            'Example Game',
            $this->fetchVerified([$incomplete, $this->sony], [$this->sony])->name
        );

        try {
            $this->fetchVerified([$incomplete, $incomplete, $incomplete], []);
            $this->fail('Expected the title to be refused.');
        } catch (UnusableTitleException $exception) {
            $this->assertSame(
                'Sony did not give complete data for NPWR10000_00: PlayStation API response has a missing or invalid '
                    . '"trophyTitleName".',
                $exception->getMessage()
            );
        }
    }

    public function testTheOtherServiceIsAskedWhenTheFirstDoesNotKnowTheTitle(): void
    {
        $notFound = new PsnHttpResponse(404, [], '{}');
        $transport = new FakePsnHttpTransport([$notFound, ...$this->sony->responses()]);

        $answers = $this->fetcher()->fetchAnswers(new PsnClient('token', $transport), self::NP, 'trophy');

        $this->assertSame([$this->sony->groups, $this->sony->trophies], $answers);
        $base = 'https://m.np.playstation.com/api/trophy/v1/npCommunicationIds/NPWR10000_00/trophyGroups';
        $this->assertSame([
            $base . '?npLanguage=en-US&npServiceName=trophy',
            $base . '?npLanguage=en-US&npServiceName=trophy2',
            $base . '/all/trophies?npLanguage=en-US&npServiceName=trophy2',
        ], $transport->urls);

        // The first answer tells more when neither of them knows it.
        $transport = new FakePsnHttpTransport([$notFound, new PsnHttpResponse(403, [], '{}')]);
        $this->assertSame(404, $this->failureCode($transport, 'trophy2'));
        $this->assertStringContainsString('npServiceName=trophy&', $transport->urls[1] . '&');
    }

    public function testOnlyATitleThatSonyDoesNotKnowIsWorthAskingTheOtherServiceFor(): void
    {
        $transport = new FakePsnHttpTransport(array_fill(0, 3, new PsnHttpResponse(503, [], '')));

        $this->assertSame(503, $this->failureCode($transport, 'trophy'));
        foreach ($transport->urls as $url) {
            $this->assertStringContainsString('npServiceName=trophy', $url);
            $this->assertFalse(str_contains($url, 'trophy2'));
        }
    }

    public function testAnOutageIsLeftToTheCaller(): void
    {
        $outage = new PsnConnectionException('Timed out', timedOut: true);

        try {
            $this->fetchVerified([$this->sony], [$outage]);
            $this->fail('Expected the outage to be reported.');
        } catch (PsnConnectionException $exception) {
            $this->assertSame($outage, $exception);
        }

        $this->assertSame([], $this->sleeps);
    }

    private function failureCode(FakePsnHttpTransport $transport, string $npServiceName): int
    {
        $client = new PsnClient('token', $transport, static fn () => null);

        try {
            $this->fetcher()->fetchAnswers($client, self::NP, $npServiceName);
            $this->fail('Expected Sony to refuse the title.');
        } catch (PsnApiException $exception) {
            return $exception->getCode();
        }
    }

    /**
     * @param list<PsnTitleFixture|PsnConnectionException> $answers
     * @param list<PsnTitleFixture|PsnConnectionException> $verificationAnswers
     */
    private function fetchVerified(array $answers, array $verificationAnswers): PsnTitle
    {
        return $this->fetcher()->fetchVerified(
            PsnTitleFixture::client(...$answers),
            PsnTitleFixture::client(...$verificationAnswers),
            self::NP,
            'trophy'
        );
    }

    private function fetcher(): TitleFetcher
    {
        return new TitleFetcher(function (int $seconds): void {
            $this->sleeps[] = $seconds;
        });
    }
}
