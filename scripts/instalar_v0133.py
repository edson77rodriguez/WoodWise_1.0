#!/usr/bin/env python3
"""Instalación conservadora de UX Premium V0.13.3.

Ejecutar en raíz Laravel desde SSH:
  python3 SIGMAD_V0133_PREMIUM_PATCH/scripts/instalar_v0133.py --project . --check
  python3 SIGMAD_V0133_PREMIUM_PATCH/scripts/instalar_v0133.py --project . --apply

No actualiza controladores, geometrías, modelos o datos. Siempre deja backup antes.
"""
import argparse
import hashlib
import pathlib
import re
import shutil
import sys
from datetime import datetime,timezone

SCRIPT=pathlib.Path(__file__).resolve()
ROOT=SCRIPT.parents[1]
VIEW='resources/views/campo/master-editor.blade.php'
ASSETS={
  'public/sigmad-master-editor-assets/master-premium.css',
  'public/sigmad-master-editor-assets/master-premium.js',
}
CSS='<link rel="stylesheet" href="{{ asset(\'sigmad-master-editor-assets/master-premium.css\') }}?v=0133">'
JS='<script src="{{ asset(\'sigmad-master-editor-assets/master-premium.js\') }}?v=0133" defer></script>'
MARKERS=['id="me-app"','id="me-map-wrap"','id="me-save"',
         'id="me-selected-panel"','id="me-sector-toggle"',
         'id="me-sd-panel"','SIGMAD_MASTER_EDITOR_CONFIG']

class Refuse(Exception):pass

def proposed(view:str):
    if CSS in view or JS in view or 'master-premium.css' in view or 'master-premium.js' in view:
        raise Refuse('La vista ya contiene referencias Premium; no se instalará por segunda vez.')
    missing=[x for x in MARKERS if x not in view]
    if missing:raise Refuse('La vista no es V0.13.1 compatible; faltan '+', '.join(missing))
    if 'V0.13.1' not in view:raise Refuse('Se requiere vista maestra V0.13.1. No instalar sobre versiones previas sin fusionar.')
    m=re.search(r'(@push\([\'\"]styles[\'\"]\)[\s\S]*?)(@endpush)',view)
    if not m:raise Refuse('No encuentro un único bloque @push(styles).')
    if len(re.findall(r'@push\([\'\"]styles[\'\"]\)',view)) != 1:
        raise Refuse('Múltiples @push(styles); realizar integración manual.')
    view=view[:m.start(2)]+CSS+'\n'+view[m.start(2):]
    # Se carga después de todos los scripts funcionales, nunca antes de OpenLayers.
    last=view.rfind('@endsection')
    if last==-1:raise Refuse('Vista sin @endsection final.')
    view=view[:last]+JS+'\n'+view[last:]
    return view

def install(args):
    target=pathlib.Path(args.project).resolve()
    view=target/VIEW
    if not (target/'artisan').is_file():raise Refuse('No encuentro artisan: ejecuta desde woodwise_src o usa --project.')
    if not view.is_file():raise Refuse('No existe '+str(view))
    old=view.read_text(encoding='utf-8-sig')
    if args.rollback:
        backup=pathlib.Path(args.rollback).resolve()
        safe_root=target/'storage/app/private/sigmad_backups/premium_v0133'
        if safe_root not in backup.parents:raise Refuse('Por seguridad, el backup debe encontrarse dentro de '+str(safe_root))
        if backup.name!='master-editor.blade.php' or not backup.is_file():raise Refuse('Archivo de respaldo inválido.')
        if not (CSS in old and JS in old):raise Refuse('La vista instalada no contiene ambas referencias Premium. No sobreescribir.')
        restored=backup.read_text(encoding='utf-8')
        if CSS in restored or JS in restored:raise Refuse('El respaldo ya contiene Premium, no es una reversión segura.')
        view.write_text(restored,encoding='utf-8')
        print('VISTA RESTAURADA. Ejecuta php artisan view:clear. Los archivos CSS/JS sobrantes son inertes.')
        return
    new=proposed(old)
    for path in ASSETS:
        if not (ROOT/path).is_file():raise Refuse('Falta en ZIP '+path)
        if (target/path).exists():raise Refuse('Ya existe '+path+'; evitar sobreescrituras.')
    if args.check:
        print('COMPATIBLE: vista V0.13.1 reconocida. No se modificó nada. Los archivos científicos y controladores permanecerán intactos.')
        print('SHA256 BLADE ACTUAL:',hashlib.sha256(old.encode('utf-8')).hexdigest())
        return
    if not args.apply:raise Refuse('Elige --check o --apply (no se hacen modificaciones por defecto).')
    name=datetime.now(timezone.utc).strftime('%Y%m%d_%H%M%S_%f')
    backup=target/'storage/app/private/sigmad_backups/premium_v0133'/name/'master-editor.blade.php'
    backup.parent.mkdir(parents=True,exist_ok=False)
    backup.write_text(old,encoding='utf-8')
    created=[]
    try:
        for path in ASSETS:
            dest=target/path;dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copyfile(ROOT/path,dest);created.append(dest)
        temp=view.with_name(view.name+'.premium-v0133.tmp')
        temp.write_text(new,encoding='utf-8')
        temp.replace(view)
    except Exception:
        for f in created:f.unlink(missing_ok=True)
        # Recuperar vista si falló en pleno reemplazo.
        if CSS in view.read_text(encoding='utf-8'):
            view.write_text(old,encoding='utf-8')
        raise
    print('ACTUALIZACIÓN UX APLICADA; no se han cambiado archivos de datos, backend ni modelos.')
    print('RESPALDO REVERSIBLE:',backup)
    print('EJECUTA: php artisan view:clear')
    print('ACTUALIZA NAVEGADOR: Ctrl + F5; verifica pestañas, pincel, mapa grande, guardado.')

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--project',default='.',help='Carpeta raíz Laravel con artisan')
    group=p.add_mutually_exclusive_group()
    group.add_argument('--check',action='store_true',help='Auditar sin cambios')
    group.add_argument('--apply',action='store_true',help='Instalar tras crear backup')
    group.add_argument('--rollback',metavar='RUTA_RESPALDO',help='Restaurar el Blade del respaldo exacto')
    opts=p.parse_args()
    try:install(opts)
    except (Refuse,OSError,UnicodeError) as e:print('INSTALACIÓN BLOQUEADA:',e,file=sys.stderr);sys.exit(2)
