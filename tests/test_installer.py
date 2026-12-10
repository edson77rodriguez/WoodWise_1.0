import hashlib
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest

PATCH=pathlib.Path(__file__).resolve().parents[1]
INSTALL=PATCH/'scripts/instalar_v0133.py'
OLD_BLADE = """@extends('layouts.uav')
@section('title','SIGMAD · V0.13.1')
@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-editor.css') }}">
@endpush
@section('content')
<div id="me-app">
<button id="me-sector-toggle">Sectores</button>
<div id="me-map-wrap"><div id="me-map"></div></div>
<div id="me-selected-panel"><button id="me-save">Guardar</button></div>
<section id="me-sd-panel">Ciencia</section>
</div>
<script>window.SIGMAD_MASTER_EDITOR_CONFIG = @json($config);</script>
<script src="{{ asset('sigmad-master-editor-assets/master-editor.js') }}" defer></script>
@endsection
"""

class Installer(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup)
  self.root=pathlib.Path(self.t.name)
  (self.root/'artisan').write_text('<?php // test')
  self.file=self.root/'resources/views/campo/master-editor.blade.php'
  self.file.parent.mkdir(parents=True)
  content=OLD_BLADE
  self.file.write_text(content)
  self.original=content
 def execute(self,*args):
  return subprocess.run([sys.executable,str(INSTALL),'--project',str(self.root),*args],capture_output=True,text=True)
 def test_guard_apply_rollback_and_idempotent(self):
  res=self.execute('--check');self.assertEqual(res.returncode,0,res.stderr)
  self.assertEqual(self.file.read_text(),self.original)
  out=self.execute('--apply');self.assertEqual(out.returncode,0,out.stderr)
  now=self.file.read_text()
  self.assertEqual(now.count('master-premium.css'),1)
  self.assertEqual(now.count('master-premium.js'),1)
  self.assertIn('SIGMAD_MASTER_EDITOR_CONFIG',now)
  self.assertEqual(self.execute('--apply').returncode,2)
  files=list((self.root/'storage/app/private/sigmad_backups/premium_v0133').rglob('master-editor.blade.php'))
  self.assertEqual(len(files),1)
  self.assertEqual(files[0].read_text(),self.original)
  self.assertEqual(self.execute('--rollback',str(files[0])).returncode,0)
  self.assertEqual(self.file.read_text(),self.original)
 def test_guard_rejects_wrong_version(self):
  self.file.write_text(self.original.replace('V0.13.1','V0.13.0'))
  self.assertEqual(self.execute('--check').returncode,2)
  self.assertFalse((self.root/'public').exists())
 def test_guard_rejects_other_existing_assets(self):
  p=self.root/'public/sigmad-master-editor-assets/master-premium.css';p.parent.mkdir(parents=True)
  p.write_text('CUSTOM')
  self.assertEqual(self.execute('--check').returncode,2)
  self.assertEqual(p.read_text(),'CUSTOM')

if __name__=='__main__':unittest.main(verbosity=2)
