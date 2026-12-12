<?php
$termsFile = __DIR__ . '/.json/terms.json';

if (!is_dir(__DIR__ . '/.json')) {
    mkdir(__DIR__ . '/.json');
}

$termsList = file_exists($termsFile) ? (json_decode(file_get_contents($termsFile), true) ?? []) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'add_term') {
        $nickname = trim($_POST['nickname'] ?? '');
        $term = $_POST['term'] ?? '';

        foreach ($termsList as $item) {
            if ($item['nickname'] === $nickname && $item['term'] === $term) {
                $exists = true;
            }
        }

        if ($nickname === '' || $term === '') {
            $message = 'Digite algo para adicionar.';
        } elseif (!empty($exists)) {
            $message = 'Este termo já está na lista.';
        } else {
            $termsList[] = [
                'nickname' => $nickname,
                'term' => $term,
                'group' => trim($_POST['group'] ?? ''),
                'report' => isset($_POST['report'])
            ];
            file_put_contents($termsFile, json_encode($termsList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $message = 'Termo adicionado à lista: ' . htmlspecialchars($term) . ' (' . htmlspecialchars($nickname) . ')';
        }
    }

    if ($_POST['action'] === 'update_group' && isset($_POST['index'])) {
        $index = (int) $_POST['index'];
        if (isset($termsList[$index])) {
            $termsList[$index]['group'] = trim($_POST['group'] ?? '');
            file_put_contents($termsFile, json_encode($termsList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $message = 'Grupo atualizado para: ' . htmlspecialchars($termsList[$index]['nickname']);
        }
    }

    if ($_POST['action'] === 'toggle_report' && isset($_POST['index'])) {
        $index = (int) $_POST['index'];
        if (isset($termsList[$index])) {
            $termsList[$index]['report'] = isset($_POST['report']);
            file_put_contents($termsFile, json_encode($termsList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $message = 'Report ' . ($termsList[$index]['report'] ? 'ativado' : 'desativado') . ' para: ' . htmlspecialchars($termsList[$index]['nickname']);
        }
    }

    if ($_POST['action'] === 'remove_term' && isset($_POST['index'])) {
        $index = (int) $_POST['index'];
        if (isset($termsList[$index])) {
            $removed = $termsList[$index];
            array_splice($termsList, $index, 1);
            file_put_contents($termsFile, json_encode($termsList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $message = 'Termo removido da lista: ' . htmlspecialchars($removed['term']) . ' (' . htmlspecialchars($removed['nickname']) . ')';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Gerenciar Listas</title>
    <link rel="stylesheet" href="urn.style.css?v=3">
    <link rel="stylesheet" href="https://www.typofx.ie/.scr/all.min.css">
</head>
<body>
<pre>
<h1>Gerenciar Listas</h1>
<p><a href="urn.parser.php">[Ir para o processador]</a></p>

<?php if (isset($message)): ?>
<p><strong><?= $message ?></strong></p>
<?php endif; ?>

<h2>Termos de Busca</h2>

<form method="post">
<input type="hidden" name="action" value="add_term">
<label><b>Apelido</b></label>
<input type="text" name="nickname" placeholder="Ex: Aparição de Mesários" size="30">
<label><b>Termo</b></label>
<input type="text" name="term" placeholder="Ex: Mesário " size="30">
<label><b>Grupo</b></label>
<input type="text" name="group" placeholder="Opcional" size="18">
<label><input type="checkbox" name="report" checked> <b>Report</b></label>
<button type="submit">Adicionar</button>
</form>

<h3>Termos na lista (<?= count($termsList) ?>)</h3>
<?php if (empty($termsList)) { ?>
Nenhum termo adicionado.
<?php } else {
    echo '<table>
        <tr>
            <th>&ensp;#&ensp;</th>
            <th>&ensp;Apelido&ensp;</th>
            <th>&ensp;Termo&ensp;</th>
            <th>&ensp;Caracteres&ensp;</th>
            <th>&ensp;Grupo&ensp;</th>
            <th>&ensp;Report&ensp;</th>
            <th>&ensp;Remover&ensp;</th>
        </tr>';
        foreach ($termsList as $index => $item) {
            echo '<tr>
                <td>' . ($index + 1) . '</td>
                <td>' . htmlspecialchars($item['nickname']) . '</td>
                <td>' . htmlspecialchars($item['term']) . '</td>
                <td>' . mb_strlen($item['term'], 'UTF-8') . '</td>
                <td><form method="post" class="remove-form"><input type="hidden" name="action" value="update_group"><input type="hidden" name="index" value="' . $index . '"><input type="text" name="group" value="' . htmlspecialchars($item['group'] ?? '') . '" size="14" onchange="this.form.submit()"></form></td>
                <td><form method="post" class="remove-form"><input type="hidden" name="action" value="toggle_report"><input type="hidden" name="index" value="' . $index . '"><input type="checkbox" name="report" onchange="this.form.submit()"' . (!empty($item['report']) ? ' checked' : '') . '></form></td>
                <td><form method="post" class="remove-form"><input type="hidden" name="action" value="remove_term"><input type="hidden" name="index" value="' . $index . '"><button type="submit" title="Excluir" class="icon-delete"><i class="fa-solid fa-trash"></i></button></form></td>
            </tr>';
        }
    echo '</table>';
} ?>
</pre>
</body>
</html>
