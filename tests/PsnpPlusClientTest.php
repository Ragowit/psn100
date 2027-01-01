<?php

declare(strict_types=1);

use PSN100\PsnpPlus\PsnpPlusClient;
use PSN100\PsnpPlus\PsnpPlusGame;

require_once __DIR__ . '/TestCase.php';

final class PsnpPlusClientTest extends TestCase
{
    /** Answers one request with its argument, and tells at which address. */
    private const string SERVER = <<<'PHP'
        $server = stream_socket_server('tcp://127.0.0.1:0');
        echo stream_socket_get_name($server, false), "\n";
        $client = stream_socket_accept($server);
        fread($client, 8192);
        fwrite($client, $argv[1]);
        PHP;

    public function testReadsWhatTheListSaysAboutEachGame(): void
    {
        $games = new PsnpPlusClient($this->createList([
            12 => ['trophies' => [1, 5], 'note' => " The servers are closed.\n"],
            345 => ['trophies' => ['0']],
            9 => ['note' => 'It&#39;s &#34;closed&#34; &amp; &lt;b&gt;gone&lt;/b&gt;.'],
            6 => ['note' => ' '],
            78 => null,
        ]))->fetchList();

        $this->assertSame(
            [
                [12, [1, 5], 'The servers are closed.'],
                [345, [0], null],
                [9, [], 'It\'s "closed" & <b>gone</b>.'],
                [6, [], null],
                [78, [], null],
            ],
            array_map(
                static fn (PsnpPlusGame $game): array => [$game->psnprofilesId, $game->trophies, $game->note],
                $games
            )
        );
    }

    public function testSaysWhatIsWrongWithTheList(): void
    {
        $answers = [
            '{"list":' => "PSNP+ didn't send JSON: Syntax error",
            '{"list":{}}' => 'PSNP+ sent a list without games.',
            '{"games":{"1":{}}}' => 'PSNP+ sent a list without games.',
            '"list"' => 'PSNP+ sent a list without games.',
        ];

        foreach ($answers as $answer => $message) {
            $this->assertStringContainsString($message, $this->findError('data:application/json,' . $answer));
        }

        $this->assertStringContainsString(
            'Unable to download the list: file_get_contents(',
            $this->findError('/there/is/no/such/list.json')
        );
    }

    public function testDownloadsTheListUnlessTheServerAnswersWithAnError(): void
    {
        $list = '{"list":{"12":{"trophies":[1]}}}';
        $fetch = fn (string $status): array => $this->request(
            "HTTP/1.1 {$status}\r\nContent-Type: application/json\r\nConnection: close\r\n\r\n{$list}",
            static fn (string $url): array => new PsnpPlusClient($url)->fetchList()
        );

        $this->assertSame([1], $fetch('200 OK')[0]->trophies);

        try {
            $fetch('503 Service Unavailable');
            $this->fail('The server answered with an error.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Unable to download the list: PSNP+ answered HTTP/1.1 503 Service Unavailable.',
                $exception->getMessage()
            );
        }

        $this->assertCount(
            1,
            new PsnpPlusClient($this->createList([12 => []]))->fetchList(),
            'The error was the answer to another request.'
        );
    }

    /**
     * @param array<int, mixed> $games by their PSNProfiles ids
     * @return string a URL
     */
    private function createList(array $games): string
    {
        return 'data:application/json;base64,' . base64_encode(json_encode(['list' => $games], JSON_THROW_ON_ERROR));
    }

    private function findError(string $url): string
    {
        try {
            $this->fail(sprintf('%d games were read from %s.', count(new PsnpPlusClient($url)->fetchList()), $url));
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * @template T
     * @param Closure(string): T $request gets the URL of a server that gives the answer
     * @return T
     */
    private function request(string $answer, Closure $request): mixed
    {
        $process = proc_open([PHP_BINARY, '-r', self::SERVER, $answer], [1 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('PHP could not be started.');
        }

        try {
            return $request('http://' . trim((string) fgets($pipes[1])) . '/list.json');
        } finally {
            fclose($pipes[1]);
            proc_close($process);
        }
    }
}
