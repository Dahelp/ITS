<?php
/** Read-only lock/process metadata. Never emit command arguments, SQL values or environment. */
function cacheWriterDiagnostics(string $root): array
{
    $file=$root.'/tmp/html-page-cache/writers.lock';$stat=@stat($file);
    $result=['at'=>gmdate('c'),'proc_available'=>is_dir('/proc/self/fd'),'lock_inode'=>$stat['ino']??null,'owners'=>[],'catalog_workers'=>[],'kernel_locks'=>[]];
    $statusFile=$root.'/storage/catalog-task-status/task-36.json';
    $status=is_file($statusFile)?json_decode((string)file_get_contents($statusFile),true):null;
    $result['inventory_status']=is_array($status)?array_intersect_key($status,array_flip(['id','task','mode','state','started_at','finished_at','duration_seconds','last_success_at','stats'])):null;
    if(!$stat||!$result['proc_available'])return $result;
    foreach(explode("\n",(string)@file_get_contents('/proc/locks'))as$line){
        if(preg_match('~\b(?:FLOCK|OFDLCK|POSIX)\b.*\s([0-9a-f]+:[0-9a-f]+):([0-9]+)\s~i',$line,$m)&&(int)$m[2]===(int)$stat['ino'])$result['kernel_locks'][]=trim($line);
    }
    $uptime=(float)strtok((string)@file_get_contents('/proc/uptime'),' ');
    $ticks=(int)trim((string)@shell_exec('getconf CLK_TCK 2>/dev/null'));if($ticks<1)$ticks=100;
    foreach(glob('/proc/[0-9]*/fd')?:[]as$fdDir){
        $pid=(int)basename(dirname($fdDir));$fds=[];
        foreach(glob($fdDir.'/*')?:[]as$fd){$target=@readlink($fd);if($target===$file){$info=(string)@file_get_contents(dirname($fdDir).'/fdinfo/'.basename($fd));$fds[]=['fd'=>(int)basename($fd),'has_flock'=>str_contains($info,'FLOCK'),'lock_lines'=>array_values(array_filter(explode("\n",$info),static fn($line)=>str_starts_with($line,'lock:')))];}}
        $process=dirname($fdDir);$status=(string)@file_get_contents($process.'/status');$rawStat=(string)@file_get_contents($process.'/stat');$tail=substr($rawStat,(int)strrpos($rawStat,')')+2);$parts=preg_split('/\s+/',trim($tail));
        $args=explode("\0",(string)@file_get_contents($process.'/cmdline'));$scripts=[];
        foreach($args as$arg){if(str_starts_with($arg,$root.'/')&&preg_match('~^[A-Za-z0-9_./-]+\.php$~D',$arg))$scripts[]=substr($arg,strlen($root)+1);}
        $catalogWorker=in_array('public/cron/run_task_cli.php',$scripts,true);
        if(!$fds&&!$catalogWorker)continue;
        preg_match('/^PPid:\s+(\d+)/m',$status,$parent);preg_match('/^State:\s+(.+)$/m',$status,$state);
        $cronId=null;foreach($args as$arg){if(preg_match('/^--id=([0-9]{1,6})$/D',$arg,$m))$cronId=(int)$m[1];}
        $entry=['pid'=>$pid,'ppid'=>(int)($parent[1]??0),'comm'=>trim((string)@file_get_contents($process.'/comm')),'state'=>$state[1]??null,'age_seconds'=>isset($parts[19])?max(0,(int)($uptime-(int)$parts[19]/$ticks)):null,'executable'=>basename($args[0]??''),'scripts'=>array_values(array_unique($scripts)),'cron_id'=>$cronId,'fds'=>$fds];
        if($fds)$result['owners'][]=$entry;
        if($catalogWorker)$result['catalog_workers'][]=$entry;
    }
    return $result;
}
