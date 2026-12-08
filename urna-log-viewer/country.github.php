<?php
// Loads a ballot-box .dat log file locally from ../BR/ first, falling back to GitHub over HTTPS

function buildGithubLogPath($uf, $city, $zone, $section)
{
    return "BR/{$uf}/{$city}/{$zone}/{$section}.dat";
}

function buildGithubLogUrl($uf, $city, $zone, $section)
{
    $encodedCity = rawurlencode($city);
    return "https://raw.githubusercontent.com/typofx/eleicao2026/refs/heads/main/BR/{$uf}/{$encodedCity}/{$zone}/{$section}.dat";
}

function normalizeLogUtf8($raw)
{
    if ($raw === '' || mb_check_encoding($raw, 'UTF-8')) {
        return $raw;
    }

    // Some TSE .dat logs are encoded in Windows-1252 / ISO-8859-1
    return mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
}

function readLocalElectionLogFile($uf, $city, $zone, $section)
{
    $baseDir = realpath(dirname(__DIR__) . '/BR');
    if ($baseDir === false) {
        return null;
    }

    $fullPath = realpath(
        $baseDir
        . DIRECTORY_SEPARATOR . $uf
        . DIRECTORY_SEPARATOR . $city
        . DIRECTORY_SEPARATOR . $zone
        . DIRECTORY_SEPARATOR . $section . '.dat'
    );

    if (
        $fullPath === false
        || strpos($fullPath, $baseDir . DIRECTORY_SEPARATOR) !== 0
        || !is_file($fullPath)
    ) {
        return null;
    }

    $raw = file_get_contents($fullPath);
    return $raw === false ? null : $raw;
}

function fetchElectionLogFromGithub($uf, $city, $zone, $section, $allowLocal = true)
{
    $uf = strtoupper(trim((string) $uf));
    $city = trim((string) $city);
    $zone = trim((string) $zone);
    $section = trim((string) $section);

    if (
        !preg_match('/^[A-Z]{2}$/', $uf)
        || $city === ''
        || strpos($city, '/') !== false
        || strpos($city, '\\') !== false
        || strpos($city, '..') !== false
        || !preg_match('/^\d{4}$/', $zone)
        || !preg_match('/^\d{4}$/', $section)
    ) {
        return [
            'ok' => false,
            'status' => 400,
            'path' => '',
            'content' => '',
            'error' => 'Parâmetros inválidos para consulta do arquivo.',
        ];
    }

    $path = buildGithubLogPath($uf, $city, $zone, $section);

    if ($allowLocal) {
        $localRaw = readLocalElectionLogFile($uf, $city, $zone, $section);
        if ($localRaw !== null) {
            return [
                'ok' => true,
                'status' => 200,
                'path' => $path,
                'content' => normalizeLogUtf8($localRaw),
                'error' => '',
            ];
        }
    }

    $url = buildGithubLogUrl($uf, $city, $zone, $section);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_USERAGENT, 'urna-log-viewer/1.0');

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($body === false) {
        return [
            'ok' => false,
            'status' => 0,
            'path' => $path,
            'content' => '',
            'error' => 'Não foi possível conectar ao GitHub para carregar o arquivo.',
        ];
    }

    if ($status === 404) {
        return [
            'ok' => false,
            'status' => 404,
            'path' => $path,
            'content' => '',
            'error' => 'Arquivo ainda não disponível no repositório para esta seção.',
        ];
    }

    if ($status !== 200) {
        return [
            'ok' => false,
            'status' => $status,
            'path' => $path,
            'content' => '',
            'error' => "Erro ao carregar o arquivo no GitHub (HTTP {$status}).",
        ];
    }

    return [
        'ok' => true,
        'status' => 200,
        'path' => $path,
        'content' => normalizeLogUtf8($body),
        'error' => '',
    ];
}
