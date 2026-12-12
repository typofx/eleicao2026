<? require_once __DIR__.'/library.php' ?>
<?php
$folder = file_exists(__DIR__ . '/' . basename(__DIR__) . '.api.php') ? basename(__DIR__) : 'country';
require_once __DIR__ . '/' . $folder . '.api.php';
?>
<?php
require_once __DIR__ . '/' . $folder . '.github.php';
?>
<?php
// Standalone location selector page (Brazil -> State -> City -> Zone -> Section -> GitHub .dat | Abroad -> Country)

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

$ballot_array = boletium_urna_into_json($logHtml);
 
echo $pageHtml;
 
//$targets = array("Aguardando digitação do identificador do eleitor","Identificador digitado pelo mesário foi:");


$start_vote1 = array("Aguardando digitação do identificador do eleitor", "Identificador do eleitor digitado pelo mesário", "Identificador do eleitor digitado inválido");
$start_vote2 = array("Aguardando digitação do identificador do eleitor", "Identificador do eleitor digitado pelo mesário","Identificador digitado pelo mesário foi: (Título de eleitor)");

//$group1_items = count($group1);

$ballot_test1 = array("Inspeção da urna iniciada", "Inspeção da urna confirmada", "Inspeção da urna terminada");
$ballot_test2 = array("Aguardando digitação do identificador do eleitor", "Inspeção da urna iniciada", "Espaço livre na MI [");
$ballot_test3 = array("Urna ligada conectada na rede CA", "Inspeção da urna confirmada", "Inspeção da urna terminada");
$ballot_test4 = array("Urna ligada conectada na rede CA", "Inspeção da urna iniciada", "Inspeção da urna confirmada");

$ballot_test5 = array("Aguardando digitação do identificador do eleitor", "Inspeção da urna iniciada", "Inspeção da urna confirmada", "Inspeção da urna terminada", "Aguardando digitação do identificador do eleitor");

$ballot_test6 = array("Aguardando digitação do identificador do eleitor","Inspeção da urna iniciada","Inspeção da urna confirmada","Inspeção da urna terminada","Aguardando digitação do identificador do eleitor","Espaço livre na MI");


$ballot_test7 = array("Aguardando digitação do identificador do eleitor","Inspeção da urna iniciada","Inspeção da urna confirmada","Inspeção da urna terminada","Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário");

$ballot_test1t = array("Voto confirmado para [Senador]","Voto confirmado para [Senador]","Voto confirmado para [Governador]","Voto confirmado para [Presidente]","O voto do eleitor foi computado","Aguardando digitação do identificador do eleitor","Inspeção da urna iniciada","Inspeção da urna confirmada","Inspeção da urna terminada","Aguardando digitação do identificador do eleitor");

$ballot_test1ta = array("Voto confirmado para [Senador]","Tecla indevida pressionada","Voto confirmado para [Governador]","Voto confirmado para [Presidente]","O voto do eleitor foi computado","Aguardando digitação do identificador do eleitor","Inspeção da urna iniciada","Inspeção da urna confirmada","Inspeção da urna terminada","Aguardando digitação do identificador do eleitor");
$ballot_test1tb = array("Tecla indevida pressionada","Voto confirmado para [Governador]","Tecla indevida pressionada","Voto confirmado para [Presidente]","O voto do eleitor foi computado","Aguardando digitação do identificador do eleitor","Inspeção da urna iniciada","Inspeção da urna confirmada","Inspeção da urna terminada","Aguardando digitação do identificador do eleitor");

$ballot_test2ta = array("Capturada a digital. Tentativa [2] de [4]","Tipo de habilitação do eleitor [biométrica]","Eleitor foi habilitado","Voto confirmado para [Presidente]","O voto do eleitor foi computado","Aguardando digitação do identificador do eleitor","Inspeção da urna iniciada","Inspeção da urna confirmada","Inspeção da urna terminada","Aguardando digitação do identificador do eleitor");

$president1 = array("Tecla indevida pressionada","Voto confirmado para [Presidente]","O voto do eleitor foi computado");
$president2 = array("Voto confirmado para [Governador]","Voto confirmado para [Presidente]","O voto do eleitor foi computado");

$president3 = array("O voto do eleitor foi computado", "Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário", "Identificador digitado pelo mesário foi:", "Foto do eleitor apresentada");
$president4 = array("O voto do eleitor foi computado", "Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário", "Identificador digitado pelo mesário foi: (Título de eleitor)", "Foto do eleitor apresentada");
$president5 = array("O voto do eleitor foi computado", "Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário", "Identificador digitado pelo mesário foi: (CPF)", "Foto do eleitor apresentada");

$president6 = array("Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário","Identificador digitado pelo mesário foi: (Título de eleitor)","Ano de nascimento digitado é igual ao do cadastro","Eleitor foi habilitado","Voto confirmado para [Presidente]");

