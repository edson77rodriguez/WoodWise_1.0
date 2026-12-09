<?php

declare(strict_types=1);

namespace App\Support\Sigmad;

/**
 * Control CONSERVADOR para la revisión visual de una máscara (no es verdad de campo).
 * Geometría simple sin huecos: rechaza antes de aprobar lo que no podemos auditar
 * topológicamente en PHP puro. Ninguna aprobación otorga permiso de entrenamiento.
 */
final class GeometryReviewGate
{
    /** @return list<string> */
    public static function reasons(array $feature, int $revision): array
    {
        $reasons = [];
        $props = $feature['properties'] ?? [];
        if ($revision < 1) $reasons[] = 'Documenta primero una revisión/guardado de la copa (versión >= 1).';
        if (!is_array($props)) return ['Propiedades no disponibles.'];
        $status = (string) ($props['review_status'] ?? 'pending');
        if (in_array($status, ['rejected', 'superseded', 'split'], true)) {
            $reasons[] = 'Máscara rechazada, archivada o fusión histórica pendiente de resolver.';
        }
        if (!in_array($status, ['pending', 'edited', 'added', 'accepted'], true)) {
            $reasons[] = 'Estado de revisión no verificable.';
        }
        if (!in_array(($props['species'] ?? 'ND'), ['PL','QR'], true)) {
            $reasons[] = 'Identifica PL o QR; la especie sigue siendo una declaración del revisor.';
        }
        if (!in_array(($props['visibility'] ?? 'ND'), ['F','M','D','MD'], true)) {
            $reasons[] = 'Documenta la clase de visibilidad.';
        }
        if (!in_array(($props['boundary_confidence'] ?? 'ND'), ['alta','media'], true)) {
            $reasons[] = 'Revisa el borde: se requiere confianza alta o media documentada.';
        }
        if (!empty($props['master_split_requires_validation'])) {
            $reasons[] = 'Hija de división aún sin reconciliación independiente; no puede aprobarse por este flujo.';
        }
        if (!empty($props['master_split_children'])) {
            $reasons[] = 'La máscara padre tiene hijas: no debe contarse dos veces.';
        }
        if (($props['master_training_approved'] ?? false) === true) {
            $reasons[] = 'Existe una bandera antigua de entrenamiento: requiere auditoría antes de usar este flujo.';
        }

        $geometry = $feature['geometry'] ?? null;
        if (!is_array($geometry) || ($geometry['type'] ?? null) !== 'Polygon'
            || !is_array($geometry['coordinates'] ?? null)
            || count($geometry['coordinates']) !== 1) {
            $reasons[] = 'Solo Polygon de un anillo simple; geometrías multipartes o con huecos requieren revisión especial.';
            return $reasons;
        }
        $ring = $geometry['coordinates'][0];
        $count = count($ring);
        if ($count < 4 || $count > 3500) {
            $reasons[] = 'Se requieren entre 4 y 3500 vértices (incluido el cierre).';
            return $reasons;
        }
        $p = [];
        foreach ($ring as $xy) {
            if (!is_array($xy) || count($xy) < 2 || !is_numeric($xy[0]) || !is_numeric($xy[1])) {
                $reasons[] = 'Vértice no numérico.';
                return $reasons;
            }
            $x = (float) $xy[0]; $y = (float) $xy[1];
            if (!is_finite($x) || !is_finite($y) || abs($x)>180 || abs($y)>90) {
                $reasons[] = 'Coordenadas EPSG:4326 inválidas.';
                return $reasons;
            }
            $p[] = [$x,$y];
        }
        if (abs($p[0][0]-$p[$count-1][0])>1e-10 || abs($p[0][1]-$p[$count-1][1])>1e-10) {
            $reasons[] = 'El anillo no está cerrado.';
            return $reasons;
        }
        $area2 = 0.0;
        for ($i=0;$i<$count-1;$i++) {
            // Coordenadas trasladadas para evitar cancelación catastrófica
            // de productos ~1900 al medir diferencias ~1e-5 grados.
            $ax=$p[$i][0]-$p[0][0];$ay=$p[$i][1]-$p[0][1];
            $bx=$p[$i+1][0]-$p[0][0];$by=$p[$i+1][1]-$p[0][1];
            $area2 += $ax*$by-$bx*$ay;
            if (abs($p[$i][0]-$p[$i+1][0]) < 1e-12 && abs($p[$i][1]-$p[$i+1][1]) < 1e-12) {
                $reasons[] = 'El anillo contiene segmentos de longitud cero.';
                return $reasons;
            }
        }
        if (abs($area2) < 1e-14) {
            $reasons[] = 'El anillo tiene un área muy pequeña o degenerada.';
        }
        // Prueba de intersección por pares no adyacentes en el sistema de coordenadas
        // almacenado. Es un control topológico de pantalla, NO medición de precisión.
        for ($i=0;$i<$count-1;$i++) {
            for ($j=$i+2;$j<$count-1;$j++) {
                if ($i === 0 && $j === $count-2) continue;
                if (self::crosses($p[$i],$p[$i+1],$p[$j],$p[$j+1])) {
                    $reasons[] = 'El contorno presenta autointersección.';
                    return $reasons;
                }
            }
        }
        return $reasons;
    }

    private static function orient(array $a,array $b,array $c): float
    {
        return ($b[0]-$a[0])*($c[1]-$a[1]) - ($b[1]-$a[1])*($c[0]-$a[0]);
    }
    private static function onSegment(array $a,array $b,array $p): bool
    {
        $eps=1e-14;
        return abs(self::orient($a,$b,$p)) <= $eps
            && $p[0]>=min($a[0],$b[0])-$eps && $p[0]<=max($a[0],$b[0])+$eps
            && $p[1]>=min($a[1],$b[1])-$eps && $p[1]<=max($a[1],$b[1])+$eps;
    }
    private static function crosses(array $a,array $b,array $c,array $d): bool
    {
        $o1=self::orient($a,$b,$c);$o2=self::orient($a,$b,$d);
        $o3=self::orient($c,$d,$a);$o4=self::orient($c,$d,$b);
        $eps=1e-14;
        if ((($o1 > $eps && $o2 < -$eps) || ($o1 < -$eps && $o2 > $eps))
            && (($o3 > $eps && $o4 < -$eps) || ($o3 < -$eps && $o4 > $eps))) return true;
        return self::onSegment($a,$b,$c) || self::onSegment($a,$b,$d)
            || self::onSegment($c,$d,$a) || self::onSegment($c,$d,$b);
    }
}
