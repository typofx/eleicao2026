<?php
$countryApiFolder = file_exists(__DIR__ . '/' . basename(__DIR__) . '.github.php') ? basename(__DIR__) : 'country';
require_once __DIR__ . '/' . $countryApiFolder . '.github.php';
?>
<?php
// Location data helpers and read-only JSON endpoint (states, cities, zones, sections, countries, log)

function loadLocationJson($filename)
{
    static $cache = [];

    if (isset($cache[$filename])) {
        return $cache[$filename];
    }

    $path = __DIR__ . '/data/' . $filename;
    if (!is_file($path)) {
        return null;
    }

    $decoded = json_decode(file_get_contents($path), true);
    if (!is_array($decoded)) {
        return null;
    }

    $cache[$filename] = $decoded;
    return $decoded;
}

function getBrazilianStates()
{
    return loadLocationJson('br_states.json') ?? [];
}

function getCitiesByState($uf)
{
    $uf = strtoupper(trim((string) $uf));
    if (!preg_match('/^[A-Z]{2}$/', $uf)) {
        return null;
    }

    $citiesByUf = loadLocationJson('br_cities.json');
    if (!is_array($citiesByUf) || !isset($citiesByUf[$uf])) {
        return null;
    }

    return $citiesByUf[$uf];
}

function getZonesByCity($uf, $city)
{
    $uf = strtoupper(trim((string) $uf));
    $city = trim((string) $city);

    $cities = getCitiesByState($uf);
    if ($cities === null || !in_array($city, $cities, true)) {
        return null;
    }

    $zonesData = loadLocationJson('br_zones.json');
    if (!is_array($zonesData) || !isset($zonesData[$uf][$city]) || !is_array($zonesData[$uf][$city])) {
        return [];
    }

    return array_map('strval', array_keys($zonesData[$uf][$city]));
}

function getSectionsByZone($uf, $city, $zone)
{
    $uf = strtoupper(trim((string) $uf));
    $city = trim((string) $city);
    $zone = trim((string) $zone);

    if (!preg_match('/^\d{4}$/', $zone)) {
        return null;
    }

    $zones = getZonesByCity($uf, $city);
    if ($zones === null || !in_array($zone, $zones, true)) {
        return null;
    }

    $zonesData = loadLocationJson('br_zones.json');
    $sections = $zonesData[$uf][$city][$zone] ?? null;

    return is_array($sections) ? array_map('strval', $sections) : null;
}

function getAbroadCountries()
{
    return loadLocationJson('countries.json') ?? [];
}

function normalizeCityMatchKey($text)
{
    $folded = strtr(trim((string) $text), [
        'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a',
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ç' => 'c', 'ç' => 'c', 'Ñ' => 'n', 'ñ' => 'n',
    ]);
    $lower = strtolower($folded);
    $normalized = preg_replace('/[\s_-]+/', ' ', $lower);
    return trim((string) $normalized);
}

function resolveCityBySlug($uf, $slug)
{
    $cities = getCitiesByState($uf);
    if (!$cities) {
        return '';
    }

    $target = normalizeCityMatchKey($slug);
    if ($target === '') {
        return '';
    }

    foreach ($cities as $cityName) {
        if (normalizeCityMatchKey($cityName) === $target) {
            return $cityName;
        }
    }

    return '';
}

