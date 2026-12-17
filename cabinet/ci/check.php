<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(2);
}
chdir(dirname(__DIR__));
function checkCommand(array $cmd): void
{
    $process = proc_open($cmd,[STDIN,STDOUT,STDERR],$pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        exit(1);
    }
}

foreach (['src','bin','tests','ci','views'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
        if ($file->getExtension() === 'php') {
            checkCommand([PHP_BINARY,'-l',$file->getPathname()]);
        }
    }
}
checkCommand([PHP_BINARY,'vendor/bin/phpstan','analyse','--level=5','--no-progress','src']);
$php = [PHP_BINARY,'-d','allow_url_fopen=0','-d',
    'disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,socket_sendto,exec,system,passthru,shell_exec,proc_open,popen'];
checkCommand([...$php,'bin/fixture.php','crm','--synthetic']);
checkCommand([...$php,'bin/fixture.php','strategy','--synthetic']);
checkCommand([...$php,'vendor/bin/phpunit','--no-configuration','--bootstrap','vendor/autoload.php','tests']);
checkCommand([PHP_BINARY,'ci/race.php']);
