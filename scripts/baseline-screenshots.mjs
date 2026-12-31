#!/usr/bin/env node
/**
 * QuizLab 基线截图（架构整理 Phase 1，v1.8.40 起）
 *
 * 用法：node scripts/baseline-screenshots.mjs [输出目录]
 *   默认输出到 <仓库上级>/quizlab-shots/baseline-v1839/
 * 作用：把源码复制到临时目录、用 PHP 内置服务器 + 全新 SQLite 临时库造一份
 *       接近真实使用的演示数据（毛概/马原两科目、已做题、错题），再用本机
 *       Chromium（CDP 直连，无 Playwright 依赖）截
 *       登录/首页/刷题/错题/答题页 × 桌面(1440×1000)/手机(390×844) × 浅色/深色。
 *       重构前后各跑一次，逐张对比确认视觉不变。
 * 说明：和 regression.php 一样放在 scripts/，站内更新会忽略 scripts/，
 *       不随更新包同步到线上，只在本地跑。不碰真实 data/ 数据库。
 * 需要：Node >= 20（全局 WebSocket/fetch）、PHP >= 8.3 + pdo_sqlite、
 *       Chromium/Chrome（可用 CHROME_BIN 指定路径，否则自动找
 *       ~/.cache/ms-playwright 下的 chromium 或 PATH 里的 chromium/google-chrome）。
 */
import { spawn, spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const outDir = resolve(process.argv[2] || join(root, '..', 'quizlab-shots', 'baseline-v1839'));
mkdirSync(outDir, { recursive: true });

const tmp = join(tmpdir(), `quizlab-shots-${process.pid}-${Math.random().toString(36).slice(2, 8)}`);
mkdirSync(join(tmp, 'data'), { recursive: true });
for (const d of ['app', 'public']) cpSync(join(root, d), join(tmp, d), { recursive: true });
for (const f of ['VERSION', 'README.md']) cpSync(join(root, f), join(tmp, f));
// 临时路由：静态文件直出，其余回 SPA 外壳（模拟宝塔伪静态），只存在于临时目录
writeFileSync(join(tmp, 'router.php'),
  `<?php $p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
   if ($p !== '/' && is_file(__DIR__ . '/public' . $p)) return false;
   require __DIR__ . '/public/index.php';`);

const freePort = async () => {
  const { createServer } = await import('node:net');
  return new Promise((res, rej) => {
    const s = createServer();
    s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); });
    s.on('error', rej);
  });
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const phpPort = await freePort();
const php = spawn(process.env.PHP_BIN || 'php',
  ['-S', `127.0.0.1:${phpPort}`, '-t', join(tmp, 'public'), join(tmp, 'router.php')],
  { stdio: 'ignore' });
const base = `http://127.0.0.1:${phpPort}`;

