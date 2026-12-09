<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/app/Support/Sigmad/GeometryReviewGate.php';
use App\Support\Sigmad\GeometryReviewGate;
function test(string $name, bool $ok):void {if(!$ok){fwrite(STDERR,"FALLÓ: $name\n");exit(1);}echo "OK: $name\n";}
$good=['type'=>'Feature','geometry'=>['type'=>'Polygon','coordinates'=>[[
    [-100.13470,19.23770],[-100.13460,19.23770],[-100.13460,19.23780],[-100.13470,19.23780],[-100.13470,19.23770]
]]],'properties'=>['annotation_uuid'=>'OBJ_TEST','review_status'=>'edited','species'=>'PL','visibility'=>'F','boundary_confidence'=>'alta','master_training_approved'=>false]];
test('Polígono válido + metadatos + versión', GeometryReviewGate::reasons($good,1)===[]);
test('Requiere versión guardada',count(GeometryReviewGate::reasons($good,0))>0);
$hole=$good;$hole['geometry']['coordinates'][]=[[-100.13465,19.23773],[-100.13464,19.23773],[-100.13465,19.23773]];
test('Bloquea huecos y multipartes',count(GeometryReviewGate::reasons($hole,1))>0);
$bow=$good;$bow['geometry']['coordinates']=[[[-100.13470,19.23770],[-100.13460,19.23780],[-100.13470,19.23780],[-100.13460,19.23770],[-100.13470,19.23770]]];
test('Bloquea autointersección',str_contains(implode(' ',GeometryReviewGate::reasons($bow,1)),'autointersección'));
$split=$good;$split['properties']['master_split_requires_validation']=true;
test('Bloquea hija provisional',count(GeometryReviewGate::reasons($split,1))>0);
$bad=$good;$bad['properties']['species']='ND';
test('Bloquea especie no determinada',count(GeometryReviewGate::reasons($bad,1))>0);
$pending=$good;$pending['properties']['review_status']='pending';
test('Permite geometría sin retoque pero revisada y documentada',GeometryReviewGate::reasons($pending,1)===[]);
$rejected=$good;$rejected['properties']['review_status']='rejected';
test('Bloquea máscara rechazada',count(GeometryReviewGate::reasons($rejected,1))>0);
$utm=$good;$utm['geometry']['coordinates'][0][0]=[380000,2100000];
test('Bloquea coordenadas UTM no convertidas a WGS84',count(GeometryReviewGate::reasons($utm,1))>0);
