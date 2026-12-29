<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Acesso reservado ao Cron.');}
require dirname(__DIR__).'/api/bootstrap.php';
require dirname(__DIR__).'/api/smtp-lib.php';
require dirname(__DIR__).'/api/cheque-accounting-lib.php';
$reportDay=accounting_cheque_today();
$today=$reportDay->format('Y-m-d');
$lastSent=$pdo->query("SELECT MAX(report_date) FROM scheduled_report_runs WHERE report_type='cheque_overview' AND status='sent'")->fetchColumn();
if($lastSent){$next=(new DateTimeImmutable((string)$lastSent,$reportDay->getTimezone()))->modify('+15 days');if($reportDay<$next)exit("Próximo relatório de cheques em ".$next->format('d/m/Y').".\n");}
$already=$pdo->prepare("SELECT COUNT(*) FROM scheduled_report_runs WHERE report_date=? AND report_type='cheque_overview' AND status='sent'");$already->execute([$today]);if((int)$already->fetchColumn()>0)exit("Relatório de cheques já enviado hoje.\n");
$rows=$pdo->query("SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN ('state_processes','state_stockBikes','state_clients','state_chequeArchive')")->fetchAll();$state=[];foreach($rows as $row)$state[substr($row['setting_key'],6)]=json_decode((string)$row['setting_value'],true)?:[];
$processes=array_column($state['processes']??[],null,'id');
$clients=array_column($state['clients']??[],null,'id');
$rows=accounting_cheque_report_rows($state['stockBikes']??[],$state['chequeArchive']??[],$reportDay);
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$euros=static fn(float $value): string=>number_format($value,2,',','.').' €';
$body='';
$total=0.0;
foreach($rows as ['bike'=>$bike,'due'=>$due,'days'=>$days,'status'=>$status]){
    $process=$processes[$bike['processId']??'']??null;
    $client=$clients[$bike['clientId']??'']??null;
    $destination=$process?'Cliente: '.($process['client']??'').' · '.($process['id']??''):($client?'Cliente: '.($client['name']??''):'Loja / sem cliente');
    $amount=is_numeric($bike['chequeAmount']??null)?(float)$bike['chequeAmount']:null;
    $total+=$amount??0;
    $body.='<tr><td><b>'.$e(trim(($bike['brand']??'').' '.($bike['model']??''))).'</b><br><small>'.$e($bike['reference']??'').'</small></td><td>'.$e($destination).'</td><td><b>'.$e($bike['chequeNumber']).'</b></td><td>'.$e($amount===null?'—':$euros($amount)).'</td><td>'.$e(($bike['chequeTerm']??0).' dias').'</td><td>'.$e($due?->format('d/m/Y')??'Sem data').'</td><td><b>'.$e($days??'—').'</b></td><td><b>'.$e($status).'</b></td></tr>';
}
if($body==='')$body='<tr><td colspan="8">Não existem cheques a incluir neste relatório.</td></tr>';
$footer='<tfoot><tr><th colspan="3" scope="row">Total dos cheques listados</th><td><b>'.$e($euros($total)).'</b></td><td colspan="4"></td></tr></tfoot>';
$html='<html><body style="font-family:Arial,sans-serif;color:#173027;background:#f4f7f5;padding:24px"><div style="max-width:1050px;margin:auto;background:white;padding:28px"><h1 style="color:#0d563e">E-Motogreen · Mapa de cheques</h1><p>Posição contabilística em '.$e($reportDay->format('d/m/Y')).'. Os cheques vencidos há mais de 10 dias ficam fora deste email; consulte a Contabilidade para ver os que ainda constam do mapa.</p><table style="width:100%;border-collapse:collapse"><thead><tr style="background:#0d563e;color:white"><th>Moto / encomenda</th><th>Destino</th><th>Cheque</th><th>Valor</th><th>Prazo</th><th>Vencimento</th><th>Dias</th><th>Estado</th></tr></thead><tbody>'.$body.'</tbody>'.$footer.'</table></div></body></html>';
try{smtp_send_html($config,['contabilidade@motogreen.pt'],'E-Motogreen — Cheques pendentes — '.date('d/m/Y'),$html);$status='sent';$error=null;}catch(Throwable $exception){$status='failed';$error=$exception->getMessage();}
$log=$pdo->prepare("INSERT INTO scheduled_report_runs(report_date,report_type,status,recipients,error_message,sent_at) VALUES(?,'cheque_overview',?,'contabilidade@motogreen.pt',?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),error_message=VALUES(error_message),sent_at=VALUES(sent_at)");$log->execute([$today,$status,$error,$status==='sent'?date('Y-m-d H:i:s'):null]);if($error)throw new RuntimeException($error);echo "Relatório de cheques enviado.\n";
