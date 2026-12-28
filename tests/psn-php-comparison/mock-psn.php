<?php

declare(strict_types=1);

/*
 * Router for PHP's built-in server that answers like Sony's API.
 */

const TITLE_COUNT = 1700;
const LATENCY_MICROSECONDS = 5000;

$fullPath = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = substr($fullPath, strlen('/api/trophy/v1/'));
usleep(LATENCY_MICROSECONDS);

$answer = static function (array $payload, int $statusCode = 200): never {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
};
$npCommunicationId = static fn (int $index): string => sprintf('NPWR%05d_00', $index);

if ($fullPath === '/api/authz/v3/oauth/authorize') {
    $isAccepted = ($_COOKIE['npsso'] ?? '') === 'good-npsso'
        && $_GET['client_id'] === '09515159-7237-4370-9b40-3806e67c0891'
        && $_GET['response_type'] === 'code'
        && $_GET['scope'] === 'psn:mobile.v2.core psn:clientapp'
        && $_GET['redirect_uri'] === 'com.scee.psxandroid.scecompcall://redirect';
    header(
        'Location: com.scee.psxandroid.scecompcall://redirect?'
            . ($isAccepted ? 'code=v3.c%2Fode&cid=1' : 'error=login_required&error_code=4165'),
        true,
        302,
    );
    exit;
}

if ($fullPath === '/api/authz/v3/oauth/token') {
    $isAccepted = $_SERVER['REQUEST_METHOD'] === 'POST'
        && ($_SERVER['PHP_AUTH_USER'] ?? '') === '09515159-7237-4370-9b40-3806e67c0891'
        && ($_SERVER['PHP_AUTH_PW'] ?? '') === 'ucPjka5tntB2KqsP'
        && $_POST['token_format'] === 'jwt'
        && match ($_POST['grant_type']) {
            'authorization_code' => $_POST['code'] === 'v3.c/ode'
                && $_POST['redirect_uri'] === 'com.scee.psxandroid.scecompcall://redirect',
            'refresh_token' => $_POST['refresh_token'] === 'good-refresh+token'
                && $_POST['scope'] === 'psn:mobile.v2.core psn:clientapp',
        };
    $answer(
        $isAccepted
            ? [
                'access_token' => 'mock-token',
                'token_type' => 'bearer',
                'refresh_token' => 'next-refresh-token',
                'expires_in' => 3599,
                'refresh_token_expires_in' => 5183999,
            ]
            : ['error' => 'invalid_grant', 'error_code' => 4159],
        $isAccepted ? 200 : 400,
    );
}

if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer mock-token') {
    $answer(['error' => ['message' => 'Invalid token']], 401);
}

if (preg_match('~^/api/userProfile/v1/internal/users/(\d+)/profiles$~', $fullPath, $matches) === 1) {
    $answer([
        'onlineId' => 'Player' . $matches[1],
        'aboutMe' => "Åäö® \"quoted\"\nsecond line",
        'avatars' => array_map(
            static fn (string $size): array => [
                'size' => $size,
                'url' => "https://psn-rsc.prod.dl.playstation.net/psn-rsc/avatar/{$size}.png",
            ],
            ['s', 'xl', 'l', 'm'],
        ),
        'languages' => ['sv-SE'],
        'isPlus' => true,
        'isOfficiallyVerified' => false,
        'isMe' => false,
    ]);
}

if (preg_match('~^/userProfile/v1/users/Player(\d+)/profile2$~', $fullPath, $matches) === 1) {
    $answer(['profile' => [
        'accountId' => $matches[1],
        'onlineId' => 'Player' . $matches[1],
        'npId' => base64_encode("Player{$matches[1]}@b6.se"),
    ]]);
}

// The account named after a status fails with it, the first time or always.
if (preg_match('~^users/(once|always)-(\d+)-\w+/~', $path, $matches) === 1) {
    $marker = sys_get_temp_dir() . '/mock-psn-' . md5($matches[0]);

    if ($matches[1] === 'always') {
        $answer(['error' => ['message' => 'Failure']], (int) $matches[2]);
    }

    if (!file_exists($marker)) {
        touch($marker);
        $answer(['error' => ['message' => 'Failure']], (int) $matches[2]);
    }

    unlink($marker);
}

