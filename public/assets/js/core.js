// QuizLab 前端核心：工具函数、答题运行时状态、常量（无构建，普通 script 按 index.php 顺序加载，
// 各文件共享全局词法作用域；改动时注意不要重名声明）
let impFileRaw = null;
let updFileRaw = null;
// 答案存的是原始选项 id；显示时按当前选项顺序（乱序后）换算成屏幕上的字母
const fmtAns=q=>{
  const opts=q.options||[];
  return (q.answer||[]).map(a=>{
    if(q.type==='boolean')return a==='true'||a===true?'正确':'错误';
    const i=opts.findIndex(o=>o.id===a);
    return i>=0?String.fromCharCode(65+i):a;
  }).sort().join('、');
};
// 考试倒计时：以服务器剩余秒数（deadline_at-server_time）为起点，按本机单调时钟流逝递减，设备时间快慢不影响
const examRemaining=(deadlineAt,serverTime,elapsedMs)=>Math.ceil((deadlineAt-serverTime)-elapsedMs/1000);
// 每场答题的运行时状态（保存队列/版本号/计时基准/分块请求）按 quiz 对象隔离，
// 切场次互不污染；Promise 不进 Vue 响应式，只把计数同步到 quiz 上供模板显示
const quizRuntime = new WeakMap();
const runtimeOf = quiz => {
  let rt = quizRuntime.get(quiz);
  if (!rt) {
    rt = { saveQueues: {}, localVersions: {}, serverVersions: {}, pendingSaves: {}, failedSaves: {}, stagedSaves: {},
           resolvedOpIds: {}, closed: false, persistWarned: false, timerId: null, owner: null, autoNextTimers: new Set(),
           chunkPromises: {}, timerBase: null, practicePromise: null, practicePromises: {}, practiceFailures: {} };
    quizRuntime.set(quiz, rt);
  }
  return rt;
};
const { createApp } = Vue;
// Ant Design 4 Spin 风格四点旋转（纯 CSS 复刻，无组件库）：i 为四个圆点
const SPIN = '<span class="ql-spin" role="status" aria-label="加载中"><i></i><i></i><i></i><i></i></span>';
const BTN_SPIN = '<span class="ql-btn-spinner" role="status" aria-label="加载中"></span>';
// 更新维护状态（v1.9.4）：服务端覆盖更新期间业务接口返回 503 + maintenance 标记，
// 前端只弹一条统一横幅（不随每个失败请求重复 toast），8 秒后自动消失
const QL_MAINTENANCE_MESSAGE = '系统更新中，请稍后再试';
let qlMaintenanceTimer = null;
const showMaintenanceNotice = () => {
  let el = document.getElementById('ql-maintenance-notice');
  if (!el) {
    el = document.createElement('div');
    el.id = 'ql-maintenance-notice';
    el.setAttribute('role', 'status');
    el.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:300;'
      + 'max-width:calc(100vw - 32px);padding:10px 18px;border-radius:8px;background:#1d3357;color:#fff;'
      + 'font-size:14px;box-shadow:0 8px 24px -6px rgb(15 23 42 / 35%);text-align:center';
    el.textContent = QL_MAINTENANCE_MESSAGE;
    document.body.appendChild(el);
  }
  clearTimeout(qlMaintenanceTimer);
  qlMaintenanceTimer = setTimeout(() => { el.remove(); }, 8000);
};
const TYPE = { single: '单选题', multiple: '多选题', boolean: '判断题' };
const MODES = { sequential: '顺序练习', random: '随机练习', chapter: '章节练习', type: '题型练习', unseen: '未做题练习', wrong: '错题练习', favorites: '收藏练习', memorize: '背题模式', smart: '智能练习', unified: '练习' };
