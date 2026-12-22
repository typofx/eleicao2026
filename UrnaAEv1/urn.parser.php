<?php
$countryBase = 'country/country/';
foreach (['country/country/', 'country/', '../country/', '../../country/', '../../../country/'] as $candidate) {
    if (file_exists(__DIR__ . '/' . $candidate . 'country.github.php')) {
        $countryBase = $candidate;
        break;
    }
}

if (file_exists(__DIR__ . '/' . $countryBase . 'country.api.php')) {
    require_once __DIR__ . '/' . $countryBase . 'country.api.php';
} elseif (file_exists(__DIR__ . '/' . $countryBase . 'country.github.php')) {
    require_once __DIR__ . '/' . $countryBase . 'country.github.php';
}

$termsFile = __DIR__ . '/.json/terms.json';
$dataFolder = __DIR__ . '/.json/data';
$docsFolder = __DIR__ . '/docs';

if (!is_dir($docsFolder)) {
    mkdir($docsFolder);
}

if (!is_dir($dataFolder)) {
    mkdir($dataFolder, 0777, true);
}

$termsList = file_exists($termsFile) ? (json_decode(file_get_contents($termsFile), true) ?? []) : [];

function toUtf8($raw) {
    return mb_check_encoding($raw, 'UTF-8')
        ? $raw
        : mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
}

function extractSectionInfo($content) {
    if (
        preg_match('/Munic.{1,3}pio:\s*(\d+)/u', $content, $m) &&
        preg_match('/Zona Eleitoral:\s*(\d+)/u', $content, $z) &&
        preg_match('/Se.{1,4}o Eleitoral:\s*(\d+)/u', $content, $s)
    ) {
        preg_match('/Local de Vota.{1,4}o:\s*(\d+)/u', $content, $p);
        preg_match('/\t(\d{8})\t/', $content, $u);
        preg_match('/Modelo de Urna:\s*(\w+)/u', $content, $mo);
        return [
            'id' => 'M' . $m[1] . '-Z' . $z[1] . '-S' . $s[1],
            'town' => $m[1],
            'zone' => $z[1],
            'section' => $s[1],
            'voting_place' => $p[1] ?? '',
            'urn_serial' => $u[1] ?? '',
            'urn_model' => strtoupper($mo[1] ?? '')
        ];
    }
    return null;
}