if (preg_match('~^users/[^/]+/trophySummary$~', $path) === 1) {
    $answer([
        'accountId' => '42',
        'trophyLevel' => 512,
        'progress' => 40,
        'tier' => 6,
        'earnedTrophies' => ['bronze' => 9000, 'silver' => 3000, 'gold' => 1200, 'platinum' => 100],
    ]);
}

if (preg_match('~^users/[^/]+/trophyTitles$~', $path) === 1) {
    $offset = (int) $_GET['offset'];
    $end = min(TITLE_COUNT, $offset + (int) $_GET['limit']);
    $titles = [];
    for ($index = $offset; $index < $end; $index++) {
        $isPs5 = $index % 3 === 0;
        $titles[] = [
            'npServiceName' => $isPs5 ? 'trophy2' : 'trophy',
            'npCommunicationId' => $npCommunicationId($index),
            'trophySetVersion' => '01.00',
            'trophyTitleName' => "Åäö® Game {$index}",
            ...($isPs5 ? [] : ['trophyTitleDetail' => "Trophy set for game {$index}"]),
            'trophyTitleIconUrl' => $isPs5
                ? 'https://psnobj.prod.dl.playstation.net/psnobj/' . $npCommunicationId($index) . '/icon.png'
                : 'https://image.api.playstation.com/trophy/np/' . $npCommunicationId($index) . '_00AA/ICON.PNG',
            'trophyTitlePlatform' => $isPs5 ? 'PS5,PSPC' : 'PS4',
            'hasTrophyGroups' => $index % 2 === 0,
            'definedTrophies' => ['bronze' => 20, 'silver' => 10, 'gold' => 5, 'platinum' => 1],
            'progress' => 50,
            'earnedTrophies' => ['bronze' => 10, 'silver' => 5, 'gold' => 1, 'platinum' => 0],
            'hiddenFlag' => false,
            'lastUpdatedDateTime' => gmdate('Y-m-d\TH:i:s\Z', 1700000000 - $index * 3600),
        ];
    }

    $answer([
        'trophyTitles' => $titles,
        ...($end < TITLE_COUNT ? ['nextOffset' => $end] : []),
        'totalItemCount' => TITLE_COUNT,
    ]);
}

if (preg_match('~^users/[^/]+/npCommunicationIds/(\w+)/trophyGroups$~', $path) === 1) {
    $answer([
        'trophySetVersion' => '01.00',
        'hasTrophyGroups' => true,
        'trophyGroups' => [
            ['trophyGroupId' => 'default', 'progress' => 50],
            ['trophyGroupId' => '001', 'progress' => 0],
        ],
    ]);
}

if (preg_match('~^users/[^/]+/npCommunicationIds/(\w+)/trophyGroups/(\w+)/trophies$~', $path, $matches) === 1) {
    [$firstId, $endId] = match ($matches[2]) {
        'all' => [0, 46],
        'default' => [0, 36],
        default => [36, 46],
    };
    $trophies = [];
    for ($id = $firstId; $id < $endId; $id++) {
        $isEarned = $id % 2 === 0;
        $trophies[] = [
            'trophyId' => $id,
            'trophyHidden' => false,
            'earned' => $isEarned,
            ...($id % 5 === 0 ? ['progress' => (string) $id, 'progressRate' => 10] : []),
            ...($isEarned ? ['earnedDateTime' => gmdate('Y-m-d\TH:i:s\Z', 1600000000 + $id * 60)] : []),
            'trophyType' => 'bronze',
            'trophyRare' => 1,
            'trophyEarnedRate' => '12.3',
        ];
    }

    $answer([
        'trophySetVersion' => '01.00',
        'hasTrophyGroups' => true,
        'trophies' => $trophies,
        'totalItemCount' => count($trophies),
    ]);
}

// Asked for by psn-php when a trophy has no progress value.
if (preg_match('~^npCommunicationIds/(\w+)/trophies/(\d+)$~', $path, $matches) === 1) {
    $answer(['trophyId' => (int) $matches[2], 'trophyName' => 'Trophy', 'trophyType' => 'bronze']);
}

$answer(['error' => ['message' => 'Not found']], 404);
