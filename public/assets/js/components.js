// 公共模板片段构建器：入口网格、空状态、分页、题干格、筛选工具条等
// Ant Design Vue Phase 5：入口 a-button、空态 a-empty、分页 a-pagination、筛选 a-input/a-select/a-button、科目/题型/难度 a-tag；每处 v-if="antdReady" 与原手写二选一降级，绑定与事件语义不变。
// （返回 Vue 模板字符串，由 pages/*.js 的页面模板插值引用）
const ENTRY_GRID = `
  <div class="mode-grid mode-grid-2">
    <a-button v-if="antdReady" class="mode-card primary-card" @click="openPracticeConfig();$event.currentTarget.blur()">
      <span class="mode-ic ic-blue" v-html="icon('list')"></span>
      <span class="mode-main"><span class="mode-title">开始练习</span><span class="mode-desc">已做 {{ seqDone }} / {{ seqTotal }} 题</span></span>
      <span class="bar mode-bar"><span :style="{width: (seqTotal ? seqDone/seqTotal*100 : 0) + '%'}"></span></span>
    </a-button>
    <button v-else class="mode-card primary-card" @click="openPracticeConfig();$event.currentTarget.blur()">
      <span class="mode-ic ic-blue" v-html="icon('list')"></span>
      <span class="mode-main"><span class="mode-title">开始练习</span><span class="mode-desc">已做 {{ seqDone }} / {{ seqTotal }} 题</span></span>
      <span class="bar mode-bar"><span :style="{width: (seqTotal ? seqDone/seqTotal*100 : 0) + '%'}"></span></span>
    </button>
    <a-button v-if="antdReady" class="mode-card" @click="openExamConfig();$event.currentTarget.blur()">
      <span class="mode-ic ic-purple" v-html="icon('exam')"></span>
      <span class="mode-main"><span class="mode-title">模拟考试</span><span class="mode-desc">随机组卷</span></span>
    </a-button>
    <button v-else class="mode-card" @click="openExamConfig();$event.currentTarget.blur()">
      <span class="mode-ic ic-purple" v-html="icon('exam')"></span>
      <span class="mode-main"><span class="mode-title">模拟考试</span><span class="mode-desc">随机组卷</span></span>
    </button>
  </div>
`;


// 最近学习记录（v1.9.84）：首页与统计页共用；数据由 loadRecentRecords 取 practice_records，
// 此前统计卡只有标题行、既没取数也没渲染列表，故永远空白。真无记录（已加载且为空）才显示空提示。
const QL_RECENT_RECORDS = `
  <div class="recent-records-head"><h3>学习记录</h3><a-button v-if="antdReady" type="link" class="link-btn recent-records-more" @click="go('records')">查看全部</a-button><button v-else type="button" class="link-btn recent-records-more" @click="go('records')">查看全部</button></div>
  <p v-if="recentRecordsLoading && !practiceRecords.length" class="muted ql-inline-loading recent-records-empty"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>加载中…</p>
  <p v-else-if="recentRecordsError && !practiceRecords.length" class="muted recent-records-empty">学习记录加载失败，点「查看全部」重试</p>
  <ul v-else-if="practiceRecords.length" class="recent-records-list">
    <li v-for="r in practiceRecords.slice(0,5)" :key="r.id" class="recent-record-row">
      <a-tag v-if="antdReady" class="ql-antd-tag recent-record-kind" :color="r.kind==='exam' ? 'purple' : 'blue'">{{ r.kind==='exam' ? '考试' : '练习' }}</a-tag>
      <span v-else class="recent-record-kind">{{ r.kind==='exam' ? '考试' : '练习' }}</span>
      <span class="recent-record-subject" :title="r.subject_name || '全部科目'">{{ r.subject_name || '全部科目' }}</span>
      <span class="recent-record-accuracy">{{ r.answered_count && !r.result_hidden ? '正确率 ' + r.accuracy + '%' : '正确率 —' }}</span>
      <span class="recent-record-time">{{ fmtTimeShort(r.submitted_at || r.last_answered_at || r.started_at) }}</span>
    </li>
  </ul>
  <p v-else-if="recentRecordsLoaded" class="muted recent-records-empty">暂无学习记录</p>
  <p v-else class="muted ql-inline-loading recent-records-empty"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>加载中…</p>`;
