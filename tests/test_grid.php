<?php
// Ejecutable con `php tests/test_grid.php`. No requiere conexión a Laravel ni DB.
declare(strict_types=1);
require __DIR__.'/../app/Support/Sigmad/ReviewSectorContext.php';
use App\Support\Sigmad\ReviewSectorContext as Ctx;
$extent = [380704.91824, 2127368.92058, 380885.48548, 2127670.01207];
$grid = ['extent'=>$extent,'rows'=>13,'columns'=>8];
$ids=[];$total=0;
for($r=0;$r<13;$r++)for($c=0;$c<8;$c++){
    $s=Ctx::sectorAt($grid,$r,$c);
    assert(!isset($ids[$s['id']])); $ids[$s['id']]=true;
    [$x1,$y1,$x2,$y2]=$s['bounds'];
    assert($x1>=$extent[0]&&$x2<=$extent[2]&&$y1>=$extent[1]&&$y2<=$extent[3]);
    assert($x2>$x1&&$y2>$y1);
    $total+=($x2-$x1)*($y2-$y1);
}
$expected=($extent[2]-$extent[0])*($extent[3]-$extent[1]);
if(count($ids)!==104 || abs($total-$expected)>0.001)throw new RuntimeException('Cuadrícula incompleta o área perdida.');
if(Ctx::sectorAt($grid,0,0)['id']!=='S-R000-C000')throw new RuntimeException('Identificador incorrecto.');
try{Ctx::sectorAt($grid,13,0);throw new RuntimeException('No rechazó sector fuera de rango.');}
catch(InvalidArgumentException $e){}
echo "OK: 104 sectores, sin huecos por área, límites válidos y rangos controlados.\n";
