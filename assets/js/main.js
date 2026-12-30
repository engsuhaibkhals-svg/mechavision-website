// Mechavision Premium Platform — offline, no CDN
(function(){
"use strict";
var $=function(s,c){return (c||document).querySelector(s)}, $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};
/* preloader */
window.addEventListener('load',function(){setTimeout(function(){var p=$('#preloader');if(p)p.classList.add('done')},450)});
setTimeout(function(){var p=$('#preloader');if(p)p.classList.add('done')},2600);
/* eye */
var eye=$('#eye'),iris=$('#iris');
if(eye&&iris){
 setTimeout(function(){eye.classList.add('open')},500);
 function look(x,y){var r=eye.getBoundingClientRect(),cx=r.left+r.width/2,cy=r.top+r.height/2,dx=x-cx,dy=y-cy;
  var tx=Math.max(-r.width*.26,Math.min(r.width*.26,dx*.32)),ty=Math.max(-r.height*.22,Math.min(r.height*.22,dy*.32));
  var dist=Math.hypot(dx,dy)||1,scale=1+Math.min(.12,60/dist*.05);
  iris.style.transform='translate('+tx+'px,'+ty+'px) scale('+scale+')';}
 window.addEventListener('mousemove',function(e){look(e.clientX,e.clientY)},{passive:true});
 window.addEventListener('touchmove',function(e){if(e.touches[0])look(e.touches[0].clientX,e.touches[0].clientY)},{passive:true});
 (function blink(){setTimeout(function(){eye.classList.add('blink');setTimeout(function(){eye.classList.remove('blink');blink()},170)},2400+Math.random()*3200)})();
}
/* cursor glow + progress + backtop */
var glow=$('#cursorGlow'),bar=$('#progressBar'),backTop=$('#backTop');
window.addEventListener('mousemove',function(e){if(glow){glow.style.left=e.clientX+'px';glow.style.top=e.clientY+'px'}},{passive:true});
window.addEventListener('scroll',function(){
 var h=document.documentElement,max=h.scrollHeight-h.clientHeight;
 if(bar)bar.style.width=(max>0?(h.scrollTop/max*100):0)+'%';
 if(backTop)backTop.classList.toggle('show',h.scrollTop>600);
},{passive:true});
if(backTop)backTop.addEventListener('click',function(){window.scrollTo({top:0,behavior:'smooth'})});
/* reveal + counters */
var io=new IntersectionObserver(function(es){es.forEach(function(en){
 if(!en.isIntersecting)return;en.target.classList.add('in');
 $$('[data-count]',en.target).concat(en.target.hasAttribute&&en.target.hasAttribute('data-count')?[en.target]:[]).forEach(function(el){
  if(el.dataset.done)return;el.dataset.done=1;var target=parseFloat(el.dataset.count),start=null;
  function tick(ts){if(!start)start=ts;var p=Math.min(1,(ts-start)/1400);el.textContent=Math.round(target*(1-Math.pow(1-p,3)))+(el.dataset.suffix||'');if(p<1)requestAnimationFrame(tick)}
  requestAnimationFrame(tick);});
})},{threshold:.12});
$$('.reveal').forEach(function(el){io.observe(el)});
/* mobile menu */
var burger=$('#burger'),links=$('#navLinks');
if(burger&&links)burger.addEventListener('click',function(){links.classList.toggle('open')});
/* project filter + search */
var filterBtns=$$('[data-filter]'),projSearch=$('#projectSearch');
function applyFilter(){
 var active=$('[data-filter].on'),cat=active?active.dataset.filter:'all',q=projSearch?projSearch.value.toLowerCase():'';
 $$('.project-card').forEach(function(card){
  var okCat=cat==='all'||card.dataset.category===cat;
  var okQ=!q||card.textContent.toLowerCase().indexOf(q)>-1;
  card.style.display=(okCat&&okQ)?'':'none';});
}
filterBtns.forEach(function(b){b.addEventListener('click',function(){filterBtns.forEach(function(x){x.classList.remove('on')});b.classList.add('on');applyFilter()})});
if(projSearch)projSearch.addEventListener('input',applyFilter);
/* modals + lightbox */
function openModal(id){var m=$(id);if(m)m.hidden=false}
function closeModals(){$$('.modal').forEach(function(m){m.hidden=true})}
$$('[data-close]').forEach(function(b){b.addEventListener('click',closeModals)});
$$('.modal').forEach(function(m){m.addEventListener('click',function(e){if(e.target===m)closeModals()})});
$$('[data-project]').forEach(function(btn){btn.addEventListener('click',function(){
 var d=JSON.parse(btn.dataset.project),body=$('#projectModalBody');if(!body)return;
 body.innerHTML=(d.image?'<img class="project-img" src="'+d.image+'" alt="">':'')+
  '<p class="cat"></p><h3></h3><p class="pm-desc"></p><p style="margin:16px 0"><span class="badge"></span></p>'+
  '<div style="display:flex;gap:10px;flex-wrap:wrap"><a class="btn btn-red" href="project.php?id='+d.id+'">'+d.details+'</a>'+
  '<a class="btn btn-ghost" href="print.php?id='+d.id+'" target="_blank">'+d.print+'</a></div>';
 body.querySelector('.cat').textContent=d.category;body.querySelector('h3').textContent=d.title;
 body.querySelector('.pm-desc').textContent=d.desc;var bd=body.querySelector('.badge');bd.textContent=d.status;bd.className='badge '+d.statusClass;
 openModal('#projectModal');});});
$$('[data-lightbox]').forEach(function(el){el.addEventListener('click',function(){
 var img=$('#lightboxImg'),cap=$('#lightboxCap');if(img)img.src=el.dataset.lightbox;if(cap)cap.textContent=el.dataset.caption||'';openModal('#lightbox');});});
/* testimonial slider */
var slides=$$('.slide'),dotsWrap=$('#sliderDots'),cur=0,timer=null;
function showSlide(i){if(!slides.length)return;cur=(i+slides.length)%slides.length;
 slides.forEach(function(s,j){s.classList.toggle('on',j===cur)});
 if(dotsWrap)$$('button',dotsWrap).forEach(function(d,j){d.classList.toggle('on',j===cur)});}
if(slides.length&&dotsWrap){slides.forEach(function(_,i){var d=document.createElement('button');d.setAttribute('aria-label','slide '+(i+1));d.addEventListener('click',function(){showSlide(i);restart()});dotsWrap.appendChild(d)});
 function restart(){clearInterval(timer);timer=setInterval(function(){showSlide(cur+1)},5200)}showSlide(0);restart();}
/* multi-step form */
var steps=$$('.form-step'),stepBar=$$('.steps-bar span'),stepCur=0;
function showStep(i){stepCur=Math.max(0,Math.min(steps.length-1,i));
 steps.forEach(function(s,j){s.classList.toggle('on',j===stepCur)});
 stepBar.forEach(function(s,j){s.classList.toggle('on',j<=stepCur)});}
$$('[data-next]').forEach(function(b){b.addEventListener('click',function(){
 var fields=$$('input[required],textarea[required],select[required]',steps[stepCur]),ok=true;
 fields.forEach(function(f){if(!f.value.trim()){ok=false;f.style.borderColor='#e8102e'}else f.style.borderColor=''});
 if(ok)showStep(stepCur+1);});});
$$('[data-prev]').forEach(function(b){b.addEventListener('click',function(){showStep(stepCur-1)})});
if(steps.length)showStep(0);
/* estimator */
var estForm=$('#estimatorForm');
if(estForm){
 var coupons={};try{coupons=JSON.parse(estForm.dataset.coupons||'{}')}catch(e){}
 function calc(){
  var base={vision:1200,robotics:1800,automation:1500,software:800,other:700}[($('#estType')||{}).value||'vision'];
  var cams=parseInt(($('#estCameras')||{}).value||'1',10);
  var comp=parseFloat(($('#estComplexity')||{}).value||'1');
  var time=parseFloat(($('#estTimeline')||{}).value||'1');
  var total=(base+(cams-1)*250)*comp*time;
  var code=(($('#estCoupon')||{}).value||'').trim().toUpperCase(),disc=coupons[code]||0;
  if(disc)total*=1-disc/100;
  var lo=Math.round(total*.85/50)*50,hi=Math.round(total*1.25/50)*50;
  var out=$('#estResult');if(out)out.textContent='$'+lo.toLocaleString()+' – $'+hi.toLocaleString()+(disc?' (−'+disc+'%)':'');
  return{lo:lo,hi:hi,code:code};
 }
 estForm.addEventListener('input',calc);calc();
 var useBtn=$('#estUse');
 if(useBtn)useBtn.addEventListener('click',function(){
  var r=calc(),budget=$('#budget'),type=$('#ptype');
  if(budget)budget.value='$'+r.lo+' – $'+r.hi+(r.code?' ('+r.code+')':'');
  if(type)type.value=($('#estType')||{}).value||'other';
  var c=$('#contact');if(c)c.scrollIntoView({behavior:'smooth'});showStep(1);});
}
/* vision demo */
var canvas=$('#visionCanvas'),video=$('#visionVideo');
if(canvas){
 var ctx=canvas.getContext('2d'),stream=null,raf=null,t0=performance.now();
 var boxes=[{x:.12,y:.2,w:.24,h:.42,label:'PERSON 98%'},{x:.55,y:.3,w:.3,h:.34,label:'MACHINE 96%'},{x:.38,y:.62,w:.18,h:.2,label:'OBJECT 94%'}];
 function draw(now){
  var W=canvas.width=canvas.clientWidth*1.4,H=canvas.height=canvas.clientWidth*.7875;
  if(video&&stream&&video.readyState>=2){ctx.drawImage(video,0,0,W,H);ctx.fillStyle='rgba(5,5,6,.25)';ctx.fillRect(0,0,W,H);}
  else{var g=ctx.createLinearGradient(0,0,W,H);g.addColorStop(0,'#101016');g.addColorStop(1,'#1c0a10');ctx.fillStyle=g;ctx.fillRect(0,0,W,H);
   ctx.strokeStyle='rgba(255,255,255,.05)';for(var i=0;i<W;i+=44){ctx.beginPath();ctx.moveTo(i,0);ctx.lineTo(i,H);ctx.stroke()}
   for(var j=0;j<H;j+=44){ctx.beginPath();ctx.moveTo(0,j);ctx.lineTo(W,j);ctx.stroke()}
   ctx.fillStyle='rgba(201,204,212,.16)';ctx.beginPath();ctx.arc(W*.24,H*.36,34,0,7);ctx.fill();ctx.fillRect(W*.16,H*.48,W*.16,H*.34);
   ctx.fillStyle='rgba(201,204,212,.12)';ctx.fillRect(W*.56,H*.32,W*.28,H*.32);ctx.beginPath();ctx.arc(W*.47,H*.72,26,0,7);ctx.fill();}
  var t=(now-t0)/1000;
  boxes.forEach(function(b,i){
   var x=(b.x+Math.sin(t*.7+i*2)*.012)*W,y=(b.y+Math.cos(t*.9+i)*.01)*H,w=b.w*W,h=b.h*H,L=18;
   ctx.strokeStyle=i===1?'#c9a227':'#ff2b47';ctx.lineWidth=2.5;
   [[x,y,1,1],[x+w,y,-1,1],[x,y+h,1,-1],[x+w,y+h,-1,-1]].forEach(function(c){
    ctx.beginPath();ctx.moveTo(c[0]+L*c[2],c[1]);ctx.lineTo(c[0],c[1]);ctx.lineTo(c[0],c[1]+L*c[3]);ctx.stroke();});
   ctx.fillStyle=i===1?'#c9a227':'#ff2b47';ctx.font='bold 13px monospace';
   ctx.fillText(b.label,x+4,y-8);});
  var sx=((t*.14)%1)*W;ctx.fillStyle='rgba(255,43,71,.16)';ctx.fillRect(sx,0,3,H);
  ctx.fillStyle='#ff2b47';ctx.font='bold 13px monospace';ctx.fillText('◉ MECHAVISION LIVE',14,24);
  raf=requestAnimationFrame(draw);
 }
 raf=requestAnimationFrame(draw);
 var camBtn=$('#visionCameraBtn');
 if(camBtn)camBtn.addEventListener('click',function(){
  if(stream){stream.getTracks().forEach(function(tr){tr.stop()});stream=null;camBtn.textContent=camBtn.dataset.start;return;}
  if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){alert('Camera not available in this browser.');return;}
  navigator.mediaDevices.getUserMedia({video:true}).then(function(s){stream=s;video.srcObject=s;video.play();camBtn.textContent=camBtn.dataset.stop;})
   .catch(function(){alert('Camera permission denied.');});});
}
/* chat bot — rule based, 3 languages */
var chatToggle=$('#chatToggle'),chatPanel=$('.chat-panel'),chatBody=$('#chatBody'),chatForm=$('#chatForm'),chatInput=$('#chatInput');
if(chatToggle)chatToggle.addEventListener('click',function(){chatPanel.hidden=!chatPanel.hidden;if(!chatPanel.hidden&&chatInput)chatInput.focus()});
var chatClose=$('#chatClose');if(chatClose)chatClose.addEventListener('click',function(){chatPanel.hidden=true});
var RULES=[
 {k:['price','cost','نرخ','بودجە','سعر','تكلفة','estimator','حیساب'],a:{ku:'نرخ بەپێی پڕۆژەکەیە. حیسابکەری نرخەکەمان لەم پەڕەیەدا خەمڵاندنێکی خێرات پێ دەدات، یان فۆڕمی داواکاری پڕ بکەرەوە بۆ نرخێکی ورد.',ar:'السعر حسب المشروع. حاسبة السعر في هذه الصفحة تعطيك تقديراً سريعاً، أو املأ نموذج الطلب لسعر دقيق.',en:'Pricing depends on the project. Our estimator on this page gives a quick range, or fill the request form for an exact quote.'}},
 {k:['service','خزمەت','خدمة','خدمات','vision','robot','بینین','ڕۆبۆت','رؤية','روبوت'],a:{ku:'خزمەتگوزارییەکانمان: سیستەمی بینینی دەستکرد، ئۆتۆمەیشن و کۆنترۆڵ، ڕۆبۆتیک، نەرمەکاڵا و داشبۆرد.',ar:'خدماتنا: أنظمة الرؤية الاصطناعية، الأتمتة والتحكم، الروبوتات، البرمجيات ولوحات التحكم.',en:'Our services: AI vision systems, automation & control, robotics, software & dashboards.'}},
 {k:['book','meeting','حیجز','کۆبوونەوە','احجز','اجتماع'],a:{ku:'لە بەشی حیجزکردنی کۆبوونەوەدا بەروار و کات هەڵبژێرە — بە ئیمەیڵ پشتڕاستی دەکەینەوە.',ar:'في قسم حجز الاجتماع اختر التاريخ والوقت — نؤكد بالبريد.',en:'Use the Book a meeting section to pick a date and time — we confirm by email.'}},
 {k:['job','career','کار','وظيفة','وظائف','apply'],a:{ku:'شوێنە کراوەکان لە پەڕەی کارەکاندان — لەوێوە داواکاری بکە.',ar:'الوظائف المفتوحة في صفحة الوظائف — قدّم من هناك.',en:'Open positions are on the Careers page — apply from there.'}},
 {k:['project','پڕۆژە','مشروع','lens','shidat'],a:{ku:'پڕۆژە سەرەکییەکەمان LENS / Shidat AI ـە: کامێرای زیندوو شت و شوێن دەناسێتەوە. پڕۆژەکانی تر لە بەشی پڕۆژەکاندان.',ar:'مشروعنا الرئيسي LENS / Shidat AI: كاميرا حية تتعرف على الأشياء والأماكن. بقية المشاريع في قسم المشاريع.',en:'Our flagship is LENS / Shidat AI: a live camera that recognises objects and places. More in the Projects section.'}},
 {k:['course','training','کۆرس','ڕاهێنان','دورة','تدريب'],a:{ku:'کۆرسەکانمان لە پەڕەی کۆرسەکاندان — دەتوانیت ڕاستەوخۆ بەشدار بیت.',ar:'دوراتنا في صفحة الدورات — يمكنك الاشتراك مباشرة.',en:'Our courses are on the Courses page — you can enroll directly.'}},
 {k:['hello','hi','سڵاو','مرحبا','سلام'],a:{ku:'سڵاو برا! چۆن یارمەتیت بدەم؟ دەربارەی خزمەتگوزاری، نرخ یان پڕۆژە بپرسە.',ar:'مرحباً! كيف أساعدك؟ اسأل عن الخدمات أو الأسعار أو المشاريع.',en:'Hello! How can I help? Ask about services, prices or projects.'}},
 {k:['contact','email','phone','پەیوەندی','تواصل','بريد'],a:{ku:'لە فۆڕمی پەیوەندیدا نامەمان بۆ بنێرە، یان کۆبوونەوە حیجز بکە.',ar:'راسلنا من نموذج التواصل أو احجز اجتماعاً.',en:'Message us via the contact form, or book a meeting.'}}
];
function chatSay(text,cls){var p=document.createElement('p');p.className=cls;p.textContent=text;chatBody.appendChild(p);chatBody.scrollTop=chatBody.scrollHeight;}
if(chatForm)chatForm.addEventListener('submit',function(e){e.preventDefault();
 var q=chatInput.value.trim();if(!q)return;chatSay(q,'chat-user');chatInput.value='';
 var lang=window.MV_LANG||'ku',low=q.toLowerCase(),ans=null;
 for(var i=0;i<RULES.length;i++){for(var j=0;j<RULES[i].k.length;j++){if(low.indexOf(RULES[i].k[j])>-1){ans=RULES[i].a[lang]||RULES[i].a.en;break}}if(ans)break}
 setTimeout(function(){chatSay(ans||(window.MV_T&&window.MV_T.chat_fallback)||'…','chat-bot')},420);});
