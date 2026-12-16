"""SIGMAD V4 11A: live M3, native probability consensus and optional verified SAM/DINO,
conservative spatial review. No historical prediction reuse or inventory writes.
This is a live subset, not the full experimental V4 algorithm or a benchmark.
"""
from pathlib import Path
from datetime import datetime, timezone
from collections import Counter
import hashlib, json, math, os, shutil, time, zipfile, tempfile
import numpy as np
import rasterio
from rasterio.windows import Window
from rasterio.features import shapes
from shapely.geometry import box, shape, mapping
from shapely.ops import unary_union, transform
from shapely import make_valid
from shapely.strtree import STRtree
from pyproj import Transformer
from scipy.ndimage import binary_dilation, label

ROOT=Path('/content/drive/MyDrive/SIGMAD_FINETUNING_V2/20_forest_spatial_intelligence_v4')
OUT=ROOT/'11_advanced_live_runtime'
RASTER=ROOT/'02_forensic_audit/rasters/reference.tif'
RAS_SHA='03f9722f33d88a31c24cdec15aeb26e0b4dccbfbffb8e8273aba276f976ae8bb'
MODEL_SHA='7b2662f9d5d1a0008932f07501abdd4e2da5b6af3522ac5d85c9ff9fefbc15e4'
MODEL_NAME='MASKRCNN_V2_BEST_AP'
STATUS='ADVANCED_LIVE_RUNTIME_REVIEW_READY'
POLICY={'version':'10GH_LIVE_M3_1','tile_side_m':21.37088,'normalized_size':1024,'internal_size':640,'score_threshold':0.5,'mask_threshold':0.5,'nms':0.5,'stride_fraction':0.75,'duplicate_iou':0.75,'overlap_tolerance_pixels':1.0,'edge_margin_normalized_px':8,'max_adaptive_per_base':1,'species_confirmed':False,'confidence_calibrated':False,'inventory_mutation_allowed':False}

def need(x,msg):
    if not x: raise RuntimeError(msg)
def sha(p):
    h=hashlib.sha256()
    with Path(p).open('rb') as f:
        for b in iter(lambda:f.read(8*1024*1024),b''): h.update(b)
    return h.hexdigest()
def read(p): return json.loads(Path(p).read_text(encoding='utf-8-sig'))
def write(p,d):
    p=Path(p); tmp=p.with_suffix(p.suffix+'.tmp'); tmp.write_text(json.dumps(d,ensure_ascii=False,allow_nan=False,indent=2),encoding='utf-8'); os.replace(tmp,p)
def verified(folder,pointer,rid,status):
    base=(ROOT/folder).resolve(); m=read(base/pointer); d=Path(m['run_directory']).resolve(); p=Path(m['report']).resolve()
    need(d==base/rid and p.is_relative_to(d) and p.is_file() and sha(p)==m['report_sha256'],'Upstream report checksum '+folder)
    r=read(p); need(r['run_id']==m['run_id']==rid and r['status']==m['status']==status,'Upstream identity '+folder)
    print('[VERIFIED]',rid,flush=True); return d,r,m

def art(run,n):
    d,r,_=run; p=(d/n).resolve(); need(p.is_relative_to(d) and p.is_file() and sha(p)==r['artifact_hashes'][n],'Upstream artifact '+n); return p

def scope():
    a=verified('09_scientific_validation/spatial_leakage_audit','latest_spatial_leakage.json','SLA_20261215_215959_411305','SPATIAL_LEAKAGE_AUDIT_READY')
    b=verified('09_scientific_validation/expanded_inference','latest_expanded_inference.json','EAI_eb6c620b73b2205068e6_20261215_203010_607256','EXPANDED_ADAPTIVE_INFERENCE_READY')
    o=verified('10_operational_inventory','latest_operational_inventory.json','OIB_20261215_224507_052858','OPERATIONAL_REVIEW_BUNDLE_READY')
    need(a[1]['upstream']['inference']=={'run_id':b[1]['run_id'],'report_sha256':b[2]['report_sha256']},'Scope lineage')
    need(o[1]['statistics']['automatic_inventory_mutations']==0 and o[1]['statistics']['reserved_geometry_exports']==0,'Inventory protection')
    cohort={x['unit_id']:x['analysis_status'] for x in read(art(b,'reports/cohort_audit.json'))}
    dom=read(art(a,'private_domains_metric.json')); need(dom['crs']=='EPSG:32614','Protection CRS')
    env={f['properties']['unit_id']:shape(f['geometry']) for f in dom['features'] if f['properties']['domain']=='CONSERVATIVE_CONTEXT_AND_INPUT_UNION'}
    need(len(env)==18 and set(env)==set(cohort) and Counter(cohort.values())=={'DEVELOPMENT_ADJACENT_EXPLORATORY':9,'CANDIDATE_SPATIAL_HOLDOUT':9},'Protected cohort partition')
    dev=unary_union([env[k] for k in env if cohort[k]=='DEVELOPMENT_ADJACENT_EXPLORATORY']); res=unary_union([env[k] for k in env if cohort[k]=='CANDIDATE_SPATIAL_HOLDOUT'])
    need(dev.is_valid and res.is_valid and dev.intersection(res).area<=1e-6,'Scope geometry')
    return dev,res,{'leakage':a[2]['report_sha256'],'inference':b[2]['report_sha256'],'operational':o[2]['report_sha256']}

def rect(ds,w): return box(*rasterio.windows.bounds(w,ds.transform))
def allowed(g,dev,res,mode): return mode=='OPERATIONAL_FULL' or (g.disjoint(res) and (mode=='NEW_MOSAIC' or dev.covers(g)))
def axis(n,size,stride):
    if n<=size: return [0]
    return sorted(set(range(0,n-size+1,stride))|{n-size})