$glitch1 = array("Identificador do eleitor digitado pelo mesário","Identificador digitado pelo mesário foi: (Título de eleitor)","Ano de nascimento digitado é igual ao do cadastro","Eleitor foi habilitado","Tecla indevida pressionada","Voto confirmado para [Presidente]");
$glitch2 = array("Batimento de digitais retornou o","Capturada a digital do mesário","Não encontrou digital coletada em nenhum dos arquivos","Eleitor foi habilitado","Voto confirmado para [Presidente]","O voto do eleitor foi computado");

$abstention1 = array("Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário","Identificador digitado pelo mesário foi: (Título de eleitor)","Justificativa recebida");

$typo1 = array("Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário","Identificador do eleitor digitado inválido","Aguardando digitação do identificador do eleitor");

$fingerprint1 = array("Batimento de digitais retornou o score","Biometria do mesário","habilitou o eleitor","Eleitor foi habilitado","Voto confirmado para [Presidente]","O voto do eleitor foi computado");

$perfectA10 = array("Aguardando digitação do identificador do eleitor","Identificador do eleitor digitado pelo mesário","Identificador digitado pelo mesário foi: (Título de eleitor)","Foto do eleitor apresentada","Solicita digital. Tentativa [1] de [4]","Capturada a digital. Tentativa [1] de [4]","Tipo de habilitação do eleitor [biométrica]","Eleitor foi habilitado","Voto confirmado para [Presidente]","O voto do eleitor foi computado");


$random1 = array("Eleitor foi habilitado","Eleitor sem atividade por","Mesário indagado se eleitor está votando","Eleitor está votando","Voto confirmado para [Presidente]","O voto do eleitor foi computado");

$doubleko = array("Aguardando digitação do identificador do eleitor","Aguardando digitação do identificador do eleitor");






