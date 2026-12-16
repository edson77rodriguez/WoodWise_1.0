"""Operator-only integration gateway for SIGMAD V4. Existing 8014 API stays private.
Start in notebook process, credentials acquired on main thread. No production claim.
"""
import hashlib, hmac, json, re, runpy, threading, time, uuid, os, tempfile, fcntl
from pathlib import Path
from urllib.parse import urlsplit
from fastapi import FastAPI, Depends, Header, HTTPException
from pydantic import BaseModel, ConfigDict, Field
from typing import Literal
import subprocess, sys, shutil
import requests

ROOT=Path('/content/drive/MyDrive/SIGMAD_FINETUNING_V2/20_forest_spatial_intelligence_v4')
BRIDGE=Path('/content/SIGMAD_V4_CELDA_12B.py')
BRIDGE_SHA='84a9da925997e7c11e073510100520d9292ccd057f73b5b5b944dc431250d22d'
RELEASE='RLS_20261215_231024_592592'
SEED='fd16eb1abdba48ceb09475c549445250'
SEED_MANIFEST='ba4ef0af759e575d315badb0eaa70ca86585c65cf31ba3f8140e47ee23979b66'
P='/forest/v4/integration'
DONE={'REVIEW_READY','REVIEW_READY_DEGRADED'}
ACTIVE={'QUEUED','REGISTERING','SUBMITTING','PROCESSING','PUBLISHING'}
OP_ENGINE_SHA='8454fe6a18c1ba8856e2b8b332b22a064d32a956a8baffb0b3916c5161daa650'
OP_WORKER_SHA='9f08b7f3e025027fe47d870e9d3dda9e0cb78897f96703061f4275d9bd3e9ed3'
OP_PROJECT='0a6dfd55-1f50-4931-9cbc-bf8c43527c77'
OP_MOSAIC='2ef2e624-e817-4c54-a494-ad119650ebca'
OP_SOURCE='773cc5757db672ff70b9b2a67d4f4b4b94380221c2c2a36735170beae1fd5db9'
OP_DIR=Path(__file__).resolve().parent
OP_FILES=('candidate_catalog.geojson','default_review.geojson','advanced_review.geojson','candidate_quality.json','review_groups.json','conflict_edges.json')

def file_sha(p):
    h=hashlib.sha256()
    with Path(p).open('rb') as f:
        for b in iter(lambda:f.read(8*1024**2),b''): h.update(b)
    return h.hexdigest()

def verify_operational_scripts():
    need(file_sha(OP_DIR/'SIGMAD_V4_OPERATIONAL_ENGINE.py')==OP_ENGINE_SHA,'Operational engine integrity')
    need(file_sha(OP_DIR/'SIGMAD_V4_OPERATIONAL_WORKER.py')==OP_WORKER_SHA,'Operational worker integrity')



def need(ok,msg):
    if not ok: raise RuntimeError(msg)

def sha(b): return hashlib.sha256(b).hexdigest()
def uid(v): return isinstance(v,str) and re.fullmatch(r'[a-f0-9]{32}',v) is not None

def atomic(path,obj):
    tmp=path.with_name(path.name+'.'+uuid.uuid4().hex+'.tmp')
    try:
        tmp.write_text(json.dumps(obj,indent=2,allow_nan=False),encoding='utf-8'); os.replace(tmp,path)
    finally: tmp.unlink(missing_ok=True)

def canonical(x):
    try: return str(uuid.UUID(x))==x
    except (ValueError,AttributeError,TypeError): return False

class Submission(BaseModel):
    model_config=ConfigDict(extra='forbid',strict=True)
    request_id:str=Field(pattern=r'^[a-f0-9]{32}$')
    project_uuid:str=Field(min_length=36,max_length=36)
    mosaic_uuid:str=Field(min_length=36,max_length=36)
    max_base_tiles:int=Field(default=500,ge=1,le=500)
    max_adaptive_tiles:int=Field(default=100,ge=0,le=100)
    max_sam_contexts:int=Field(default=3,ge=0,le=12)
    enable_dino:bool=True