const emptyState = (ic, text) => `<a-empty v-if="antdReady" class="ql-antd-empty" description="${text}"><template #image><span class="empty-ic" v-html="icon('${ic}')"></span></template></a-empty><div v-else class="empty-state"><span class="empty-ic" v-html="icon('${ic}')"></span><p>${text}</p></div>`;
// Ant Pro 表格分页条（v1.9.55）：总数 + 箭头 + 页码数字（当前页蓝边）+ 条数 + 跳页；手机保留文字按钮
const pager = (key, unit = '题') => `
  <a-pagination v-if="antdReady" class="ql-antd-pagination" :current="tablePage.${key}" :page-size="tablePageSize" :total="tableTotal.${key}" :page-size-options="['10','20','50','100']" :show-total="(t) => '共 ' + t + ' ${unit}'" show-size-changer show-quick-jumper hide-on-single-page @change="(page,size)=>{ if(size!==tablePageSize){ tablePageSize=size; setTablePage('${key}',1); } else setTablePage('${key}',page); }"/>
  <div v-else class="q-pagination" v-if="tableTotal.${key} > tablePageSize">
    <span class="muted pager-total">共 {{ tableTotal.${key} }} ${unit}</span>
    <button class="pager-btn" aria-label="上一页" :disabled="tablePage.${key} <= 1" @click="setTablePage('${key}', tablePage.${key} - 1)"><span class="pager-txt">上一页</span><span class="pager-arrow">‹</span></button>
    <template v-for="n in pageList(tableTotal.${key}, tablePage.${key})" :key="n">
      <span v-if="n==='…'" class="pager-ellipsis">…</span>
      <button v-else type="button" class="pager-btn pager-num" :class="{active: n===tablePage.${key}}" :aria-current="n===tablePage.${key} ? 'page' : undefined" @click="setTablePage('${key}', n)">{{ n }}</button>
    </template>
    <span class="page-num">{{ tablePage.${key} }} / {{ pageCount(tableTotal.${key}) }}</span>
    <button class="pager-btn" aria-label="下一页" :disabled="tablePage.${key} >= pageCount(tableTotal.${key})" @click="setTablePage('${key}', tablePage.${key} + 1)"><span class="pager-txt">下一页</span><span class="pager-arrow">›</span></button>
    <select class="page-size" aria-label="每页条数" v-model.number="tablePageSize" @change="setTablePage('${key}', 1)">
      <option :value="10">10 条/页</option><option :value="20">20 条/页</option>
      <option :value="50">50 条/页</option><option :value="100">100 条/页</option>
    </select>
    <span class="page-jump"><label>跳至</label><input type="number" min="1" :max="pageCount(tableTotal.${key})" v-model.number="tableJump.${key}" aria-label="跳至页码" @keydown.enter="setTablePage('${key}', tableJump.${key})"><span>页</span>
    <button @click="setTablePage('${key}', tableJump.${key})">跳转</button></span>
  </div>`;
// Ant Pro 表格卡标题行（v1.9.55）：左标题、右工具栏（刷新图标）；手机隐藏，手机布局不变
const tableHead = (title, refresh) => `<div class="pro-table-head"><span class="pro-table-title">${title}</span><span class="pro-table-tools"><button type="button" class="icon-btn" title="刷新" aria-label="刷新" @click="${refresh}" v-html="icon('reload')"></button><button type="button" class="icon-btn" :class="{active: tableDensity !== 'default'}" :title="'密度：' + ({default:'默认',middle:'中等',compact:'紧凑'}[tableDensity]) + '（点击切换）'" aria-label="切换表格密度" @click="cycleTableDensity" v-html="icon('density')"></button></span></div>`;
const stemCell = key => `<td class="col-stem"><button type="button" class="stem-link" :title="q.content" :aria-expanded="expandedQ.${key} === q.id" @click="toggleExpand('${key}', q.id)">{{ q.content }}</button></td>`;
const detailRow = (key, cols, showAnswer, actions = '') => `
  <tr v-if="expandedQ.${key} === q.id" class="q-detail-row"><td colspan="${cols}">
    <div class="q-detail">
      <div class="q-detail-stem">{{ q.content }}</div>
      <div class="q-detail-opts" v-if="q.options && q.options.length">
        <span v-for="(o,oi) in q.options" :key="o.id"><b>{{ String.fromCharCode(65+oi) }}.</b> {{ o.text }}</span>
      </div>
      <div class="q-detail-answer">${showAnswer}</div>
      <p v-if="q.explanation" class="q-detail-explain"><span class="q-detail-label">解析</span>{{ q.explanation }}</p>
      ${actions ? `<div class="q-detail-actions">${actions}</div>` : ''}
    </div>
  </td></tr>`;
