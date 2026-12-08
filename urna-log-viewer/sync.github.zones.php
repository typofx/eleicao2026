<?php
// Sync active Brazilian electoral zones and sections from typofx/eleicao2026 into data/br_zones.json
// Runs automatically in background when index.php loads, or manually via CLI/browser

$repoOwner = 'typofx';
$repoName = 'eleicao2026';
$branch = 'main';
$outputFile = __DIR__ . '/data/br_zones.json';

function githubApiGet($url)
{
    $headers = [
        'User-Agent: urna-log-viewer-sync/1.0',
        'Accept: application/vnd.github+json',
    ];

    $token = getenv('GITHUB_TOKEN');
    if (is_string($token) && trim($token) !== '') {
        $headers[] = 'Authorization: Bearer ' . trim($token);
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    if ($body === false || $status !== 200) {
        throw new RuntimeException("GitHub API error (HTTP {$status}): " . ($error !== '' ? $error : substr((string) $body, 0, 200)));
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid JSON returned by GitHub API.');
    }

    return $decoded;
}

function collectDatPaths($owner, $repo, $branch)
{
    $base = "https://api.github.com/repos/{$owner}/{$repo}/git/trees";
    $root = githubApiGet("{$base}/{$branch}?recursive=1");

    // Fast path: full recursive tree fit in one request
    if (empty($root['truncated']) && is_array($root['tree'] ?? null)) {
        $paths = [];
        foreach ($root['tree'] as $entry) {
            if (($entry['type'] ?? '') === 'blob' && isset($entry['path'])) {
                $paths[] = $entry['path'];
            }
        }
        return $paths;
    }

    // Fallback when repo grows past GitHub's recursive tree limit: walk BR/<UF> subtrees
    $paths = [];
    $topTree = githubApiGet("{$base}/{$branch}");
    $brSha = null;
    foreach ($topTree['tree'] ?? [] as $entry) {
        if (($entry['path'] ?? '') === 'BR' && ($entry['type'] ?? '') === 'tree') {
            $brSha = $entry['sha'];
            break;
        }
    }

    if (!$brSha) {
        return [];
    }

    $brTree = githubApiGet("{$base}/{$brSha}");
    foreach ($brTree['tree'] ?? [] as $ufEntry) {
        $uf = $ufEntry['path'] ?? '';
        if (($ufEntry['type'] ?? '') !== 'tree' || !preg_match('/^[A-Z]{2}$/', $uf)) {
            continue;
        }
        $ufTree = githubApiGet("{$base}/{$ufEntry['sha']}?recursive=1");
        foreach ($ufTree['tree'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'blob' && isset($item['path'])) {
                $paths[] = "BR/{$uf}/{$item['path']}";
            }
        }
    }

    return $paths;
}

$wantsJson = PHP_SAPI !== 'cli'
    && strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

try {
    $paths = collectDatPaths($repoOwner, $repoName, $branch);
    $zonesByState = [];
    $totalSections = 0;

    foreach ($paths as $path) {
        // Expected structure: BR/<UF>/<City>/<Zone>/<Section>.dat
        if (!preg_match('#^BR/([A-Z]{2})/([^/]+)/(\d{4})/(\d{4})\.dat$#u', $path, $m)) {
            continue;
        }

        $uf = $m[1];
        $city = $m[2];
        $zone = $m[3];
        $section = $m[4];

        if (!isset($zonesByState[$uf][$city][$zone])) {
            $zonesByState[$uf][$city][$zone] = [];
        }
        $zonesByState[$uf][$city][$zone][$section] = $section;
    }

    ksort($zonesByState);
    foreach ($zonesByState as $uf => $cities) {
        ksort($cities);
        foreach ($cities as $city => $zones) {
            ksort($zones, SORT_STRING);
            foreach ($zones as $zone => $sections) {
                $list = array_values($sections);
                sort($list, SORT_STRING);
                $zones[$zone] = $list;
                $totalSections += count($list);
            }
            $cities[$city] = $zones;
        }
        $zonesByState[$uf] = $cities;
    }

    $jsonPayload = json_encode($zonesByState, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    $changed = !is_file($outputFile) || file_get_contents($outputFile) !== $jsonPayload;

    if ($changed) {
        if (!is_dir(dirname($outputFile))) {
            mkdir(dirname($outputFile), 0775, true);
        }

        // Write atomically so concurrent reads never see a partial JSON file
        $tmpFile = $outputFile . '.tmp.' . getmypid();
        if (file_put_contents($tmpFile, $jsonPayload, LOCK_EX) !== false) {
            rename($tmpFile, $outputFile);
        }
    }

    $stats = [
        'ok' => true,
        'changed' => $changed,
        'states' => count($zonesByState),
        'cities' => array_sum(array_map('count', $zonesByState)),
        'sections' => $totalSections,
    ];

    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($stats, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (PHP_SAPI !== 'cli') {
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo sprintf(
        "Synced %d states, %d cities, %d active sections\n",
        $stats['states'],
        $stats['cities'],
        $stats['sections']
    );
} catch (Throwable $e) {
    // Keep existing data/br_zones.json untouched on API or network failures
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => false, 'error' => 'Sync failed.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Sync failed.\n";
        exit;
    }

    echo 'Sync failed: ' . $e->getMessage() . "\n";
    exit(1);
}