class OperationalSubmission(Submission):
    mode: Literal['OPERATIONAL_FULL']
    source_sha256: str = Field(pattern=r'^[a-f0-9]{64}$')
    acknowledge_holdout_exposure: Literal[True]

def operational_authorized(req):
    return isinstance(req,OperationalSubmission) and req.project_uuid==OP_PROJECT and req.mosaic_uuid==OP_MOSAIC and req.source_sha256==OP_SOURCE and req.acknowledge_holdout_exposure is True

class Integration:
    def __init__(self,bridge,client,bucket,folder,key,*,seed_sha=SEED_MANIFEST,poll_seconds=2,poll_limit=3600):
        self.b=bridge; self.client=client; self.bucket=bucket; self.folder=Path(folder); self.folder.mkdir(parents=True,exist_ok=True)
        need(len(key)>=32,'Remote key must be at least 32 characters'); self.key=key
        self.seed_sha=seed_sha; self.poll_seconds=poll_seconds; self.poll_limit=poll_limit
        self.guard=threading.RLock(); self.active=None
        # Only one gateway in this runtime. Never restart an interrupted submission automatically.
        self.lock=Path('/content/SIGMAD_V4_API_LOCKS/remote_gateway.lock') if self.folder.is_relative_to(ROOT) else self.folder/'gateway.lock'
        self.lock.parent.mkdir(parents=True,exist_ok=True); self.lock_handle=self.lock.open('a+')
        try: fcntl.flock(self.lock_handle,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BaseException: self.lock_handle.close(); raise
        for path in self.folder.glob('*.json'):
            if uid(path.stem):
                d=json.loads(path.read_text())
                if d['state'] in ACTIVE:
                    d.update(state='INTERRUPTED',stage='GATEWAY_RESTART',error_code='MANUAL_RECONCILIATION_REQUIRED'); atomic(path,d)
    def close(self):
        with self.guard:
            need(self.active is None,'Integration active'); self.lock_handle.close()
    def path(self,rid):
        if not uid(rid): raise HTTPException(404,'Unknown request')
        return self.folder/(rid+'.json')
    def get(self,rid):
        with self.guard:
            p=self.path(rid)
            if not p.is_file(): raise HTTPException(404,'Unknown request')
            return json.loads(p.read_text())
    def update(self,rid,**kw):
        with self.guard:
            d=self.get(rid); d.update(kw); atomic(self.path(rid),d); return d
    def seed(self):
        # Verify already published manifest and exact local reference. No writes.
        with self.b['local_session']() as s:
            _,_,expected=self.b['collect_review'](s,SEED)
        raw=self.b['json_bytes'](expected)
        need(sha(raw)==self.seed_sha,'Reference manifest differs from known publication')
        objkey=f'analyses/{SEED}/sigmad-v4-review/manifest.json'
        need(self.b['remote_digest'](self.client,self.bucket,objkey,len(raw))==self.seed_sha,'R2 manifest mismatch')
        for a in expected['artifacts']:
            need(self.b['remote_digest'](self.client,self.bucket,a['object_key'],a['bytes'])==a['sha256'],'R2 artifact mismatch')
        return {'job_id':SEED,'state':expected['state'],'manifest_object_key':objkey,'manifest_sha256':self.seed_sha,'layer_counts':{a['name']:a['feature_count'] for a in expected['artifacts'] if 'feature_count' in a},'scope':'DEVELOPMENT_SMOKE','tree_count':None,'inventory_mutation_allowed':False}
    def submit(self,req):
        if not canonical(req.project_uuid) or not canonical(req.mosaic_uuid): raise HTTPException(422,'Canonical UUIDs required')
        if isinstance(req,OperationalSubmission) and not operational_authorized(req): raise HTTPException(422,'Operational mode not authorized for this exact source')
        rid=req.request_id; payload=req.model_dump()
        with self.guard:
            path=self.path(rid)
            if path.exists():
                d=self.get(rid)
                if d['request']!=payload: raise HTTPException(409,'Request ID already used with different parameters')
                return d
            if self.active: raise HTTPException(409,'Integration worker busy')
            d=dict(request_id=rid,request=payload,state='QUEUED',stage='QUEUED',job_id=None,release_id=RELEASE,tree_count=None,inventory_mutation_allowed=False,production_ready=False,benchmark_ready=False,confidence_calibrated=False)
            atomic(path,d); self.active=rid
            try: threading.Thread(target=self.work,args=(rid,req),daemon=True).start()
            except BaseException:
                self.active=None; self.update(rid,state='FAILED',stage='SUBMISSION',error_code='THREAD_START_FAILED'); raise
            return d
    def local_submit(self,s,payload):
        # A network failure after POST can be ambiguous. Never retry automatically.
        with s.post('http://127.0.0.1:8014/forest/v4/jobs',json=payload,timeout=(5,30),allow_redirects=False) as r:
            if r.status_code!=202: raise RuntimeError('Local submit HTTP '+str(r.status_code))
            d=r.json(); need(uid(d.get('job_id')),'Invalid local job ID'); return d['job_id']
    def work_operational(self,rid,req):
        lock=None; jid=None
        try:
            need(operational_authorized(req),'Operational authorization'); verify_operational_scripts()
            self.update(rid,state='REGISTERING',stage='OPERATIONAL_INPUT_VALIDATION',mode='OPERATIONAL_FULL',benchmark_eligible=False)
            with self.b['local_session']() as s: self.b['capabilities'](s)
            lock_path=Path('/content/SIGMAD_V4_API_LOCKS/worker.lock'); lock_path.parent.mkdir(parents=True,exist_ok=True); lock=lock_path.open('a+'); fcntl.flock(lock.fileno(),fcntl.LOCK_EX|fcntl.LOCK_NB)
            key=f'projects/{req.project_uuid}/mosaics/{req.mosaic_uuid}/original/orthomosaic.tif'; head=self.client.head_object(Bucket=self.bucket,Key=key); length=head['ContentLength']; etag=head['ETag']; need(0<length<=self.b['MAX_INPUT_BYTES'] and isinstance(etag,str) and etag,'R2 input metadata')
            jobs=ROOT/'13_operational_jobs'; jobs.mkdir(parents=True,exist_ok=True); need(shutil.disk_usage(jobs).free>=length+128*1024**2,'Insufficient disk space')
            jid=uuid.uuid4().hex; out=jobs/jid; out.mkdir(); path=out/'input.tif'; self.update(rid,job_id=jid)
            response=self.client.get_object(Bucket=self.bucket,Key=key,IfMatch=etag); stream=response['Body']; hh=hashlib.sha256(); total=0
            try:
                need(response['ContentLength']==length and response['ETag']==etag,'R2 object changed')
                with path.open('xb') as f:
                    while True:
                        block=stream.read(8*1024**2)
                        if not block: break
                        total+=len(block); need(total<=length,'Input size exceeded'); hh.update(block); f.write(block)
            finally: stream.close()
            need(total==length and hh.hexdigest()==OP_SOURCE and file_sha(path)==req.source_sha256,'Input SHA-256 mismatch')
            reg=dict(mosaic_id=req.mosaic_uuid,source_sha256=OP_SOURCE,object_key=key,bytes=length,mode='OPERATIONAL_FULL',benchmark_eligible=False)
            self.update(rid,state='PROCESSING',stage='OPERATIONAL_WORKER',registered_input=reg)
            cmd=[sys.executable,'-u',str(OP_DIR/'SIGMAD_V4_OPERATIONAL_WORKER.py'),'--job-id',jid,'--max-base-tiles',str(req.max_base_tiles),'--max-adaptive-tiles',str(req.max_adaptive_tiles),'--max-sam-contexts',str(req.max_sam_contexts)]
            if not req.enable_dino: cmd+=['--no-dino']
            with (out/'worker.log').open('w') as log:
                proc=subprocess.Popen(cmd,stdout=log,stderr=subprocess.STDOUT,pass_fds=(lock.fileno(),),cwd=str(OP_DIR))
                last=None
                while proc.poll() is None:
                    st=out/'job_status.json'
                    if st.is_file():
                        w=json.loads(st.read_text()); stage=w.get('stage')
                        if stage!=last: self.update(rid,stage=stage); last=stage
                    time.sleep(2)
                need(proc.returncode==0,'Operational worker exited '+str(proc.returncode)+'; see '+str(out/'worker.log'))
            w=json.loads((out/'job_status.json').read_text()); need(w['job_id']==jid and w['mode']=='OPERATIONAL_FULL' and w['state'] in DONE and w['stage']=='COMPLETE' and w['source_sha256']==OP_SOURCE and w['operational_engine_sha256']==OP_ENGINE_SHA and w['benchmark_eligible'] is False,'Worker identity')
            exposure=out/'exposure.json'; need(file_sha(exposure)==w['exposure_sha256'],'Exposure integrity'); e=json.loads(exposure.read_text()); need(e['holdout_footprint_intersects'] is True,'Expected conservative overlap missing; review input')
            rp=Path(w['report']).resolve(); need(rp.is_relative_to(out.resolve()) and file_sha(rp)==w['report_sha256'],'Operational report integrity'); report=json.loads(rp.read_text()); need(report['operational_exposure_sha256']==w['exposure_sha256'] and report['statistics']==w['statistics'] and report['benchmark_eligible'] is False and report['mode']=='OPERATIONAL_FULL','Report policy')
            need(all(w[k] is False for k in ('inventory_mutation_allowed','production_ready','benchmark_ready','confidence_calibrated')) and w['tree_count'] is None and all(w['statistics'][k]==0 for k in ('automatic_inventory_mutations','accepted_geometries')),'Worker flags')
            self.update(rid,state='PUBLISHING',stage='OPERATIONAL_PUBLICATION',holdout_footprint_intersects=True,operational_engine_sha256=OP_ENGINE_SHA,exposure_sha256=w['exposure_sha256'])
            prefix=f'analyses/{jid}/sigmad-v4-operational/'; artifacts=[]; counts={}
            for name in OP_FILES:
                p=rp.parent/name; need(p.is_file() and p.stat().st_size<=self.b['MAX_ARTIFACT_BYTES'],'Artifact size'); raw=p.read_bytes(); digest=sha(raw); need(digest==report['artifact_hashes'][name],'Artifact integrity'); obj=json.loads(raw); mime='application/geo+json' if name.endswith('.geojson') else 'application/json'; info=dict(name=name,object_key=prefix+name,bytes=len(raw),sha256=digest,content_type=mime)
                if name.endswith('.geojson'):
                    need(obj['type']=='FeatureCollection' and isinstance(obj['features'],list),'GeoJSON'); info['feature_count']=len(obj['features']); counts[name]=info['feature_count']
                self.b['immutable_put'](self.client,self.bucket,prefix+name,raw,mime); artifacts.append(info)
            manifest=dict(schema_version='SIGMAD_V4_R2_OPERATIONAL_1',job_id=jid,release_id=RELEASE,release_manifest_sha256=self.b['RELEASE_SHA'],operational_engine_sha256=OP_ENGINE_SHA,exposure_sha256=w['exposure_sha256'],holdout_footprint_intersects=True,benchmark_eligible=False,source_sha256=OP_SOURCE,result_run_id=w['result_run_id'],mode='OPERATIONAL_FULL',mosaic_id=req.mosaic_uuid,state=w['state'],scope='OPERATIONAL_REVIEW_ONLY',web_crs='EPSG:4326',tree_count=None,inventory_mutation_allowed=False,production_ready=False,benchmark_ready=False,confidence_calibrated=False,statistics=w['statistics'],model_status=w['model_status'],artifacts=artifacts)
            body=self.b['json_bytes'](manifest); objkey=prefix+'manifest.json'; ms=self.b['immutable_put'](self.client,self.bucket,objkey,body,'application/json')
            pub=dict(manifest_object_key=objkey,manifest_sha256=sha(body),artifact_count=len(artifacts),manifest_state=ms,layer_counts=counts)
            self.update(rid,state=w['state'],stage='COMPLETE',publication=pub,statistics=w['statistics'])
        except Exception as e:
            old=self.get(rid); print('[OPERATIONAL ERROR]',rid,old['stage'],type(e).__name__,str(e)[:500],flush=True)
            self.update(rid,state='PUBLISH_FAILED' if old['state']=='PUBLISHING' else 'FAILED',error_code='OPERATIONAL_STAGE_FAILED')
        finally:
            if lock is not None: lock.close()
            with self.guard: self.active=None

    def work(self,rid,req):
        if isinstance(req,OperationalSubmission): return self.work_operational(rid,req)
        try:
            with self.b['local_session']() as s:
                self.update(rid,state='REGISTERING',stage='R2_INPUT_VALIDATION')
                reg=self.b['register_input'](self.client,self.bucket,s,req.project_uuid,req.mosaic_uuid)
                need(reg['mosaic_id']==req.mosaic_uuid,'Registered mosaic mismatch')
                need(reg['base_tiles_required']<=req.max_base_tiles,'Insufficient base tile budget')
                self.update(rid,state='SUBMITTING',stage='LOCAL_API_SUBMISSION',registered_input=reg)
                payload={k:getattr(req,k) for k in ('max_base_tiles','max_adaptive_tiles','max_sam_contexts','enable_dino')}
                payload.update(mode='NEW_MOSAIC',mosaic_id=req.mosaic_uuid)
                jid=self.local_submit(s,payload)
                self.update(rid,state='PROCESSING',stage='LOCAL_JOB',job_id=jid)
                for _ in range(self.poll_limit):
                    job=json.loads(self.b['fetch'](s,'/forest/v4/jobs/'+jid))
                    need(job['job_id']==jid and job['release_id']==RELEASE and job['mosaic_id']==req.mosaic_uuid and job['mode']=='NEW_MOSAIC','Local job identity mismatch')
                    if job['state'] in DONE: break
                    if job['state'] in ('FAILED','INTERRUPTED'): raise RuntimeError('Local job '+job['state'])
                    self.update(rid,stage=job['stage']); time.sleep(self.poll_seconds)
                else: raise TimeoutError('Polling exhausted; local job may still run')
                self.update(rid,state='PUBLISHING',stage='R2_PUBLICATION',local_state=job['state'])
                pub=self.b['publish_review'](self.client,self.bucket,s,jid)
                self.update(rid,state=job['state'],stage='COMPLETE',publication=pub,statistics=job['statistics'])
        except Exception as e:
            old=self.get(rid); phase=old['state']
            # Keep actual message local; remote gets stage and generic code, never credentials.
            print('[INTEGRATION ERROR]',rid,phase,type(e).__name__,str(e)[:500],flush=True)
            self.update(rid,state='PUBLISH_FAILED' if phase=='PUBLISHING' else 'FAILED',stage=old['stage'],error_code='RECONCILE_LOCAL_JOB' if phase in ('SUBMITTING','PROCESSING') else 'INTEGRATION_STAGE_FAILED')
        finally:
            with self.guard: self.active=None

def app_for(service):
    app=FastAPI(title='SIGMAD V4 Integration',docs_url=None,redoc_url=None,openapi_url=None)
    def auth(key:str|None=Header(None,alias='x-sigmad-ai-key')):
        if key is None or not hmac.compare_digest(key.encode(),service.key.encode()): raise HTTPException(401,'Invalid API key')
    protected=[Depends(auth)]
    @app.get(P+'/health',dependencies=protected)
    def health(): return {'service':'SIGMAD','version':'4.0-review-integration','release_id':RELEASE,'inventory_mutation_allowed':False,'production_ready':False,'operational_mode':'OPERATIONAL_FULL','operational_allowed_mosaic':OP_MOSAIC}
    @app.get(P+'/reference',dependencies=protected)
    def reference():
        try: return service.seed()
        except Exception: raise HTTPException(503,'Reference integrity unavailable') from None
    @app.post(P+'/jobs',status_code=202,dependencies=protected)
    def submit(req:Submission | OperationalSubmission): return service.submit(req)
    @app.get(P+'/jobs/{request_id}',dependencies=protected)
    def status(request_id:str): return service.get(request_id)
    return app

def self_test():
    from fastapi.testclient import TestClient
    class Session:
        def __enter__(self): return self
        def __exit__(self,*a): pass
    state={'register':0,'publish':0,'fail':False}
    project=str(uuid.uuid4()); mosaic=str(uuid.uuid4()); jid='a'*32
    def register(*args): state['register']+=1; return {'mosaic_id':mosaic,'base_tiles_required':4}
    def publish(*args):
        state['publish']+=1
        if state['fail']: raise RuntimeError('synthetic failure')
        return {'manifest_sha256':'b'*64}
    def fetch(*args): return json.dumps(dict(job_id=jid,release_id=RELEASE,mosaic_id=mosaic,mode='NEW_MOSAIC',state='REVIEW_READY',statistics={'raw_predictions':3})).encode()
    b=dict(local_session=Session,register_input=register,publish_review=publish,fetch=fetch)
    with tempfile.TemporaryDirectory() as t:
        g=Integration(b,None,None,t,'x'*40,poll_seconds=.001); g.local_submit=lambda *a:jid
        g.seed=lambda:{'state':'REVIEW_READY'}
        h={'x-sigmad-ai-key':'x'*40}; c=TestClient(app_for(g))
        assert c.get(P+'/health').status_code==401
        assert c.get(P+'/reference',headers=h).status_code==200
        rid='1'*32; d=dict(request_id=rid,project_uuid=project,mosaic_uuid=mosaic)
        assert c.post(P+'/jobs',json={**d,'raster_path':'/etc/passwd'},headers=h).status_code==422
        assert c.post(P+'/jobs',json=d,headers=h).status_code==202
        for _ in range(500):
            if not g.active: break
            time.sleep(.005)
        assert g.get(rid)['state']=='REVIEW_READY' and state['register']==state['publish']==1
        assert c.post(P+'/jobs',json=d,headers=h).status_code==202 and state['register']==1
        assert c.post(P+'/jobs',json={**d,'max_base_tiles':4},headers=h).status_code==409
        state['fail']=True; rid2='2'*32
        assert c.post(P+'/jobs',json={**d,'request_id':rid2},headers=h).status_code==202
        for _ in range(500):
            if not g.active: break
            time.sleep(.005)
        assert g.get(rid2)['state']=='PUBLISH_FAILED' and g.get(rid2)['job_id']==jid
        assert c.get(P+'/jobs/not-valid',headers=h).status_code==404
        g.close()
    print('[TEST] auth, strict inputs, async flow, idempotency, publication failure passed')

def stop(handle):
    need(handle['service'].active is None,'Wait for active integration to finish before stopping')
    if handle.get('tunnel'):
        from pyngrok import ngrok
        ngrok.disconnect(handle['tunnel'].public_url,pyngrok_config=handle['ngrok_config'])
    handle['server'].should_exit=True; handle['thread'].join(10)
    need(not handle['thread'].is_alive(),'Gateway did not stop'); handle['service'].close()

def start(enable_remote=False):
    from google.colab import userdata
    import uvicorn
    need(sha(BRIDGE.read_bytes())==BRIDGE_SHA,'12B script hash mismatch'); verify_operational_scripts()
    b=runpy.run_path(str(BRIDGE),run_name='sigmad_r2_verified_bridge')
    key=userdata.get('SIGMAD_V4_REMOTE_API_KEY'); need(isinstance(key,str) and re.fullmatch(r'[A-Za-z0-9_-]{32,128}',key) is not None,'Configure SIGMAD_V4_REMOTE_API_KEY (32–128 URL-safe chars)')
    need(key!=Path('/content/SIGMAD_V4_API_KEY').read_text().strip(),'Use a separate remote key')
    client,bucket=b['create_client'](); client.head_bucket(Bucket=bucket)
    with b['local_session']() as s: b['capabilities'](s)
    g=Integration(b,client,bucket,ROOT/'12_remote_gateway'/'requests',key)
    server=uvicorn.Server(uvicorn.Config(app_for(g),host='127.0.0.1',port=8015,log_level='warning',access_log=False))
    t=threading.Thread(target=server.run,daemon=True); t.start()
    handle=dict(service=g,server=server,thread=t,tunnel=None)
    local='http://127.0.0.1:8015'; headers={'x-sigmad-ai-key':key,'ngrok-skip-browser-warning':'1'}
    try:
        with requests.Session() as s:
            s.trust_env=False
            for _ in range(100):
                if server.started: break
                need(t.is_alive(),'Gateway port unavailable'); time.sleep(.1)
            need(server.started,'Gateway startup timed out')
            def probe(base,reference=True):
                r=s.get(base+P+'/health',timeout=20,allow_redirects=False); need(r.status_code==401,'Unauthenticated access was not rejected')
                r=s.get(base+P+'/health',headers=headers,timeout=20,allow_redirects=False); need(r.status_code==200 and r.json()['release_id']==RELEASE,'Authenticated probe failed')
                if reference:
                    r=s.get(base+P+'/reference',headers=headers,timeout=120,allow_redirects=False); need(r.status_code==200,'Reference probe failed')
                    d=r.json(); need(d['manifest_sha256']==SEED_MANIFEST and d['layer_counts']=={'candidate_catalog.geojson':44,'default_review.geojson':3,'advanced_review.geojson':1},'Reference mismatch'); return d
            ref=probe(local); print('[LOCAL] Authentication and six R2 artifacts verified',flush=True)
            if enable_remote:
                from pyngrok import ngrok,conf
                token=userdata.get('NGROK_AUTHTOKEN'); need(isinstance(token,str) and token.strip(),'NGROK_AUTHTOKEN missing')
                # Separate agent config; TLS only, request inspection disabled.
                cfg=conf.PyngrokConfig(auth_token=token,config_version='2',config_path='/content/sigmad_v4_ngrok.yml',ngrok_path='/content/sigmad_v4_ngrok',monitor_thread=False)
                handle['ngrok_config']=cfg
                tunnel=ngrok.connect(addr='127.0.0.1:8015',proto='http',name='sigmad-v4-integration',bind_tls=True,inspect=False,pyngrok_config=cfg)
                handle['tunnel']=tunnel; u=urlsplit(tunnel.public_url)
                need(u.scheme=='https' and u.hostname and not u.username and not u.password and u.path in ('','/') and not u.query and not u.fragment,'HTTPS tunnel required')
                probe(tunnel.public_url.rstrip('/')); print('[REMOTE] HTTPS authenticated probe and R2 reference verified',flush=True)
            url=handle['tunnel'].public_url if handle['tunnel'] else local
            print(json.dumps({'base_url':url,'reference':ref,'new_inferences':0,'status':'REMOTE_INTEGRATION_READY' if enable_remote else 'LOCAL_INTEGRATION_READY'},indent=2),flush=True)
            return handle
    except BaseException:
        stop(handle); raise
