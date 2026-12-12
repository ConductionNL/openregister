<?php
// usage: php routes2.php <appdir> -> JSON routes (no /api/v1 aliases filtering here)
$app=$argv[1];
spl_autoload_register(function($c) use ($app){ $p=explode('\\',$c); if($p[0]!=='OCA') return;
  if(end($p)==='ApiPathAliases'){ eval('namespace '.implode('\\',array_slice($p,0,-1)).'; final class ApiPathAliases { public static function withVersionedAliases(array $r): array { return $r; } }'); return; }
  $cands=[$app.'/lib/'.implode('/',array_slice($p,2)).'.php'];
  if($p[1]==='OpenRegister') $cands[]=(getenv('OR_DIR') ?: dirname($app).'/openregister').'/lib/'.implode('/',array_slice($p,2)).'.php';
  foreach($cands as $f) if(is_file($f)){ require_once $f; return; } });
if (is_file($app.'/vendor/autoload.php')) require $app.'/vendor/autoload.php';
$r=require $app.'/appinfo/routes.php'; $o=[];
foreach(($r['routes']??[]) as $x){$o[]=['name'=>$x['name'],'url'=>'/'.ltrim($x['url'],'/'),'verb'=>$x['verb']??'GET','req'=>$x['requirements']??new stdClass()];}
foreach(($r['ocs']??[]) as $x){$o[]=['name'=>$x['name'],'url'=>'OCS'.$x['url'],'verb'=>$x['verb']??'GET','req'=>$x['requirements']??new stdClass()];}
echo json_encode(array_values(array_filter($o,fn($x)=>true)));
