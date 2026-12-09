<?php
require __DIR__.'/../../app/Support/Sigmad/SplitPolygonCut.php';
use App\Support\Sigmad\SplitPolygonCut;
function check(bool $c,string $what): void { if(!$c)throw new RuntimeException('FALLO: '.$what);echo 'OK: '.$what.PHP_EOL; }
$polygon=['type'=>'Polygon','coordinates'=>[[[0,0],[10,0],[10,10],[0,10],[0,0]]]];
$cut=[[-2,5],[12,5]];
$o=SplitPolygonCut::split($polygon,$cut,false);
check(abs($o['parent_area_m2']-100)<1e-8,'área padre 100');
check(abs(array_sum($o['child_areas_m2'])-100)<1e-8,'conservación del área');
check(count($o['geometries'])===2,'dos hijas');
$geo=['type'=>'Polygon','coordinates'=>[[[-100,19],[-99.9999,19],[-99.9999,19.0001],[-100,19.0001],[-100,19]]]];
$g=SplitPolygonCut::split($geo,[[-100.00001,19.00005],[-99.99989,19.00005]],true);
check($g['relative_area_error']<0.001,'coordenadas geográficas');
$bad=[['type'=>'Polygon','coordinates'=>[$polygon['coordinates'][0],$polygon['coordinates'][0]]],$polygon];
try {SplitPolygonCut::split($bad[0],$cut,false);throw new RuntimeException('No rechazó huecos');}catch(InvalidArgumentException $e){echo 'OK: huecos rechazados'.PHP_EOL;}
try {SplitPolygonCut::split($polygon,[[-2,20],[12,20]],false);throw new RuntimeException('No rechazó corte exterior');}catch(InvalidArgumentException $e){echo 'OK: corte exterior rechazado'.PHP_EOL;}
try {SplitPolygonCut::split($polygon,[[0,0],[10,10]],false);throw new RuntimeException('No rechazó tangencia');}catch(InvalidArgumentException $e){echo 'OK: corte ambiguo rechazado'.PHP_EOL;}

$concave=['type'=>'Polygon','coordinates'=>[[[0,0],[6,0],[6,1],[2,1],[2,4],[6,4],[6,5],[0,5],[0,0]]]];
$co=SplitPolygonCut::split($concave,[[-1,2],[3,2]],false);
check($co['crossings']===2 && $co['relative_area_error']<0.001,'corte cóncavo de dos intersecciones');
try {SplitPolygonCut::split($concave,[[4,-1],[4,6]],false);throw new RuntimeException('No rechazó cuatro cruces');}catch(InvalidArgumentException $e){echo 'OK: cóncavo con cuatro cruces rechazado'.PHP_EOL;}
$bowtie=['type'=>'Polygon','coordinates'=>[[[0,0],[5,5],[5,0],[0,5],[0,0]]]];
try {SplitPolygonCut::split($bowtie,[[-1,3],[6,3]],false);throw new RuntimeException('No rechazó anillo autointersectado');}catch(InvalidArgumentException $e){echo 'OK: autocruce rechazado'.PHP_EOL;}
