// QuizLab v1.9.67 前端回归；node scripts/regression-v1967.js
const fs=require('node:fs'), path=require('node:path');
const files=['core.js','methods-core.js','methods-admin.js','methods-practice.js','methods-exam.js','methods-home.js','state.js'];
const source=files.map(f=>fs.readFileSync(path.join(__dirname,'../public/assets/js',f),'utf8')).join('\n');
const load=e=>new Function(...Object.keys(e),source+'\nreturn {core:QL_METHODS_CORE,admin:QL_METHODS_ADMIN,practice:QL_METHODS_PRACTICE,exam:QL_METHODS_EXAM,home:QL_METHODS_HOME,computed:QL_ROOT.computed,runtimeOf};')(...Object.values(e));
const assert=(b,m)=>{if(!b)throw Error(m)};
const results=[];async function test(name,fn){try{await fn();results.push([name,true]);}catch(e){results.push([name,false,e.message]);}}
const delay=()=>new Promise(r=>setTimeout(r,0));
const response=(status,data)=>({status,ok:status>=200&&status<300,text:async()=>JSON.stringify(data),json:async()=>data});
function deferred(){let resolve,reject;const p=new Promise((a,b)=>{resolve=a;reject=b});return {p,resolve,reject};}
function env(extra={}){const mem=new Map(),window={QL_CSRF:'old',QL_BASE:'/'};return {window,Vue:{},localStorage:{getItem:k=>mem.get(k)||null,setItem:(k,v)=>mem.set(k,v),removeItem:k=>mem.delete(k)},setTimeout,clearTimeout,AbortController:undefined,TextEncoder:globalThis.TextEncoder,...extra};}
(async()=>{
 await test('跨账号 CSRF 不重放写请求',async()=>{
  let n=0;const e=env({fetch:async()=>++n===1?response(403,{csrf:true}):n===2?response(200,{user:{id:2},csrf_token:'new'}):response(200,{ok:true})});
  const {core}=load(e);const c={...core,user:{id:1}};await c.api('mock_write','POST',{id:9}).catch(()=>{});
  assert(n===2,'跨账号写请求被重放');assert(e.window.QL_CSRF==='old','不应保存其他账号 Token');
 });
 await test('同账号 CSRF 仍可一次重试',async()=>{
  let n=0,token;const e=env({fetch:async(u,o)=>{n++;if(n===1)return response(403,{csrf:true});if(n===2)return response(200,{user:{id:1},csrf_token:'new'});token=o.headers['X-CSRF-Token'];return response(200,{ok:true});}});
  const {core}=load(e);const c={...core,user:{id:1}};
  assert((await c.api('mock_write','POST',{id:9})).ok&&n===3&&token==='new','同账号恢复失败');
 });
 await test('更新包替换不绕过新确认',async()=>{
  let files=[],xhrs=[],confirms=0;const refresh=deferred();const e=env({fetch:()=>refresh.p,FormData:class{append(k,f){this.f=f}},XMLHttpRequest:class{upload={};open(){}setRequestHeader(){}send(fd){files.push(fd.f.name);xhrs.push(this)}}});
  const {core,admin}=load(e);const c={...core,...admin,user:{id:1},upd:{},settings:{},askConfirm:async()=>{confirms++;return true},fmtSize:n=>n,toast(){}};
  c.pickUpdFile({name:'A.zip',size:1});await c.applyUpdate();xhrs[0].status=403;xhrs[0].responseText='{"csrf":true}';xhrs[0].onload();c.pickUpdFile({name:'B.zip',size:1});refresh.resolve(response(200,{user:{id:1},csrf_token:'fresh'}));await delay();
  assert(files.every(f=>f==='A.zip')&&confirms===1,'未确认的新更新包被上传');
 });
 await test('预取下一块不遮挡正在作答的已加载题',async()=>{
  const d=deferred(),{practice,computed}=load(env());const quiz={idx:40,chunked:true,loadingChunks:0,attempt:{id:1,total_count:100,questions:Array.from({length:100},(_,i)=>i<50?{id:i+1}:null)}};
  const c={...practice,quiz,api:()=>d.p,applyPendingSave(){},toast(){}};await c.ensureChunk(40);
  try{assert(!computed.quizLoading.call(c),'下一块预取导致当前已加载题变成加载中');}finally{d.resolve({offset:50,questions:Array.from({length:50},(_,i)=>({id:i+51}))});await delay();}
 });
 await test('非当前分块错误不显示在当前题',async()=>{
  const {computed}=load(env());const c={quiz:{idx:100,chunked:true,chunkError:{offset:50},chunkErrors:{50:{offset:50}}}};
  assert(typeof computed.currentChunkError==='function'&&!computed.currentChunkError.call(c),'错误未按当前分块隔离');
 });
 await test('预览未完成不能重新开始',async()=>{
  const {home}=load(env());let started=false;const c={...home,configSheet:{kind:'practice'},configPreview:{loading:true,practice:10},configResume:{id:1},startPractice:async()=>{started=true}};
  await c.startConfigured(true);assert(!started,'仍能重开旧配置');
 });
 await test('旧保存确认不吞掉新草稿',async()=>{
  let n=0,timers=new Map();const d=deferred(),{exam,practice,runtimeOf}=load(env({setTimeout:f=>{timers.set(++n,f);return n},clearTimeout:i=>timers.delete(i)}));
  let sent=0;const q={id:1,type:'multiple',selected:['A'],marked:false,_draft:true};const quiz={attempt:{id:11,questions:[q],total_count:1},kind:'exam',idx:0};
  const c={...exam,...practice,user:{id:1},quiz,api:()=>{sent++;return sent===1?d.p:Promise.resolve({ok:true,save_version:2,selected:['A'],marked:false})},toast(){}};
  runtimeOf(quiz).owner=1;c.scheduleExamAutoSave(quiz,q);timers.get(q._saveTimer)();await Promise.resolve();await Promise.resolve();
  q._draft=true;q.selected=['A','B'];c.scheduleExamAutoSave(quiz,q);q._draft=true;q.selected=['A'];c.scheduleExamAutoSave(quiz,q);const next=q._saveTimer;
  d.resolve({ok:true,save_version:1,selected:['A'],marked:false});await runtimeOf(quiz).saveQueues[1];await Promise.resolve();timers.get(next)();await runtimeOf(quiz).saveQueues[1];await Promise.resolve();
  assert(sent===2&&quiz.savePending===0,'后一次草稿仍停在 staged');
 });
 for(const [name,ok,msg] of results)console.log((ok?'PASS ':'FAIL ')+name+(msg?': '+msg:''));process.exitCode=results.some(x=>!x[1])?1:0;
})().catch(e=>{console.error(e);process.exitCode=1;});
