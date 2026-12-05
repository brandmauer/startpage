<?php
/* Start Page: lightweight read-only same-origin API; PHP 7.4+ */
error_reporting(0);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
function output($v,$status=200,$type='application/json; charset=utf-8') {http_response_code($status);header('Content-Type: '.$type);echo is_string($v)?$v:json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
function fail($message,$status=502){output(['ok'=>false,'error'=>$message],$status);}
function remote($url,$limit=600000,$partial=false){
 if(!function_exists('curl_init'))throw new Exception('PHP cURL недоступен');
 $buf='';$over=false;
 $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>4,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_ENCODING=>'',CURLOPT_USERAGENT=>'Mozilla/5.0 (compatible; SSStartpage/1.0)',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
  CURLOPT_WRITEFUNCTION=>function($ch,$d)use(&$buf,&$over,$limit){$room=$limit-strlen($buf);if(strlen($d)>$room){$over=true;if($room>0)$buf.=substr($d,0,$room);return 0;}$buf.=$d;return strlen($d);}]);
 $r=curl_exec($c);$code=curl_getinfo($c,CURLINFO_HTTP_CODE);$err=curl_error($c);curl_close($c);
 $GLOBALS['ss_over']=$over;
 if($code<200||$code>=300)throw new Exception('Источник недоступен: '.($err?:'HTTP '.$code));
 if($over){if($partial)return $buf;throw new Exception('Ответ источника слишком большой');}
 if($r===false)throw new Exception('Источник недоступен: '.($err?:'ошибка загрузки'));
 return $buf;
}
// Большие ленты (например, ИноСМИ с полным текстом статей): оставляем первые N записей и корректно закрываем XML.
function trimFeed($b,$max=30){
 $tag=stripos($b,'</item>')!==false?'</item>':(stripos($b,'</entry>')!==false?'</entry>':'');
 if($tag==='')return $b;
 $pos=0;$n=0;while($n<$max&&($p=stripos($b,$tag,$pos))!==false){$pos=$p+strlen($tag);$n++;}
 $truncated=!empty($GLOBALS['ss_over']);
 if(!($n>=$max||$truncated))return $b;
 $b=substr($b,0,$pos);
 if(preg_match('/<rdf:RDF\b/i',substr($b,0,2500)))return $b.'</rdf:RDF>';
 if(preg_match('/<feed\b/i',substr($b,0,2500)))return $b.'</feed>';
 return $b.'</channel></rss>';
}
// force=1 (кнопка «Обновить») обходит кэш, но не чаще раза в 20 секунд на ключ, чтобы нельзя было заспамить источники.
function cache($key,$ttl,$fn,$forceable=true){if($forceable&&!empty($_GET['force']))$ttl=min($ttl,20);
 $dir=__DIR__.'/.ss-cache';if(!is_dir($dir))@mkdir($dir,0700,true);if(mt_rand(1,100)===1){foreach((array)@glob($dir.'/*.json') as $f)if(@filemtime($f)<time()-10*86400)@unlink($f);}
 $file=$dir.'/'.hash('sha256',$key).'.json';$old=is_file($file)?@file_get_contents($file):false;
 if($old!==false && time()-filemtime($file)<$ttl)return json_decode($old,true);
 try{$v=$fn();if(is_dir($dir))@file_put_contents($file,json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);return $v;}
 catch(Throwable $e){if($old!==false){$v=json_decode($old,true);if(is_array($v)){$v['stale']=true;return $v;}}throw $e;}
}
function jsonRemote($url){$j=json_decode(remote($url),true);if(!is_array($j))throw new Exception('Некорректный ответ источника');return $j;}
function city($name){$known=['москва'=>['Москва',55.7558,37.6173,'Europe/Moscow'],'санкт-петербург'=>['Санкт-Петербург',59.9343,30.3351,'Europe/Moscow']];$k=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);if(isset($known[$k])){$a=$known[$k];return ['name'=>$a[0],'latitude'=>$a[1],'longitude'=>$a[2],'timezone'=>$a[3]];}
 return cache('geo:'.$name,86400,function()use($name){$j=jsonRemote('https://geocoding-api.open-meteo.com/v1/search?name='.rawurlencode($name).'&count=1&language=ru&format=json');if(empty($j['results'][0]))throw new Exception('Город не найден');return $j['results'][0];},false);}
