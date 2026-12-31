<?php 

use ishop\App;
if (PHP_SAPI !== 'cli') throw new \RuntimeException('CLI only',410);
$cronId=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$cronId) throw new \InvalidArgumentException('Invalid cron identifier');
$shop_name = \ishop\App::$app->getProperty('shop_name');
$shop_description = \ishop\App::$app->getProperty('shop_description');
$date = date("Y-m-d H:m");
$date_update = date("Y-m-d H:i");
$viewcrons = \R::findOne('cron', 'id = ?', [$cronId]);
$feedName=(string)($viewcrons['url_download']??'');
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.xml$/D',$feedName)) throw new \InvalidArgumentException('Invalid cron output filename');
$feedDir=realpath('cron');
if (!$feedDir || is_link($feedDir.DIRECTORY_SEPARATOR.$feedName)) throw new \RuntimeException('Cron output unavailable');
$feedPath=$feedDir.DIRECTORY_SEPARATOR.$feedName;
    $text = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>
        <rss xmlns:yandex=\"http://news.yandex.ru\"
        xmlns:media=\"http://search.yahoo.com/mrss/\"
        xmlns:turbo=\"http://turbo.yandex.ru\"
        version=\"2.0\">
        <channel>
        <title>".$shop_name."</title>
        <link>".PATH."</link>
        <description>".$shop_description."</description>
        <language>ru</language>";
		
		$query = \R::getAll("SELECT contents.*, content_type.param_url, content_type.name as type_name FROM content_type, contents WHERE contents.type_id = content_type.id AND contents.hide = 'show' AND content_type.hide_rss = 'show'");		

		foreach($query as $item) {

		  $datas = date("D, d M Y G:i:s +0300", strtotime($item['date_post']));
		  $text.= "<item turbo=\"true\">
                <link>".PATH."/".$item["param_url"]."/".$item['alias']."</link>
            <turbo:source></turbo:source>
            <turbo:topic></turbo:topic>
            <pubDate>".$datas."</pubDate>
            <author></author>
            <metrics>
                <yandex schema_identifier=\"".$item['id']."\">
                    <breadcrumblist>
                        <breadcrumb url=\"".PATH."\" text=\"Главная\"/>
                        <breadcrumb url=\"".PATH."/".$item["param_url"]."\" text=\"".$item['type_name']."\"/>
                        <breadcrumb url=\"".PATH."/".$item["param_url"]."/".$item['alias']."\" text=\"".$item['name']."\"/>
                    </breadcrumblist>
                </yandex>
            </metrics>
            <yandex:related></yandex:related>
            <turbo:content>
                <![CDATA[
					<header>
						<h1>".$item['name']."</h1>						
					</header>
					<figure>";
					if($item['img'] !="") {
                        $text.= "<img alt=\"".$item['name']."\" src=\"".PATH."/images/contents/baseimg/".$item['img']."\">";
					}else{
						$text.= "<img alt=\"".$item['name']."\" src=\"".PATH."/images/no_image.jpg\">";
					}
                    $text.= "</figure>
                    ".$item['content']."
                ]]>
            </turbo:content>
        </item>";
		
		}
		$text.= "</channel>
</rss>";
$feedTmp=tempnam($feedDir,'.rss-');
try {if(!$feedTmp || file_put_contents($feedTmp,$text,LOCK_EX)!==strlen($text) || !chmod($feedTmp,is_file($feedPath)?fileperms($feedPath)&0777:0644) || !rename($feedTmp,$feedPath)) throw new \RuntimeException('Cron feed write failed');}
finally {if($feedTmp && is_file($feedTmp)) unlink($feedTmp);}
\R::exec('UPDATE cron SET date_update = ? WHERE id = ?',[$date_update,$cronId]);
$actor=(int)($_SESSION['user']['id']??0);
\R::exec('INSERT INTO admin_last_history (gh_id,ah_id,name_tbl,id_tbl,date_modified,customer_id) VALUES (?,?,?,?,?,?)',[2,$actor>0?49:51,'cron',$cronId,date('Y-m-d H:i:s'),$actor>0?$actor:null]);
$_SESSION['success'] = 'Задание "'.$viewcrons["name"].'" выполнено!';
// CLI runner owns its output; never emit an HTTP redirect from the scheduler.

?>
