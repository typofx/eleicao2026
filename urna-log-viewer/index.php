<?php
$folder = file_exists(__DIR__ . '/' . basename(__DIR__) . '.api.php') ? basename(__DIR__) : 'country';
require_once __DIR__ . '/' . $folder . '.api.php';
?>
<?php
require_once __DIR__ . '/' . $folder . '.github.php';
?>
<?php
// Standalone location selector page (Brazil -> State -> City -> Zone -> Section -> .dat log | Abroad -> Country)

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['country_csrf_token'])) {
    $_SESSION['country_csrf_token'] = bin2hex(random_bytes(32));
}

function esc($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function renderSelectionOutput($selected)
{
    $check = validateLocationInput($selected);
    if (!$check['valid']) {
        $errorMsg = esc($check['error']);
        return [
            'result' => "<div class=\"country-result is-error\" role=\"alert\">{$errorMsg}</div>",
            'log' => '',
        ];
    }

    $info = $check['data'];
    if ($info['scope'] === 'brazil') {
        $stateText = esc($info['state_name'] . ' (' . $info['state_code'] . ')');
        $cityText = esc($info['city']);
        $zoneText = esc($info['zone']);
        $sectionText = esc($info['section']);

        $resultHtml = <<<HTML
<div class="country-result is-success" role="status">
    <strong>Localização selecionada:</strong>
    <ul>
        <li>Origem: Brasil</li>
        <li>Estado: {$stateText}</li>
        <li>Cidade: {$cityText}</li>
        <li>Zona: {$zoneText}</li>
        <li>Seção: {$sectionText}</li>
    </ul>
</div>
HTML;

        $logResult = fetchElectionLogFromGithub(
            $info['state_code'],
            $info['city'],
            $info['zone'],
            $info['section']
        );

        if ($logResult['ok']) {
            $ePath = esc($logResult['path']);
            $eContent = esc($logResult['content']);
            $logHtml = <<<HTML
<section class="country-log-section">
    <div class="country-log-header">
        <strong>Arquivo: {$ePath}</strong>
    </div>
    <pre class="country-log">{$eContent}</pre>
</section>
HTML;
        } else {
            $eLogError = esc($logResult['error']);
            $ePath = esc($logResult['path']);
            $logHtml = <<<HTML
<section class="country-log-section">
    <div class="country-result is-error" role="alert">
        <strong>{$eLogError}</strong>
        <p class="country-log-path">{$ePath}</p>
    </div>
</section>
HTML;
        }

        return ['result' => $resultHtml, 'log' => $logHtml];
    }

    $countryText = esc($info['country_name'] . ' (' . $info['country_code'] . ')');
    $resultHtml = <<<HTML
<div class="country-result is-success" role="status">
    <strong>Localização selecionada:</strong>
    <ul>
        <li>Origem: Exterior</li>
        <li>País: {$countryText}</li>
    </ul>
</div>
HTML;

    return ['result' => $resultHtml, 'log' => ''];
}

// Read raw query string (e.g. ?BR@AC=Acrelandia+0008+0064) preserving '+' literally
$rawQuery = rawurldecode((string) ($_SERVER['QUERY_STRING'] ?? ''));
$routeSegment = explode('&', $rawQuery)[0];

$csrfToken = $_SESSION['country_csrf_token'];
$selected = [
    'location_scope' => '',
    'br_state' => '',
    'br_city' => '',
    'br_zone' => '',
    'br_section' => '',
    'abroad_country' => '',
];
$resultHtml = '';
$logHtml = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($selected as $key => $default) {
        if (is_string($_POST[$key] ?? null)) {
            $selected[$key] = trim($_POST[$key]);
        }
    }

    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

    if ($token === '' || !hash_equals($csrfToken, $token)) {
        $resultHtml = '<div class="country-result is-error" role="alert">Token de segurança inválido. Recarregue a página e tente novamente.</div>';
    } else {
        $rendered = renderSelectionOutput($selected);
        $resultHtml = $rendered['result'];
        $logHtml = $rendered['log'];
    }
} elseif ($routeSegment !== '' && strcasecmp($routeSegment, 'index.php') !== 0) {
    $selected = parseRouteFilter($routeSegment);
    if (
        ($selected['location_scope'] === 'brazil' && $selected['br_section'] !== '')
        || ($selected['location_scope'] === 'abroad' && $selected['abroad_country'] !== '')
    ) {
        $rendered = renderSelectionOutput($selected);
        $resultHtml = $rendered['result'];
        $logHtml = $rendered['log'];
    }
}

$scope = strtolower($selected['location_scope']);
$brazilSelected = $scope === 'brazil' ? ' selected' : '';
$abroadSelected = $scope === 'abroad' ? ' selected' : '';

