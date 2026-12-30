<?php

declare(strict_types=1);

use PSN100\Cron\PlayerCountryResolver;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\UserProfile;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerCountryResolverTest extends MysqlTestCase
{
    private const string ACCOUNT_ID = '18446744073709551615';

    public function testAKnownCountryIsNotAskedFor(): void
    {
        new MysqlTrophyFixture($this->database)->addPlayer(self::ACCOUNT_ID);

        $this->assertSame('se', $this->resolve());
    }

    public function testTheCountryIsTheEndOfTheAccountsTechnicalName(): void
    {
        $countries = [
            'Hunter@a8.se' => 'se',
            'Hunter@b1.GB' => 'gb',
            // Hidden characters can come after it.
            "Hunter@a5.fi\n" => 'fi',
            'Hunter@a8.4' => 'zz',
            '' => 'zz',
        ];

        foreach ($countries as $technicalName => $country) {
            $answer = FakePsnHttpTransport::json(['profile' => ['npId' => base64_encode($technicalName)]]);
            $this->assertSame($country, $this->resolve($answer), $technicalName);
        }
    }

    public function testTheCountryIsUnknownWhenSonyDoesNotTell(): void
    {
        $answers = [
            FakePsnHttpTransport::json(['profile' => ['npId' => 'not base64!']]),
            FakePsnHttpTransport::json(['profile' => ['accountId' => '7']]),
            FakePsnHttpTransport::json(['profile' => null]),
            new PsnHttpResponse(404, [], '{}'),
            new PsnConnectionException('Operation timed out', true),
        ];

        foreach ($answers as $answer) {
            $this->assertSame('zz', $this->resolve($answer));
        }
    }

    public function testAnUnknownCountryIsAskedForAgain(): void
    {
        $fixture = new MysqlTrophyFixture($this->database);
        $fixture->addPlayer(self::ACCOUNT_ID);
        $answer = FakePsnHttpTransport::json(['profile' => ['npId' => base64_encode('Hunter@a8.no')]]);

        foreach (['zz', ''] as $unknown) {
            $fixture->execute('UPDATE player SET country = ?', [$unknown]);
            $this->assertSame('no', $this->resolve($answer));
        }
    }

    private function resolve(PsnHttpResponse|PsnConnectionException ...$answers): string
    {
        return new PlayerCountryResolver($this->database)->resolve(
            new PsnClient('token', new FakePsnHttpTransport(array_values($answers))),
            new UserProfile(self::ACCOUNT_ID, 'Hunter')
        );
    }
}