function parseRouteFilter($segment)
{
    $result = [
        'location_scope' => '',
        'br_state' => '',
        'br_city' => '',
        'br_zone' => '',
        'br_section' => '',
        'abroad_country' => '',
    ];

    $segment = trim((string) $segment, " /\t\n\r");
    if ($segment === '' || strcasecmp($segment, 'index.php') === 0) {
        return $result;
    }

    // Abroad route: ZZ or ZZ@PT
    if (preg_match('/^ZZ(?:@([A-Za-z]{2}))?$/i', $segment, $m)) {
        $result['location_scope'] = 'abroad';
        if (!empty($m[1])) {
            $code = strtoupper($m[1]);
            if ($code !== 'BR') {
                foreach (getAbroadCountries() as $country) {
                    if ($country['code'] === $code) {
                        $result['abroad_country'] = $code;
                        break;
                    }
                }
            }
        }
        return $result;
    }

    // Brazil route: BR | BR@AC | BR@AC=Acrelandia | BR@AC=Acrelandia+0008 | BR@AC=Acrelandia+0008+0064
    if (preg_match('/^BR(?:@([A-Za-z]{2})(?:=([^+]+)(?:\+(\d{4})(?:\+(\d{4}))?)?)?)?$/iu', $segment, $m)) {
        $result['location_scope'] = 'brazil';

        if (empty($m[1])) {
            return $result;
        }

        $uf = strtoupper($m[1]);
        if (getCitiesByState($uf) === null) {
            return $result;
        }
        $result['br_state'] = $uf;

        if (empty($m[2])) {
            return $result;
        }

        $city = resolveCityBySlug($uf, $m[2]);
        if ($city === '') {
            return $result;
        }
        $result['br_city'] = $city;

        if (empty($m[3])) {
            return $result;
        }

        $zone = $m[3];
        $zones = getZonesByCity($uf, $city);
        if (!$zones || !in_array($zone, $zones, true)) {
            return $result;
        }
        $result['br_zone'] = $zone;

        if (empty($m[4])) {
            return $result;
        }

        $section = $m[4];
        $sections = getSectionsByZone($uf, $city, $zone);
        if ($sections && in_array($section, $sections, true)) {
            $result['br_section'] = $section;
        }

        return $result;
    }

    return $result;
}

function validateLocationInput($input)
{
    $scope = is_string($input['location_scope'] ?? null)
        ? strtolower(trim($input['location_scope']))
        : '';

    if ($scope === 'brazil') {
        $uf = is_string($input['br_state'] ?? null)
            ? strtoupper(trim($input['br_state']))
            : '';
        $city = is_string($input['br_city'] ?? null)
            ? trim($input['br_city'])
            : '';
        $zone = is_string($input['br_zone'] ?? null)
            ? trim($input['br_zone'])
            : '';
        $section = is_string($input['br_section'] ?? null)
            ? trim($input['br_section'])
            : '';

        $stateFound = null;
        foreach (getBrazilianStates() as $state) {
            if ($state['code'] === $uf) {
                $stateFound = $state;
                break;
            }
        }

        if (!$stateFound) {
            return ['valid' => false, 'error' => 'Selecione um estado válido.'];
        }

        $cities = getCitiesByState($uf);
        if (!$cities || !in_array($city, $cities, true)) {
            return ['valid' => false, 'error' => 'Selecione uma cidade válida para o estado escolhido.'];
        }

        $zones = getZonesByCity($uf, $city);
        if (empty($zones)) {
            return ['valid' => false, 'error' => 'Nenhuma zona ativa disponível para esta cidade no momento.'];
        }

        if (!in_array($zone, $zones, true)) {
            return ['valid' => false, 'error' => 'Selecione uma zona válida para a cidade escolhida.'];
        }

        $sections = getSectionsByZone($uf, $city, $zone);
        if (!$sections || !in_array($section, $sections, true)) {
            return ['valid' => false, 'error' => 'Selecione uma seção válida para a zona escolhida.'];
        }

        return [
            'valid' => true,
            'data' => [
                'scope' => 'brazil',
                'state_code' => $stateFound['code'],
                'state_name' => $stateFound['name'],
                'city' => $city,
                'zone' => $zone,
                'section' => $section,
            ],
        ];
    }

    if ($scope === 'abroad') {
        $code = is_string($input['abroad_country'] ?? null)
            ? strtoupper(trim($input['abroad_country']))
            : '';

        if ($code === 'BR') {
            return ['valid' => false, 'error' => 'Selecione um país do exterior válido.'];
        }

        foreach (getAbroadCountries() as $country) {
            if ($country['code'] === $code) {
                return [
                    'valid' => true,
                    'data' => [
                        'scope' => 'abroad',
                        'country_code' => $country['code'],
                        'country_name' => $country['name'],
                    ],
                ];
            }
        }

        return ['valid' => false, 'error' => 'Selecione um país do exterior válido.'];
    }

    return ['valid' => false, 'error' => 'Selecione Brasil ou Exterior.'];
}

