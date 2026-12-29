<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/api/cheque-accounting-lib.php';

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "OK: $message\n";
}

$today = new DateTimeImmutable('2026-12-09', new DateTimeZone('Europe/Lisbon'));
$stock = [
    ['id'=>1,'chequeNumber'=>'OLD','chequeDueDate'=>'2026-11-28','chequeAmount'=>900,'processId'=>'P1'],
    ['id'=>2,'chequeNumber'=>'TEN','chequeDueDate'=>'2026-11-29','chequeAmount'=>200],
    ['id'=>3,'chequeNumber'=>'TODAY','chequeDueDate'=>'2026-12-09','chequeAmount'=>300],
    ['id'=>4,'chequeNumber'=>'EARLY','chequeDueDate'=>'2026-12-10','chequeAmount'=>400,'chequeCollectedEarly'=>true],
    ['id'=>5,'chequeNumber'=>'LEGACY','chequeCreatedAt'=>'2026-11-01','chequeTerm'=>30,'chequeAmount'=>500],
    ['id'=>6,'chequeNumber'=>'UNKNOWN','chequeDueDate'=>'2026-11-31','chequeAmount'=>600],
];
$old = ['stockId'=>'1','number'=>'OLD','dueDate'=>'2026-11-28'];
$ten = ['stockId'=>'2','number'=>'TEN','dueDate'=>'2026-11-29'];
$rows = accounting_cheque_report_rows($stock, [], $today);
check(array_column(array_column($rows, 'bike'), 'chequeNumber') === ['TEN','TODAY','EARLY','LEGACY','UNKNOWN'], 'email inclui 10 dias e exclui 11 dias de atraso');
check(array_column($rows, 'days') === [-10,0,1,-8,null], 'report usa datas efetivas e não inventa vencimento em falta');
check(array_column($rows, 'status') === ['Vencido','Pendente','A vencer','Vencido','Pendente'], 'estados no email');
$removed = accounting_cheque_removals($stock, [], [$old,$ten,$old], $today, 7);
check(count($removed ?? []) === 2 && $removed[0]['removedBy'] === 7, 'remoção em lote deduplica e regista utilizador');
check($stock[0]['chequeNumber'] === 'OLD' && $stock[0]['processId'] === 'P1', 'cheque original e associação permanecem no stock');
check(accounting_cheque_removals($stock, [], [$old,['stockId'=>'3','number'=>'TODAY','dueDate'=>'2026-12-09']], $today, 7) === null, 'lote com cheque ainda não vencido é rejeitado integralmente');
check(accounting_cheque_removals($stock, [], [array_replace($old,['dueDate'=>'2026-11-27'])], $today, 7) === null, 'data alterada é rejeitada');
check(accounting_cheque_removals($stock, $removed, [$old], $today, 7) === null, 'repetição não altera o arquivo');
$rows = accounting_cheque_report_rows($stock, $removed, $today);
check(array_sum(array_column(array_column($rows, 'bike'), 'chequeAmount')) === 1800, 'total exclui os retirados e os com mais de 10 dias');
$replacement = array_replace($stock[0],['chequeNumber'=>'NEW','chequeDueDate'=>'2026-12-12']);
check(accounting_cheque_is_listed($replacement, accounting_cheque_archived_index($removed)), 'um novo cheque da mesma moto continua visível');