function safeHttps($url){
 $p=parse_url($url);if(!$p||strtolower($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['port']))throw new Exception('Недопустимый URL');
 $host=strtolower($p['host']);if(strlen($url)>1500||strlen($host)>250||$host==='localhost'||filter_var($host,FILTER_VALIDATE_IP)||!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/',$host))throw new Exception('Недопустимый хост');
 $ips=@gethostbynamel($host);if(!$ips)throw new Exception('DNS источника недоступен');
 foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new Exception('Запрещённый адрес');
}
// Краткое описание статьи: og:description / meta description из <head>.
function pageSummary($html){
 $html=substr($html,0,300000);
 foreach(['og:description','description','twitter:description'] as $n){
  if(preg_match_all('~<meta\b[^>]*>~i',$html,$tags)){foreach($tags[0] as $tag){
   if(!preg_match('~(?:property|name)\s*=\s*["\']'.preg_quote($n,'~').'["\']~i',$tag))continue;
   if(!preg_match('~content\s*=\s*(["\'])(.*?)\1~is',$tag,$c))continue;
   $t=html_entity_decode(strip_tags($c[2]),ENT_QUOTES|ENT_HTML5,'UTF-8');
   if(!preg_match('//u',$t)&&function_exists('iconv'))$t=@iconv('windows-1251','UTF-8//IGNORE',$t);
   $t=trim(preg_replace('~\s+~u',' ',$t));
   if(strlen($t)>=30){preg_match('~^.{0,300}~us',$t,$m);return $m[0];}
  }}
 }
 return '';
}
function hdr($n){$k='HTTP_'.strtoupper(str_replace('-','_',$n));if(!empty($_SERVER[$k]))return $_SERVER[$k];if(function_exists('getallheaders'))foreach(getallheaders() as $a=>$b)if(strcasecmp($a,$n)===0)return $b;return '';}
// Токен записи лежит в token.php рядом с api.php (создаётся вручную, в архив не входит): <?php return 'длинный-секретный-токен';
function serverToken(){$f=__DIR__.'/token.php';if(!is_file($f))return '';$t=@include $f;return is_string($t)?trim($t):'';}
function clientToken(){$t=trim(hdr('X-SP-Token'));if($t===''&&preg_match('/^Bearer\s+(.+)$/i',hdr('Authorization'),$m))$t=trim($m[1]);return $t;}
function authOk(){$s=serverToken();$c=clientToken();return $s!==''&&$c!==''&&hash_equals($s,$c);}
function needAuth(){$s=serverToken();if($s==='')fail('Токен не задан на сервере: создайте файл token.php',503);if(strlen($s)<12)fail('Токен на сервере слишком короткий (нужно минимум 12 символов)',503);if(!authOk()){usleep(400000);fail('Неверный токен',401);}}
function dataDir(){$d=__DIR__.'/.ss-data';if(!is_dir($d)){@mkdir($d,0700,true);@file_put_contents($d.'/.htaccess',"Require all denied\nDeny from all\n");}return $d;}
$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);$route=$_GET['route']??'';
if(!$route&&preg_match('~/api/(ping|rss|weather|rates|geo|settings|summary)$~',$path,$m))$route=$m[1];
try{
 switch($route){
 case 'ping':output(['ok'=>true,'time'=>round(microtime(true)*1000),'php'=>PHP_VERSION,'curl'=>function_exists('curl_init'),'cacheWritable'=>is_writable(__DIR__),'kv'=>false,'tokenSet'=>serverToken()!=='','auth'=>authOk()]);
 case 'settings':
  needAuth();$f=dataDir().'/settings.json';
  if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){$s=is_file($f)?@file_get_contents($f):false;if($s===false||$s==='')output(['ok'=>true,'empty'=>true]);output($s);}
  $raw=file_get_contents('php://input',false,null,0,1000001);if($raw===false||strlen($raw)>1000000)fail('Слишком большой файл настроек',413);
  $j=json_decode($raw,true);if(!is_array($j)||!isset($j['blocks'])||!is_array($j['blocks']))fail('Некорректные настройки',400);
  $j['updated']=(int)round(microtime(true)*1000);$tmp=$f.'.tmp';
  if(@file_put_contents($tmp,json_encode($j,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX)===false||!@rename($tmp,$f))fail('Не удалось записать файл настроек',500);
  output(['ok'=>true,'updated'=>$j['updated']]);
 case 'summary':
  $url=preg_replace('~^http://~i','https://',trim($_GET['url']??''));try{safeHttps($url);}catch(Throwable $e){fail($e->getMessage(),400);}
  output(cache('sum:'.$url,259200,function()use($url){$t=pageSummary(remote($url,300000,true));if($t==='')throw new Exception('Описание не найдено');return ['ok'=>true,'text'=>$t];}));
 case 'geo':output(city(substr(trim($_GET['city']??'Москва'),0,120)));
 case 'weather':
  $name=trim($_GET['city']??'Москва');if(!$name)$name='Москва';$name=substr($name,0,120);$days=max(0,min(5,(int)($_GET['days']??3)));
  output(cache('weather:'.$name.':'.$days,1800,function()use($name,$days){$c=city($name);$q=['latitude'=>$c['latitude'],'longitude'=>$c['longitude'],'current'=>'temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m','wind_speed_unit'=>'ms','timezone'=>'auto'];if($days){$q['daily']='weather_code,temperature_2m_max,temperature_2m_min';$q['forecast_days']=$days;}$j=jsonRemote('https://api.open-meteo.com/v1/forecast?'.http_build_query($q));$w=$j['current']??[];if(!isset($w['temperature_2m']))throw new Exception('Нет данных погоды');$daily=[];foreach(($j['daily']['time']??[]) as $i=>$date)$daily[]=['date'=>$date,'min'=>$j['daily']['temperature_2m_min'][$i],'max'=>$j['daily']['temperature_2m_max'][$i],'code'=>$j['daily']['weather_code'][$i]];return ['ok'=>true,'source'=>'open-meteo','city'=>$c['name'],'tz'=>$j['timezone']??'','time'=>$w['time']??'','temp'=>$w['temperature_2m'],'feels'=>$w['apparent_temperature']??0,'humidity'=>$w['relative_humidity_2m']??0,'wind'=>$w['wind_speed_10m']??0,'code'=>$w['weather_code']??0,'daily'=>$daily];}));
 case 'rates':
  $codes=array_slice(array_unique(array_filter(explode(',',strtoupper($_GET['codes']??'USD,EUR,CNY')),function($x){return preg_match('/^[A-Z]{3}$/',$x)&&$x!=='RUB';})),0,8);
  output(cache('rates:'.implode(',',$codes),3600,function()use($codes){$j=jsonRemote('https://www.cbr-xml-daily.ru/daily_json.js');$items=[];foreach($codes as $code){$v=$j['Valute'][$code]??null;if($v&&$v['Nominal'])$items[]=['code'=>$code,'name'=>$v['Name'],'nominal'=>$v['Nominal'],'value'=>$v['Value']/$v['Nominal'],'prev'=>$v['Previous']/$v['Nominal']];}if(!$items)throw new Exception('Нет курсов');return ['ok'=>true,'source'=>'cbr','date'=>$j['Date']??'','items'=>$items];}));
 case 'rss':
  $url=$_GET['url']??'';$p=parse_url($url);if(!$p||!in_array(strtolower($p['scheme']??''),['https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['port']))fail('Недопустимый RSS URL',400);
  $host=strtolower($p['host']);if(strlen($url)>1500||strlen($host)>250||$host==='localhost'||filter_var($host,FILTER_VALIDATE_IP)||!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/',$host))fail('Недопустимый хост',400);
  // DNS and IP validation blocks local/private targets; redirects disabled.
  $ips=@gethostbynamel($host);if(!$ips)fail('DNS RSS-источника недоступен');foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))fail('Запрещённый адрес',400);
  $data=cache('rss:'.$url,1800,function()use($url){$body=remote($url,6000000,true);if(!preg_match('/<(rss|feed|rdf:RDF)\b/i',substr($body,0,2500)))throw new Exception('Источник не вернул RSS/Atom');return ['body'=>trimFeed($body),'time'=>time()];});
  header('X-SP-Time: '.(($data['time']??time())*1000));output($data['body'],200,'application/xml; charset=utf-8');
 default:fail('Маршрут не найден',404);
 }
}catch(Throwable $e){fail($e->getMessage());}