$stateHidden = $scope === 'brazil' ? '' : ' hidden';
$stateDisabled = $scope === 'brazil' ? '' : ' disabled';

$cityHidden = ($scope === 'brazil' && $selected['br_state'] !== '') ? '' : ' hidden';
$cityDisabled = ($scope === 'brazil' && $selected['br_state'] !== '') ? '' : ' disabled';

$zoneHidden = ($scope === 'brazil' && $selected['br_city'] !== '') ? '' : ' hidden';
$zoneDisabled = ($scope === 'brazil' && $selected['br_city'] !== '') ? '' : ' disabled';

$sectionHidden = ($scope === 'brazil' && $selected['br_zone'] !== '') ? '' : ' hidden';
$sectionDisabled = ($scope === 'brazil' && $selected['br_zone'] !== '') ? '' : ' disabled';

$abroadHidden = $scope === 'abroad' ? '' : ' hidden';
$abroadDisabled = $scope === 'abroad' ? '' : ' disabled';

$eFolder = esc($folder);
$eCsrf = esc($csrfToken);
$eScope = esc($scope);
$eState = esc(strtoupper($selected['br_state']));
$eCity = esc($selected['br_city']);
$eZone = esc($selected['br_zone']);
$eSection = esc($selected['br_section']);
$eCountry = esc(strtoupper($selected['abroad_country']));

$pageHtml = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seleção de Localização</title>
    <link rel="stylesheet" href="assets/css/country.css">
</head>
<body class="country-page" data-folder="{$eFolder}">
    <main class="country-container">
        <section class="country-card">
            <h1>Localização</h1>
            <p class="country-subtitle">Selecione Brasil ou Exterior para carregar as opções correspondentes.</p>

            <form method="post" action="" class="country-form">
                <input type="hidden" name="csrf_token" value="{$eCsrf}">

                <div
                    class="country-selector"
                    data-country-selector
                    data-folder="{$eFolder}"
                    data-initial-scope="{$eScope}"
                    data-initial-state="{$eState}"
                    data-initial-city="{$eCity}"
                    data-initial-zone="{$eZone}"
                    data-initial-section="{$eSection}"
                    data-initial-country="{$eCountry}"
                >
                    <div class="country-field">
                        <label for="location_scope">Origem</label>
                        <select id="location_scope" name="location_scope" required>
                            <option value="">Selecione Brasil ou Exterior...</option>
                            <option value="brazil"{$brazilSelected}>Brasil</option>
                            <option value="abroad"{$abroadSelected}>Exterior</option>
                        </select>
                    </div>

                    <div class="country-field" data-group="state"{$stateHidden}>
                        <label for="br_state">Estado</label>
                        <select id="br_state" name="br_state"{$stateDisabled}>
                            <option value="">Selecione um estado...</option>
                        </select>
                    </div>

                    <div class="country-field" data-group="city"{$cityHidden}>
                        <label for="br_city">Cidade</label>
                        <select id="br_city" name="br_city"{$cityDisabled}>
                            <option value="">Selecione uma cidade...</option>
                        </select>
                    </div>

                    <div class="country-notice" data-zone-empty role="status" hidden>
                        Nenhuma zona disponível para esta cidade no momento.
                    </div>

                    <div class="country-field" data-group="zone"{$zoneHidden}>
                        <label for="br_zone">Zona</label>
                        <select id="br_zone" name="br_zone"{$zoneDisabled}>
                            <option value="">Selecione uma zona...</option>
                        </select>
                    </div>

                    <div class="country-field" data-group="section"{$sectionHidden}>
                        <label for="br_section">Seção</label>
                        <select id="br_section" name="br_section"{$sectionDisabled}>
                            <option value="">Selecione uma seção...</option>
                        </select>
                    </div>

                    <div class="country-abroad" data-group="abroad"{$abroadHidden}>
                        <div class="country-field">
                            <label for="abroad_country">País</label>
                            <select id="abroad_country" name="abroad_country"{$abroadDisabled}>
                                <option value="">Selecione um país...</option>
                            </select>
                        </div>

                        <div class="country-notice" role="status">
                            <strong>Exterior em preparação</strong>
                            <p>Por enquanto, basta selecionar o país acima. Os detalhes adicionais para o exterior serão liberados em breve.</p>
                        </div>
                    </div>

                    <div class="country-error" data-error role="alert" hidden></div>
                </div>

                <div class="country-actions">
                    <button type="submit" class="country-btn" data-submit-btn>Confirmar</button>
                </div>
            </form>

            <div data-result-container>{$resultHtml}</div>
        </section>

        <div data-log-container>{$logHtml}</div>
    </main>

    <script src="assets/js/country.js" defer></script>
</body>
</html>
HTML;

echo $pageHtml;
