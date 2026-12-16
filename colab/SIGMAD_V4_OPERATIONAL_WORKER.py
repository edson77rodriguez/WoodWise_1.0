"""Separate OPERATIONAL_FULL worker. Never writes frozen release or scientific pointers."""
import argparse, hashlib, importlib.util, json, math, os, re, sys, uuid
from pathlib import Path
from datetime import datetime, timezone
ROOT=Path('/content/drive/MyDrive/SIGMAD_FINETUNING_V2/20_forest_spatial_intelligence_v4')
RELEASE='RLS_20261215_231024_592592'
RELEASE_SHA='c8b5b11a0e17c19c87eeb66a7fc1a5885978789caa53e02e292aa522c8f09e8a'
ENGINE_SHA='8454fe6a18c1ba8856e2b8b332b22a064d32a956a8baffb0b3916c5161daa650'
RUNNER_SHA='0c52d3d8489252784ebe472d2c2cae726dbba22f218a98cb6b583ba198e65c42'
ALLOW_PROJECT='0a6dfd55-1f50-4931-9cbc-bf8c43527c77'
ALLOW_MOSAIC='2ef2e624-e817-4c54-a494-ad119650ebca'
ALLOW_SHA='773cc5757db672ff70b9b2a67d4f4b4b94380221c2c2a36735170beae1fd5db9'
FLAGS=dict(inventory_mutation_allowed=False,production_ready=False,benchmark_ready=False,confidence_calibrated=False,benchmark_eligible=False,tree_count=None)
def need(ok,msg):
    if not ok: raise RuntimeError(msg)
def sha(p):
    h=hashlib.sha256()
    with Path(p).open('rb') as f:
        for b in iter(lambda:f.read(8*1024**2),b''): h.update(b)
    return h.hexdigest()
def load(p,name):
    spec=importlib.util.spec_from_file_location(name,p); m=importlib.util.module_from_spec(spec); spec.loader.exec_module(m); return m
def read(p): return json.loads(Path(p).read_text())
def write(p,d):
    p=Path(p); t=p.with_name(p.name+'.'+uuid.uuid4().hex+'.tmp'); t.write_text(json.dumps(d,indent=2,allow_nan=False)); os.replace(t,p)
