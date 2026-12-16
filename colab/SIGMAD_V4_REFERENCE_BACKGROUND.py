"""Publish only previously inferred development windows, no model inference."""
import hashlib, io, json, runpy
from pathlib import Path
import numpy as np
import rasterio
from rasterio.windows import Window
from rasterio.warp import calculate_default_transform, reproject, Resampling
from rasterio.transform import array_bounds
from PIL import Image

ROOT=Path('/content/drive/MyDrive/SIGMAD_FINETUNING_V2/20_forest_spatial_intelligence_v4')
JOB='fd16eb1abdba48ceb09475c549445250'
RELEASE='RLS_20261215_231024_592592'
SOURCE='03f9722f33d88a31c24cdec15aeb26e0b4dccbfbffb8e8273aba276f976ae8bb'
REPORT='3e3de2d82ee0343abe15f65b78a2b81a8194499d42f2231c7c5ee7555085f680'
REFERENCE='ba4ef0af759e575d315badb0eaa70ca86585c65cf31ba3f8140e47ee23979b66'
PREFIX=f'analyses/{JOB}/sigmad-v4-review/'
BG=PREFIX+'reference-background-v1/'

def need(ok,msg):
    if not ok: raise RuntimeError(msg)
def sha(p):
    h=hashlib.sha256()
    with Path(p).open('rb') as f:
        for block in iter(lambda:f.read(1024**2),b''): h.update(block)
    return h.hexdigest()
def read(p): return json.loads(Path(p).read_text())
def tile(ds,w,rgb,alpha):
    data=ds.read(rgb,window=w)
    valid=np.all(ds.read_masks(rgb,window=w)>0,axis=0)
    if alpha: valid &= ds.read(alpha,window=w)>0
    data[:,~valid]=0
    a=ds.window_transform(w)
    bounds=rasterio.windows.bounds(w,ds.transform)
    t,width,height=calculate_default_transform(ds.crs,'EPSG:3857',int(w.width),int(w.height),*bounds)
    need(0<width<=2048 and 0<height<=2048,'Unexpected tile size')
    source=np.concatenate([data,(valid.astype('uint8')*255)[None,:,:]])
    dest=np.zeros((4,height,width),dtype='uint8')
    for i in range(4):
        reproject(source[i],dest[i],src_transform=a,src_crs=ds.crs,dst_transform=t,dst_crs='EPSG:3857',resampling=Resampling.nearest)
    dest[:3,dest[3]==0]=0
    buf=io.BytesIO(); Image.fromarray(np.moveaxis(dest,0,-1),'RGBA').save(buf,format='PNG')
    return buf.getvalue(),list(array_bounds(height,width,t)),width,height

def main():
    bridge_path=Path('/content/SIGMAD_V4_CELDA_12B.py')
    need(sha(bridge_path)=='84a9da925997e7c11e073510100520d9292ccd057f73b5b5b944dc431250d22d','12B integrity')
    b=runpy.run_path(str(bridge_path),run_name='sigmad_background_bridge')
    release=ROOT/'11_runtime_releases'/RELEASE
    need(sha(release/'release_manifest.json')==b['RELEASE_SHA'],'Release integrity')
    engine=release/'SIGMAD_V4_CELDA_11A.py'
    need(sha(engine)==b['ENGINE_SHA'],'11A integrity')
    e=runpy.run_path(str(engine),run_name='sigmad_background_scope')
    dev,res,lineage=e['scope']()
    need(lineage==read(release/'release_manifest.json')['protected_lineage'],'Protected scope mismatch')
    job=ROOT/'12_runtime_jobs'/JOB
    j=read(job/'job_status.json'); p=Path(j['report']).resolve()
    need(p.is_relative_to(job.resolve()) and j['job_id']==JOB and j['release_id']==RELEASE and j['report_sha256']==REPORT and sha(p)==REPORT,'Reference report mismatch')
    r=read(p); need(r['mode']=='DEVELOPMENT_SMOKE' and r['source_sha256']==SOURCE and r['upstream']==lineage,'Reference provenance')
    wa=p.parent/'window_audit.json'; need(sha(wa)==r['artifact_hashes']['window_audit.json'],'Window audit integrity')
    windows=read(wa); need(len(windows)==8,'Expected eight development windows')
    path=ROOT/'02_forensic_audit/rasters/reference.tif'; need(sha(path)==SOURCE,'Source raster mismatch')
    client,bucket=b['create_client']()
    obj=client.get_object(Bucket=bucket,Key=PREFIX+'manifest.json'); body=obj['Body']
    try: raw=body.read(1024*1024+1)
    finally: body.close()
    need(len(raw)<=1024*1024 and b['digest'](raw)==REFERENCE,'Published reference mismatch')
    m=json.loads(raw); need(m['job_id']==JOB and m['mode']=='DEVELOPMENT_SMOKE' and m['result_run_id']==r['run_id'],'R2 lineage mismatch')
    entries=[]; payloads=[]
    with rasterio.open(path) as ds:
        need(ds.crs.to_epsg()==32614 and all(Path(f).resolve()==path.resolve() for f in ds.files),'Raster CRS or sidecars')
        rgb,alpha=e['bands'](ds)
        for n,row in enumerate(windows,1):
            w=Window(*(row[k] for k in ('col_off','row_off','width','height')))
            need(w.col_off>=0 and w.row_off>=0 and w.col_off+w.width<=ds.width and w.row_off+w.height<=ds.height and 0<w.width<=2048 and 0<w.height<=2048,'Window bounds')
            need(e['allowed'](e['rect'](ds,w),dev,res,'DEVELOPMENT_SMOKE'),'Reserved or nondevelopment window')
            need(list(ds.window_transform(w))[:6]==row['affine'],'Window affine mismatch')
            data,extent,width,height=tile(ds,w,rgb,alpha)
            name=f'window-{n:02d}.png'; need(len(data)<=8*1024**2,'PNG size exceeds budget')
            entries.append(dict(name=name,window_id=row['window_id'],extent=extent,width=width,height=height,bytes=len(data),sha256=b['digest'](data)))
            payloads.append(data)
    need(sha(path)==SOURCE,'Source changed during rendering')
    for entry,data in zip(entries,payloads):
        state=b['immutable_put'](client,bucket,BG+entry['name'],data,'image/png')
        print('[BACKGROUND]',entry['name'],entry['bytes'],state)
    manifest=dict(schema='SIGMAD_V4_REFERENCE_BACKGROUND_1',job_id=JOB,release_id=RELEASE,reference_sha256=REFERENCE,source_sha256=SOURCE,report_sha256=REPORT,crs='EPSG:3857',scope='DEVELOPMENT_WINDOWS_ONLY',tiles=entries)
    raw=b['json_bytes'](manifest); b['immutable_put'](client,bucket,BG+'manifest.json',raw,'application/json')
    print('SIGMAD_V4_BACKGROUND_SHA256='+b['digest'](raw))
    print('NEW INFERENCES: 0 | STATUS: REFERENCE_BACKGROUND_READY')
    return manifest

if __name__=='__main__': main()
