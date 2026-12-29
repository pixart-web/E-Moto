<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/api/bootstrap.php';
require dirname(__DIR__, 2) . '/api/cheque-accounting-lib.php';
if (PHP_SAPI !== 'cli' || ($db['name'] ?? '') !== 'emoto_test') throw new RuntimeException('Este teste só pode alterar a base de testes.');

function expect(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
    echo "OK: $test\n";
}

function request(string $path, ?array $body=null, string $token=''): array {
    $headers = ['Content-Type: application/json'];
    if ($token !== '') $headers[] = 'X-Session-Token: ' . $token;
    $http = ['method'=>$body === null ? 'GET' : 'POST','header'=>$headers,'ignore_errors'=>true,'timeout'=>10];
    if ($body !== null) $http['content'] = json_encode($body, JSON_THROW_ON_ERROR);
    $response = file_get_contents('http://127.0.0.1/api/' . $path, false, stream_context_create(['http'=>$http]));
    return [(int)explode(' ', $http_response_header[0] ?? '')[1], json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
}

$today = accounting_cheque_today();
$yesterday = $today->modify('-1 day')->format('Y-m-d');
$now = $today->format('Y-m-d');
$stock = [
    ['id'=>101,'chequeNumber'=>'TEST-001','chequeDueDate'=>$yesterday,'invoiceNumber'=>'TEST-FT1','processId'=>'PTEST','chequeAmount'=>1000],
    ['id'=>102,'chequeNumber'=>'TEST-002','chequeDueDate'=>$yesterday,'invoiceNumber'=>'TEST-FT2','chequeAmount'=>2000],
    ['id'=>103,'chequeNumber'=>'TEST-003','chequeDueDate'=>$now,'invoiceNumber'=>'TEST-FT3','chequeAmount'=>500],
];
$stockJson = json_encode($stock, JSON_THROW_ON_ERROR);
$save = $pdo->prepare('INSERT INTO app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
$save->execute(['state_stockBikes', $stockJson]);
$save->execute(['state_chequeArchive', '[]']);
$password = 'ChequeTest!96';
$newUser = $pdo->prepare("INSERT INTO users(name,username,email,password_hash,role,permissions,active) VALUES(?,?,?,?,'employee',?,1) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),permissions=VALUES(permissions)");
foreach (['cheque_accounting_test'=>['contabilidade'],'cheque_stock_test'=>['motos']] as $username=>$panels) {
    $newUser->execute(['Teste sintético',$username,$username.'@example.invalid',password_hash($password,PASSWORD_DEFAULT),json_encode($panels)]);
}
[, $account] = request('auth.php',['username'=>'cheque_accounting_test','password'=>$password]);
[, $other] = request('auth.php',['username'=>'cheque_stock_test','password'=>$password]);
$first = ['stockId'=>'101','number'=>'TEST-001','dueDate'=>$yesterday];
$second = ['stockId'=>'102','number'=>'TEST-002','dueDate'=>$yesterday];
$due = ['stockId'=>'103','number'=>'TEST-003','dueDate'=>$now];
$batch = ['cheques'=>[$first,$second]];
expect(request('cheque-archive.php',$batch)[0]===401,'sessão obrigatória');
expect(request('cheque-archive.php',$batch,$other['sessionToken'])[0]===403,'utilizador de Stock não tem permissão para apagar cheques');
expect(request('cheque-archive.php',['cheques'=>[$first,$due]],$account['sessionToken'])[0]===409,'lote misto é rejeitado');
expect($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='state_chequeArchive'")->fetchColumn()==='[]','nenhuma remoção parcial');
[$status,$archive] = request('cheque-archive.php',$batch,$account['sessionToken']);
expect($status===200 && $archive['removed']===2,'cheques vencidos retirados em lote');
[, $refresh] = request('state.php',null,$account['sessionToken']);
expect(count($refresh['state']['chequeArchive'])===2,'remoções persistem quando a página é recarregada');
expect($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='state_stockBikes'")->fetchColumn()===$stockJson,'snapshot original do stock inalterado');
[, $partial] = request('state.php',null,$other['sessionToken']);
expect($partial['state']['chequeArchive']===[],'arquivo não é enviado a utilizadores sem Contabilidade');
expect(request('cheque-archive.php',$batch,$account['sessionToken'])[0]===409,'segundo clique com lista desatualizada não duplica remoções');
