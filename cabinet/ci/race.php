<?php
declare(strict_types=1);

use ITS\Core\Store;
use ITS\CRM\IntakeService;
use ITS\Tests\{Fixture,CRM\IntakeFixture};

if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__).'/vendor/autoload.php';

if (isset($argv[1])) {
    $store = new Store(new PDO('sqlite:'.$argv[1]));
    $store->db->exec('PRAGMA foreign_keys=ON');
    $service = new IntakeService($store,1,11);
    echo "ready\n";
    fflush(STDOUT);
    if (trim((string)fgets(STDIN)) !== 'go') {
        exit(2);
    }
    echo json_encode($service->accept(IntakeFixture::request(1),false),JSON_THROW_ON_ERROR);
    exit;
}

$path = tempnam(sys_get_temp_dir(),'race');
$workers = [];
try {
    $db = Fixture::fresh();
    $db->db->exec(file_get_contents(__DIR__.'/../database/Intake.sql'));
    $db->query('VACUUM INTO ?',[$path]);
    for ($i=0; $i<10; $i++) {
        $process = proc_open([PHP_BINARY,'-d','allow_url_fopen=0','-d',
            'disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,socket_sendto',
            __FILE__,$path],[['pipe','r'],['pipe','w'],STDERR],$pipes);
        $workers[] = [$process,$pipes[0],$pipes[1]];
    }
    foreach ($workers as [,, $output]) {
        if (trim((string)fgets($output)) !== 'ready') {
            throw new RuntimeException('worker failed');
        }
    }
    foreach ($workers as [, $input]) {
        fwrite($input,"go\n");
        fclose($input);
    }
    $numbers = $codes = [];
    foreach ($workers as [$process,, $output]) {
        [$code,$response] = json_decode(stream_get_contents($output),true,8,JSON_THROW_ON_ERROR);
        fclose($output);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('worker exit');
        }
        $numbers[] = $response['number'];
        $codes[] = $code;
    }
    sort($codes);
    if (count(array_unique($numbers)) !== 1 || $codes !== [...array_fill(0,9,200),201]) {
        throw new RuntimeException('unexpected concurrency result');
    }
    $check = new Store(new PDO('sqlite:'.$path));
    foreach (['contexts WHERE owner IS NULL','leads','activity','outbox'] as $table) {
        if ($check->query("SELECT count(*) FROM $table")->fetchColumn() !== 1) {
            throw new RuntimeException('duplicate '.$table);
        }
    }
    echo "10 concurrent deliveries, one lead and one notification\n";
} finally {
    unset($check);
    foreach ($workers as [$process,$input,$output]) {
        if (is_resource($input)) fclose($input);
        if (is_resource($output)) fclose($output);
        if (is_resource($process)) proc_close($process);
    }
    unlink($path);
}
