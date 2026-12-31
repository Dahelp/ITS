<?php
namespace app\services;

/** Public HTTP(S) resources only; each DNS result and redirect is checked and pinned. */
final class SafeRemoteFile
{
    public static function publicIp(string $ip): bool {
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return false;
        if (str_contains($ip,':')) {
            $binary=inet_pton($ip);
            return (hexdec(substr(str_replace(':','',$ip),0,1)) & 14) === 2 && substr($binary,0,2)!=="\x20\x02" && !in_array(substr($binary,0,4),["\x20\x01\0\0","\x20\x01\x0d\xb8"],true);
        }
        $n=ip2long($ip);
        return (($n & 0xffc00000) !== 0x64400000) && (($n & 0xfffe0000) !== 0xc6120000) && (($n & 0xf0000000) !== 0xe0000000) && !in_array($n & 0xffffff00,[0xc0000000,0xc0000200,0xc0586300,0xc6336400,0xcb007100],true);
    }
    public static function address(string $url, ?callable $resolve = null): array {
        if (strlen($url)>4096 || preg_match('/[\x00-\x20\\\\]/',$url)) throw new \DomainException('Недопустимый адрес файла.');
        $parts=parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme']??''),['http','https'],true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) throw new \DomainException('Укажите публичный HTTP(S) адрес.');
        $host=strtolower(trim($parts['host'],'[]'));
        $scheme=strtolower($parts['scheme']);
        $port=$parts['port']??($scheme==='https'?443:80);
        if (!filter_var($host,FILTER_VALIDATE_IP) && preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*$/iD',$host)) throw new \DomainException('Неоднозначный адрес сервера.');
        if (!in_array($port,[80,443],true) || (!filter_var($host,FILTER_VALIDATE_IP) && !preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D',$host))) throw new \DomainException('Недопустимый адрес сервера.');
        if (filter_var($host,FILTER_VALIDATE_IP)) $ips=[$host];
        else $ips=$resolve ? $resolve($host) : array_values(array_filter(array_map(static fn($r)=>$r['ip']??$r['ipv6']??null,dns_get_record($host,DNS_A|DNS_AAAA)?:[])));
        if (!$ips) throw new \DomainException('Сервер файла недоступен.');
        foreach ($ips as $ip) if (!self::publicIp((string)$ip)) throw new \DomainException('Внутренние адреса запрещены.');
        return ['host'=>$host,'port'=>$port,'ip'=>(string)$ips[0],'scheme'=>$scheme];
    }
    public static function redirect(string $from,string $to): string {
        if (str_starts_with($to,'//')) $to=parse_url($from,PHP_URL_SCHEME).':'.$to;
        elseif (str_starts_with($to,'/')) {$p=parse_url($from);$to=$p['scheme'].'://'.$p['host'].(isset($p['port'])?':'.$p['port']:'').$to;}
        elseif (!preg_match('~^https?://~i',$to)) {$p=parse_url($from);$to=$p['scheme'].'://'.$p['host'].(isset($p['port'])?':'.$p['port']:'').rtrim(str_replace('\\','/',dirname($p['path']??'/')),'/').'/'.$to;}
        if (strtolower((string)parse_url($from,PHP_URL_SCHEME))==='https' && strtolower((string)parse_url($to,PHP_URL_SCHEME))!=='https') throw new \DomainException('Переход с HTTPS на HTTP запрещён.');
        return $to;
    }
    public static function fetch(string $url,int $limit=8388608): string {
        for ($hop=0;$hop<4;$hop++) {
            $a=self::address($url);$body='';$location='';$tooLarge=false;
            $ch=curl_init($url);
            curl_setopt_array($ch,[CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_RETURNTRANSFER=>false,CURLOPT_RESOLVE=>[$a['host'].':'.$a['port'].':'.(str_contains($a['ip'],':')?'['.$a['ip'].']':$a['ip'])],CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$location){if(stripos($line,'Location:')===0)$location=trim(substr($line,9));return strlen($line);},CURLOPT_WRITEFUNCTION=>static function($ch,$data)use(&$body,&$tooLarge,$limit){if(strlen($body)+strlen($data)>$limit){$tooLarge=true;return 0;}$body.=$data;return strlen($data);}]);
            $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
            if (!$ok || $tooLarge) throw new \DomainException($tooLarge?'Файл превышает допустимый размер.':'Не удалось безопасно загрузить файл.');
            if (in_array($status,[301,302,303,307,308],true) && $location!=='') {$url=self::redirect($url,$location);continue;}
            if ($status!==200) throw new \DomainException('Сервер файла вернул ошибку.');
            return $body;
        }
        throw new \DomainException('Слишком много перенаправлений.');
    }
    public static function xml(string $body): \SimpleXMLElement {
        if (strlen($body)>8388608 || str_contains($body,"\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i',$body)) throw new \DomainException('DTD и внешние сущности XML запрещены.');
        $previous=libxml_use_internal_errors(true);
        try {$xml=simplexml_load_string($body,\SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOCDATA);if(!$xml)throw new \DomainException('Некорректный XML.');if(count($xml->shop->offers->offer)>10000)throw new \DomainException('Слишком много строк импорта.');return $xml;}
        finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
    }
}
