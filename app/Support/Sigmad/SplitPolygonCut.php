<?php

declare(strict_types=1);

namespace App\Support\Sigmad;

use InvalidArgumentException;

/**
 * Corte topológico deliberadamente restringido:
 * - Polygon de un único anillo exterior, sin huecos ni multipolígonos.
 * - Segmento de corte con EXACTAMENTE 2 intersecciones transversales.
 * - La división se calcula en plano métrico local; no se simplifica la fuente.
 * - NO se interpreta como aprobación de contornos ni de identidad forestal.
 */
final class SplitPolygonCut
{
    public static function split(array $geometry, array $cut, bool $geographic): array
    {
        if (($geometry['type'] ?? '') !== 'Polygon'
            || !is_array($geometry['coordinates'] ?? null)
            || count($geometry['coordinates']) !== 1) {
            throw new InvalidArgumentException('Solo se dividen polígonos simples, sin huecos ni MultiPolygon.');
        }
        $ring = $geometry['coordinates'][0];
        if (!is_array($ring) || count($ring) < 4 || count($ring) > 12000) {
            throw new InvalidArgumentException('Anillo inválido o demasiado complejo.');
        }
        if (count($cut) !== 2 || !is_array($cut[0]) || !is_array($cut[1])) {
            throw new InvalidArgumentException('Se requieren dos puntos para la línea de corte.');
        }
        foreach (array_merge($ring, $cut) as $point) {
            if (!is_array($point) || count($point) < 2
                || !is_numeric($point[0]) || !is_numeric($point[1])
                || !is_finite((float) $point[0]) || !is_finite((float) $point[1])) {
                throw new InvalidArgumentException('Coordenada inválida.');
            }
        }
        $first = $ring[0];
        $last = $ring[count($ring)-1];
        if (abs((float)$first[0]-(float)$last[0]) > 1e-8
            || abs((float)$first[1]-(float)$last[1]) > 1e-8) {
            throw new InvalidArgumentException('El contorno no está cerrado.');
        }

        $lat0 = (float)$first[1];
        if ($geographic && (abs($lat0) > 85 || abs((float)$first[0]) > 180)) {
            throw new InvalidArgumentException('Latitud/longitud no utilizable en un plano local.');
        }
        // Escala local adecuada a copas pequeñas; NO transforma el origen almacenado.
        $scaleX = $geographic ? 111320.0 * cos(deg2rad($lat0)) : 1.0;
        $scaleY = $geographic ? 110574.0 : 1.0;
        $originX = (float)$first[0];
        $originY = (float)$first[1];
        $toLocal = static fn(array $p) => [
            ((float)$p[0] - $originX)*$scaleX,
            ((float)$p[1] - $originY)*$scaleY,
        ];
        $fromLocal = static fn(array $p) => [
            $originX + $p[0]/$scaleX,
            $originY + $p[1]/$scaleY,
        ];
        $open = array_slice($ring,0,-1);
        $points = array_map($toLocal, $open);
        $a = $toLocal($cut[0]);
        $b = $toLocal($cut[1]);
        $dx = $b[0]-$a[0]; $dy = $b[1]-$a[1];
        $length = hypot($dx,$dy);
        if ($length < 0.5 || $length > 200.0) {
            throw new InvalidArgumentException('La línea de corte debe medir entre 0.5 y 200 metros.');
        }
        // Validación conservadora de autocruces del anillo fuente.
        // Evita crear dos polígonos a partir de una máscara ya topológicamente inválida.
        $n = count($points);
        if ($n > 3500) {
            throw new InvalidArgumentException('Máscara con demasiados vértices para división topológica automática. Simplifica/revisa primero.');
        }
        $orientation = static fn(array $a,array $b,array $p): float =>
            ($b[0]-$a[0])*($p[1]-$a[1])-($b[1]-$a[1])*($p[0]-$a[0]);
        for ($i=0; $i<$n; $i++) {
            $p1=$points[$i];$p2=$points[($i+1)%$n];
            if(hypot($p2[0]-$p1[0],$p2[1]-$p1[1])<0.000001) {
                throw new InvalidArgumentException('La máscara contiene vértices consecutivos duplicados.');
            }
            for ($j=$i+2;$j<$n;$j++) {
                if($i===0 && $j===$n-1)continue;
                $q1=$points[$j];$q2=$points[($j+1)%$n];
                if(max($p1[0],$p2[0]) < min($q1[0],$q2[0])-0.000001
                    || max($q1[0],$q2[0]) < min($p1[0],$p2[0])-0.000001
                    || max($p1[1],$p2[1]) < min($q1[1],$q2[1])-0.000001
                    || max($q1[1],$q2[1]) < min($p1[1],$p2[1])-0.000001)continue;
                $o1=$orientation($p1,$p2,$q1);$o2=$orientation($p1,$p2,$q2);
                $o3=$orientation($q1,$q2,$p1);$o4=$orientation($q1,$q2,$p2);
                // Contacto no adyacente o cruce. En caso de duda, no operar.
                if(($o1*$o2<=0 && $o3*$o4<=0)
                    || abs($o1)<1e-8 || abs($o2)<1e-8
                    || abs($o3)<1e-8 || abs($o4)<1e-8) {
                    throw new InvalidArgumentException('Contorno autointersectado o con contacto ambiguo. Corrige la máscara primero.');
                }
            }
        }
        $signed = static fn(array $p): float =>
            ($dx * ($p[1]-$a[1]) - $dy * ($p[0]-$a[0])) / $length;
        $distances = array_map($signed,$points);
        foreach ($distances as $distance) {
            if (abs($distance) < 0.02) {
                throw new InvalidArgumentException('La línea pasa demasiado cerca de un vértice. Desplaza el corte.');
            }
        }

        // Comprueba cruces sobre el SEGMENTO dibujado, no sobre una recta infinita.
        $crosses = 0; $n = count($points);
        for ($i=0; $i<$n; $i++) {
            $j=($i+1)%$n;
            $d1=$distances[$i];$d2=$distances[$j];
            if (($d1>0) === ($d2>0)) continue;
            $t=$d1/($d1-$d2);
            $intersection=[
                $points[$i][0]+$t*($points[$j][0]-$points[$i][0]),
                $points[$i][1]+$t*($points[$j][1]-$points[$i][1]),
            ];
            $along=(($intersection[0]-$a[0])*$dx+($intersection[1]-$a[1])*$dy)/($length*$length);
            if ($along <= 0.00001 || $along >= 0.99999) {
                throw new InvalidArgumentException('La línea debe cruzar completamente la copa.');
            }
            $crosses++;
        }
        if ($crosses !== 2) {
            throw new InvalidArgumentException('La línea debe atravesar el contorno exactamente dos veces. Cruces encontrados: '.$crosses.'.');
        }

        $clip = static function(bool $positive) use ($points,$distances): array {
            $out=[];$count=count($points);
            for($i=0;$i<$count;$i++){
                $j=($i+1)%$count;
                $p=$points[$i];$q=$points[$j];$d1=$distances[$i];$d2=$distances[$j];
                $inside1=$positive ? ($d1>0) : ($d1<0);
                $inside2=$positive ? ($d2>0) : ($d2<0);
                if($inside1) $out[]=$p;
                if($inside1 !== $inside2) {
                    $t=$d1/($d1-$d2);
                    $out[]=[ $p[0]+($q[0]-$p[0])*$t, $p[1]+($q[1]-$p[1])*$t ];
                }
            }
            $clean=[];
            foreach($out as $point) {
                $last=count($clean)?$clean[count($clean)-1]:null;
                if($last === null || hypot($point[0]-$last[0],$point[1]-$last[1]) > 0.000001) $clean[]=$point;
            }
            if(count($clean)>2 && hypot($clean[0][0]-$clean[count($clean)-1][0],$clean[0][1]-$clean[count($clean)-1][1])<0.000001)array_pop($clean);
            if(count($clean)<3) throw new InvalidArgumentException('Una mitad quedó degenerada.');
            $clean[]=$clean[0];
            return $clean;
        };
        $left=$clip(true);$right=$clip(false);
        $area = static function(array $pts): float {
            $sum=0.0;
            for($i=0;$i<count($pts)-1;$i++)$sum+=$pts[$i][0]*$pts[$i+1][1]-$pts[$i+1][0]*$pts[$i][1];
            return abs($sum)/2;
        };
        $parentClosed=$points;$parentClosed[]=$points[0];
        $parentArea=$area($parentClosed);
        $a1=$area($left);$a2=$area($right);
        if($parentArea < 0.4 || $a1 < 0.2 || $a2 < 0.2
            || min($a1,$a2)/$parentArea < 0.01) {
            throw new InvalidArgumentException('La división genera fragmentos demasiado pequeños para revisión.');
        }
        $relativeError=abs(($a1+$a2)-$parentArea)/$parentArea;
        if ($relativeError > 0.001) {
            throw new InvalidArgumentException('La división no conserva el área del polígono.');
        }
        $make = static fn(array $part): array => [
            'type'=>'Polygon',
            'coordinates'=>[array_map($fromLocal,$part)],
        ];
        return [
            'geometries'=>[$make($left),$make($right)],
            'parent_area_m2'=>$parentArea,
            'child_areas_m2'=>[$a1,$a2],
            'relative_area_error'=>$relativeError,
            'crossings'=>$crosses,
            'source_coordinate_space'=>$geographic?'EPSG:4326':'UTM',
        ];
    }
}