function parseLogContent($rawContent, $originalName, $termsList, $dataFolder) {
    $content = toUtf8($rawContent);
    $sectionInfo = extractSectionInfo($content);
    $lines = $content === '' ? [] : preg_split("/\r\n|\n|\r/", rtrim($content, "\r\n"));
    $totalLines = count($lines);
    $totalMatches = 0;

    foreach ($termsList as $item) {
        $searchTerm = rtrim($item['term'], " \t");
        if ($searchTerm === '') {
            continue;
        }

        $counts = [];
        $fallbackCounts = [];

        foreach ($lines as $line) {
            $pos = strpos($line, $searchTerm);
            if ($pos !== false) {
                $after = ltrim(substr($line, $pos + strlen($searchTerm)), " \t");

                if (
                    preg_match('/^([0-9A-Fa-f]{8,})\b/', $after, $matches) ||
                    preg_match('/^(\d+)\b/', $after, $matches) ||
                    preg_match('/^\([^\)]+\)[ \t]+([0-9A-Fa-f]{8,})\b/u', $after, $matches) ||
                    (substr($searchTerm, -1) === '[' && preg_match('/^([^\]]+)\]/u', $after, $matches))
                ) {
                    $counts[$matches[1]] = ($counts[$matches[1]] ?? 0) + 1;
                } elseif (preg_match('/\t([0-9A-Fa-f]{8,})$/', $after, $matches)) {
                    $fallbackCounts[$matches[1]] = ($fallbackCounts[$matches[1]] ?? 0) + 1;
                }
            }
        }

        if (empty($counts)) {
            $counts = $fallbackCounts;
        }

        $totalMatches += array_sum($counts);

        $reports[] = [
            'nickname' => $item['nickname'],
            'term' => $item['term'],
            'group' => trim($item['group'] ?? ''),
            'report' => !empty($item['report']),
            'counts' => $counts
        ];
    }

    $sectionKey = $sectionInfo ? $sectionInfo['id'] : pathinfo($originalName, PATHINFO_FILENAME);
    $parsedAt = date('c');

    foreach ($reports ?? [] as $report) {
        $countTotal = array_sum($report['counts']);
        $summary[$report['nickname']] = $countTotal;

        if ($report['group'] !== '') {
            $groupTotals[$report['group']] = ($groupTotals[$report['group']] ?? 0) + $countTotal;
        }

        foreach ($report['counts'] as $value => $qty) {
            if (!preg_match('/^[0-9A-F]{16}$/', (string) $value)) {
                $details[$report['nickname']][(string) $value] = $qty;
            }
            if (preg_match('/^\d{12}$/', (string) $value)) {
                $sectionPollWorkers[(string) $value][$report['nickname']] = $qty;
            }
        }
    }

    $sectionJson = [
        'section_id' => $sectionKey,
        'location' => [
            'town_code' => $sectionInfo['town'] ?? '',
            'zone' => $sectionInfo['zone'] ?? '',
            'section' => $sectionInfo['section'] ?? '',
            'voting_place' => $sectionInfo['voting_place'] ?? ''
        ],
        'urn' => [
            'serial' => $sectionInfo['urn_serial'] ?? '',
            'model' => $sectionInfo['urn_model'] ?? '',
            'source_file' => $originalName,
            'total_lines' => $totalLines,
            'parsed_at' => $parsedAt
        ],
        'summary' => $summary ?? [],
        'groups' => $groupTotals ?? [],
        'details' => $details ?? []
    ];

    $fileSuffix = str_replace('-', '_', $sectionKey);
    $infoJsonFile = 'info_data_' . $fileSuffix . '.json';
    $pollWorkersJsonFile = 'poll_workers_' . $fileSuffix . '.json';

    file_put_contents($dataFolder . '/' . $infoJsonFile, json_encode($sectionJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    if (!empty($sectionPollWorkers)) {
        foreach ($sectionPollWorkers as $voterId => $records) {
            $pollWorkersList[$voterId] = [
                'records' => $records,
                'total_occurrences' => array_sum($records)
            ];
        }
    }

    $pollWorkersJson = [
        'section_id' => $sectionKey,
        'file_name' => $originalName,
        'location' => [
            'town_code' => $sectionInfo['town'] ?? '',
            'zone' => $sectionInfo['zone'] ?? '',
            'section' => $sectionInfo['section'] ?? '',
            'voting_place' => $sectionInfo['voting_place'] ?? ''
        ],
        'urn_serial' => $sectionInfo['urn_serial'] ?? '',
        'urn_model' => $sectionInfo['urn_model'] ?? '',
        'parsed_at' => $parsedAt,
        'poll_workers' => $pollWorkersList ?? []
    ];

    file_put_contents($dataFolder . '/' . $pollWorkersJsonFile, json_encode($pollWorkersJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    return [
        'content' => $content,
        'section_key' => $sectionKey,
        'section_info' => $sectionInfo,
        'original_name' => $originalName,
        'total_lines' => $totalLines,
        'total_matches' => $totalMatches,
        'reports' => $reports ?? [],
        'summary' => $summary ?? [],
        'group_totals' => $groupTotals ?? [],
        'poll_workers' => $pollWorkersList ?? [],
        'info_json_file' => $infoJsonFile,
        'poll_workers_json_file' => $pollWorkersJsonFile
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'add') {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $message = 'Selecione um arquivo para adicionar.';
        } else {
            $sectionInfo = extractSectionInfo(toUtf8(file_get_contents($_FILES['file']['tmp_name'])));
            $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION) ?: 'dat';
            $fileName = $sectionInfo ? $sectionInfo['id'] . '.' . $ext : basename($_FILES['file']['name']);
            if (move_uploaded_file($_FILES['file']['tmp_name'], $docsFolder . '/' . $fileName)) {
                $selectedFile = $fileName;
                $message = 'Arquivo adicionado em docs: ' . htmlspecialchars($fileName);
            } else {
                $message = 'Erro ao salvar o arquivo em docs.';
            }
        }
    }

    if ($_POST['action'] === 'parse_upload' || $_POST['action'] === 'parse_doc' || $_POST['action'] === 'parse_github') {
        if ($_POST['action'] === 'parse_upload' && isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $filesToParse[] = [
                'raw' => file_get_contents($_FILES['file']['tmp_name']),
                'name' => basename($_FILES['file']['name']),
                'save_doc' => false
            ];
        } elseif ($_POST['action'] === 'parse_doc') {
            $selectedFile = basename($_POST['selected_file'] ?? '');
            if ($selectedFile !== '' && is_file($docsFolder . '/' . $selectedFile)) {
                $filesToParse[] = [
                    'raw' => file_get_contents($docsFolder . '/' . $selectedFile),
                    'name' => $selectedFile,
                    'save_doc' => false
                ];
            }
        } elseif ($_POST['action'] === 'parse_github') {
            if (!function_exists('fetchElectionLogFromGithub')) {
                $githubError = 'Módulo country não encontrado no servidor.';
            } else {
                $uf = strtoupper(trim($_POST['br_state'] ?? ''));
                $city = trim($_POST['br_city'] ?? '');
                $zone = trim($_POST['br_zone'] ?? '');
                $section = trim($_POST['br_section'] ?? '');

                if ($uf === '' || $city === '' || $zone === '') {
                    $githubError = 'Selecione estado, cidade e zona para processar.';
                } elseif ($section !== '') {
                    $logResult = fetchElectionLogFromGithub($uf, $city, $zone, $section);
                    if ($logResult['ok']) {
                        $filesToParse[] = [
                            'raw' => $logResult['content'],
                            'name' => $logResult['path'],
                            'save_doc' => true,
                            'fallback_doc' => $zone . '-' . $section
                        ];
                    } else {
                        $githubError = $logResult['error'];
                    }
                } else {
                    if (!function_exists('getSectionsByZone')) {
                        $githubError = 'Função getSectionsByZone não encontrada no servidor.';
                    } else {
                        $zoneSections = getSectionsByZone($uf, $city, $zone);
                        if (empty($zoneSections)) {
                            $githubError = 'Nenhuma seção encontrada para esta zona.';
                        } else {
                            set_time_limit(0);
                            $isZoneMode = true;
                            foreach ($zoneSections as $sec) {
                                $logResult = fetchElectionLogFromGithub($uf, $city, $zone, $sec);
                                if ($logResult['ok']) {
                                    $filesToParse[] = [
                                        'raw' => $logResult['content'],
                                        'name' => $logResult['path'],
                                        'save_doc' => true,
                                        'fallback_doc' => $zone . '-' . $sec
                                    ];
                                } else {
                                    $failedSections[] = $sec;
                                }
                            }
                            if (empty($filesToParse)) {
                                $githubError = 'Nenhum arquivo .dat pôde ser carregado para esta zona.';
                            }
                        }
                    }
                }
            }
        }

        if (empty($filesToParse)) {
            $message = $githubError ?? 'Selecione um arquivo para processar.';
        } elseif (empty($termsList)) {
            $message = 'A lista de termos está vazia. Adicione termos primeiro.';
        } else {
            $totalLines = 0;
            $totalMatches = 0;

            foreach ($filesToParse as $entry) {
                $parsed = parseLogContent($entry['raw'], $entry['name'], $termsList, $dataFolder);

                if (!empty($entry['save_doc'])) {
                    $selectedFile = ($parsed['section_info'] ? $parsed['section_info']['id'] : $entry['fallback_doc']) . '.dat';
                    file_put_contents($docsFolder . '/' . $selectedFile, $parsed['content']);
                }

                $parsedResults[] = $parsed;
                $totalLines += $parsed['total_lines'];
                $totalMatches += $parsed['total_matches'];

                foreach ($parsed['reports'] as $idx => $rep) {
                    if (!isset($reports[$idx])) {
                        $reports[$idx] = [
                            'nickname' => $rep['nickname'],
                            'term' => $rep['term'],
                            'group' => $rep['group'],
                            'report' => $rep['report'],
                            'counts' => [],
                            'sections_found' => 0
                        ];
                    }
                    if (!empty($rep['counts'])) {
                        $reports[$idx]['sections_found']++;
                        foreach ($rep['counts'] as $val => $qty) {
                            $reports[$idx]['counts'][$val] = ($reports[$idx]['counts'][$val] ?? 0) + $qty;
                        }
                    }
                }

                foreach ($parsed['group_totals'] as $gName => $gSum) {
                    $groupTotals[$gName] = ($groupTotals[$gName] ?? 0) + $gSum;
                }

                foreach ($parsed['poll_workers'] as $voterId => $workerInfo) {
                    $pollWorkerRows[] = [
                        'voter_id' => (string) $voterId,
                        'quantity' => $workerInfo['total_occurrences'],
                        'section_id' => $parsed['section_key']
                    ];
                    $workerSections[(string) $voterId][$parsed['section_key']] = true;
                }
            }

            $sectionsCount = count($parsedResults);

            if (!empty($isZoneMode)) {
                $firstInfo = null;
                foreach ($parsedResults as $pRes) {
                    if (!empty($pRes['section_info'])) {
                        $firstInfo = $pRes['section_info'];
                        break;
                    }
                }

                $townCode = $firstInfo['town'] ?? '';
                $zoneKey = $townCode !== '' ? 'M' . $townCode . '-Z' . $zone : $uf . '-Z' . $zone;
                $zoneJsonFile = 'zone_data_' . str_replace('-', '_', $zoneKey) . '.json';

                foreach ($reports ?? [] as $rep) {
                    $zoneSummary[$rep['nickname']] = [
                        'total' => array_sum($rep['counts']),
                        'sections_found' => $rep['sections_found'],
                        'sections_total' => $sectionsCount
                    ];
                }

                foreach ($workerSections ?? [] as $vId => $secMap) {
                    if (count($secMap) >= 2) {
                        $repeatedWorkers[$vId] = array_keys($secMap);
                    }
                }

                foreach ($pollWorkerRows ?? [] as $wRow) {
                    $zonePollWorkers[] = [
                        'voter_id' => $wRow['voter_id'],
                        'quantity' => $wRow['quantity'],
                        'section_id' => $wRow['section_id'],
                        'repeated' => isset($repeatedWorkers[$wRow['voter_id']])
                    ];
                }

                foreach ($parsedResults as $pRes) {
                    $zoneSectionsMeta[] = [
                        'section_id' => $pRes['section_key'],
                        'urn_model' => $pRes['section_info']['urn_model'] ?? '',
                        'total_lines' => $pRes['total_lines'],
                        'total_matches' => $pRes['total_matches'],
                        'info_json' => $pRes['info_json_file'],
                        'poll_workers_json' => $pRes['poll_workers_json_file']
                    ];
                }

                $zoneJson = [
                    'zone_id' => $zoneKey,
                    'location' => [
                        'state' => $uf,
                        'city' => $city,
                        'town_code' => $townCode,
                        'zone' => $zone
                    ],
                    'sections_processed' => $sectionsCount,
                    'sections_failed' => $failedSections ?? [],
                    'total_lines' => $totalLines,
                    'total_matches' => $totalMatches,
                    'parsed_at' => date('c'),
                    'summary' => $zoneSummary ?? [],
                    'groups' => $groupTotals ?? [],
                    'repeated_poll_workers' => $repeatedWorkers ?? [],
                    'poll_workers' => $zonePollWorkers ?? [],
                    'sections' => $zoneSectionsMeta ?? []
                ];

                file_put_contents($dataFolder . '/' . $zoneJsonFile, json_encode($zoneJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

                $message = 'Zona ' . htmlspecialchars($zone) . ' (' . htmlspecialchars($city) . '/' . htmlspecialchars($uf) . ') processada: '
                    . $sectionsCount . ' seções (' . $totalMatches . ' ocorrências no total)';
                if (!empty($failedSections)) {
                    $message .= ' — ' . count($failedSections) . ' seção(ões) indisponível(is)';
                }
            } else {
                $single = $parsedResults[0];
                $sectionInfo = $single['section_info'];
                $infoJsonFile = $single['info_json_file'];
                $pollWorkersJsonFile = $single['poll_workers_json_file'];
                $message = 'Arquivo processado: ' . htmlspecialchars($single['original_name']) . ' (' . $totalMatches . ' ocorrências no total)';
            }
        }
    }
}

foreach (scandir($docsFolder) as $entry) {
    if ($entry !== '.' && $entry !== '..' && is_file($docsFolder . '/' . $entry)) {
        $docsFiles[] = $entry;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Processar Arquivo</title>
    <link rel="stylesheet" href="urn.style.css?v=5">
    <link rel="stylesheet" href="https://www.typofx.ie/.scr/all.min.css">
</head>
<body>
<div class="parser-layout">
<div class="parser-left">
<pre>
<h1>Processar Arquivo com Termos</h1>

<p><a href="index.php">[Gerenciar Listas]</a></p>

<h2>Enviar arquivo</h2>
<form method="post" enctype="multipart/form-data">
<input type="file" name="file" accept=".dat,.txt,.log">&ensp;<button type="submit" name="action" value="add">Adicionar</button>&ensp;<button type="submit" name="action" value="parse_upload">Processar</button>
</form>

<h2>Selecionar arquivo de docs</h2>
<form method="post">
<select name="selected_file">
<?php if (empty($docsFiles)) {
    echo '<option value="">Nenhum arquivo em docs</option>';
} else {
    foreach ($docsFiles as $docFile) {
        $selected = (isset($selectedFile) && $docFile === $selectedFile) ? ' selected' : '';
        echo '<option value="' . htmlspecialchars($docFile) . '"' . $selected . '>' . htmlspecialchars($docFile) . '</option>';
    }
} ?>
</select>&ensp;<button type="submit" name="action" value="parse_doc">Processar</button>
</form>

<?php if (isset($message)): ?>
<p><strong><?= $message ?></strong></p>
<?php endif; ?>

<?php if (!empty($zoneJsonFile)) {
    echo '<p><strong>JSON consolidado da zona:</strong> <a href=".json/data/' . rawurlencode($zoneJsonFile) . '" target="_blank">.json/data/' . htmlspecialchars($zoneJsonFile) . '</a></p>';
} ?>

<?php if (!empty($infoJsonFile)) {
    echo '<p><strong>JSON de dados:</strong> <a href=".json/data/' . rawurlencode($infoJsonFile) . '" target="_blank">.json/data/' . htmlspecialchars($infoJsonFile) . '</a>' . "\n"
        . '<strong>JSON de mesários:</strong> <a href=".json/data/' . rawurlencode($pollWorkersJsonFile) . '" target="_blank">.json/data/' . htmlspecialchars($pollWorkersJsonFile) . '</a></p>';
} ?>

<?php if (isset($totalLines)): ?>
<p><strong>Linhas no arquivo:</strong> <?= $totalLines ?></p>
<?php endif; ?>

<?php if (!empty($sectionInfo)) {
    echo '<p><strong>ID da Seção:</strong> ' . htmlspecialchars($sectionInfo['id']) . "\n"
        . '<strong>Modelo de Urna:</strong> ' . htmlspecialchars($sectionInfo['urn_model'] ?: '-') . "\n"
        . '<strong>Município:</strong> ' . htmlspecialchars($sectionInfo['town']) . "\n"
        . '<strong>Zona:</strong> ' . htmlspecialchars($sectionInfo['zone']) . "\n"
        . '<strong>Seção:</strong> ' . htmlspecialchars($sectionInfo['section']) . '</p>';
} ?>
</pre>
</div>

<div class="parser-right">
<section class="country-card">
    <h1>Localização</h1>
    <p class="country-subtitle">Selecione Brasil ou Exterior para carregar as opções correspondentes.</p>

    <form method="post" action="" class="country-form">
        <div
            class="country-selector"
            data-country-selector
            data-folder="country"
            data-base="<?= $countryBase ?>"
            data-initial-scope="<?= htmlspecialchars($_POST['location_scope'] ?? 'brazil') ?>"
            data-initial-state="<?= htmlspecialchars($_POST['br_state'] ?? '') ?>"
            data-initial-city="<?= htmlspecialchars($_POST['br_city'] ?? '') ?>"
            data-initial-zone="<?= htmlspecialchars($_POST['br_zone'] ?? '') ?>"
            data-initial-section="<?= htmlspecialchars($_POST['br_section'] ?? '') ?>"
            data-initial-country="<?= htmlspecialchars($_POST['abroad_country'] ?? '') ?>"
        >
            <div class="country-field">
                <label for="location_scope">Origem</label>
                <select id="location_scope" name="location_scope" required>
                    <option value="">Selecione Brasil ou Exterior...</option>
                    <option value="brazil">Brasil</option>
                    <option value="abroad">Exterior</option>
                </select>
            </div>

            <div class="country-field" data-group="state" hidden>
                <label for="br_state">Estado</label>
                <select id="br_state" name="br_state" disabled>
                    <option value="">Selecione um estado...</option>
                </select>
            </div>

            <div class="country-field" data-group="city" hidden>
                <label for="br_city">Cidade</label>
                <select id="br_city" name="br_city" disabled>
                    <option value="">Selecione uma cidade...</option>
                </select>
            </div>

            <div class="country-notice" data-zone-empty role="status" hidden>
                Nenhuma zona disponível para esta cidade no momento.
            </div>

            <div class="country-field" data-group="zone" hidden>
                <label for="br_zone">Zona</label>
                <select id="br_zone" name="br_zone" disabled>
                    <option value="">Selecione uma zona...</option>
                </select>
            </div>

            <div class="country-field" data-group="section" hidden>
                <label for="br_section">Seção</label>
                <select id="br_section" name="br_section" disabled>
                    <option value="">Selecione uma seção...</option>
                </select>
            </div>

            <div class="country-abroad" data-group="abroad" hidden>
                <div class="country-field">
                    <label for="abroad_country">País</label>
                    <select id="abroad_country" name="abroad_country" disabled>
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
            <button type="submit" class="country-btn" name="action" value="parse_github" data-native-submit formnovalidate>Processar</button>
        </div>
    </form>

    <div data-result-container></div>
</section>
</div>
</div>

<div data-log-container></div>

<pre>
<hr>

<?php if (!empty($reports)) {
    echo '<h3>Verificação de termos (' . count($reports) . ' termos)</h3>';
    echo '<table>
        <tr>
            <th>&ensp;#&ensp;</th>
            <th>&ensp;Apelido&ensp;</th>
            <th>&ensp;Grupo&ensp;</th>
            <th>&ensp;Termo&ensp;</th>
            <th>&ensp;Ocorrências&ensp;</th>';
    if (!empty($isZoneMode)) {
        echo '<th>&ensp;Seções&ensp;</th>';
    }
    echo '<th>&ensp;Status&ensp;</th>
        </tr>';
        foreach ($reports as $i => $report) {
            echo '<tr>
                <td>' . ($i + 1) . '</td>
                <td>' . htmlspecialchars($report['nickname']) . '</td>
                <td>' . htmlspecialchars($report['group']) . '</td>
                <td>' . htmlspecialchars($report['term']) . '</td>
                <td>' . array_sum($report['counts']) . '</td>';
            if (!empty($isZoneMode)) {
                echo '<td>' . $report['sections_found'] . '/' . $sectionsCount . '</td>';
            }
            echo '<td>' . (!empty($report['counts']) ? '<img src=".img/icon.pass.svg" alt="Encontrado" height="16">' : '<img src=".img/icon.fail.svg" alt="Ausente" height="16">') . '</td>
            </tr>';
        }
        echo '<tr>
            <th colspan="4">&ensp;Total&ensp;</th>
            <th>' . $totalMatches . '</th>';
        if (!empty($isZoneMode)) {
            echo '<th>' . $sectionsCount . '</th>';
        }
        echo '<th></th>
        </tr>';
    echo '</table>';

    $flaggedReports = array_filter($reports, function ($r) {
        return $r['report'];
    });

    if (!empty($flaggedReports)) {
        echo '<h3>Relatório de extração</h3>';
        foreach ($flaggedReports as $report) {
            echo '<h4>' . htmlspecialchars($report['nickname']) . '</h4>';
            if (empty($report['counts'])) {
                echo '<p>Nenhuma ocorrência encontrada.</p>';
            } else {
                $row = 0;

                echo '<table>
                    <tr>
                        <th>&ensp;#&ensp;</th>
                        <th>&ensp;Valor&ensp;</th>
                        <th>&ensp;Quantidade&ensp;</th>
                    </tr>';
                    foreach ($report['counts'] as $value => $qty) {
                        echo '<tr>
                            <td>' . (++$row) . '</td>
                            <td>' . htmlspecialchars((string) $value) . '</td>
                            <td>' . $qty . '</td>
                        </tr>';
                    }
                    echo '<tr>
                        <th colspan="2">&ensp;Total&ensp;</th>
                        <th>' . array_sum($report['counts']) . '</th>
                    </tr>';
                echo '</table>';
            }
        }
    }

    if (!empty($pollWorkerRows)) {
        echo '<h3>Mesários</h3>';
        $row = 0;
        $workersTotal = 0;
        echo '<table>
            <tr>
                <th>&ensp;#&ensp;</th>
                <th>&ensp;Mesário&ensp;</th>
                <th>&ensp;Quantidade&ensp;</th>
                <th>&ensp;ID da Seção&ensp;</th>
            </tr>';
            foreach ($pollWorkerRows as $wRow) {
                $workersTotal += $wRow['quantity'];
                $isDup = count($workerSections[$wRow['voter_id']]) >= 2;
                echo '<tr' . ($isDup ? ' class="worker-duplicate"' : '') . '>
                    <td>' . (++$row) . '</td>
                    <td>' . htmlspecialchars($wRow['voter_id']) . '</td>
                    <td>' . $wRow['quantity'] . '</td>
                    <td' . ($isDup ? ' class="worker-duplicate-section"' : '') . '>' . htmlspecialchars($wRow['section_id']) . '</td>
                </tr>';
            }
            echo '<tr>
                <th colspan="2">&ensp;Total&ensp;</th>
                <th>' . $workersTotal . '</th>
                <th></th>
            </tr>';
        echo '</table>';
    }

    if (!empty($groupTotals)) {
        echo '<h3>Relatório por grupo</h3>';
        $row = 0;
        echo '<table>
            <tr>
                <th>&ensp;#&ensp;</th>
                <th>&ensp;Grupo&ensp;</th>
                <th>&ensp;Total&ensp;</th>
            </tr>';
            foreach ($groupTotals as $groupName => $groupSum) {
                echo '<tr>
                    <td>' . (++$row) . '</td>
                    <td>' . htmlspecialchars($groupName) . '</td>
                    <td>' . $groupSum . '</td>
                </tr>';
            }
        echo '</table>';
    }
} ?>

</pre>
<script src="<?= $countryBase ?>assets/js/country.js?v=2" defer></script>
</body>
</html>
