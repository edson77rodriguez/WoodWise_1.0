"""Synthetic tests: no GPU, no Drive, no real R2 or network."""
from pathlib import Path
import runpy, hashlib, tempfile, json, io, types
from typing import Union
from pydantic import TypeAdapter, ValidationError
from shapely.geometry import box
from rasterio.io import MemoryFile
from rasterio.transform import from_origin
C=Path(__file__).resolve().parents[1]/'colab'
m=runpy.run_path(str(C/'SIGMAD_V4_OPERATIONAL_ENGINE.py')); m['self_test'](); m['advanced_test']()
with MemoryFile() as mem:
    with mem.open(driver='GTiff',width=5000,height=2512,count=3,dtype='uint8',crs='EPSG:32614',transform=from_origin(380758.09483,2127512.65266,.02118,.02118)) as ds:
        dev=box(*ds.bounds); res=box(380780,2127470,380800,2127490); size=round(m['POLICY']['tile_side_m']/.02118); stride=round(size*.75)
        assert m['windows'](ds,size,stride,dev,res,'OPERATIONAL_FULL',500)[1]==21
        for mode,budget in [('NEW_MOSAIC',500),('OPERATIONAL_FULL',20)]:
            try: m['windows'](ds,size,stride,dev,res,mode,budget)
            except RuntimeError: pass
            else: raise AssertionError('Expected scope or budget rejection')
print('[TEST] 21 base windows, protected scope and budget guard passed')
g=runpy.run_path(str(C/'SIGMAD_V4_CELDA_12C_OPERATIONAL.py'),run_name='sigmad_op_test'); g['verify_operational_scripts'](); g['self_test']()
adapter=TypeAdapter(Union[g['Submission'],g['OperationalSubmission']]); payload=dict(request_id='1'*32,project_uuid=g['OP_PROJECT'],mosaic_uuid=g['OP_MOSAIC'],mode='OPERATIONAL_FULL',source_sha256=g['OP_SOURCE'],acknowledge_holdout_exposure=True); assert g['operational_authorized'](adapter.validate_python(payload))
for bad in [dict(payload,acknowledge_holdout_exposure=False),dict(payload,source_sha256='a'*64),dict(payload,mosaic_uuid='a'*36)]:
    try: assert not g['operational_authorized'](adapter.validate_python(bad))
    except ValidationError: pass
print('[TEST] Explicit acknowledgment and exact mosaic/source authorization passed')
# Exercise operational orchestration with an isolated synthetic worker and object store.
G=g['Integration'].work_operational.__globals__
class FakeClient:
    def __init__(self,raw): self.raw=raw; self.objects={}; self.order=[]
    def head_object(self,**kw): return {'ContentLength':len(self.raw),'ETag':'"synthetic"'}
    def get_object(self,**kw): return {**self.head_object(), 'Body':io.BytesIO(self.raw)}
class Session:
    def __enter__(self): return self
    def __exit__(self,*a): pass
with tempfile.TemporaryDirectory() as tmp:
    root=Path(tmp)/'runtime'; root.mkdir(); raw=b'synthetic raster bytes'; source=hashlib.sha256(raw).hexdigest(); G['ROOT']=root; G['OP_SOURCE']=source
    client=FakeClient(raw); lock_dir=Path(tmp)/'locks'; lock_dir.mkdir()
    # Redirect only the advisory lock path for this isolated test.
    real_path=G['Path']
    def paths(x):
        if str(x)=='/content/SIGMAD_V4_API_LOCKS/worker.lock': return lock_dir/'worker.lock'
        return real_path(x)
    G['Path']=paths
    def put(c,b,k,data,mime): c.objects[k]=data; c.order.append(k); return 'CREATED'
    b={'local_session':Session,'capabilities':lambda s:{},'MAX_INPUT_BYTES':1024,'MAX_ARTIFACT_BYTES':1024**2,'RELEASE_SHA':'b'*64,'immutable_put':put,'json_bytes':lambda x:json.dumps(x,sort_keys=True).encode()}
    def fake_popen(cmd,**kw):
        jid=cmd[cmd.index('--job-id')+1]; folder=root/'13_operational_jobs'/jid; assert (folder/'input.tif').read_bytes()==raw
        e=folder/'exposure.json'; e.write_text(json.dumps({'holdout_footprint_intersects':True})); eh=hashlib.sha256(e.read_bytes()).hexdigest()
        run=folder/'runtime'; run.mkdir(); stats={'automatic_inventory_mutations':0,'accepted_geometries':0,'reserved_geometry_exports':2}; flags={k:False for k in ('inventory_mutation_allowed','production_ready','benchmark_ready','confidence_calibrated','benchmark_eligible')}; hashes={}
        for name in G['OP_FILES']:
            p=run/name; p.write_text(json.dumps({'type':'FeatureCollection','features':[]}) if name.endswith('.geojson') else '[]'); hashes[name]=hashlib.sha256(p.read_bytes()).hexdigest()
        report=run/'advanced_live_runtime_report.json'; report.write_text(json.dumps(dict(operational_exposure_sha256=eh,statistics=stats,mode='OPERATIONAL_FULL',artifact_hashes=hashes,**flags)))
        (folder/'job_status.json').write_text(json.dumps(dict(job_id=jid,mode='OPERATIONAL_FULL',state='REVIEW_READY',stage='COMPLETE',source_sha256=source,operational_engine_sha256=G['OP_ENGINE_SHA'],exposure_sha256=eh,report=str(report),report_sha256=hashlib.sha256(report.read_bytes()).hexdigest(),result_run_id='ALR_SYNTHETIC',statistics=stats,model_status={},tree_count=None,**flags)))
        return types.SimpleNamespace(poll=lambda:0,returncode=0)
    G['subprocess']=types.SimpleNamespace(Popen=fake_popen,STDOUT=-2)
    # Integration folder outside root to avoid touching the live gateway lock.
    service=G['Integration'](b,client,'bucket',Path(tmp)/'requests','x'*40)
    req=G['OperationalSubmission'](**dict(payload,source_sha256=source)); rid=req.request_id
    d=dict(request_id=rid,request=req.model_dump(),state='QUEUED',stage='QUEUED',job_id=None,release_id=G['RELEASE'],tree_count=None,inventory_mutation_allowed=False,production_ready=False,benchmark_ready=False,confidence_calibrated=False)
    G['atomic'](service.path(rid),d); service.active=rid; service.work_operational(rid,req)
    result=service.get(rid); assert result['state']=='REVIEW_READY',result; assert len(client.order)==7 and client.order[-1].endswith('/sigmad-v4-operational/manifest.json')
    mf=json.loads(client.objects[client.order[-1]]); assert mf['benchmark_eligible'] is False and mf['holdout_footprint_intersects'] is True and mf['statistics']['reserved_geometry_exports']==2
    service.close()
print('[TEST] Operational download, synthetic worker, publication and manifest-last contract passed')