$all_in = array_unique(array_merge($ballot_test1,$ballot_test2,$ballot_test3,$start_vote1,$president1,$president2,$president3,$president4,$president5,$glitch1,$glitch2,$abstention1,$typo1,$perfectA10));
//$targets_items = count($group3);


    function count_item ($_array,$_item) {
    
    for ($x=0;isset($_array[$x]);$x++) {
            
            if ((str_contains($_array[$x],$_item))) {
                    $_new_array[] = $_array[$x];

                } 
                
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
    
    }

    function count_couple ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+1]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) ) {
            if ($_debugger != null) echo $_array[$x].' '.$_array[$x+1].'<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }

    function count_group_of3 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+2]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2])) ) {
            //echo $_array[$x].' '.$_array[$x+1].' '.$_array[$x+2].'<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }

    function count_group_of4 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+3]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))  && (str_contains($_array[$x+3],$_group[3]))) {
            //echo $_array[$x].' '.$_array[$x+1].' '.$_array[$x+2].'<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }



    function count_group_of5 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+4]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))
             && (str_contains($_array[$x+3],$_group[3]))  && (str_contains($_array[$x+4],$_group[4])) ) {
            if ($_debugger != null) echo $_array[$x].'<br>'.$_array[$x+1].'<br>'.$_array[$x+2].'<br>'.$_array[$x+3].'<br>'.$_array[$x+4].'(f)<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }

    function count_group_of6 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+5]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))
             && (str_contains($_array[$x+3],$_group[3])) && (str_contains($_array[$x+4],$_group[4]))  && (str_contains($_array[$x+5],$_group[5])) ) {
            if ($_debugger != null) echo $_array[$x].'<br>'.$_array[$x+1].'<br>'.$_array[$x+2].'<br>'.$_array[$x+3].'<br>'.$_array[$x+4].'<br>'.$_array[$x+5].'(f)<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]).' '.trim($_array[$x+5]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }


    function count_perfect10 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+5]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))
             && (str_contains($_array[$x+3],$_group[3])) && (str_contains($_array[$x+4],$_group[4]))  && (str_contains($_array[$x+5],$_group[5]))
             && (str_contains($_array[$x+6],$_group[6])) && (str_contains($_array[$x+7],$_group[7]))  && (str_contains($_array[$x+8],$_group[8]))
             && (str_contains($_array[$x+9],$_group[9])) ) {
                 
            if ($_debugger != null) echo '(i) '.$_array[$x].'<br>'.$_array[$x+1].'<br>'.$_array[$x+2].'<br>'.$_array[$x+3].'<br>'.$_array[$x+4].'<br>'.$_array[$x+5].
                $_array[$x+6].$_array[$x+7].$_array[$x+8].$_array[$x+9].'(f)<br>';
                
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]).' '.trim($_array[$x+5]).' '.trim($_array[$x+6]).' '.trim($_array[$x+7]).' '.trim($_array[$x+8]).' '.trim($_array[$x+9]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }



    
    /*
    function count_items_from_array($_array,$_items) {
        
        foreach ($_array as $_array_item) {
            
            foreach ($_items as $_item ) {
                if (!isset(${$_item}) ) ${$_item} = 0;
                if (str_contains($_array_item, $_item)) $_result[$_item] = ${$_item}++;
            }
            
        }
      return $_result;
    }
    
    foreach ($ballot_array as $array_item) {
    foreach ($targets as $item) {
     if (str_contains($array_item, $item)) ${$item}++;
 }}
    echo 'tag 0 : '.$group1[0].'<br>';
    echo 'tag 1 : '.$group1[1].'<br>';
    echo 'tag 2 : '.$group1[2].'<br>';
    
    //echo 'tag 3 : '.$targets[3].'<br>';
    //echo 'tag 4 : '.$targets[4].'<br><br>';


    function count_couple ($_array,$_group,$_debugger = false) {
    
    $i = 1;

    for ($x=0;isset($_array[$x]);$x++) {
            
            if ( (str_contains($_array[$x], $_group[0])) && (str_contains($_array[$x+1], $_group[1]))) {
            
                    if ($_debugger == true) { echo $i.' : (i) '.trim($_array[$x]).' / '.trim($_array[$x+1]).'(f)<br><br>'; $i++;}
                    if ( (isset($_array[$x])!= null) && (isset($_array[$x+1])!= null) )
                        $_new_array[] = $_array[$x].' '.$_array[$x+1];
                }
                
    } return count($_new_array);
    
    }
    
    
    function count_group_of3($_array,$_group) {
    
    $i = 1;

    for ($x=0;isset($_array[$x]);$x++) {
        
        echo $_array[$x];
        
        //foreach ($_group as $_test_var) if ((str_contains(trim($_array[$x]), $_test_var)) <= 0 ) continue;
        //if ((str_contains($_array[$x], $_group[0])) !== false) echo 'oi';
        
        //if ($_debugger == true) { echo $i.' : (i) '.trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' (f)<br><br>'; $i++;}

                        //$_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]);
                } //if ($_new_array == null) return 0;
                        
    } return count($_new_array); echo count_group_of3($ballot_array,$ballot_test1);

    function count_group_of5 ($_array,$_group,$_debugger = false) {
    
    $i = 1;

    for ($x=0;isset($_array[$x]);$x++) {
        
            if ( (isset(str_contains($_array[$x]), $_group[0]) > 0) &&
                 (isset(str_contains($_array[$x+1]), $_group[1]) > 0) &&
                 (isset(str_contains($_array[$x+2]), $_group[2]) > 0) &&
                 (isset(str_contains($_array[$x+3]), $_group[3]) > 0) &&
                 (isset(str_contains($_array[$x+4]), $_group[4]) > 0)
                 
                 ) {
            

                    if ($_debugger == true) { echo $i.' : (i) '.trim($_array[$x]).' / '.trim($_array[$x+1]).' / '.trim($_array[$x+2]).' / '.trim($_array[$x+3]).' / '.trim($_array[$x+4]).' (f)<br><br>';$i++;}
                    if ( (isset($_array[$x]) > 0) && (isset($_array[$x+1]) > 0) && (isset($_array[$x+2]) > 0) && (isset($_array[$x+3]) > 0) && (isset($_array[$x+4]) > 0) )
                        $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]);
                        //echo $_array[$x].' '.$_array[$x+1].' '.$_array[$x+2].' '.$_array[$x+3].' '.$_array[$x+4];
                }
                
    } return count($_new_array);
    }
    */
    
    $num1 = count_group_of3($ballot_array,$ballot_test1);
    $num2 = count_group_of3($ballot_array,$ballot_test2);
    $num3 = count_group_of3($ballot_array,$ballot_test3);
    $num4 = count_group_of3($ballot_array,$ballot_test4);
    $num5 = count_group_of5($ballot_array,$ballot_test5);
    
    $ballot_test_formula = ($num1 - $num5 - $num4);
    
    echo 'BALLOT_TEST1 (3) : '.$num1.'<br>';
    echo 'BALLOT_TEST2 (3) : '.$num2.'<br>';
    echo 'BALLOT_TEST3 (3) : '.$num3.'<br>';
    echo 'BALLOT_TEST4 (3) : '.$num4.'<br>';
    echo 'BALLOT_TEST5 (5) : '.$num5.'<br>';
    echo '● BALLOT_TEST6 (6) : '.count_group_of6($ballot_array,$ballot_test6).'<br>';
    echo 'BALLOT_TEST7 (6) : '.count_group_of6($ballot_array,$ballot_test7).'<br>';
    echo '● BALLOT_TEST1TA (10) : '.count_perfect10($ballot_array,$ballot_test1ta).'<br>';
    echo 'BALLOT_TEST1TB (10) : '.count_perfect10($ballot_array,$ballot_test1tb).'<br>';
    echo '● BALLOT_TEST2TA (10) : '.count_perfect10($ballot_array,$ballot_test2ta).'<br>';
    
    
    $num_a1 = count_item($ballot_array,'Aguardando digitação do identificador do eleitor');
    $num_a2 = count_item($ballot_array,'Voto confirmado para [Presidente]');
    $num_a3 = count_item($ballot_array,'Justificativa recebida');
    $num_a4 = count_group_of4($ballot_array,$typo1);
    $num_a6 = count_group_of6($ballot_array,$random1);
    $num_a7 = count_group_of6($ballot_array,$glitch1);
    $num_a8 = count_couple($ballot_array,$doubleko);
    $num_a9 = count_group_of6($ballot_array,$ballot_test6);
    $num_aa = count_perfect10($ballot_array,$ballot_test1ta);
    $num_ab = count_perfect10($ballot_array,$ballot_test2ta);
    
    

    $sequence1 = ($num_a1 - $num_a2 - $num_a3 - $num_a4 - $num_a6 - $num_a7 - $num_a8 - $num_a9 - $num_aa - $num_ab);


    
    echo 'HEALTH_BALLOT_TEST : '.$ballot_test_formula; if ($ballot_test_formula == 0) echo ' NORMAL'; else echo ' ATTENTION';echo'<br><br>';
    echo 'SEQUENCE 1 : '.$sequence1; if ($sequence1 == 0) echo ' OK'; else echo ' ATTENTION';echo'<br><br>';
    
    echo 'START_VOTING1 (3) : '.count_group_of3($ballot_array,$start_vote1).'<br>';
    echo 'START_VOTING2 (3) : '.count_group_of3($ballot_array,$start_vote2).'<br>';
    
    echo '♦ Aguardando digitação do identificador do eleitor : '.count_item($ballot_array,'Aguardando digitação do identificador do eleitor').'<br>';
    echo '● Voto confirmado para [Presidente] : '.count_item($ballot_array,'Voto confirmado para [Presidente]').'<br>';
    echo 'Foto do eleitor apresentada : '.count_item($ballot_array,'Foto do eleitor apresentada').'<br>';
    echo '● Justificativa recebida : '.count_item($ballot_array,'Justificativa recebida').'<br>';
    
    
     
    
    echo 'PRESIDENT_VOTE1 (3) : '.count_group_of3($ballot_array,$president1).'<br>';
    echo 'PRESIDENT_VOTE2 (2) : '.count_group_of3($ballot_array,$president2).'<br>';
    echo 'PRESIDENT_VOTE3 (5) : '.count_group_of5($ballot_array,$president3).'<br>';
    echo 'PRESIDENT_VOTE4 (ELE) (5) : '.count_group_of5($ballot_array,$president4).'<br>';
    echo 'PRESIDENT_VOTE5 (CPF) (5) : '.count_group_of5($ballot_array,$president5).'<br>';
    echo 'PRESIDENT_VOTE6 (6) : '.count_group_of6($ballot_array,$president6).'<br>';
     
    echo 'ABSTENTION1 (4) : '.count_group_of4($ballot_array,$abstention1).'<br>';
    
    echo 'TYPO_WORKER (3) : '.count_group_of3($ballot_array,$start_vote1).'<br>';
    echo '● TYPO_WORKER (4) : '.count_group_of4($ballot_array,$typo1).'<br>';
    
    echo 'BIO_WORKER (6) : '.count_group_of6($ballot_array,$fingerprint1).'<br>';

    echo '● GLITCH1 (6) : '.count_group_of6($ballot_array,$glitch1).'<br>';
    echo '● RANDOM (6) : '.count_group_of6($ballot_array,$random1).'<br>';
    echo 'GLITCH2 (6) : '.count_group_of6($ballot_array,$glitch2).'<br>';
    
    echo 'PERFECT 10 (10) : '.count_perfect10($ballot_array,$perfectA10).'<br>';
    echo '● DOUBLE KO (2) : '.count_couple($ballot_array,$doubleko).'<br>';

            

//echo 'found : '. $counter.'<br>';

//foreach ($targets as $item) {echo $item .' : '.${$item}.'<br>'; } */

    echo '<br><br>';
    
    foreach ($all_in as $item) $testing[$item] = count_item($ballot_array,$item);
    
    foreach ($testing as $key=>$item){ echo "$key ($item) <br>";}

    echo 'done.';

//echo '<div data-log-container><pre>';print_r($ballot_array);echo'</pre></div>';

?>