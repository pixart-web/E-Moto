<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/cheque-accounting-lib.php';

$user = require_user();
require_panel($user, 'contabilidade');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_response(['ok'=>false,'error'=>'Método não permitido.'], 405);
$input = json_input();
verify_csrf($input);
$selection = $input['cheques'] ?? null;
if (!is_array($selection) || $selection === [] || !array_is_list($selection)) {
    json_response(['ok'=>false,'error'=>'Selecione os cheques vencidos que pretende apagar.'], 422);
}
foreach ($selection as $item) {
    if (!is_array($item) || !is_string($item['stockId'] ?? null) || trim($item['stockId']) === ''
        || !is_string($item['number'] ?? null) || trim($item['number']) === ''
        || !accounting_cheque_parse_date($item['dueDate'] ?? null)) {
        json_response(['ok'=>false,'error'=>'A seleção contém um cheque inválido.'], 422);
    }
}

$pdo->beginTransaction();
try {
    // Both stock edits and simultaneous archive requests serialize on this row.
    $read = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? FOR UPDATE');
    $read->execute(['state_stockBikes']);
    $stock = json_decode((string)($read->fetchColumn() ?: '[]'), true, 512, JSON_THROW_ON_ERROR);
    $read->execute(['state_chequeArchive']);
    $archive = json_decode((string)($read->fetchColumn() ?: '[]'), true, 512, JSON_THROW_ON_ERROR);
    $removed = accounting_cheque_removals($stock, $archive, $selection, accounting_cheque_today(), $user['id']);
    if ($removed === null) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'Um ou mais cheques já foram retirados ou sofreram alterações. Atualize a listagem e volte a selecionar.'], 409);
    }
    $archive = array_merge($archive, $removed);
    $save = $pdo->prepare('INSERT INTO app_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');
    $save->execute(['state_chequeArchive', json_encode($archive, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR), $user['id']]);
    $pdo->commit();
    json_response(['ok'=>true,'archive'=>$archive,'removed'=>count($removed)]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $exception;
}
