<?php
$NS=getenv("NS");
spl_autoload_register(function($c) use ($NS){ if(str_starts_with($c,'OCA\\'.$NS.'\\')){ $f=getcwd().'/lib/'.str_replace('\\','/',substr($c,strlen("OCA\\".$NS."\\"))).'.php'; if(is_file($f)) require $f; }});
$r = require getcwd().'/appinfo/routes.php';
$out=[];
foreach(['routes','ocs'] as $k) foreach(($r[$k]??[]) as $x){ $out[]=['kind'=>$k,'name'=>$x['name'],'url'=>$x['url'],'verb'=>$x['verb']??'GET','req'=>$x['requirements']??null,'defaults'=>$x['defaults']??null]; }
foreach(($r['resources']??[]) as $n=>$x){ $out[]=['kind'=>'resource','name'=>$n,'url'=>$x['url']]; }
echo json_encode($out,JSON_PRETTY_PRINT);
