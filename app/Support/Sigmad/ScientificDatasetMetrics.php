<?php

declare(strict_types=1);

namespace App\Support\Sigmad;

/**
 * SIGMAD V0.13.1 — métricas DESCRIPTIVAS de copas en GeoJSON WGS84.
 * Aproximación de plano tangente con escala elipsoidal WGS84 por latitud;
 * NO sustituye análisis geodésico riguroso, validación humana ni estimación de error.
 */
final class ScientificDatasetMetrics
{
    /**
     * @return array{area_m2:?float,perimeter_m:?float,diameter_eq_m:?float,circularity:?float,method:string,issue:?string}
     */
    public static function crown(?array $geometry): array
    {
        $empty = [
            'area_m2' => null, 'perimeter_m' => null,
            'diameter_eq_m' => null, 'circularity' => null,
            'method' => 'wgs84_local_tangent_approx_v1', 'issue' => 'geometry_missing_or_invalid',
        ];
        if (!$geometry || !is_array($geometry['coordinates'] ?? null)) return $empty;
        $type = (string) ($geometry['type'] ?? '');
        $polygons = $type === 'Polygon' ? [$geometry['coordinates']] :
            ($type === 'MultiPolygon' ? $geometry['coordinates'] : []);
        if (count($polygons) < 1 || count($polygons) > 500) return $empty;
        $areaTotal = 0.0; $perimeterTotal = 0.0; $verticesTotal = 0;
        foreach ($polygons as $rings) {
            if (!is_array($rings) || count($rings) < 1 || count($rings) > 100) return $empty;
            $outerArea = null; $holes = 0.0;
            foreach ($rings as $index => $ring) {
                if (!is_array($ring) || count($ring) < 4 || count($ring) > 12000) return $empty;
                $verticesTotal += count($ring);
                if ($verticesTotal > 40000) return $empty;
                $count = count($ring); $coords = []; $latSum = 0.0;
                foreach ($ring as $point) {
                    if (!is_array($point) || count($point) < 2 ||
                        !is_numeric($point[0]) || !is_numeric($point[1])) return $empty;
                    $lon = (float) $point[0]; $lat = (float) $point[1];
                    if (!is_finite($lon) || !is_finite($lat) || abs($lon) > 180 || abs($lat) > 85) return $empty;
                    $coords[] = [$lon, $lat];
                    $latSum += $lat;
                }
                if (abs($coords[0][0] - $coords[$count - 1][0]) > 1e-9 ||
                    abs($coords[0][1] - $coords[$count - 1][1]) > 1e-9) return $empty;
                // Coordenadas planas locales centradas en el primer vértice.
                $lat0 = $latSum / $count;
                $rad = M_PI / 180.0;
                $metresLat = 111132.92 - 559.82 * cos(2 * $lat0 * $rad) +
                    1.175 * cos(4 * $lat0 * $rad) - 0.0023 * cos(6 * $lat0 * $rad);
                $metresLon = 111412.84 * cos($lat0 * $rad) -
                    93.5 * cos(3 * $lat0 * $rad) + 0.118 * cos(5 * $lat0 * $rad);
                $originLon = $coords[0][0]; $originLat = $coords[0][1];
                $xy=[];
                foreach ($coords as [$lon, $lat]) {
                    // Copas forestales, no geometrías que atraviesan 180°.
                    if (abs($lon - $originLon) > 0.02 || abs($lat - $originLat) > 0.02) return $empty;
                    $xy[] = [($lon - $originLon) * $metresLon, ($lat - $originLat) * $metresLat];
                }
                $twiceArea = 0.0; $perimeter = 0.0;
                for ($i=0; $i < $count-1; $i++) {
                    $a=$xy[$i]; $b=$xy[$i+1];
                    $twiceArea += $a[0] * $b[1] - $b[0] * $a[1];
                    $perimeter += hypot($b[0]-$a[0], $b[1]-$a[1]);
                }
                $area = abs($twiceArea) / 2.0;
                if ($area <= 0.00001 || !is_finite($perimeter)) return $empty;
                if ($index === 0) $outerArea = $area;
                else $holes += $area;
                $perimeterTotal += $perimeter;
            }
            if ($outerArea === null || $outerArea <= $holes) return $empty;
            $areaTotal += $outerArea-$holes;
        }
        if ($areaTotal <= 0 || $perimeterTotal <= 0) return $empty;
        return [
            'area_m2' => round($areaTotal, 4),
            'perimeter_m' => round($perimeterTotal, 4),
            'diameter_eq_m' => round(sqrt(4 * $areaTotal / M_PI), 4),
            'circularity' => round(4 * M_PI * $areaTotal / ($perimeterTotal * $perimeterTotal), 5),
            'method' => 'wgs84_local_tangent_approx_v1', 'issue' => null,
        ];
    }

    /**
     * El área de campo es una aproximación elíptica desde radios N,S,E,O.
     * NO es verdad de terreno poligonal ni medida de precisión de IA.
     * @return array{diameter_ns_m:?float,diameter_eo_m:?float,field_ellipse_area_m2:?float,area_ratio_uav_field:?float,area_rel_difference_pct:?float}
     */
    public static function compareField(array $row, ?float $uavArea): array
    {
        $out = ['diameter_ns_m'=>null,'diameter_eo_m'=>null,
            'field_ellipse_area_m2'=>null,'area_ratio_uav_field'=>null,
            'area_rel_difference_pct'=>null];
        foreach (['r_n_m','r_s_m','r_e_m','r_o_m'] as $k) {
            if (!is_numeric($row[$k] ?? null) || !is_finite((float)$row[$k]) || (float)$row[$k] < 0) return $out;
        }
        $ns=(float)$row['r_n_m']+(float)$row['r_s_m'];
        $eo=(float)$row['r_e_m']+(float)$row['r_o_m'];
        if ($ns <= 0 || $eo <= 0) return $out;
        $fieldArea=M_PI*$ns*$eo/4.0;
        $out['diameter_ns_m']=round($ns,4);
        $out['diameter_eo_m']=round($eo,4);
        $out['field_ellipse_area_m2']=round($fieldArea,4);
        if ($uavArea !== null && $uavArea > 0 && $fieldArea > 0) {
            $out['area_ratio_uav_field']=round($uavArea/$fieldArea,5);
            $out['area_rel_difference_pct']=round(100*($uavArea-$fieldArea)/$fieldArea,3);
        }
        return $out;
    }
}
