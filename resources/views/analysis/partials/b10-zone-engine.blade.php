    // B10 R102: one temporary, simple polygon. Membership by interior representative point.
    const B10Zone = (() => {
        const xy=p=>Array.isArray(p)&&Number.isFinite(p[0])&&Number.isFinite(p[1]);
        const same=(a,b)=>a[0]===b[0]&&a[1]===b[1];
        const cross=(a,b,p)=>(b[0]-a[0])*(p[1]-a[1])-(b[1]-a[1])*(p[0]-a[0]);
        const sign=(a,b,p)=>{const v=cross(a,b,p),e=1e-8*Math.max(1,Math.hypot(b[0]-a[0],b[1]-a[1]));return Math.abs(v)<=e?0:Math.sign(v);};
        const on=(a,b,p)=>sign(a,b,p)===0&&p[0]>=Math.min(a[0],b[0])-1e-8&&p[0]<=Math.max(a[0],b[0])+1e-8&&p[1]>=Math.min(a[1],b[1])-1e-8&&p[1]<=Math.max(a[1],b[1])+1e-8;
        function intersects(a,b,c,d){const x=sign(a,b,c),y=sign(a,b,d),z=sign(c,d,a),w=sign(c,d,b);return x*y<0&&z*w<0||!x&&on(a,b,c)||!y&&on(a,b,d)||!z&&on(c,d,a)||!w&&on(c,d,b);}
        function validate(ring){
            if(!Array.isArray(ring)||ring.length<4||ring.length>257||!ring.every(xy)||!same(ring[0],ring.at(-1)))return null;
            const n=ring.length-1, origin=ring[0];let twice=0;
            for(let i=0;i<n;i++){
                const a=ring[i],b=ring[i+1],c=ring[(i+2)%n];
                if(same(a,b)||on(a,b,c)||on(b,c,a))return null;
                twice+=cross(origin,a,b);
                for(let j=i+2;j<n;j++){if(i===0&&j===n-1)continue;if(intersects(a,b,ring[j],ring[j+1]))return null;}
            }
            const area=Math.abs(twice)/2;
            return Number.isFinite(area)&&area>1e-6?{ring:ring.map(p=>p.slice(0,2)),area}:null;
        }
        function contains(ring,p){
            if(!xy(p))return false;let inside=false;
            for(let i=0;i<ring.length-1;i++){const a=ring[i],b=ring[i+1];if(on(a,b,p))return true;
                if((a[1]>p[1])!==(b[1]>p[1])&&p[0]<(b[0]-a[0])*(p[1]-a[1])/(b[1]-a[1])+a[0])inside=!inside;}
            return inside;
        }
        function representative(f){
            const g=f.getGeometry();if(!g)return null;
            let p=g;
            if(g.getType()==='MultiPolygon'){
                p=null;let best=0;for(const part of g.getPolygons()){const a=part.getArea();if(Number.isFinite(a)&&a>best){best=a;p=part;}}
            }else if(g.getType()!=='Polygon')return null;
            const coord=p?.getInteriorPoint()?.getCoordinates();return xy(coord)?coord.slice(0,2):null;
        }
        function select(zone,features){const members=new Set();for(const f of features){if(contains(zone.ring,representative(f)))members.add(f);}return members;}
        return {validate,contains,representative,select};
    })();