// ---- 用 API 造演示数据 ----
let cookie = '';
async function api(action, method = 'GET', body = null) {
  const res = await fetch(`${base}/api.php?action=${action}`, {
    method,
    headers: { 'Content-Type': 'application/json', ...(cookie ? { Cookie: cookie } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  const setCookie = res.headers.get('set-cookie');
  if (setCookie) cookie = setCookie.split(';')[0];
  return res.json();
}
for (let i = 0; i < 100; i++) {
  try { await api('me'); break; } catch { await sleep(100); }
}
await api('install', 'POST', { username: 'admin1', password: 'admin-pass-1', site_name: '智慧考试系统', registration_open: true });
const opts = (...texts) => texts.map((text, i) => ({ id: 'ABCD'[i], text }));
async function subject(name, questions) {
  const { id } = await api('subjects', 'POST', { name, is_shared: true });
  const ids = [];
  for (const [type, content, options, answer] of questions) {
    const r = await api('questions', 'POST', {
      subject_id: id, type, content, options, answer,
      explanation: '解析见教材对应章节。', difficulty: 2,
    });
    ids.push(r.id);
  }
  return { id, ids };
}
const maogai = await subject('毛泽东思想和中国特色社会主义理论体系概论', [
  ['single', '社会主义的发展目标是（）。', opts('共同富裕', '平均分配', '同步富裕', '两极分化'), ['A']],
  ['multiple', '党的十八届五中全会提出创新、协调、绿色、开放、共享五大发展理念，其中属于五大发展理念的有（）。', opts('创新', '协调', '共享', '速度'), ['A', 'B', 'C']],
  ['boolean', '新阶段意味着我国经济长期向好的基本面发生了改变。', [], ['false']],
  ['single', '毛泽东思想活的灵魂是（）。', opts('实事求是、群众路线、独立自主', '统一战线、武装斗争、党的建设', '理论联系实际', '批评与自我批评'), ['A']],
  ['single', '邓小平理论的精髓是（）。', opts('解放思想、实事求是', '一个中心、两个基本点', '改革开放', '四项基本原则'), ['A']],
  ['multiple', '中国特色社会主义事业总体布局包括（）。', opts('经济建设', '政治建设', '文化建设', '社会建设'), ['A', 'B', 'C', 'D']],
]);
await subject('马克思主义基本原理', [
  ['single', '马克思主义不仅致力于科学的解释世界，而且致力于积极的（）。', opts('改变世界', '认识世界', '描述世界', '预测世界'), ['A']],
  ['multiple', '下列属于马克思主义基本特征的有（）。', opts('科学性', '革命性', '实践性', '人民性'), ['A', 'B', 'C', 'D']],
  ['boolean', '实践是检验真理的唯一标准。', [], ['true']],
  ['single', '唯物辩证法的实质和核心是（）。', opts('对立统一规律', '质量互变规律', '否定之否定规律', '联系和发展'), ['A']],
]);
// 顺序练习答几道（对错都有），让首页进度/错题本/本周打卡有真实数据
const start = await api('practice_start', 'POST',
  { mode: 'sequential', subject_id: maogai.id, shuffle_options: false });
const attemptId = start.attempt.id;
const picks = [['A'], ['A'], ['true'], ['B']]; // 对、少选、错、错
for (let i = 0; i < picks.length; i++) {
  await api('practice_answer', 'POST',
    { attempt_question_id: start.attempt.questions[i].id, selected: picks[i] });
}

// ---- 找 Chromium 并用 CDP 截图 ----
function findChrome() {
  if (process.env.CHROME_BIN) return process.env.CHROME_BIN;
  const cache = join(homedir(), '.cache', 'ms-playwright');
  if (existsSync(cache)) {
    for (const d of readdirSync(cache).sort().reverse()) {
      const p = join(cache, d, 'chrome-linux64', 'chrome');
      if (existsSync(p)) return p;
    }
  }
  for (const name of ['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable']) {
    const r = spawnSync('which', [name], { encoding: 'utf8' });
    if (r.status === 0 && r.stdout.trim()) return r.stdout.trim();
  }
  throw new Error('找不到 Chromium/Chrome，请装一个或用 CHROME_BIN 指定路径');
}
const chromePort = await freePort();
const chrome = spawn(findChrome(), [
  '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
  `--remote-debugging-port=${chromePort}`, `--user-data-dir=${join(tmp, 'chrome-profile')}`,
  'about:blank',
], { stdio: 'ignore' });

let wsUrl = '';
for (let i = 0; i < 100 && !wsUrl; i++) {
  try {
    const r = await fetch(`http://127.0.0.1:${chromePort}/json/version`);
    wsUrl = (await r.json()).webSocketDebuggerUrl || '';
  } catch { await sleep(100); }
}
if (!wsUrl) throw new Error('Chromium CDP 起不来');

const ws = new WebSocket(wsUrl);
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
let seq = 0;
const pending = new Map();
ws.onmessage = (ev) => {
  const msg = JSON.parse(ev.data);
  if (msg.id && pending.has(msg.id)) {
    const { res, rej } = pending.get(msg.id);
    pending.delete(msg.id);
    msg.error ? rej(new Error(JSON.stringify(msg.error))) : res(msg.result);
  }
};
const cdp = (method, params = {}, sessionId) => new Promise((res, rej) => {
  const id = ++seq;
  pending.set(id, { res, rej });
  ws.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }));
});
const { targetId } = await cdp('Target.createTarget', { url: 'about:blank' });
const { sessionId } = await cdp('Target.attachToTarget', { targetId, flatten: true });
const page = (method, params) => cdp(method, params, sessionId);
await page('Page.enable');
await page('Runtime.enable');

async function evaluate(expression) {
  const r = await page('Runtime.evaluate',
    { expression, awaitPromise: true, returnByValue: true });
  if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400));
  return r.result?.value;
}
async function goto(path, waitText) {
  await page('Page.navigate', { url: base + path });
  for (let i = 0; i < 60; i++) {
    await sleep(250);
    const ok = await evaluate(
      `document.body && !document.getElementById('ql-boot') && document.body.innerText.includes(${JSON.stringify(waitText)})`)
      .catch(() => false);
    if (ok) break;
  }
  await sleep(700); // 等切换动画/数据加载收尾，截图稳定
}
async function setTheme(theme) {
  await evaluate(`localStorage.setItem('ql-theme', ${JSON.stringify(theme)})`);
}
async function shot(name) {
  const { data } = await page('Page.captureScreenshot', { format: 'png' });
  const file = join(outDir, name);
  writeFileSync(file, Buffer.from(data, 'base64'));
  console.log(`${name}  ${Math.round(statSync(file).size / 1024)} KB`);
}

const viewports = [
  ['desktop', 1440, 1000, false],
  ['mobile', 390, 844, true],
];
try {
  for (const theme of ['light', 'dark']) {
    for (const [label, width, height, mobile] of viewports) {
      await page('Emulation.setDeviceMetricsOverride',
        { width, height, deviceScaleFactor: 1, mobile });
      // 登录页（未登录状态）
      await goto('/', '登录');
      await setTheme(theme);
      await goto('/', '登录');
      await shot(`login-${label}-${theme}.png`);
      // 登录后各页
      await evaluate(`fetch('/api.php?action=login', {method:'POST',
        headers:{'Content-Type':'application/json'},
        body: JSON.stringify({username:'admin1', password:'admin-pass-1'})}).then(r=>r.json())`);
      await evaluate(`localStorage.setItem('ql-home-subject-1', ${JSON.stringify(String(maogai.id))})`);
      await goto('/home', '我的科目');
      await shot(`home-${label}-${theme}.png`);
      await goto('/practice', '顺序练习');
      await shot(`quiz-${label}-${theme}.png`);
      await goto(`/quiz/${attemptId}/1`, '上一题');
      await shot(`quiz-answer-${label}-${theme}.png`);
      await goto('/wrong', '错题本');
      await shot(`wrong-${label}-${theme}.png`);
      await evaluate(`fetch('/api.php?action=logout', {method:'POST',
        headers:{'Content-Type':'application/json'}, body:'{}'}).then(r=>r.json())`);
    }
  }
  console.log(`基线截图完成：${outDir}（版本 v${readFileSync(join(root, 'VERSION'), 'utf8').trim()}）`);
} finally {
  try { ws.close(); } catch {}
  chrome.kill(); php.kill();
  rmSync(tmp, { recursive: true, force: true });
}
