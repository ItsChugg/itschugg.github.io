// Homepage pictures: the spinning globe (Planetscape) and the morphing map (Project Projection).
// Both draw the same made-up world, /assets/home/world.webp.
const still=matchMedia('(prefers-reduced-motion:reduce)').matches, tex=new Image();
tex.onload=()=>{
  const TW=tex.width,TH=tex.height,t=document.createElement('canvas');t.width=TW;t.height=TH;
  const tc=t.getContext('2d',{willReadFrequently:true});tc.drawImage(tex,0,0);const T=new Uint32Array(tc.getImageData(0,0,TW,TH).data.buffer);

  // Globe: work out once which map pixel each screen pixel sees, then only shift the longitude
  const gc=document.getElementById('globe'),g=gc.getContext('2d'),N=gc.width,out=g.createImageData(N,N),o=out.data;
  const R=N/2-14,tilt=.38,idx=[],lat=[],lon=[],lit=[],alpha=[];
  for(let y=0;y<N;y++)for(let x=0;x<N;x++){
    const X=(x-N/2+.5)/R,Y=-(y-N/2+.5)/R,d=X*X+Y*Y,r=Math.sqrt(d);if(r>1.075)continue;
    idx.push(y*N+x);
    if(r>1){lat.push(-1);lon.push(0);lit.push(0);const L=Math.max(0,.55-X*.5+Y*.5);alpha.push(190*Math.pow((1.075-r)/.075,2)*L);continue}
    const Z=Math.sqrt(1-d),y2=Y*Math.cos(tilt)+Z*Math.sin(tilt),z2=Z*Math.cos(tilt)-Y*Math.sin(tilt);
    lat.push(Math.min(TH-1,Math.floor((.5-Math.asin(Math.max(-1,Math.min(1,y2)))/Math.PI)*TH)));
    lon.push((Math.atan2(X,z2)/(2*Math.PI)+1)*TW);
    lit.push(Math.min(1.15,Math.max(.05,(-X*.55+Y*.5+Z*.67)*1.2)));alpha.push(255*Math.min(1,(1-r)*R));
  }
  function globe(rot){
    for(let i=0;i<idx.length;i++){const q=idx[i]*4;
      if(lat[i]<0){o[q]=130;o[q+1]=190;o[q+2]=255;o[q+3]=alpha[i];continue}
      const p=T[lat[i]*TW+((lon[i]+rot)|0)%TW],l=lit[i];
      o[q]=(p&255)*l;o[q+1]=(p>>8&255)*l;o[q+2]=(p>>16&255)*l+8;o[q+3]=Math.max(alpha[i],150)}
    g.putImageData(out,0,0);
  }

  // Projection: every row is one latitude, so a morph only blends "which latitude" and "how wide"
  const pc=document.getElementById('proj'),c=pc.getContext('2d'),W=pc.width,H=pc.height,D=Math.PI/180,ML=Math.log(Math.tan(Math.PI/4+39*D));
  const P=[
    {n:'Equirectangular',w:640,h:320,f:v=>[v*Math.PI/2,1]},
    {n:'Mercator',w:600,h:388,f:v=>[2*Math.atan(Math.exp(v*ML))-Math.PI/2,1]},
    {n:'Mollweide',w:640,h:320,f:v=>{const a=Math.asin(v);return[Math.asin(Math.max(-1,Math.min(1,(2*a+Math.sin(2*a))/Math.PI))),Math.cos(a)]}},
    {n:'Sinusoidal',w:640,h:320,f:v=>[v*Math.PI/2,Math.cos(v*Math.PI/2)]}];
  function proj(a,b,k){
    const A=P[a],B=P[b],hh=A.h+(B.h-A.h)*k,ww=A.w+(B.w-A.w)*k,top=(H-hh)/2,m=(x,y)=>x+(y-x)*k;
    c.clearRect(0,0,W,H);
    const row=v=>{const p=A.f(v),q=B.f(v);return[m(p[0],q[0]),m(p[1],q[1])]};
    for(let y=0;y<hh;y++){const [la,s]=row(Math.max(-1,Math.min(1,1-2*(y+.5)/hh))),w=Math.max(1,ww*s);
      c.drawImage(tex,0,Math.max(0,Math.min(TH-1,(.5-la/Math.PI)*TH)),TW,1,(W-w)/2,top+y,w,1.6)}
    c.strokeStyle='rgba(255,255,255,.34)';c.lineWidth=1;c.beginPath();
    for(let i=-6;i<=6;i++)for(let j=0;j<=60;j++){const v=1-j/30,x=W/2+i/6*ww/2*row(v)[1]*.998,y=top+j/60*hh;j?c.lineTo(x,y):c.moveTo(x,y)}
    let last=null;for(let y=0;y<=hh;y++){const [la,s]=row(1-2*y/hh),b=Math.floor(la/(30*D)+1e-6);if(last!==null&&b!==last&&y<hh){c.moveTo(W/2-ww*s/2,top+y);c.lineTo(W/2+ww*s/2,top+y)}last=b}
    c.stroke();
  }
  globe(300);proj(0,2,still?1:0);
  if(still)return;
  const seen=new Set(),io=new IntersectionObserver(es=>es.forEach(e=>e.isIntersecting?seen.add(e.target):seen.delete(e.target)));io.observe(gc);io.observe(pc);
  let prev=0,rested=-1;
  requestAnimationFrame(function f(ts){
    requestAnimationFrame(f);if(ts-prev<33)return;prev=ts;
    if(seen.has(gc))globe(300+(ts/1000*TW/60)%TW);           // one turn a minute
    if(seen.has(pc)){const s=ts/3800,a=Math.floor(s)%P.length,k=Math.max(0,((s%1)-.62)/.38);
      if(k>0){proj(a,(a+1)%P.length,k*k*(3-2*k));rested=-1}else if(rested!==a){proj(a,a,0);rested=a}}
  });
};
tex.src='/assets/home/world.webp';