def now(): return datetime.now(timezone.utc).isoformat()
def main(a):
    import rasterio, torch
    from shapely.geometry import box, shape
    need(re.fullmatch('[a-f0-9]{32}',a.job_id) is not None,'Job ID')
    out=ROOT/'13_operational_jobs'/a.job_id; path=out/'input.tif'
    need(out.is_dir() and not out.is_symlink() and path.is_file() and not path.is_symlink(),'Job input missing')
    state=dict(job_id=a.job_id,mode='OPERATIONAL_FULL',release_id=RELEASE,operational_engine_sha256=ENGINE_SHA,source_sha256=ALLOW_SHA,mosaic_id=ALLOW_MOSAIC,state='RUNNING',stage='PREFLIGHT',**FLAGS)
    def update(**kw):
        state.update(kw,updated_at=now()); write(out/'job_status.json',state); print('[OPERATIONAL]',state['state'],state['stage'],flush=True)
    need(not (out/'job_status.json').exists(),'No overwrite of operational job'); update()
    try:
        need(sha(path)==ALLOW_SHA,'Input hash differs from authorized mosaic')
        rel=ROOT/'11_runtime_releases'/RELEASE; runner=rel/'SIGMAD_V4_CELDA_11B.py'; need(sha(runner)==RUNNER_SHA,'Frozen runner altered')
        r=load(runner,'frozen_runner'); mf=r.verify_release(rel,RELEASE_SHA); r.verify_artifacts(ROOT,mf['drive_config_hashes'])
        engine=Path(__file__).with_name('SIGMAD_V4_OPERATIONAL_ENGINE.py'); need(sha(engine)==ENGINE_SHA,'Operational engine altered')
        m=load(engine,'operational_engine'); rec=r.import_file(rel/r.RECOVERY,'operational_model_recovery')
        dev,res,lineage=m.scope(); need(lineage==mf['protected_lineage'],'Scientific lineage mismatch')
        m.self_test(); m.advanced_test()
        need(1<=a.max_base_tiles<=500 and 0<=a.max_adaptive_tiles<=100 and 0<=a.max_sam_contexts<=12,'Invalid budgets')
        with rasterio.open(path) as ds:
            t=ds.transform; need(all(Path(f).resolve()==path.resolve() for f in ds.files),'Sidecars'); need(ds.driver=='GTiff' and ds.crs and ds.crs.to_epsg()==32614 and t.a>0 and t.e<0 and abs(t.b)<1e-12 and abs(t.d)<1e-12,'Raster profile'); need(.01<=t.a<=.04 and .01<=abs(t.e)<=.04 and math.isclose(t.a,abs(t.e),rel_tol=.01),'GSD profile'); m.bands(ds)
            size=round(m.POLICY['tile_side_m']/t.a); stride=round(size*m.POLICY['stride_fraction']); _,n=m.windows(ds,size,stride,dev,res,'OPERATIONAL_FULL',a.max_base_tiles)
            footprint=box(*ds.bounds); overlap=footprint.intersection(res)
            # Persist exactly which conservative holdout units intersect this footprint.
            leakage=m.verified('09_scientific_validation/spatial_leakage_audit','latest_spatial_leakage.json','SLA_20261215_215959_411305','SPATIAL_LEAKAGE_AUDIT_READY')
            inference=m.verified('09_scientific_validation/expanded_inference','latest_expanded_inference.json','EAI_eb6c620b73b2205068e6_20261215_203010_607256','EXPANDED_ADAPTIVE_INFERENCE_READY')
            need(leakage[2]['report_sha256']==lineage['leakage'] and inference[2]['report_sha256']==lineage['inference'],'Exposure lineage')
            cohort={x['unit_id']:x['analysis_status'] for x in m.read(m.art(inference,'reports/cohort_audit.json'))}
            affected=sorted(f['properties']['unit_id'] for f in m.read(m.art(leakage,'private_domains_metric.json'))['features'] if f['properties']['domain']=='CONSERVATIVE_CONTEXT_AND_INPUT_UNION' and cohort[f['properties']['unit_id']]=='CANDIDATE_SPATIAL_HOLDOUT' and not footprint.disjoint(shape(f['geometry'])))
            need(bool(affected)==(not footprint.disjoint(res)),'Exposure unit accounting')
            exposure=dict(affected_holdout_unit_ids=affected,job_id=a.job_id,mode='OPERATIONAL_FULL',state='POTENTIAL_EXPOSURE_RECORDED',source_sha256=ALLOW_SHA,project_uuid=ALLOW_PROJECT,mosaic_uuid=ALLOW_MOSAIC,upstream=lineage,crs='EPSG:32614',bounds=list(ds.bounds),holdout_footprint_intersects=not footprint.disjoint(res),holdout_footprint_overlap_m2=overlap.area,base_tiles_required=n,benchmark_eligible=False,created_at=now(),reason='Operator-authorized use; conservative exposure footprint must be excluded from blind evaluation even if run fails')
        need(torch.cuda.is_available(),'CUDA unavailable')
        update(stage='MODEL_PREPARATION')
        if a.max_sam_contexts: rec.prepare_checkout(m,True); rec.prepare_weights(m,True)
        orig=m.load_dino_live
        def load_dino():
            from huggingface_hub import hf_hub_download
            for n in ('model.safetensors','config.json'):
                try: hf_hub_download('facebook/dinov2-small',n,revision=r.DINO_REV,local_files_only=True)
                except Exception: hf_hub_download('facebook/dinov2-small',n,revision=r.DINO_REV,local_files_only=False)
            return orig()
        m.load_dino_live=load_dino
        need(not (out/'exposure.json').exists(),'Exposure record exists'); write(out/'exposure.json',exposure)
        print('[EXPOSURE RECORDED]',json.dumps(exposure),flush=True)
        m.OUT=out/'runtime'; update(stage='INFERENCE_AND_REVIEW',exposure_sha256=sha(out/'exposure.json'),holdout_footprint_intersects=exposure['holdout_footprint_intersects'])
        result=m.main(str(path),'OPERATIONAL_FULL',a.max_base_tiles,a.max_adaptive_tiles,a.max_sam_contexts,not a.no_dino)
        update(stage='OUTPUT_VERIFICATION'); folder,report,ptr=r.verify_report(m.OUT,'latest_advanced_live_runtime.json',m.STATUS)
        need(report['run_id']==result['run_id'] and report['driver_sha256']==ENGINE_SHA and report['model_sha256']==r.M3 and report['mode']=='OPERATIONAL_FULL' and report['source_sha256']==ALLOW_SHA and report['upstream']==lineage and report['benchmark_eligible'] is False and report['operational_exposure_sha256']==sha(out/'exposure.json'),'Operational output identity')
        need(all(report[k] is False for k in ('production_ready','benchmark_ready','confidence_calibrated')) and all(report['statistics'][k]==0 for k in ('automatic_inventory_mutations','accepted_geometries')),'Approval counters')
        r.verify_artifacts(folder,report['artifact_hashes']); package=folder/'SIGMAD_V4_ADVANCED_LIVE_REVIEW.zip'; manifest=r.verify_zip(package,folder)
        need(manifest['scope']=='OPERATIONAL_FULL' and manifest['benchmark_eligible'] is False and manifest['operational_exposure_sha256']==sha(out/'exposure.json'),'Manifest policy')
        rt=report['advanced_runtime']; degraded=rt['sam_status'] in ('UNAVAILABLE','COMPLETED_WITH_ERRORS') or rt['dino_status'] in ('UNAVAILABLE','COMPLETED_WITH_ERRORS')
        update(state='REVIEW_READY_DEGRADED' if degraded else 'REVIEW_READY',stage='COMPLETE',report=str(ptr['report']),report_sha256=ptr['report_sha256'],result_run_id=report['run_id'],statistics=report['statistics'],model_status=rt)
    except BaseException as e:
        update(state='FAILED',error_code='OPERATIONAL_WORKER_FAILED',error=str(e)[:500]); raise
if __name__=='__main__':
    p=argparse.ArgumentParser(); p.add_argument('--job-id',required=True); p.add_argument('--max-base-tiles',type=int,required=True); p.add_argument('--max-adaptive-tiles',type=int,required=True); p.add_argument('--max-sam-contexts',type=int,required=True); p.add_argument('--no-dino',action='store_true'); main(p.parse_args())
