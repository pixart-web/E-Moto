<?php
declare(strict_types=1);

function accounting_cheque_today(): DateTimeImmutable {
    return new DateTimeImmutable('today', new DateTimeZone('Europe/Lisbon'));
}

function accounting_cheque_parse_date(mixed $value): ?DateTimeImmutable {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/Lisbon'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

function accounting_cheque_due_date(array $bike): ?DateTimeImmutable {
    $due = accounting_cheque_parse_date($bike['chequeDueDate'] ?? null);
    if ($due) return $due;
    $created = accounting_cheque_parse_date($bike['chequeCreatedAt'] ?? null);
    $term = filter_var($bike['chequeTerm'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>36500]]);
    return $created && $term !== false ? $created->modify('+' . $term . ' days') : null;
}

function accounting_cheque_key(string $stockId, string $number): string {
    return strlen($stockId) . ':' . $stockId . $number;
}

function accounting_cheque_archived_index(array $archive): array {
    $index = [];
    foreach ($archive as $entry) {
        if (is_array($entry) && isset($entry['stockId'], $entry['number'])) {
            $index[accounting_cheque_key((string)$entry['stockId'], (string)$entry['number'])] = true;
        }
    }
    return $index;
}

function accounting_cheque_is_listed(array $bike, array $archived): bool {
    $number = trim((string)($bike['chequeNumber'] ?? ''));
    $invoice = strtoupper(preg_replace('/\s+/', '', (string)($bike['invoiceNumber'] ?? '')) ?? '');
    $key = accounting_cheque_key((string)($bike['id'] ?? ''), $number);
    return $number !== '' && !isset($archived[$key]) && !in_array($invoice, ['FT2026A1/7092','FT2026A1/6302'], true);
}

// Validate the full selection before recording any removals, using the current stock snapshot.
function accounting_cheque_removals(array $stock, array $archive, array $selection, DateTimeImmutable $today, int $userId): ?array {
    $bikes = [];
    foreach ($stock as $bike) $bikes[(string)($bike['id'] ?? '')] = $bike;
    $archived = accounting_cheque_archived_index($archive);
    $removed = [];
    $removedAt = (new DateTimeImmutable('now', $today->getTimezone()))->format(DATE_ATOM);
    foreach ($selection as $item) {
        $id = $item['stockId'];
        $number = $item['number'];
        $bike = $bikes[$id] ?? null;
        $due = $bike ? accounting_cheque_due_date($bike) : null;
        if (!$bike || !accounting_cheque_is_listed($bike, $archived)
            || trim((string)$bike['chequeNumber']) !== $number || !$due || $due >= $today
            || $due->format('Y-m-d') !== $item['dueDate']) return null;
        $removed[accounting_cheque_key($id, $number)] = [
            'stockId'=>$id, 'number'=>$number, 'dueDate'=>$item['dueDate'],
            'removedBy'=>$userId, 'removedAt'=>$removedAt,
        ];
    }
    return array_values($removed);
}

function accounting_cheque_report_rows(array $stock, array $archive, DateTimeImmutable $today): array {
    $archived = accounting_cheque_archived_index($archive);
    $rows = [];
    foreach ($stock as $bike) {
        if (!accounting_cheque_is_listed($bike, $archived)) continue;
        $due = accounting_cheque_due_date($bike);
        $days = $due ? (int)$today->diff($due)->format('%r%a') : null;
        if ($days !== null && $days < -10) continue;
        $status = $days !== null && $days < 0 ? 'Vencido' : (
            !empty($bike['chequeCollectedEarly']) || !empty($bike['chequeCollectionTriggeredAt']) ? 'A vencer' : 'Pendente'
        );
        $rows[] = ['bike'=>$bike, 'due'=>$due, 'days'=>$days, 'status'=>$status];
    }
    return $rows;
}