def windows(ds,size,stride,dev,res,mode,limit):
    # In smoke mode use a finer grid so full input rectangles fit development polygons.
    xs=axis(ds.width,size,stride if mode in ('NEW_MOSAIC','OPERATIONAL_FULL') else max(1,size//4)); ys=axis(ds.height,size,stride if mode in ('NEW_MOSAIC','OPERATIONAL_FULL') else max(1,size//4))
    if mode in ('NEW_MOSAIC','OPERATIONAL_FULL'): need(len(xs)*len(ys)<=limit,'Tile budget exceeded; raise max_base_tiles explicitly; no partial full run')
    pool=[]
    for y in ys:
        for x in xs:
            w=Window(x,y,min(size,ds.width-x),min(size,ds.height-y)); g=rect(ds,w)
            if allowed(g,dev,res,mode): pool.append(w)
    if mode in ('NEW_MOSAIC','OPERATIONAL_FULL'):
        need(len(pool)==len(xs)*len(ys),'Protected area blocks full run'); return pool,len(pool)
    # Spread smoke windows, deterministic farthest-center selection; no image access here.
    need(pool,'No safe full window found in development scope')
    remaining=list(pool); picked=[remaining.pop(0)]
    while remaining and len(picked)<limit:
        def distance(w): return min((w.col_off-p.col_off)**2+(w.row_off-p.row_off)**2 for p in picked)
        k=max(range(len(remaining)),key=lambda i:distance(remaining[i])); picked.append(remaining.pop(k))
    return picked,len(pool)

def bands(ds):
    colors=[x.name for x in ds.colorinterp]; need(all(colors.count(x)==1 for x in ['red','green','blue']),'Explicit RGB color interpretation required')
    rgb=[colors.index(x)+1 for x in ['red','green','blue']]; alpha=colors.index('alpha')+1 if 'alpha' in colors else None
    need(all(ds.dtypes[i-1]=='uint8' for i in rgb),'RGB must be uint8'); return rgb,alpha

def pixels(ds,w,size,rgb_bands,alpha):
    import cv2
    rgb=np.moveaxis(ds.read(rgb_bands,window=w),0,-1); valid=np.all(ds.read_masks(rgb_bands,window=w)>0,axis=0)
    if alpha: valid &= ds.read(alpha,window=w)>0
    canvas=np.zeros((size,size,3),np.uint8); v=np.zeros((size,size),bool); h,k=valid.shape; canvas[:h,:k]=rgb; v[:h,:k]=valid; canvas[~v]=0
    if size==1024: return canvas,v,v
    weight=v.astype(np.float32); method=cv2.INTER_AREA if size>1024 else cv2.INTER_LINEAR
    denom=cv2.resize(weight,(1024,1024),interpolation=method)
    numer=cv2.resize(canvas.astype(np.float32)*weight[...,None],(1024,1024),interpolation=method)
    z=np.divide(numer,denom[...,None],out=np.zeros_like(numer),where=denom[...,None]>1e-6)
    nv=(cv2.resize(v.astype(np.uint8),(1024,1024),interpolation=cv2.INTER_NEAREST)>0)&(denom>1e-6)
    z=np.clip(np.rint(z),0,255).astype(np.uint8); z[~nv]=0
    return z,nv,v

def poly(mask,affine):
    geoms=[]
    for g,value in shapes(mask.astype(np.uint8),mask=mask,transform=affine,connectivity=4):
        p=make_valid(shape(g))
        def parts(q):
            if q.geom_type=='Polygon': return [q]
            if hasattr(q,'geoms'): return [x for z in q.geoms for x in parts(z)]
            return []
        geoms.extend(parts(p))
    if not geoms: return None
    g=unary_union(geoms); need(g.is_valid and g.geom_type in ('Polygon','MultiPolygon'),'Mask topology')
    expected=float(mask.sum())*abs(affine.a*affine.e-affine.b*affine.d)
    need(math.isclose(g.area,expected,rel_tol=1e-6,abs_tol=1e-6),'Mask/geometry area parity'); return g

def get_model(cache):
    import torch
    from torchvision.models.detection import maskrcnn_resnet50_fpn_v2
    from torchvision.models.detection.faster_rcnn import FastRCNNPredictor
    from torchvision.models.detection.mask_rcnn import MaskRCNNPredictor
    release=ROOT/'01_baseline_snapshot/release/configuration'
    c=read(release/'inference.json'); m=c['components']['M3']; need(c['internal_imgsz']==640 and c['normalized_tile_size']==1024 and c['mask_threshold']==.5 and m['checkpoint']==MODEL_NAME and m['confidence']==.5 and m['nms']==.5,'Frozen M3 config mismatch')
    entries=[x for x in read(release/'model_registry.json')['detectors'] if x['name']==MODEL_NAME]; need(len(entries)==1 and entries[0]['sha256']==MODEL_SHA and entries[0]['family']=='MASKRCNN','Frozen model identity')
    entry=entries[0]; cache.mkdir(parents=True,exist_ok=True); p=cache/'maskrcnn_v2_best_ap.pth'
    if not p.is_file() or sha(p)!=MODEL_SHA:
        s=entry['storage']; tmp=p.with_suffix('.part')
        try:
            if s['type']=='ZIP_MEMBER':
                with zipfile.ZipFile(s['archive']) as z,z.open(s['member']) as a,tmp.open('wb') as b: shutil.copyfileobj(a,b,8*1024*1024)
            elif s['type']=='FILE': shutil.copyfile(s['path'],tmp)
            else: raise RuntimeError('Unknown checkpoint storage')
            need(sha(tmp)==MODEL_SHA,'Checkpoint checksum'); os.replace(tmp,p)
        finally: tmp.unlink(missing_ok=True)
    device=torch.device('cuda' if torch.cuda.is_available() else 'cpu'); print('[MODEL] M3 verified; device:',device,flush=True)
    model=maskrcnn_resnet50_fpn_v2(weights=None,weights_backbone=None,min_size=640,max_size=640,box_score_thresh=.05,box_nms_thresh=.5,box_detections_per_img=300)
    model.roi_heads.box_predictor=FastRCNNPredictor(model.roi_heads.box_predictor.cls_score.in_features,2)
    model.roi_heads.mask_predictor=MaskRCNNPredictor(model.roi_heads.mask_predictor.conv5_mask.in_channels,256,2)
    d=torch.load(p,map_location='cpu',weights_only=True); state=d.get('state_dict',d.get('model_state_dict',d)); model.load_state_dict(state,strict=True); del state,d
    model.to(device).float().eval(); model.roi_heads.score_thresh=.5; model.roi_heads.nms_thresh=.5; model.roi_heads.detections_per_img=300
    return model,device

def arbitrate(records,geoms,pixel_area):
    """Overlap components: complete cross-window duplicate clique or abstention.
    Does not fuse masks or claim biological identity. Any weak edge blocks selection."""
    keys=sorted(geoms); tree=STRtree([geoms[k] for k in keys]); adj={k:set() for k in keys}; edges=[]; edge_map={}
    for i,k in enumerate(keys):
        g=geoms[k]
        for j in tree.query(g,predicate='intersects'):
            j=int(j)
            if j<=i: continue
            l=keys[j]; q=geoms[l]; a=g.intersection(q).area
            if a<=pixel_area*POLICY['overlap_tolerance_pixels']: continue
            iou=a/(g.area+q.area-a); strong=records[k]['window_id']!=records[l]['window_id'] and iou>=POLICY['duplicate_iou']
            e=dict(left=k,right=l,intersection_m2=a,iou=iou,kind='CROSS_WINDOW_HIGH_IOU' if strong else 'POSSIBLE_CONFLICT'); edges.append(e); edge_map[frozenset((k,l))]=strong; adj[k].add(l); adj[l].add(k)
    groups=[]; preferred=[]; pending=set(keys)
    while pending:
        start=min(pending); found={start}; stack=[start]
        while stack:
            for k in sorted(adj[stack.pop()]-found): found.add(k); stack.append(k)
        pending-=found; members=sorted(found); gid=f'LIVE_G{len(groups)+1:06d}'
        clique=all(edge_map.get(frozenset((k,l)),False) for i,k in enumerate(members) for l in members[i+1:])
        interior=[k for k in members if not records[k]['border_or_nodata']]
        selected=None
        if not clique: status='ABSTAIN_SPATIAL_CONFLICT'
        elif not interior: status='ABSTAIN_TRUNCATION'
        else:
            # Pick an existing intact mask, not a union. Raw score only a tie-break.
            selected=min(interior,key=lambda k:(records[k]['polygon_parts'], -records[k]['raw_detector_score'],k))
            status='REVIEW_CROSS_WINDOW_REPRESENTATIVE' if len(members)>1 else 'REVIEW_SINGLE_VIEW'; preferred.append(selected)
        groups.append(dict(group_id=gid,candidate_ids=members,review_state=status,default_review_id=selected,identity_confirmed=False,inventory_mutation_allowed=False))
        for k in members: records[k].update(group_id=gid,review_state=status,default_review=(k==selected))
    return groups,edges,preferred

def export(out,records,geoms,selected):
    t=Transformer.from_crs(32614,4326,always_xy=True); metric=[]; web=[]; audit=[]
    for k in sorted(geoms):
        g=geoms[k]; p=records[k]; metric.append(dict(type='Feature',geometry=mapping(g),properties=p))
        q=transform(t.transform,g)
        if not q.is_valid or q.is_empty or q.geom_type not in ('Polygon','MultiPolygon'):
            audit.append(dict(candidate_id=k,status='OMITTED_INVALID_WEB_GEOMETRY')); continue
        web.append(dict(type='Feature',geometry=mapping(q),properties=p)); audit.append(dict(candidate_id=k,status='DIRECT'))
    def fc(fs): return dict(type='FeatureCollection',features=fs)
    write(out/'candidate_catalog_metric.json',dict(crs='EPSG:32614',**fc(metric)))
    write(out/'candidate_catalog.geojson',fc(web)); write(out/'default_review.geojson',fc([f for f in web if f['properties']['candidate_id'] in selected])); write(out/'web_projection_audit.json',audit)
    return len(web),sum(f['properties']['candidate_id'] in selected for f in web)

def self_test():
    from affine import Affine
    m=np.zeros((12,12),bool); m[1:4,2:6]=1; m[8,8]=1; g=poly(m,Affine(.02,0,100,0,-.02,200)); need(math.isclose(g.area,13*.0004,abs_tol=1e-9),'Polygon test')
    dev=box(0,0,20,20); res=box(15,15,25,25); need(allowed(box(1,1,2,2),dev,res,'DEVELOPMENT_SMOKE') and not allowed(box(14,14,15,15),dev,res,'DEVELOPMENT_SMOKE'),'Scope test')
    geoms={'a':box(0,0,2,2),'b':box(.05,0,2.05,2),'c':box(10,0,12,2)}; r={k:dict(window_id=k,border_or_nodata=False,polygon_parts=1,raw_detector_score=.7) for k in geoms}
    groups,edges,chosen=arbitrate(r,geoms,.0004); need(len(chosen)==2 and len(edges)==1,'Duplicate test')
    geoms['d']=box(1,0,3,2); r['d']=dict(window_id='d',border_or_nodata=False,polygon_parts=1,raw_detector_score=.9); groups,edges,chosen=arbitrate(r,geoms,.0004); need(chosen==['c'],'Weak conflict test')
    need(axis(30,10,7)==[0,7,14,20],'Grid edge test'); print('[TEST] Native area, scope, complete-link duplicate, weak conflict and grid passed')

# --- Live advanced evidence. All new masks are review-only. ---
ADV_POLICY={'version':'11A_LIVE_ADVANCED_1','probability_storage':'float16, nearest native grid; original binary masks authoritative','consensus':'mean probability and strict majority of positive observations, at least two positive votes','max_consensus_groups':12,'max_consensus_pixels':6000000,'sam_core_retention_min':.95,'sam_area_ratio_range':[.85,1.20],'sam_foreign_overlap_tolerance_pixels':1,'sam_padding_m':.75,'max_sam_crop_pixels':3000000,'dino_factors':[2,4],'dino_min_purity':.9,'dino_min_patches':4,'advanced_candidates_are_review_only':True}
SAM_SHA='6d1aa6f30de5c92224f8172114de081d104bbd23dd9dc5c58996f0cad5dc4d38'
SAM_COMMIT='2b90b9f5ceec907a1c18123530e92e794ad901a4'
DINO_SHA='ae1e99fcefd534ed978cdeb8326f08030c96e28b7a81ffcbc98a857c84d14be1'
DINO_REV='ed25f3a31f01632728cabb09d1542f84ab7b0056'

def native_mask(out,r,tiles):
    t=tiles[r['window_id']]; size=t['native_canvas_size']; n=size*size
    with np.load(out/r['mask_file'],allow_pickle=False) as z:
        i=r['mask_index']; need(str(z['candidate_ids'][i])==r['candidate_id'] and list(z['shape'])==[size,size] and np.allclose(z['affine'],t['affine'],rtol=0,atol=1e-9),'Native source identity')
        raw=np.unpackbits(z['raw_native_packed'][i],count=n).reshape(size,size).astype(bool); v=np.unpackbits(z['valid_native_packed'],count=n).reshape(size,size).astype(bool)
        p=z['native_probability_f16'][i].astype(np.float32)
    need(p.shape==v.shape and np.isfinite(p).all() and 0<=p.min()<=p.max()<=1 and int((raw&v).sum())==r['valid_native_pixels'],'Native evidence parity')
    return raw&v,v,p

def consensus_arrays(observations,shape_):
    count=np.zeros(shape_,np.uint16); votes=np.zeros(shape_,np.uint16); total=np.zeros(shape_,np.float32)
    for sl,m,v,p in observations:
        need(m.shape==v.shape==p.shape and not (m&~v).any(),'Consensus grid')
        count[sl]+=v; votes[sl]+=m; total[sl]+=np.where(v,p,0)
    mean=np.divide(total,count,out=np.zeros_like(total),where=count>0)
    core=(votes>=2)&(votes.astype(np.uint32)*2>count)&(mean>=.5)
    return core,count,votes,mean

def groups_consensus(out,ds,records,geoms,groups,tiles,dev,res,mode):
    from affine import Affine
    audit=[]; result=[]; (out/'advanced_masks').mkdir(exist_ok=True)
    for group in groups:
        members=group['candidate_ids']; row=dict(group_id=group['group_id'],member_count=len(members),status='NOT_ELIGIBLE',geometry_approved=False)
        if group['review_state']!='REVIEW_CROSS_WINDOW_REPRESENTATIVE': audit.append(row); continue
        if len(result)>=ADV_POLICY['max_consensus_groups']: row['status']='BUDGET'; audit.append(row); continue
        ts=[tiles[records[k]['window_id']] for k in members]; need(len({t['window_id'] for t in ts})==len(ts),'Repeated consensus view')
        x=min(t['col_off'] for t in ts); y=min(t['row_off'] for t in ts); xx=max(t['col_off']+t['width'] for t in ts); yy=max(t['row_off']+t['height'] for t in ts)
        if (xx-x)*(yy-y)>ADV_POLICY['max_consensus_pixels']: row['status']='PIXEL_BUDGET'; audit.append(row); continue
        observations=[]
        for k,t in zip(members,ts):
            m,v,p=native_mask(out,records[k],tiles); h,w=t['height'],t['width']; j,i=t['row_off']-y,t['col_off']-x
            observations.append(((slice(j,j+h),slice(i,i+w)),m[:h,:w],v[:h,:w],p[:h,:w]))
        core,count,votes,mean=consensus_arrays(observations,(yy-y,xx-x)); del observations
        row.update(common_valid_pixels=int((count>=2).sum()),core_pixels=int(core.sum()),positive_union_pixels=int((votes>0).sum()),mean_probability_on_core=float(mean[core].mean()) if core.any() else None)
        if not core.any(): row['status']='EMPTY_CORE'; audit.append(row); continue
        af=ds.transform*Affine.translation(x,y); g=poly(core,af); need(allowed(g,dev,res,mode),'Consensus scope')
        cid='CONS:'+group['group_id']; rel=f'advanced_masks/{cid.replace(":","_")}.npz'; np.savez_compressed(out/rel,mask=core,coverage_count=count,positive_votes=votes,mean_probability=mean.astype(np.float16),affine=np.array(list(af)[:6]))
        rep=geoms[group['default_review_id']]; row.update(status='CONSENSUS_CORE_REVIEW_ONLY',candidate_id=cid,area_m2=float(g.area),representative_retention=float(g.intersection(rep).area/rep.area),mask_file=rel)
        result.append((cid,g,dict(candidate_id=cid,group_id=group['group_id'],kind='LIVE_PROBABILITY_CORE',parent_ids=members,mask_file=rel,area_m2=float(g.area),diameter_equivalent_m=2*math.sqrt(g.area/math.pi),geometry_approved=False,identity_confirmed=False,inventory_mutation_allowed=False,confidence_calibrated=False))); audit.append(row)
    return audit,result

def load_sam_live():
    import torch, subprocess, sam2
    from sam2.build_sam import build_sam2
    from sam2.sam2_image_predictor import SAM2ImagePredictor
    need(torch.cuda.is_available(),'SAM requires CUDA in this profile')
    origin=Path(sam2.__file__).resolve().parent
    repo=subprocess.check_output(['git','-C',str(origin),'rev-parse','--show-toplevel'],text=True).strip()
    commit=subprocess.check_output(['git','-C',repo,'rev-parse','HEAD'],text=True).strip(); need(commit==SAM_COMMIT,'SAM source commit mismatch')
    need(not subprocess.check_output(['git','-C',repo,'status','--porcelain','--untracked-files=no'],text=True).strip(),'SAM tracked files modified')
    opts=[]
    if os.getenv('SIGMAD_SAM_CHECKPOINT'): opts.append(Path(os.environ['SIGMAD_SAM_CHECKPOINT']))
    # Read verified historical protocol only to recover checkpoint location.
    d=verified('09_scientific_validation/expanded_pilot','latest_expanded_validation.json','EPV_20261215_202827_441318','EXPANDED_VALIDATION_DESIGN_READY')
    protocol=read(art(d,'private_registry/frozen_protocol.json')); ext=protocol['experiments']['08B']; ep=Path(ext['report']); need(ep.is_file() and sha(ep)==ext['report_sha256'],'Historical external model report')
    er=read(ep); e=er['external_model']; need(e['checkpoint_sha256']==SAM_SHA,'SAM historical model hash')
    opts.append(Path(e['checkpoint'])); opts+=list(Path('/content').glob('*/sam2.1_hiera_small.pt'))+list(Path('/content').glob('*/*/sam2.1_hiera_small.pt'))
    p=next((p for p in opts if p.is_file() and sha(p)==SAM_SHA),None); need(p is not None,'Verified SAM checkpoint not found; restore 08A or set SIGMAD_SAM_CHECKPOINT')
    torch.manual_seed(42); torch.cuda.manual_seed_all(42)
    model=build_sam2('configs/sam2.1/sam2.1_hiera_s.yaml',str(p),device='cuda',mode='eval'); need(sum(p.numel() for p in model.parameters())==46060354,'SAM architecture mismatch')
    return SAM2ImagePredictor(model.eval()),dict(checkpoint_sha256=SAM_SHA,commit=commit)

def load_dino_live():
    import torch
    from huggingface_hub import hf_hub_download
    from transformers import Dinov2Model
    need(torch.cuda.is_available(),'DINO requires CUDA in this profile')
    w=Path(hf_hub_download('facebook/dinov2-small','model.safetensors',revision=DINO_REV,local_files_only=True)); c=Path(hf_hub_download('facebook/dinov2-small','config.json',revision=DINO_REV,local_files_only=True))
    need(sha(w)==DINO_SHA and w.parent==c.parent,'DINO checkpoint mismatch')
    m,info=Dinov2Model.from_pretrained(str(w.parent),local_files_only=True,use_safetensors=True,output_loading_info=True,trust_remote_code=False)
    need(not any(info.get(k) for k in ('missing_keys','mismatched_keys','error_msgs')) and m.config.patch_size==14 and m.config.hidden_size==384,'DINO model load mismatch')
    return m.eval().requires_grad_(False).to('cuda'),dict(checkpoint_sha256=DINO_SHA,revision=DINO_REV)

def dino_tokens(rgb,valid,factor,model):
    import torch
    block=14*factor; h,w=valid.shape; ph=(-h)%block; pw=(-w)%block
    z=(rgb.astype(np.float32)/255.-np.array([.485,.456,.406],np.float32))/np.array([.229,.224,.225],np.float32); z[~valid]=0; z=np.pad(z,((0,ph),(0,pw),(0,0)))
    inp=torch.from_numpy(z.transpose(2,0,1).copy()).unsqueeze(0).cuda(); inp=torch.nn.functional.avg_pool2d(inp,factor,factor); gh,gw=inp.shape[-2]//14,inp.shape[-1]//14
    with torch.inference_mode(): t=model(pixel_values=inp).last_hidden_state
    need(tuple(t.shape)==(1,gh*gw+1,384),'DINO token grid'); a=torch.nn.functional.normalize(t[0,1:].float(),dim=-1).cpu().numpy().reshape(gh,gw,384); need(np.isfinite(a).all(),'DINO nonfinite'); return a

def patch_fraction(m,b):
    h,w=m.shape; x=np.pad(m.astype(np.float32),((0,(-h)%b),(0,(-w)%b))); return x.reshape(x.shape[0]//b,b,x.shape[1]//b,b).mean(axis=(1,3))
def descriptors(tok,m,valid,b):
    sel=(patch_fraction(m&valid,b)>=ADV_POLICY['dino_min_purity'])&(patch_fraction(valid,b)==1); a=tok[sel]; n=len(a)
    if n<ADV_POLICY['dino_min_patches']: return None,n
    q=a.mean(axis=0); norm=np.linalg.norm(q); return (q/norm if norm>1e-10 else None),n

def visual_compare(tok,core,added,external,valid,b):
    c,n=descriptors(tok,core,valid,b); a,na=descriptors(tok,added,valid,b); e,ne=descriptors(tok,external,valid,b)
    return dict(core_patches=n,added_patches=na,exterior_patches=ne,added_to_core_cosine=float(np.clip(a@c,-1,1)) if a is not None and c is not None else None,added_to_exterior_cosine=float(np.clip(a@e,-1,1)) if a is not None and e is not None else None)

def sam_gate(core,m,foreign_area,pa):
    retained=float((m&core).sum()/core.sum()); ratio=float(m.sum()/core.sum()); labels,n=label(m); sizes=np.bincount(labels.ravel())[1:]; largest=float(sizes.max()/m.sum()) if m.any() else 0.
    reasons=[]
    if retained<.95: reasons.append('CORE_RETENTION')
    if not .85<=ratio<=1.2: reasons.append('AREA_RATIO')
    if largest<.95: reasons.append('FRAGMENTATION')
    if foreign_area>pa+1e-9: reasons.append('FOREIGN_OVERLAP')
    return dict(core_retention=retained,area_ratio=ratio,components=int(n),largest_component_fraction=largest,foreign_overlap_m2=float(foreign_area),reasons=reasons,passes_geometry_gate=not reasons)

def sam_review(out,ds,records,geoms,groups,tiles,dev,res,mode,max_sam,enable_dino,rgb_bands,alpha):
    import torch, gc
    from scipy.ndimage import distance_transform_edt
    from rasterio.features import rasterize
    audit=[]; visual=[]; result=[]; runtime={}; calls=0; encodes=0
    if max_sam==0: return audit,visual,result,dict(sam_status='DISABLED',dino_status='DISABLED',sam_calls=0,dino_encodes=0)
    # Only clean single/cross-window groups, plus isolated truncation. Never resolve a weak-conflict component by SAM.
    targets=[]
    for group in groups:
        state=group['review_state']; cid=group['default_review_id']; ids=group['candidate_ids']
        if state=='ABSTAIN_TRUNCATION' and len(ids)==1: cid=ids[0]
        if cid is not None: targets.append((0 if records[cid]['border_or_nodata'] else 1, -records[cid]['polygon_parts'],cid,group))
    targets.sort(key=lambda x:x[:3]); contexts=[]
    for _,__,cid,group in targets:
        if len(contexts)>=max_sam: break
        g=geoms[cid]; row=dict(parent_id=cid,group_id=group['group_id'],status='CONTEXT_BLOCKED'); win=None
        for pad in (.75,.25,0.):
            l,b,r,t=g.bounds; c0,r0=~ds.transform*(l-pad,t+pad); c1,r1=~ds.transform*(r+pad,b-pad); x=max(0,math.floor(c0)); y=max(0,math.floor(r0)); xx=min(ds.width,math.ceil(c1)); yy=min(ds.height,math.ceil(r1)); w=Window(x,y,xx-x,yy-y)
            if w.width*w.height<=ADV_POLICY['max_sam_crop_pixels'] and w.width>0 and w.height>0 and allowed(rect(ds,w),dev,res,mode): win=w; break
        if win is None: audit.append(row); continue
        af=ds.window_transform(win); rgb=np.moveaxis(ds.read(rgb_bands,window=win),0,-1); v=np.all(ds.read_masks(rgb_bands,window=win)>0,axis=0)
        if alpha: v &= ds.read(alpha,window=win)>0
        rgb[~v]=0; core=rasterize([(mapping(g),1)],out_shape=v.shape,transform=af,dtype='uint8').astype(bool)&v
        need(int(core.sum())==records[cid]['valid_native_pixels'],'SAM parent mask parity')
        dist=distance_transform_edt(np.pad(core,1))[1:-1,1:-1]; iy,ix=np.unravel_index(np.argmax(dist),dist.shape)
        if dist[iy,ix]<3: row['status']='NO_INTERIOR_PROMPT'; audit.append(row); continue
        foreign=unary_union([q for k,q in geoms.items() if k not in group['candidate_ids'] and q.intersects(rect(ds,win))]); contexts.append((cid,group,af,rgb,v,core,foreign,ix,iy)); row['status']='READY'; audit.append(row)
    if not contexts: return audit,visual,result,dict(sam_status='NO_SAFE_CONTEXT',dino_status='NOT_RUN',sam_calls=0,dino_encodes=0)
    try: predictor,ident=load_sam_live(); runtime.update(sam_status='LOADED',sam_model=ident)
    except Exception as e:
        return audit,visual,result,dict(sam_status='UNAVAILABLE',sam_error=f'{type(e).__name__}: {e}',dino_status='NOT_RUN',sam_calls=0,dino_encodes=0)
    completed=[]
    for cid,group,af,rgb,v,core,foreign,ix,iy in contexts:
        yy,xx=np.where(core); bbox=np.array([max(0,xx.min()-4),max(0,yy.min()-4),min(v.shape[1]-1,xx.max()+4),min(v.shape[0]-1,yy.max()+4)],np.float32)
        try:
            with torch.inference_mode():
                predictor.set_image(np.ascontiguousarray(rgb)); logits,scores,_=predictor.predict(point_coords=np.array([[ix,iy]],np.float32),point_labels=np.array([1],np.int32),box=bbox,multimask_output=True,return_logits=True)
            calls+=1; logits=np.asarray(logits); scores=np.asarray(scores).reshape(-1); need(logits.ndim==3 and logits.shape[1:]==v.shape and len(scores)==len(logits) and np.isfinite(logits).all() and np.isfinite(scores).all(),'SAM output dimensions')
            entries=[]
            for i,logit in enumerate(logits):
                raw=logit>0; m=raw&v; sid=f'SAM:{cid}:{i}'; row=dict(parent_id=cid,group_id=group['group_id'],candidate_id=sid,sam_predicted_iou=float(scores[i]),geometry_approved=False)
                if not m.any(): row['status']='EMPTY'; audit.append(row); continue
                g=poly(m,af); need(allowed(g,dev,res,mode),'SAM scope'); metrics=sam_gate(core,m,g.intersection(foreign).area,abs(af.a*af.e)); row.update(metrics)
                if (raw&~v).any() or m[0].any() or m[-1].any() or m[:,0].any() or m[:,-1].any(): row['reasons'].append('CROP_OR_NODATA_TRUNCATION'); row['passes_geometry_gate']=False
                rel=f'advanced_masks/{sid.replace(":","_")}.npz'; np.savez_compressed(out/rel,mask=m,parent_mask=core,valid_mask=v,affine=np.array(list(af)[:6])); row.update(status='SAM_REVIEW_ONLY' if row['passes_geometry_gate'] else 'SAM_GATE_REJECTED',mask_file=rel,area_m2=float(g.area)); audit.append(row)
                if row['passes_geometry_gate']:
                    p=dict(candidate_id=sid,group_id=group['group_id'],kind='LIVE_SAM_REVIEW',parent_ids=[cid],mask_file=rel,area_m2=float(g.area),diameter_equivalent_m=2*math.sqrt(g.area/math.pi),geometry_approved=False,identity_confirmed=False,inventory_mutation_allowed=False,confidence_calibrated=False); result.append((sid,g,p)); entries.append((sid,m))
            if entries: completed.append((cid,rgb,v,core,entries,af))
        except Exception as e: audit.append(dict(parent_id=cid,group_id=group['group_id'],status='SAM_RUNTIME_ERROR',error=f'{type(e).__name__}: {e}'))
        finally: predictor.reset_predictor()
    del predictor; gc.collect(); torch.cuda.empty_cache(); runtime.update(sam_status='COMPLETED_WITH_ERRORS' if any(x['status']=='SAM_RUNTIME_ERROR' for x in audit) else 'COMPLETED',sam_calls=calls)
    if not enable_dino or not completed: runtime.update(dino_status='DISABLED' if not enable_dino else 'NO_SAM_GATE_PASS',dino_encodes=0); return audit,visual,result,runtime
    try: dino,ident=load_dino_live(); runtime.update(dino_status='LOADED',dino_model=ident)
    except Exception as e: runtime.update(dino_status='UNAVAILABLE',dino_error=f'{type(e).__name__}: {e}',dino_encodes=0); return audit,visual,result,runtime
    for cid,rgb,v,core,entries,af in completed:
        for f in ADV_POLICY['dino_factors']:
            try:
                tok=dino_tokens(rgb,v,f,dino); encodes+=1
                for sid,m in entries:
                    external=(~m)&(~core)&v&(distance_transform_edt(~m,sampling=(abs(af.e),af.a))<=.3)
                    row=visual_compare(tok,core&m,m&~core,external,v,14*f); row.update(candidate_id=sid,factor=f,status='DESCRIPTIVE_ONLY' if row['added_to_core_cosine'] is not None and row['added_to_exterior_cosine'] is not None else 'INSUFFICIENT_PURE_PATCHES'); visual.append(row)
            except Exception as e: visual.append(dict(parent_id=cid,factor=f,status='DINO_RUNTIME_ERROR',error=f'{type(e).__name__}: {e}'))
    del dino; gc.collect(); torch.cuda.empty_cache(); runtime.update(dino_status='COMPLETED_WITH_ERRORS' if any(x['status']=='DINO_RUNTIME_ERROR' for x in visual) else 'COMPLETED',dino_encodes=encodes); return audit,visual,result,runtime

def advanced_export(out,items):
    t=Transformer.from_crs(32614,4326,always_xy=True); metric=[]; web=[]; audit=[]
    for cid,g,p in items:
        metric.append(dict(type='Feature',geometry=mapping(g),properties=p)); q=transform(t.transform,g); ok=q.is_valid and not q.is_empty and q.geom_type in ('Polygon','MultiPolygon'); audit.append(dict(candidate_id=cid,status='DIRECT' if ok else 'OMITTED_INVALID_WEB_GEOMETRY'))
        if ok: web.append(dict(type='Feature',geometry=mapping(q),properties=p))
    write(out/'advanced_review_metric.json',dict(type='FeatureCollection',crs='EPSG:32614',features=metric)); write(out/'advanced_review.geojson',dict(type='FeatureCollection',features=web)); write(out/'advanced_projection_audit.json',audit); return len(web)

def advanced_test():
    v=np.ones((3,3),bool); m=v.copy(); p=np.full((3,3),.8,np.float32); sl=(slice(None),slice(None)); c,n,k,a=consensus_arrays([(sl,m,v,p),(sl,m,v,p)],v.shape); need(c.all() and (n==2).all(),'Consensus test')
    c,*_=consensus_arrays([(sl,m,v,p),(sl,~m,v,1-p)],v.shape); need(not c.any(),'Tie abstention')
    c,*_=consensus_arrays([(sl,m,v,p)],v.shape); need(not c.any(),'Single view not consensus')
    need(sam_gate(m,m,0,.01)['passes_geometry_gate'] and not sam_gate(m,m,1,.01)['passes_geometry_gate'],'SAM overlap gate'); need(patch_fraction(np.ones((15,15),bool),14).shape==(2,2),'Patch alignment'); print('[TEST] Live consensus, tie abstention, SAM gates and patch grid passed')


def main(raster_path=None,mode='DEVELOPMENT_SMOKE',max_base_tiles=6,max_adaptive_tiles=6,max_sam_contexts=3,enable_dino=True):
    import cv2, torch, gc
    self_test(); advanced_test(); need(0<=max_sam_contexts<=12,"Invalid SAM budget"); need(mode=='OPERATIONAL_FULL','Operational driver only; scientific release remains separate'); need(1<=max_base_tiles<=2000 and 0<=max_adaptive_tiles<=2000,'Invalid budget')
    dev,res,lineage=scope(); path=Path(raster_path or RASTER); need(path.is_file(),'Raster not found: '+str(path))
    digest=sha(path)
    if mode=='DEVELOPMENT_SMOKE': need(digest==RAS_SHA,'Smoke must use the verified reference raster')
    else: need(mode=='OPERATIONAL_FULL','Invalid operational mode')
    # Reject external mask/overview/world files, avoiding untracked pixel inputs.
    with rasterio.open(path) as ds:
        need(all(Path(f).resolve()==path.resolve() for f in ds.files),'External raster sidecars unsupported; create self-contained GeoTIFF')
        need(ds.driver=='GTiff' and ds.crs and ds.crs.to_epsg()==32614 and ds.transform.a>0 and ds.transform.e<0 and abs(ds.transform.b)<1e-12 and abs(ds.transform.d)<1e-12,'First live profile requires north-up GeoTIFF EPSG:32614')
        need(.01<=ds.transform.a<=.04 and .01<=abs(ds.transform.e)<=.04 and math.isclose(ds.transform.a,abs(ds.transform.e),rel_tol=.01),'First profile requires near-square 1–4 cm GSD')
        need((OUT.parent/'exposure.json').is_file(),'Missing persistent exposure ledger'); exposure=read(OUT.parent/'exposure.json'); need(exposure['source_sha256']==digest and exposure['upstream']==lineage and exposure['mode']==mode and exposure['benchmark_eligible'] is False and exposure['state']=='POTENTIAL_EXPOSURE_RECORDED','Operational exposure ledger mismatch')
        rgb,alpha=bands(ds); pa=abs(ds.transform.a*ds.transform.e); size=round(POLICY['tile_side_m']/ds.transform.a); stride=max(1,round(size*POLICY['stride_fraction'])); base,pool=windows(ds,size,stride,dev,res,mode,max_base_tiles)
        print('[PLAN]',len(base),'base windows;',pool,'eligible grid windows; native size',size,flush=True)
        model,device=get_model(Path('/content/SIGMAD_V4_CACHE/models'))
        rid=datetime.now(timezone.utc).strftime('ALR_%Y%m%d_%H%M%S_%f'); out=OUT/rid; out.mkdir(parents=True,exist_ok=False); (out/'masks').mkdir()
        records={}; geoms={}; tiles=[]; seen=set(); suggestions=[]; calls=0; t0=time.monotonic()
        def key(w): return tuple(map(int,(w.col_off,w.row_off,w.width,w.height)))
        def process(w,stage,parent=None):
            nonlocal calls
            need(allowed(rect(ds,w),dev,res,mode),'Protected window'); k=key(w); need(k not in seen,'Duplicate input window'); seen.add(k)
            tid=f'W{len(tiles)+1:05d}'; a=ds.window_transform(w); image,nv,v=pixels(ds,w,size,rgb,alpha); invalid=binary_dilation(~v); nvalid=int(v.sum()); row=dict(window_id=tid,stage=stage,parent_candidate_id=parent,col_off=k[0],row_off=k[1],width=k[2],height=k[3],native_canvas_size=size,native_valid_pixels=nvalid,affine=list(a)[:6],status='EMPTY_NODATA',raw_predictions=0,exported_candidates=0,rejected_empty=0,elapsed_s=0.0)
            tiles.append(row)
            if not nvalid: print('[SKIP]',tid,'NoData',flush=True); return
            t=time.monotonic(); tensor=torch.from_numpy(image.copy()).permute(2,0,1).to(device=device,dtype=torch.float32)/255
            with torch.inference_mode(): pred=model([tensor])[0]
            calls+=1; scores=pred['scores'].detach().cpu().numpy(); labels=pred['labels'].detach().cpu().numpy(); masks=pred['masks'][:,0].detach().cpu().numpy(); del pred,tensor
            need(masks.shape[1:]==(1024,1024) and len(scores)==len(masks)==len(labels),'M3 output dimensions')
            row.update(status='INFERRED',raw_predictions=len(scores)); packed=[]; probs=[]; pids=[]
            for i,(score,cls,prob) in enumerate(zip(scores,labels,masks)):
                need(int(cls)==1 and np.isfinite(score) and 0<=score<=1,'Unexpected M3 output')
                need(np.isfinite(prob).all() and 0<=prob.min()<=prob.max()<=1,"Invalid detector probability")
                raw=prob>=.5
                if size!=1024:
                    raw=cv2.resize(raw.astype(np.uint8),(size,size),interpolation=cv2.INTER_NEAREST)>0
                    prob=cv2.resize(prob,(size,size),interpolation=cv2.INTER_NEAREST)
                m=raw&v
                if not m.any(): row['rejected_empty']+=1; continue
                cid=f'{tid}:M3:{i+1:04d}'; g=poly(m,a); need(g is not None and allowed(g,dev,res,mode),'Output scope')
                margin=max(1,round(size*8/1024)); edge=bool(m[:margin].any() or m[-margin:].any() or m[:,:margin].any() or m[:,-margin:].any()); nodata=bool((m&invalid).any() or (raw&~v).any()); parts=1 if g.geom_type=='Polygon' else len(g.geoms)
                records[cid]=dict(candidate_id=cid,window_id=tid,stage=stage,raw_detector_score=float(score),area_m2=float(g.area),diameter_equivalent_m=2*math.sqrt(g.area/math.pi),polygon_parts=parts,raw_native_pixels=int(raw.sum()),valid_native_pixels=int(m.sum()),touches_window_margin=edge,touches_nodata=nodata,border_or_nodata=edge or nodata,geometry_approved=False,species_confirmed=False,confidence_calibrated=False,mask_file=f'masks/{tid}.npz',mask_index=len(pids)); geoms[cid]=g
                packed.append(np.packbits(raw.ravel())); probs.append(prob.astype(np.float16)); pids.append(cid); row['exported_candidates']+=1
                if stage=='BASE' and edge:
                    # Center a new input on the visible-mask centroid, not on a historical prediction.
                    c,r=~ds.transform*(g.centroid.x,g.centroid.y); x=max(0,min(max(0,ds.width-size),round(c-size/2))); y=max(0,min(max(0,ds.height-size),round(r-size/2))); w2=Window(x,y,min(size,ds.width-x),min(size,ds.height-y)); suggestions.append((cid,w2))
            width=(size*size+7)//8
            np.savez_compressed(out/'masks'/f'{tid}.npz',raw_native_packed=np.stack(packed) if packed else np.empty((0,width),np.uint8),native_probability_f16=np.stack(probs) if probs else np.empty((0,size,size),np.float16),valid_native_packed=np.packbits(v.ravel()),candidate_ids=np.asarray(pids,dtype=str),shape=np.asarray([size,size]),affine=np.asarray(list(a)[:6]))
            row['elapsed_s']=time.monotonic()-t; print('[INFER]',tid,stage,'predictions',len(scores),'exported',len(pids),'s',round(row['elapsed_s'],2),flush=True)
        for w in base: process(w,'BASE')
        adaptive=[]; considered=set()
        for parent,w in suggestions:
            k=key(w); source=records[parent]['window_id']; reason=None
            if k in seen or k in considered: reason='DUPLICATE_WINDOW'
            elif not allowed(rect(ds,w),dev,res,mode): reason='SCOPE_BLOCKED'
            elif source in {x['source_window'] for x in adaptive if x['status']=='EXECUTED'}: reason='PER_BASE_BUDGET'
            elif sum(x['status']=='EXECUTED' for x in adaptive)>=max_adaptive_tiles: reason='GLOBAL_BUDGET'
            else: process(w,'ADAPTIVE',parent); reason='EXECUTED'
            if reason=='EXECUTED': considered.add(k)
            adaptive.append(dict(parent_candidate_id=parent,source_window=source,window=list(k),status=reason))
        need(calls>0,'No valid image window inferred; no live result published')
        groups,edges,preferred=arbitrate(records,geoms,pa); webn,webp=export(out,records,geoms,preferred)
        # Free detector before loading other networks, preserving its original outputs.
        del model; gc.collect()
        if torch.cuda.is_available(): torch.cuda.empty_cache()
        tilemap={t['window_id']:t for t in tiles}
        ca,cores=groups_consensus(out,ds,records,geoms,groups,tilemap,dev,res,mode)
        sa,va,sams,extra=sam_review(out,ds,records,geoms,groups,tilemap,dev,res,mode,max_sam_contexts,enable_dino,rgb,alpha)
        write(out/'probability_consensus_audit.json',ca); write(out/'sam_live_audit.json',sa); write(out/'dino_live_audit.json',va); write(out/'advanced_runtime_status.json',extra); write(out/'advanced_policy.json',ADV_POLICY)
        advanced_web=advanced_export(out,cores+sams)
        write(out/'window_audit.json',tiles); write(out/'adaptive_audit.json',adaptive); write(out/'review_groups.json',groups); write(out/'conflict_edges.json',edges); write(out/'candidate_quality.json',list(records.values())); write(out/'policy.json',POLICY)
        stats=dict(base_windows=len(base),adaptive_windows=sum(x['stage']=='ADAPTIVE' for x in tiles),new_neural_inferences=calls,raw_predictions=sum(x['raw_predictions'] for x in tiles),native_candidates=len(records),review_groups=len(groups),review_state_counts=dict(Counter(x['review_state'] for x in groups)),default_review_candidates=len(preferred),web_candidates=webn,web_defaults=webp,adaptive_audit_counts=dict(Counter(x['status'] for x in adaptive)),reserved_geometry_exports=sum(not g.disjoint(res) for n,gs in [('candidate_catalog.geojson',geoms),('default_review.geojson',geoms),('advanced_review.geojson',{k:g for k,g,_ in cores+sams})] for f in read(out/n)['features'] for g in [gs[f['properties']['candidate_id']]]),automatic_inventory_mutations=0,accepted_geometries=0,elapsed_s=round(time.monotonic()-t0,3))
        stats.update(probability_core_candidates=len(cores),sam_review_candidates=len(sams),advanced_web_candidates=advanced_web,sam_status=extra['sam_status'],dino_status=extra['dino_status'],sam_prompt_calls=extra['sam_calls'],dino_encodes=extra['dino_encodes']); need(sha(path)==digest,'Raster changed during processing')
        webfiles=['candidate_catalog.geojson','default_review.geojson','candidate_quality.json','review_groups.json','conflict_edges.json','window_audit.json','adaptive_audit.json','web_projection_audit.json','policy.json','advanced_review.geojson','advanced_projection_audit.json','probability_consensus_audit.json','sam_live_audit.json','dino_live_audit.json','advanced_runtime_status.json','advanced_policy.json']
        stats['reserved_geometry_count_definition']='Web feature entries touching reserved regions by native metric geometry across candidate, default and advanced layers; not unique trees'; stats['holdout_footprint_intersects']=exposure['holdout_footprint_intersects']; manifest=dict(schema_version='SIGMAD_V4_ADVANCED_LIVE_REVIEW_1',benchmark_eligible=False,operational_exposure_sha256=sha(OUT.parent/'exposure.json'),run_id=rid,scope=mode,metric_crs='EPSG:32614',web_crs='EPSG:4326',tree_count=None,inventory_mutation_allowed=False,production_ready=False,benchmark_ready=False,confidence_calibrated=False,source_sha256=digest,model_sha256=MODEL_SHA,artifact_hashes={n:sha(out/n) for n in webfiles})
        write(out/'web_manifest.json',manifest)
        with zipfile.ZipFile(out/'SIGMAD_V4_ADVANCED_LIVE_REVIEW.zip','w',zipfile.ZIP_DEFLATED) as z:
            for n in webfiles+['web_manifest.json']: z.write(out/n,n)
        report=dict(run_id=rid,status=STATUS,benchmark_eligible=False,operational_exposure_sha256=sha(OUT.parent/'exposure.json'),driver_sha256=sha(__file__),mode=mode,source_sha256=digest,source_raster=dict(filename=path.name,width=ds.width,height=ds.height,crs=str(ds.crs),affine=list(ds.transform)[:6],rgb_bands=rgb,alpha_band=alpha),model_sha256=MODEL_SHA,device=str(device),torch_version=str(torch.__version__),rasterio_version=str(rasterio.__version__),upstream=lineage,statistics=stats,advanced_runtime=extra,production_ready=False,benchmark_ready=False,confidence_calibrated=False,limitations=['Live M3 plus coverage-aware probability cores and bounded optional SAM/DINO; no automatic replacement or historical inventory linkage; advanced alternatives are not default predictions','Smoke is a limited development sample, not full mosaic coverage; full new mode covers planned rectangles, not guaranteed detection or valid pixel union','No biological identity confirmation, no new inventory records, no field validation','Fixed engineering thresholds and restricted raster profile; adaptive budget may leave edge candidates unresolved; DINO descriptors are descriptive, same RGB, not independent evidence; optional model failures recorded','No calibrated confidence or proof of performance improvement'],artifact_hashes={str(p.relative_to(out)):sha(p) for p in out.rglob('*') if p.is_file()})
        rp=out/'advanced_live_runtime_report.json'; write(rp,report); write(OUT/'latest_advanced_live_runtime.json',dict(run_id=rid,status=STATUS,run_directory=str(out),report=str(rp),report_sha256=sha(rp)))
    print('LIVE SUMMARY',json.dumps(stats,indent=2)); print('PERSISTENT OUTPUT:',out); print('STATUS:',STATUS); return report

if __name__=='__main__': raise SystemExit('Use the authorized operational worker, not this driver directly.')