/* cookie consent */
var cookieBar=$('#cookieBar');
try{if(cookieBar&&!localStorage.getItem('mv_cookie'))cookieBar.hidden=false;}catch(e){}
function cookieChoice(v){try{localStorage.setItem('mv_cookie',v)}catch(e){}if(cookieBar)cookieBar.hidden=true;}
var ca=$('#cookieAccept'),cd=$('#cookieDecline');
if(ca)ca.addEventListener('click',function(){cookieChoice('accept')});
if(cd)cd.addEventListener('click',function(){cookieChoice('decline')});
/* accessibility */
var a11yToggle=$('#a11yToggle'),a11yPanel=$('.a11y-panel'),scale=1;
try{scale=parseFloat(localStorage.getItem('mv_font')||'1');if(localStorage.getItem('mv_contrast')==='1')document.body.classList.add('high-contrast');}catch(e){}
document.documentElement.style.setProperty('--font-scale',scale);
if(a11yToggle)a11yToggle.addEventListener('click',function(){a11yPanel.hidden=!a11yPanel.hidden});
$$('[data-a11y]').forEach(function(b){b.addEventListener('click',function(){
 var a=b.dataset.a11y;
 if(a==='bigger')scale=Math.min(1.4,scale+.1);
 if(a==='smaller')scale=Math.max(.8,scale-.1);
 if(a==='contrast'){document.body.classList.toggle('high-contrast');try{localStorage.setItem('mv_contrast',document.body.classList.contains('high-contrast')?'1':'0')}catch(e){}}
 if(a==='shortcuts')openModal('#shortcutModal');
 document.documentElement.style.setProperty('--font-scale',scale);
 try{localStorage.setItem('mv_font',scale)}catch(e){}});});