function sendJsonResponse($status, $payload, $extraHeaders = [])
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    foreach ($extraHeaders as $headerLine) {
        header($headerLine);
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// Run endpoint only when requested directly over HTTP
if (
    PHP_SAPI !== 'cli'
    && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)
) {
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method !== 'GET') {
        sendJsonResponse(405, ['ok' => false, 'error' => 'Method not allowed.'], ['Allow: GET']);
    }

    $action = is_string($_GET['action'] ?? null) ? strtolower(trim($_GET['action'])) : '';

    if ($action === 'states') {
        sendJsonResponse(200, ['ok' => true, 'data' => getBrazilianStates()]);
    }

    if ($action === 'cities') {
        $uf = is_string($_GET['state'] ?? null) ? strtoupper(trim($_GET['state'])) : '';
        $cities = getCitiesByState($uf);
        if ($cities === null) {
            sendJsonResponse(400, ['ok' => false, 'error' => 'Invalid state code.']);
        }
        sendJsonResponse(200, ['ok' => true, 'state' => $uf, 'data' => $cities]);
    }

    if ($action === 'zones') {
        $uf = is_string($_GET['state'] ?? null) ? strtoupper(trim($_GET['state'])) : '';
        $city = is_string($_GET['city'] ?? null) ? trim($_GET['city']) : '';
        $zones = getZonesByCity($uf, $city);
        if ($zones === null) {
            sendJsonResponse(400, ['ok' => false, 'error' => 'Invalid state or city.']);
        }
        sendJsonResponse(200, ['ok' => true, 'state' => $uf, 'city' => $city, 'data' => $zones]);
    }

    if ($action === 'sections') {
        $uf = is_string($_GET['state'] ?? null) ? strtoupper(trim($_GET['state'])) : '';
        $city = is_string($_GET['city'] ?? null) ? trim($_GET['city']) : '';
        $zone = is_string($_GET['zone'] ?? null) ? trim($_GET['zone']) : '';
        $sections = getSectionsByZone($uf, $city, $zone);
        if ($sections === null) {
            sendJsonResponse(400, ['ok' => false, 'error' => 'Invalid state, city, or zone.']);
        }
        sendJsonResponse(200, ['ok' => true, 'state' => $uf, 'city' => $city, 'zone' => $zone, 'data' => $sections]);
    }

    if ($action === 'countries') {
        sendJsonResponse(200, ['ok' => true, 'data' => getAbroadCountries()]);
    }

    if ($action === 'log') {
        $check = validateLocationInput([
            'location_scope' => 'brazil',
            'br_state' => $_GET['state'] ?? '',
            'br_city' => $_GET['city'] ?? '',
            'br_zone' => $_GET['zone'] ?? '',
            'br_section' => $_GET['section'] ?? '',
        ]);
        if (!$check['valid']) {
            sendJsonResponse(400, ['ok' => false, 'error' => $check['error']]);
        }

        $info = $check['data'];
        $log = fetchElectionLogFromGithub($info['state_code'], $info['city'], $info['zone'], $info['section']);

        sendJsonResponse(200, [
            'ok' => true,
            'data' => [
                'selection' => $info,
                'log' => [
                    'ok' => $log['ok'],
                    'status' => $log['status'],
                    'path' => $log['path'],
                    'content' => $log['content'],
                    'error' => $log['error'],
                ],
            ],
        ]);
    }

    sendJsonResponse(400, ['ok' => false, 'error' => 'Invalid action.']);
}