// 错题/收藏/搜索紧凑题干格：手机序号并入题干前、题干下小字元数据，桌面仍走原列
const compactStemCell = (key, pageKey, meta) => `<td class="col-stem"><button type="button" class="stem-link" :title="q.content" @click.stop="toggleExpand('${key}', q.id)" :aria-expanded="expandedQ.${key} === q.id"><span class="stem-no">{{ (tablePage.${pageKey}-1)*tablePageSize + i + 1 }}. </span><span class="stem-text">{{ q.content }}</span></button><div class="stem-meta stem-meta-${key}"><span class="stem-meta-subject" :title="q.subject_name">{{ q.subject_name }}</span><span class="stem-meta-rest"> · ${meta}</span></div></td>`;
const subjectCell = `<td class="col-subject" :title="q.subject_name"><a-tag v-if="antdReady" class="ql-antd-tag" :title="q.subject_name">{{ q.subject_name }}</a-tag><span v-else class="subject-pill" :title="q.subject_name">{{ q.subject_name }}</span></td>`;
// 筛选栏（Ant 风格图标工具条，纯 CSS/SVG 复刻无组件库）：
// 手机单行不换行——搜索框（前缀图标+清除）flex:1 + 漏斗筛选图标按钮 + 查询/重置图标按钮，
// 点漏斗在工具条下方弹出筛选面板（科目/章节/题型 + 底部重置/完成），已选条件只换浅蓝底/描边不用角标；
// 桌面选项平铺、按钮显示文字不变
const filterBar = (kind, model, opts = {}) => {
  const active = [opts.subject === false ? '' : `${model}.subject_id`, `${model}.chapter_id`, `${model}.type`].filter(Boolean).join(',');
  const anyCond = `[${active}, ${model}.keyword].filter(Boolean).length`;
  return `
  <div class="filter-bar filter-bar-compact" :class="{'filter-open': filterOpen.${kind}, 'pro-expanded': proQueryExpanded.${kind}}">
    ${opts.keyword ? `<span class="search-field keyword-field"><label>关键词</label><span class="search-prefix" v-html="icon('search')"></span><a-input v-if="antdReady" v-model:value="${model}.keyword" placeholder="搜索题干" aria-label="关键词" @press-enter="applyFilter('${kind}')"/><input v-else v-model="${model}.keyword" placeholder="搜索题干" aria-label="关键词" @keydown.enter="applyFilter('${kind}')"><button type="button" class="search-clear" v-if="${model}.keyword" aria-label="清除搜索" @click="${model}.keyword=''; applyFilter('${kind}')"><span v-html="icon('close')"></span></button></span>` : ''}
    <button type="button" class="filter-toggle" :class="{'has-active': [${active}].filter(Boolean).length}" :aria-expanded="filterOpen.${kind}" aria-label="筛选" title="筛选" @click="filterOpen.${kind}=!filterOpen.${kind}"><span class="filter-btn-ic" v-html="icon('filter')"></span><span class="filter-btn-text">筛选</span></button>
    <div class="filter-options">
    ${opts.subject === false ? '' : `<span class="search-field field-subject"><label>科目</label>
      <a-select v-if="antdReady" class="ql-antd-select" aria-label="科目" v-model:value="${model}.subject_id" @change="onFilterSubject('${kind}')"><a-select-option value="">全部科目</a-select-option>
        <a-select-option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</a-select-option></a-select>
      <select v-else aria-label="科目" v-model="${model}.subject_id" @change="onFilterSubject('${kind}')"><option value="">全部科目</option>
        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</option></select></span>`}
    <span class="search-field field-chapter ${opts.subject === false ? '' : 'pro-filter-extra'}"><label>章节</label>
      <a-select v-if="antdReady" class="ql-antd-select" aria-label="章节" v-model:value="${model}.chapter_id" @change="applyFilter('${kind}')"><a-select-option value="">全部章节</a-select-option>
        <a-select-option v-for="c in chaptersFor(${model}.subject_id)" :key="c.id" :value="c.id">{{ chapterLabel(c, ${model}.subject_id) }}</a-select-option></a-select>
      <select v-else aria-label="章节" v-model="${model}.chapter_id" @change="applyFilter('${kind}')"><option value="">全部章节</option>
        <option v-for="c in chaptersFor(${model}.subject_id)" :key="c.id" :value="c.id">{{ chapterLabel(c, ${model}.subject_id) }}</option></select></span>
    <span class="search-field field-type pro-filter-extra"><label>题型</label>
      <a-select v-if="antdReady" class="ql-antd-select" aria-label="题型" v-model:value="${model}.type" @change="applyFilter('${kind}')">
        <a-select-option value="">全部题型</a-select-option><a-select-option value="single">单选题</a-select-option>
        <a-select-option value="multiple">多选题</a-select-option><a-select-option value="boolean">判断题</a-select-option></a-select>
      <select v-else aria-label="题型" v-model="${model}.type" @change="applyFilter('${kind}')">
        <option value="">全部题型</option><option value="single">单选题</option>
        <option value="multiple">多选题</option><option value="boolean">判断题</option></select></span>
    <div class="filter-options-foot">
      <a-button v-if="antdReady" class="filter-foot-reset" :disabled="!${anyCond}" @click="filterOpen.${kind}=false; resetFilter('${kind}')">重置</a-button>
      <button v-else type="button" class="filter-foot-reset" :disabled="!${anyCond}" @click="filterOpen.${kind}=false; resetFilter('${kind}')">重置</button>
      <a-button v-if="antdReady" type="primary" class="filter-foot-done" @click="filterOpen.${kind}=false; applyFilter('${kind}')">完成</a-button>
      <button v-else type="button" class="primary filter-foot-done" @click="filterOpen.${kind}=false; applyFilter('${kind}')">完成</button>
    </div>
    </div>
    ${opts.searchBtn ? `<a-button v-if="antdReady" type="primary" class="filter-query" aria-label="查询" title="查询" @click="filterOpen.${kind}=false; applyFilter('${kind}')"><span class="filter-btn-ic" v-html="icon('search')"></span><span class="filter-btn-text">查询</span></a-button><button v-else class="primary filter-query" aria-label="查询" title="查询" @click="filterOpen.${kind}=false; applyFilter('${kind}')"><span class="filter-btn-ic" v-html="icon('search')"></span><span class="filter-btn-text">查询</span></button>` : ''}
    <a-button v-if="antdReady" class="filter-reset" :class="{'has-active': ${anyCond}}" :disabled="!${anyCond}" aria-label="重置" title="重置" @click="filterOpen.${kind}=false; resetFilter('${kind}')"><span class="filter-btn-ic" v-html="icon('reload')"></span><span class="filter-btn-text">重置</span></a-button>
    <button v-else class="filter-reset" :class="{'has-active': ${anyCond}}" :disabled="!${anyCond}" aria-label="重置" title="重置" @click="filterOpen.${kind}=false; resetFilter('${kind}')"><span class="filter-btn-ic" v-html="icon('reload')"></span><span class="filter-btn-text">重置</span></button>
    <button type="button" class="pro-collapse-btn" :class="{'is-open': proQueryExpanded.${kind}}" :aria-expanded="proQueryExpanded.${kind}" @click="proQueryExpanded.${kind}=!proQueryExpanded.${kind}"><span>{{ proQueryExpanded.${kind} ? '收起' : '展开' }}</span><span class="pro-collapse-ic" v-html="icon('chevron')"></span></button>
  </div>`;
};
const typeCell = `<td class="col-type"><a-tag v-if="antdReady" class="ql-antd-tag" :color="q.type==='single' ? 'blue' : q.type==='multiple' ? 'purple' : 'cyan'">{{ TYPE[q.type] }}</a-tag><span v-else class="badge type-tag compact-tag" :class="'tag-' + q.type">{{ TYPE[q.type] }}</span></td>`;
const diffCell = `<td class="col-diff"><a-tag v-if="antdReady" class="ql-antd-tag" :title="'难度 ' + (q.difficulty || 2)">{{ diffLabel(q.difficulty) }}</a-tag><span v-else class="badge diff compact-tag" :title="'难度 ' + (q.difficulty || 2)">{{ diffLabel(q.difficulty) }}</span></td>`;


