<?php
// Fetches a ballot-box .dat log file from typofx/eleicao2026 on GitHub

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

function fetchElectionLogFromGithub($uf, $city, $zone, $section)
{
    $uf = strtoupper(trim((string) $uf));
    $city = trim((string) $city);
    $zone = trim((string) $zone);
    $section = trim((string) $section);

    if (
        !preg_match('/^[A-Z]{2}$/', $uf)
        || $city === ''
        || strpos($city, '/') !== false
        || strpos($city, '..') !== false
        || !preg_match('/^\d{4}$/', $zone)
        || !preg_match('/^\d{4}$/', $section)
    ) {
        return [
            'ok' => false,
            'status' => 400,
            'path' => '',
            'url' => '',
            'content' => '',
            'error' => 'Parâmetros inválidos para consulta do arquivo.',
        ];
    }

    $path = buildGithubLogPath($uf, $city, $zone, $section);
    $url = buildGithubLogUrl($uf, $city, $zone, $section);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_USERAGENT, 'TypoFX-Country/1.0');

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($body === false) {
        return [
            'ok' => false,
            'status' => 0,
            'path' => $path,
            'url' => $url,
            'content' => '',
            'error' => 'Não foi possível conectar ao GitHub para carregar o arquivo (' . $curlError . ').',
        ];
    }

    if ($status === 404) {
        return [
            'ok' => false,
            'status' => 404,
            'path' => $path,
            'url' => $url,
            'content' => '',
            'error' => 'Arquivo ainda não disponível no repositório para esta seção.',
        ];
    }

    if ($status !== 200) {
        return [
            'ok' => false,
            'status' => $status,
            'path' => $path,
            'url' => $url,
            'content' => '',
            'error' => "Erro ao carregar o arquivo no GitHub (HTTP {$status}).",
        ];
    }

    return [
        'ok' => true,
        'status' => 200,
        'path' => $path,
        'url' => $url,
        'content' => normalizeLogUtf8($body),
        'error' => '',
    ];
}
