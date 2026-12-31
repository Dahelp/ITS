<?php
require dirname(__DIR__).'/vendor/autoload.php';
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\SentMessage;
function dependencyCheck($ok,$label){if(!$ok)throw new RuntimeException($label);}
$sink=new class extends AbstractTransport {
    public array $messages=[];public int $stops=0;
    protected function doSend(SentMessage $message):void{$this->messages[]=$message;}
    public function __toString():string{return 'fixture://';}
    public function stop():void{$this->stops++;}
};
$mailer=new Swift_Mailer($sink);$mailer->registerPlugin(new Swift_Plugins_AntiFloodPlugin(1,0));
$message=(new Swift_Message('Синтетическое письмо'))->setFrom(['shop@example.test'=>'Магазин'])->setTo(['one@example.test'=>'Первый','two@example.test'=>'Второй'])->setReplyTo('reply@example.test')->setBody('<p>Тестовое письмо</p>','text/html')->attach(new Swift_Attachment('fixture-bytes','Карточка.docx','application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
dependencyCheck($mailer->send($message)===2,'mail recipient count');
$message->setTo('three@example.test');dependencyCheck($mailer->send($message)===1,'newsletter recipient replaces previous');
dependencyCheck(count($sink->messages)===2&&$sink->stops===1,'newsletter reconnect');
$first=$sink->messages[0]->getOriginalMessage();dependencyCheck(count($first->getTo())===2&&count($sink->messages[1]->getOriginalMessage()->getTo())===1,'message snapshot');
dependencyCheck($first->getHtmlBody()==='<p>Тестовое письмо</p>'&&$first->getAttachments()[0]->getFilename()==='Карточка.docx','HTML/Unicode/attachment');
foreach(["bad@example.test\r\nBcc: other@example.test",'not-an-email']as$address){try{(new Swift_Message())->setTo($address);throw new LogicException('unsafe address accepted');}catch(InvalidArgumentException|Symfony\Component\Mime\Exception\RfcComplianceException $e){}}
try{new Swift_Message("Header\r\nInjected: yes");throw new LogicException('unsafe subject accepted');}catch(InvalidArgumentException $e){}
foreach(['ssl','tls',null]as$mode){$t=(new Swift_SmtpTransport('smtp.example.test',$mode==='ssl'?465:587,$mode))->setUsername('fixture')->setPassword('fixture');dependencyCheck($t->transport() instanceof Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport,'SMTP transport');}
$tmp=sys_get_temp_dir().'/its-dependency-'.bin2hex(random_bytes(6));mkdir($tmp,0700);
try {
    $pdf=new Dompdf\Dompdf(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'tempDir'=>$tmp,'fontCache'=>$tmp]);$pdf->loadHtml('<html><body><h1>Fixture</h1><p>123.45 RUB</p></body></html>');$pdf->render();dependencyCheck(str_starts_with($pdf->output(),'%PDF-'),'PDF render');
    $sheet=new PhpOffice\PhpSpreadsheet\Spreadsheet();$sheet->getActiveSheet()->fromArray([['Товар','Количество','Цена'],['Fixture',2,4500]]);
    foreach(['Xlsx'=>'xlsx','Xls'=>'xls']as$writer=>$ext){$file=$tmp.'/fixture.'.$ext;PhpOffice\PhpSpreadsheet\IOFactory::createWriter($sheet,$writer)->save($file);$loaded=PhpOffice\PhpSpreadsheet\IOFactory::load($file);dependencyCheck($loaded->getActiveSheet()->getCell('C2')->getValue()==4500,'spreadsheet round trip '.$ext);$loaded->disconnectWorksheets();unlink($file);}
    $word=new PhpOffice\PhpWord\PhpWord();$word->addSection()->addText('Synthetic company card');$file=$tmp.'/fixture.docx';PhpOffice\PhpWord\IOFactory::createWriter($word,'Word2007')->save($file);$zip=new ZipArchive();dependencyCheck($zip->open($file)===true&&$zip->locateName('word/document.xml')!==false,'DOCX company card');$zip->close();unlink($file);
} finally {foreach(glob($tmp.'/*')?:[]as$f)if(is_file($f))unlink($f);rmdir($tmp);}
echo "PASS: Symfony-backed legacy mail API, recipients/HTML/attachments/newsletter, injection refusal, SMTP TLS construction, PDF, XLS/XLSX and DOCX; no network/mail\n";