// 桌面端 Ant Design Pro Select 自定义下拉菜单（v1.9.56）：
// 仅 >=992px 接管 .pro-page 查询区与 .pro-form 配置表单 <select>（v1.9.58），渲染 Ant v5 圆角浮层，不改变 Vue v-model 与手机端原生选择器
(function installProSelect() {
  if (typeof window === 'undefined' || window.__qlProSelectInstalled) return;
  window.__qlProSelectInstalled = true;
  let popup = null;
  let activeSelect = null;

  const closePopup = () => {
    if (popup) { popup.remove(); popup = null; }
    if (activeSelect) { activeSelect.classList.remove('is-ant-open'); activeSelect = null; }
  };

  const openPopup = (sel) => {
    if (activeSelect === sel) { closePopup(); return; }
    closePopup();
    activeSelect = sel;
    sel.classList.add('is-ant-open');

    const rect = sel.getBoundingClientRect();
    popup = document.createElement('div');
    popup.className = 'ant-select-dropdown';
    popup.setAttribute('role', 'listbox');
    popup.style.minWidth = rect.width + 'px';
    popup.style.left = rect.left + 'px';

    const opts = Array.from(sel.options);
    opts.forEach((opt) => {
      const item = document.createElement('div');
      item.className = 'ant-select-item' + (opt.value === sel.value ? ' is-selected' : '') + (opt.disabled ? ' is-disabled' : '');
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', opt.value === sel.value ? 'true' : 'false');
      item.textContent = opt.textContent;
      if (!opt.disabled) {
        item.addEventListener('mousedown', (ev) => {
          ev.preventDefault();
          ev.stopPropagation();
          if (sel.value !== opt.value) {
            sel.value = opt.value;
            sel.dispatchEvent(new Event('input', { bubbles: true }));
            sel.dispatchEvent(new Event('change', { bubbles: true }));
          }
          closePopup();
        });
      }
      popup.appendChild(item);
    });

    document.body.appendChild(popup);
    const popRect = popup.getBoundingClientRect();
    const spaceBelow = window.innerHeight - rect.bottom;
    if (spaceBelow < popRect.height + 12 && rect.top > popRect.height + 12) {
      popup.style.top = (rect.top - popRect.height - 4) + 'px';
    } else {
      popup.style.top = (rect.bottom + 4) + 'px';
    }
    if (rect.left + popRect.width > window.innerWidth - 8) {
      popup.style.left = Math.max(8, window.innerWidth - popRect.width - 8) + 'px';
    }
  };

  document.addEventListener('mousedown', (e) => {
    const sel = e.target && e.target.closest ? e.target.closest('.pro-page .filter-bar select, .pro-page .pro-query select, .pro-form select') : null;
    if (sel && window.innerWidth >= 992 && !sel.disabled) {
      e.preventDefault();
      sel.focus();
      openPopup(sel);
      return;
    }
    if (popup && !popup.contains(e.target)) closePopup();
  }, true);

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && popup) closePopup();
  });
  window.addEventListener('resize', closePopup);
  window.addEventListener('scroll', closePopup, true);
})();
