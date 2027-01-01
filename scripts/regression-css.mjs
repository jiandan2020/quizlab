#!/usr/bin/env node
/**
 * QuizLab 计算样式对比回归（computed style diff）
 *
 * 用法：
 *   node scripts/regression-css.mjs [--baseline v1.9.71] [--target worktree]
 *   要求 Node >= 22（CDP 兜底用全局 WebSocket，Node 20 及以下无此全局量）。
 *   --target/--baseline 传 worktree 表示当前工作区（含未提交改动）；传 HEAD 表示已提交的 HEAD。
 *        [--widths 390,768,769,1280] [--themes light,dark]
 *        [--allow scripts/css-diff-allow.txt] [--json out.json] [--shots dir]
 *
 * 十项约定：
 *  1. 基准/目标是任意 git ref（tag/分支/提交），默认基准 v1.9.71、目标当前工作区样式；
 *  2. 两侧样式从各自 ref 的 public/ 提取，目标为 worktree 时用工作区文件（含未提交改动），HEAD 按已提交 ref 读；
 *  3. CSS 加载顺序按各版本 public/index.php 实际引用解析（单 style.css 或 css/ 八文件）；
 *  4. 同一份探针 DOM 覆盖顶栏/侧栏/卡片/登录/首页/答题选项四态/表格/按钮/输入/反馈；
 *  5. 视口默认 390/768/769/1280，覆盖手机、断点两侧与桌面；
 *  6. 主题默认 light/dark，经 html[data-theme] 切换；
 *  7. 对比 getComputedStyle 关键属性（颜色/背景/边框/字号/间距/圆角/布局）与元素尺寸；
 *  8. 动画/过渡在探针页禁用，避免时序噪声；尺寸四舍五入到 0.5px；
 *  9. 有意改动用 --allow 清单豁免（每行：探针 属性，或 * 属性，# 为注释）；
 * 10. 有未豁免差异退出码 1 并逐条打印（探针/视口/主题/属性/基准→目标），无差异退出码 0。
 *
 * 引擎：优先 Playwright（已安装时）；未安装则用本机 Chromium CDP 直连
 * （CHROME_BIN 指定，或 ~/.cache/ms-playwright 下的 chromium），零新增依赖。
 * 本脚本只在本地/手动验收跑，不进 CI 必过项、不随更新包发布（scripts/ 不入包）。
 */
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { homedir, tmpdir } from 'node:os';
import { dirname, extname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
const opt = (name, dflt) => { const i = args.indexOf(name); return i >= 0 ? args[i + 1] : dflt; };
const baselineRef = opt('--baseline', 'v1.9.71');
const targetRef = opt('--target', 'worktree');
const widths = opt('--widths', '390,768,769,1280').split(',').map(Number);
const themes = opt('--themes', 'light,dark').split(',');
const allowFile = opt('--allow', '');
const jsonOut = opt('--json', '');
const shotsDir = opt('--shots', '');

const PROPS = ['color','background-color','border-top-color','border-right-color','border-bottom-color','border-left-color','border-top-width','border-right-width','border-bottom-width','border-left-width','border-radius','font-size','font-weight','line-height','padding-top','padding-right','padding-bottom','padding-left','margin-top','margin-right','margin-bottom','margin-left','display','position','opacity','box-shadow','text-align','max-width','min-height'];
const FIXTURE = `<!doctype html><html data-theme="light"><head><meta charset="utf-8">__LINKS__
<style>*{animation:none!important;transition:none!important}</style></head><body>
<header class="topbar" data-probe="topbar"><span class="brand">QuizLab</span></header>
<aside class="sidebar" data-probe="sidebar"><a class="nav-item active" data-probe="nav-active">首页</a></aside>
<main class="main" data-probe="main">
 <section class="card" data-probe="card"><h2 data-probe="h2">标题</h2><p data-probe="p">正文</p></section>
 <section class="auth-card" data-probe="auth-card"><input class="input" data-probe="input" value="x">
 <button class="btn btn-primary" data-probe="btn-primary">登录</button>
 <button class="btn" data-probe="btn" disabled>禁用</button>
 <div class="auth-mobile-footer" data-probe="auth-footer">© QuizLab</div></section>
 <section class="hm-overview" data-probe="hm-overview"></section>
 <section class="hm-week" data-probe="hm-week"></section>
 <div class="subject-chip current" data-probe="subject-current">马原</div>
 <div class="mode-card" data-probe="mode-card">开始练习</div>
 <section class="quiz-card" data-probe="quiz-card">
  <div class="opt" data-probe="opt"><span class="letter" data-probe="letter">A</span>选项</div>
  <div class="opt selected" data-probe="opt-selected"><span class="letter" data-probe="letter-selected">B</span>选中</div>
  <div class="opt correct" data-probe="opt-correct"><span class="letter" data-probe="letter-correct">C</span>答对</div>
  <div class="opt wrong" data-probe="opt-wrong"><span class="letter" data-probe="letter-wrong">D</span>答错</div>
 </section>
 <div class="feedback" data-probe="feedback">反馈</div>
 <div class="admin-alert" data-probe="admin-alert">警告</div>
 <table class="table" data-probe="table"><tr><th data-probe="th">列</th><td data-probe="td">值</td></tr></table>
</main></body></html>`;

function gitShow(ref, path) {
  const r = spawnSync('git', ['show', `${ref}:${path}`], { cwd: root, encoding: 'utf8', maxBuffer: 32 << 20 });
  return r.status === 0 ? r.stdout : null;
}
function stripPhpComments(src) {
  let out = '', quote = '';
  for (let i = 0; i < src.length; i++) {
    const c = src[i], n = src[i + 1] || '';
    if (quote) { out += c; if (c === '\\') { out += n; i++; } else if (c === quote) quote = ''; continue; }
    if (c === "'" || c === '"') { quote = c; out += c; continue; }
    if (c === '/' && n === '*') { i = src.indexOf('*/', i + 2); if (i < 0) break; i++; continue; }
    if ((c === '/' && n === '/') || c === '#') { while (i < src.length && src[i] !== '\n') i++; out += '\n'; continue; }
    out += c;
  }
  return out;
}
function cssLinks(ref) {
  const worktree = ref === 'worktree';
  const raw = worktree ? readFileSync(join(root, 'public/index.php'), 'utf8') : gitShow(ref, 'public/index.php');
  const index = raw && stripPhpComments(raw);
  if (!index) throw new Error(`读不到 ${ref} 的 public/index.php`);
  const hrefs = [...index.matchAll(/['"]((?:css\/)?[\w.-]+\.css)['"]/g)].map(m => m[1]);
  const uniq = [...new Set(hrefs)];
  if (!uniq.length) throw new Error(`${ref} 的 index.php 未引用任何 CSS`);
  return uniq.map(h => {
    const css = worktree ? readFileSync(join(root, 'public/assets', h), 'utf8') : gitShow(ref, `public/assets/${h}`);
    if (css == null) throw new Error(`读不到 ${ref}:public/assets/${h}`);
    return { name: h, css };
  });
}
const sides = { baseline: cssLinks(baselineRef), target: cssLinks(targetRef) };
if (allowFile && !existsSync(allowFile)) throw new Error(`--allow 文件不存在：${allowFile}`);
const tmp = mkdtempSync(join(tmpdir(), 'quizlab-css-'));
for (const [side, files] of Object.entries(sides)) {
  mkdirSync(join(tmp, side), { recursive: true });
  const links = files.map((f, i) => { writeFileSync(join(tmp, side, `${i}.css`), f.css); return `<link rel="stylesheet" href="${i}.css">`; }).join('');
  writeFileSync(join(tmp, side, 'index.html'), FIXTURE.replace('__LINKS__', links));
}
const server = createServer((req, res) => {
  const p = join(tmp, decodeURIComponent(req.url.split('?')[0]));
  if (!existsSync(p)) { res.writeHead(404); return res.end(); }
  res.writeHead(200, { 'Content-Type': extname(p) === '.css' ? 'text/css' : 'text/html' });
  res.end(readFileSync(p));
});
await new Promise(r => server.listen(0, '127.0.0.1', r));
const base = `http://127.0.0.1:${server.address().port}`;
const collect = `(() => { const out={}; for (const el of document.querySelectorAll('[data-probe]')) {
  const cs=getComputedStyle(el), r=el.getBoundingClientRect(), o={};
  for (const p of ${JSON.stringify(PROPS)}) o[p]=cs.getPropertyValue(p);
  o._w=Math.round(r.width*2)/2; o._h=Math.round(r.height*2)/2; out[el.dataset.probe]=o; } return out; })()`;

async function viaPlaywright(pw) {
  const browser = await pw.chromium.launch();
  try {
  const results = {};
  for (const side of ['baseline', 'target']) for (const theme of themes) for (const width of widths) {
    const page = await browser.newPage({ viewport: { width, height: 900 }, isMobile: width < 769, hasTouch: width < 769 });
    await page.goto(`${base}/${side}/index.html`);
    await page.evaluate(t => document.documentElement.dataset.theme = t, theme);
    results[`${side}|${theme}|${width}`] = await page.evaluate(collect);
    if (shotsDir) { mkdirSync(shotsDir, { recursive: true }); await page.screenshot({ path: join(shotsDir, `${side}-${theme}-${width}.png`) }); }
    await page.close();
  }
  return results;
  } finally { await browser.close(); }
}
function findChrome() {
  if (process.env.CHROME_BIN) return process.env.CHROME_BIN;
  const cache = join(homedir(), '.cache', 'ms-playwright');
  if (existsSync(cache)) for (const d of readdirSync(cache).sort().reverse()) {
    for (const rel of [['chrome-linux64','chrome'],['chrome-linux','chrome'],['chrome-linux','headless_shell']]) {
      const p = join(cache, d, ...rel); if (existsSync(p)) return p;
    }
  }
  for (const n of ['chromium','chromium-browser','google-chrome']) {
    const r = spawnSync('which', [n], { encoding: 'utf8' });
    if (r.status === 0 && r.stdout.trim()) return r.stdout.trim();
  }
  throw new Error('找不到 Playwright 或 Chromium，请装其一或用 CHROME_BIN 指定');
}
async function viaCdp() {
  const port = await new Promise((res, rej) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); s.on('error', rej); });
  const chrome = spawn(findChrome(), ['--headless=new','--disable-gpu','--no-sandbox',`--remote-debugging-port=${port}`,`--user-data-dir=${join(tmp,'profile')}`,'about:blank'], { stdio: 'ignore' });
  let ws;
  try {
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  let wsUrl = '';
  for (let i = 0; i < 100 && !wsUrl; i++) { try { wsUrl = (await (await fetch(`http://127.0.0.1:${port}/json/version`)).json()).webSocketDebuggerUrl || ''; } catch { await sleep(100); } }
  if (!wsUrl) throw new Error('Chromium CDP 起不来');
  ws = new WebSocket(wsUrl);
  await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
  let seq = 0; const pending = new Map();
  const loadWaiters = [];
  ws.onmessage = ev => { const m = JSON.parse(ev.data); if (m.method === 'Page.loadEventFired') loadWaiters.splice(0).forEach(r => r()); if (m.id && pending.has(m.id)) { const { res, rej } = pending.get(m.id); pending.delete(m.id); m.error ? rej(new Error(JSON.stringify(m.error))) : res(m.result); } };
  const cdp = (method, params = {}, sessionId) => new Promise((res, rej) => { const id = ++seq; pending.set(id, { res, rej }); ws.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) })); });
  const { targetId } = await cdp('Target.createTarget', { url: 'about:blank' });
  const { sessionId } = await cdp('Target.attachToTarget', { targetId, flatten: true });
  const page = (m, p) => cdp(m, p, sessionId);
  await page('Page.enable'); await page('Runtime.enable');
  const evaluate = async expr => { const r = await page('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 300)); return r.result?.value; };
  const results = {};
  for (const side of ['baseline', 'target']) for (const theme of themes) for (const width of widths) {
    await page('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 769 });
    const loaded = new Promise(r => loadWaiters.push(r));
    await page('Page.navigate', { url: `${base}/${side}/index.html` });
    await loaded;
    await evaluate(`document.documentElement.dataset.theme=${JSON.stringify(theme)}; new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))`);
    results[`${side}|${theme}|${width}`] = await evaluate(collect);
    if (shotsDir) { mkdirSync(shotsDir, { recursive: true }); const { data } = await page('Page.captureScreenshot', { format: 'png' }); writeFileSync(join(shotsDir, `${side}-${theme}-${width}.png`), Buffer.from(data, 'base64')); }
  }
  return results;
  } finally { try { ws?.close(); } catch {} chrome.kill();
    await Promise.race([new Promise(r => chrome.once('exit', r)), new Promise(r => setTimeout(r, 3000))]);
    if (chrome.exitCode === null) chrome.kill('SIGKILL'); }
}
let results, engine, pw = null;
try { pw = await import('playwright'); } catch (e) {
  if (e?.code !== 'ERR_MODULE_NOT_FOUND' && !/Cannot find (package|module)/.test(String(e?.message))) throw e;
}
try {
  if (pw) { results = await viaPlaywright(pw); engine = 'playwright'; }
  else { results = await viaCdp(); engine = 'chromium-cdp'; }
} finally { server.close(); rmSync(tmp, { recursive: true, force: true }); }

const allow = new Set();
if (allowFile) for (const line of readFileSync(allowFile, 'utf8').split('\n')) {
  const s = line.replace(/#.*$/, '').trim(); if (s) allow.add(s.replace(/\s+/, ' '));
}
const diffs = [];
for (const theme of themes) for (const width of widths) {
  const a = results[`baseline|${theme}|${width}`], b = results[`target|${theme}|${width}`];
  for (const probe of new Set([...Object.keys(a), ...Object.keys(b)]))
    for (const prop of [...PROPS, '_w', '_h']) {
      const va = a[probe]?.[prop], vb = b[probe]?.[prop];
      if (String(va) !== String(vb) && !allow.has(`${probe} ${prop}`) && !allow.has(`* ${prop}`))
        diffs.push({ theme, width, probe, prop, baseline: va, target: vb });
    }
}
console.log(`计算样式对比：基准 ${baselineRef}（${sides.baseline.map(f => f.name).join(',')}）→ 目标 ${targetRef}（${sides.target.map(f => f.name).join(',')}），引擎 ${engine}，视口 ${widths.join('/')}，主题 ${themes.join('/')}`);
if (jsonOut) writeFileSync(jsonOut, JSON.stringify({ baselineRef, targetRef, engine, diffs }, null, 2));
if (!diffs.length) { console.log('无差异 ✓'); process.exitCode = 0; } else {
for (const d of diffs) console.log(`✗ [${d.theme} ${d.width}px] ${d.probe} ${d.prop}: ${d.baseline} → ${d.target}`);
console.log(`共 ${diffs.length} 处差异（有意改动可用 --allow 清单豁免）`);
process.exitCode = 1; }
