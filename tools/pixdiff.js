const {PNG}=require('pngjs');const fs=require('fs');const pm=require('pixelmatch');
const [a,b,o]=process.argv.slice(2);const A=PNG.sync.read(fs.readFileSync(a)),B=PNG.sync.read(fs.readFileSync(b));
const w=Math.min(A.width,B.width),h=Math.min(A.height,B.height);
const crop=(I)=>{const O=new PNG({width:w,height:h});PNG.bitblt(I,O,0,0,w,h,0,0);return O};
const D=new PNG({width:w,height:h});const n=pm(crop(A).data,crop(B).data,D.data,w,h,{threshold:0.1});
fs.writeFileSync(o,PNG.sync.write(D));console.log(A.width,A.height,B.width,B.height,'diff px',n,(100*n/(w*h)).toFixed(2)+'%');
