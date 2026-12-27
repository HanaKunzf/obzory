<?php
declare(strict_types=1);
// Only the named public meteorological data products can be fetched.
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/octet-stream');
function failRequest(int $status): void { http_response_code($status); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') failRequest(405);
$root = 'https://opendata.chmi.cz/meteorology/';
$cap = 'https://data-provider.chmi.cz/api/cap/data/all/cap-all-cr';
$metar = 'https://aviationweather.gov/api/data/metar?ids=LKPR,LKKB,LKVO,LKPO&format=json';
$url = $_GET['url'] ?? '';
$file = $_GET['file'] ?? '';
if (!is_string($url) || !is_string($file) || strlen($url.$file)>320) failRequest(400);
$ttl=120;
$stationMap=false;
$newSnow=false;
if ($file!=='') {
 if (!preg_match('~^(?:historical_csv/data/(?:daily|phenomena|10min|1hour)/(?:[a-z_]+/)?(?:20[0-9]{2}/)?(?:10m|1h|dly|ph)-0-[0-9]{1,6}-0-[0-9]{3,15}(?:-[a-zA-Z0-9_-]{1,28})?\.csv|(?:now/data|recent/data/(?:daily|phenomena|10min|1hour)(?:/[0-9]{2})?)/(?:10m|1h|dly|ph)-0-[0-9]{1,6}-0-[0-9]{3,15}-[0-9]{6,8}\.json)$~D',$file)) failRequest(400);
 $url=$root.'climate/'.$file;
 $ttl=strpos($file,'historical')===0?86400:300;
} elseif ($url==='https://produkty.chmi.cz/webkamery/input_data/webcams.json') {
 $ttl=3600;
} elseif ($url==='https://data-provider.chmi.cz/api/data/rizika/houby') {
 $ttl=1800;
} elseif ($url==='https://produkty.chmi.cz/webkamery/camAge.php') {
 $ttl=60;
} elseif (preg_match('~^https://data-provider\.chmi\.cz/api/data/map/klima/(?:(?:maxmin/(?:TMA|TMI|Fmax)|dly/(?:SRA|SCEdif))/20[0-9]{6}0000|10m/SSV10M/20[0-9]{6}(?:[01][0-9]|2[0-3])[0-5]0)$~D',$url)) {
 $stationMap=true;
 $ttl=str_contains($url,'/dly/')?1800:300;
} elseif (preg_match('~^https://opendata\.chmi\.cz/meteorology/climate/recent/data/daily/(?:[01][0-9]/)?dly-0-(?:20000-0-(?:11787|11457|11643|11669|11683|11464|11423|11766)|203-0-(?:11735|11420|11602|11733))-20[0-9]{2}(?:0[1-9]|1[0-2])\.json$~D',$url)) {
 // Selected daily series for new snow. Keep the existing file= history requests separate.
 $newSnow=true;
 $ttl=3600;
} elseif (preg_match('~^https://swim\.chmi\.cz/api\.php\?action=get&format=txt&file=(?:LK(?:BC|CR|CS|CV|KB|KU|KV|LN|MT|NA|PD|PJ|PR|TB|TH)_METAR|LK(?:CS|KV|MT|PR|TB)_TAF|LKAA_SIGMET|FRCZ40_LKPW|FRCZ60_LKPW)\.txt$~D',$url)) {
 $ttl=120;
} elseif ($url!==$cap && $url!==$metar) {
 if (strpos($url,$root)!==0) failRequest(400);
 $path=substr($url,strlen($root));
 $allowed=[
 '~^weather/radar/composite/maxz/png_masked/(?:pacz2gmaps3\.z_max3d\.[0-9]{8}\.[0-9]{4}\.0\.png)?$~D',
 '~^weather/radar/composite/fct_maxz/png_masked/(?:pacz2gmaps3\.fct_z_max\.[0-9]{8}\.[0-9]{4}\.ft60s10\.tar)?$~D',
 '~^weather/alerts/cap/(?:alert_cap_50_[0-9]{6}\.xml)?$~D',
 '~^weather/radiosounding/(Praha|Prostejov)/recent/ascent/(?:[0-9]{8}_\1_ascent_[0-9]{6}\.csv)?$~D',
 '~^climate/now/data/10m-0-[0-9]{1,6}-0-[0-9]{3,15}-[0-9]{8}\.json$~D'
 ];
 $ok=false;
 foreach ($allowed as $pattern) if (preg_match($pattern,$path)) $ok=true;
 if (!$ok) failRequest(400);
 if (preg_match('~\.(png|tar|csv)$~D',$path)) $ttl=3600;
}
if (!function_exists('curl_init')) failRequest(503);
$folder=sys_get_temp_dir().'/obzory-'.substr(hash('sha256',__DIR__),0,24);
$useCache=($file==='' && (is_dir($folder)||@mkdir($folder,0700)) && is_writable($folder));
$cache=$folder.'/'.hash('sha256',$url);
if ($useCache && is_file($cache) && ($age=time()-filemtime($cache))<$ttl) {
 header('X-Obzory-Loaded: '.filemtime($cache));header('Cache-Control: public, max-age='.max(0,$ttl-$age));readfile($cache);exit;
}
$tmp=fopen('php://temp/maxmemory:2097152','w+b');
$max=$file!==''?48*1024*1024:8*1024*1024;
$ch=curl_init($url);
curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>6,CURLOPT_TIMEOUT=>$file!==''?45:16,
 CURLOPT_USERAGENT=>'Obzor/1.0 (https://obzory.webdesignlab.cz/)',CURLOPT_ENCODING=>'',
 CURLOPT_WRITEFUNCTION=>static function($ch,$bytes)use($tmp,$max){return ftell($tmp)+strlen($bytes)>$max?0:fwrite($tmp,$bytes); }]);
$ok=curl_exec($ch);
$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
if ($stationMap && $ok && $status===204) { header('Cache-Control: public, max-age=120'); http_response_code(204); exit; }
if (!$ok || $status!==200 || !ftell($tmp)) failRequest($status===404?404:502);
rewind($tmp);
if ($newSnow) {
 $values=json_decode(stream_get_contents($tmp),true)['data']['data']['values']??null;
 if (!is_array($values)) failRequest(502);
 $rows=array_values(array_filter($values,static fn($r)=>is_array($r)&&($r[1]??'')==='SNO'));
 $payload=json_encode(['data'=>['data'=>['values'=>$rows]]]);
 if ($payload===false || !ftruncate($tmp,0)) failRequest(502);
 rewind($tmp);
 if (fwrite($tmp,$payload)!==strlen($payload)) failRequest(502);
 rewind($tmp);
}
if ($useCache) {
 $path=@tempnam($folder,'wx');
 if ($path!==false) {
  if (@file_put_contents($path,$tmp)!==false) @rename($path,$cache);
  if (is_file($path)) @unlink($path);
  rewind($tmp);
 }
 if (random_int(1,30)===1) foreach (glob($folder.'/*')?:[] as $old) if (is_file($old)&&filemtime($old)<time()-7200) @unlink($old);
}
// Time of the real download from the source. A cached reply keeps the original one.
header('X-Obzory-Loaded: '.time());
header('Cache-Control: public, max-age='.$ttl);
fpassthru($tmp);