/* keyboard shortcuts */
var lastG=0;
document.addEventListener('keydown',function(e){
 var tag=(e.target.tagName||'').toLowerCase();
 if(e.key==='Escape'){closeModals();if(chatPanel)chatPanel.hidden=true;return;}
 if(tag==='input'||tag==='textarea'||tag==='select')return;
 if(e.key==='?'){openModal('#shortcutModal');return;}
 if(e.key==='/'){e.preventDefault();window.location.href='search.php?lang='+(window.MV_LANG||'ku');return;}
 if(e.key==='g'){lastG=Date.now();return;}
 if(Date.now()-lastG<900){
  if(e.key==='h')window.location.href='index.php?lang='+(window.MV_LANG||'ku');
  if(e.key==='p')window.location.href='index.php?lang='+(window.MV_LANG||'ku')+'#projects';
  if(e.key==='b')window.location.href='blog.php?lang='+(window.MV_LANG||'ku');}
});
/* FAQ polish: one open at a time */
$$('details').forEach(function(d){d.addEventListener('toggle',function(){
 if(d.open)$$('details').forEach(function(o){if(o!==d)o.open=false});});});
/* PWA */
if('serviceWorker' in navigator&&(location.protocol==='https:'||location.hostname==='localhost')){
 navigator.serviceWorker.register('sw.js').catch(function(){});}
})();
