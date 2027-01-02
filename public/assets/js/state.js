// 根应用状态：data / computed / watch / mounted（methods 与 template 见 methods-*.js、pages-*.js，
// 最后由 assets/app.js 外壳组装 createApp）
const QL_ROOT = {
  data() {
    return {
      TYPE, MODES,
      user: null, site: { installed: true, registration_open: true, site_name: 'QuizLab', footer_copyright: '© {year} {site} 版权所有', footer_icp: '', announcement_enabled: false, announcement_text: '', brand_title: 'QuizLab' },
      authView: 'login', view: 'home', notifications: [], notifySeq: 0, loading: false, pageLoading: 0, authLoading: false, spin: SPIN, btnSpin: BTN_SPIN,
      practicePrefs: { autoNext: true, shuffleOptions: null }, submitting: false,
      auth: { username: '', password: '', password2: '', site_name: 'QuizLab', registration_open: true },
      // chapters 只供首页/练习/导入选章节；章节管理与题目编辑器各用独立列表，互不覆盖
      subjects: [], chapters: [], manageChaptersList: [], editChapters: [], newChapters: [], stats: null, history: [], practiceRecords: [], recordsLoading: false, recentRecordsLoading: false, recentRecordsLoaded: false, recentRecordsError: false, recordsTab: 'all', recordsFilter: { keyword: '', status: '', subject: '' }, settingsTab: 'basic',
      practice: { subject_ids: [], chapters: {}, types: ['single', 'multiple', 'boolean'], type_counts: { single: '', multiple: '', boolean: '' }, sources: ['all'], sort: 'sequential', memorize: false, request_id: '', resume: null },
      configPreview: { total: null, practice: null, sourceCounts: null, chapterCounts: null, loading: false, error: '' },
      configChaptersOpen: false, configChapterSearch: '',
      quiz: null, timerText: '', timerLow: false, report: null, reportTitle: '', reportMode: 'detail', reportTab: 'all',
      exam: { subject_id: '', duration_min: 60, single_count: 40, single_score: 1, multiple_count: 20, multiple_score: 2, boolean_count: 20, boolean_score: 1, resume: null },
      papers: [], paperFormOpen: false, sessionFormOpen: false, paperForm: { id: null, name: '', duration_min: 60, subject_id: '' },
      examSessions: [], sessionsServerTime: 0,
      sessionForm: { id: null, name: '', paper_id: '', paper_name: '', mode: 'paper', start_mode: 'now', starts_at: '', duration_min: 60, grace_min: 0, advanced: false, result_mode: 'immediate', shuffle_questions: false, shuffle_options: false },
      sessionResults: null, sessionResultsFor: null,
      paperQuestions: [], paperPicks: {}, paperScores: {},
      bank: { view: 'list', currentId: null, openSeq: 0, loading: false, searchName: '', searchType: '', appliedName: '', appliedType: '', showCreate: false, editSubjectId: null, newSubject: '', newDesc: '', newShared: true, chapterSubject: null, manageChapterSeq: 0, editChapterSeq: 0, impSubject: '', impChapter: '', preview: null, previewMeta: null, previewSeq: 0, impFile: null, impDrag: false, dupMode: 'skip', qSubject: '', qKeyword: '', qType: '', qChapter: '', qDifficulty: '', questions: [], editId: null, edit: {}, selectedIds: [], batchChapter: '', chapterOpen: false, editingChapterId: null, chapterEditName: '', importMenuOpen: false, bankImpFile: null, bankImpPreview: null, bankImpLoading: false, bankImpSeq: 0, bankImpCommitting: false, sharingId: null, savingQuestion: false, expandedId: null, editSnapshot: '', impPreviewing: false, impCommitting: false, newQ: null, newSnapshot: '', newChapterSeq: 0 },
      wrongItems: [], favItems: [], wrongIds: [], favIds: [], allChapters: [],
      wrongFilter: { subject_id: '', chapter_id: '', type: '', keyword: '' },
      favFilter: { subject_id: '', chapter_id: '', type: '', keyword: '' }, drawerOpen: false, userMenu: false, showPw: false, showPw2: false, theme: document.documentElement.dataset.theme || 'light', themeMode: document.documentElement.dataset.themeMode || 'system', themeMenu: false,
      settings: {}, pw: { old: '', new: '' }, profile: { nickname: '', saving: false, avatarUploading: false },
      adminUsers: [], newUser: { username: '', password: '', role: 'user' }, createUserOpen: false, editUserOpen: false, editUser: null, editUserSaving: false,
      // 站点管理子菜单（v1.9.4）：当前子页 + 桌面侧栏/手机头像菜单各自的展开状态
      adminSection: 'dashboard', adminDash: null, adminRecords: [], adminRecordTotal: 0, adminRecordFilter: { keyword: '', kind: '', status: '', subject_id: '' }, adminRecordDetail: null, adminRecordDetailLoadingId: null, adminRecordDetailLimit: 100, opLogs: [], opLogTotal: 0, expandedLogIds: {}, opLogKeyword: '', loginLogs: [], loginLogTotal: 0, loginLogFilter: { keyword: '', success: '' }, loginFail24h: 0, adminMenuOpen: false, adminUserMenuOpen: false, adminArea: false,
      upd: { file: null, drag: false, phase: '', progress: 0, result: null, error: '', check: null, checking: false, ghPhase: '' },
      homeSubject: '', quizDir: 1, appVersion: window.QL_VERSION || '', configSheet: null, configStarting: false, dialog: null, configResume: null, quizSheet: false, cardFilter: 'all', base: window.QL_BASE || '/',
      search: { keyword: '', subject_id: '', chapter_id: '', type: '', results: [], ids: [], searched: false }, showCard: true, reportLimit: 100, winW: window.innerWidth,
      tablePage: { report: 1, bank: 1, bankList: 1, search: 1, wrong: 1, fav: 1, paper: 1, records: 1, adminRecords: 1, opLogs: 1, loginLogs: 1 }, tableJump: { report: 1, bank: 1, bankList: 1, search: 1, wrong: 1, fav: 1, paper: 1, records: 1, adminRecords: 1, opLogs: 1, loginLogs: 1 }, tableTotal: { report: 0, bank: 0, bankList: 0, search: 0, wrong: 0, fav: 0, paper: 0, records: 0, adminRecords: 0, opLogs: 0, loginLogs: 0 }, tablePageSize: 20, tableDensity: 'default', proQueryExpanded: { bank: false, search: false, wrong: false, fav: false, records: false, adminRecords: false }, expandedQ: {}, filterOpen: { search: false, wrong: false, fav: false, bank: false, bankList: false },
    };
  },
  computed: {
    isAdmin() { return this.user && this.user.role === 'admin'; },
    // Ant Design Vue Phase 1：可用性守卫与主题（主色对齐 tokens.css --ql-pro-primary，圆角对齐 --ql-radius）
    antdReady() { return !!window.antd; },
    // Phase 2 中文包：vendor/antd-locale-zh-cn.js 提取的 zhCN 全局；缺失时 undefined，ConfigProvider 用默认语言不白屏
    antdLocale() { return (typeof window !== 'undefined' && window.antdLocaleZhCN) || undefined; },
    antdTheme() {
      var t = (window.antd && window.antd.theme) || {};
      var dark = this.theme === 'dark';
      return { algorithm: dark ? t.darkAlgorithm : t.defaultAlgorithm, components: { Table: { headerBg: dark ? '#1d2738' : '#fafafa', rowHoverBg: dark ? '#1d2738' : '#fafafa' } },
        token: { colorPrimary: dark ? '#69b1ff' : '#2563eb', borderRadius: 6, borderRadiusLG: 8,
          fontSize: 14, fontFamily: 'system-ui,-apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei","Noto Sans CJK SC",sans-serif',
          colorBgLayout: dark ? '#090d14' : '#f0f2f5', colorBgContainer: dark ? '#161e2b' : '#ffffff', colorBgElevated: dark ? '#1b2536' : '#ffffff',
          colorBorder: dark ? '#303030' : '#d9d9d9', colorBorderSecondary: dark ? '#303030' : '#f0f0f0',
          colorText: dark ? 'rgba(255,255,255,.85)' : 'rgba(0,0,0,.88)',
          colorTextSecondary: dark ? 'rgba(255,255,255,.65)' : 'rgba(0,0,0,.65)' } };
    },
    displayName() { return (this.user && (this.user.nickname || this.user.username)) || ''; },
    avatarInitial() { return (this.displayName || '?').slice(0, 1).toUpperCase(); },
    // 题库管理态：仅后台入口（管理后台/后台侧栏）为真；前台题库入口管理员也只读查看（v1.9.58）
    bankAdmin() { return !!this.isAdmin && !!this.adminArea; },
    // 题库管理态：仅后台入口（管理后台/后台侧栏）为真；前台题库入口管理员也只读查看（v1.9.58）
    bankAdmin() { return !!this.isAdmin && !!this.adminArea; },
    footerCopyright() {
      return String((this.site && this.site.footer_copyright) || '').trim()
        .replaceAll('{year}', String(new Date().getFullYear()))
        .replaceAll('{site}', (this.site && this.site.site_name) || 'QuizLab');
    },
    footerIcp() { return String((this.site && this.site.footer_icp) || '').trim(); },
    footerText() { return [this.footerCopyright, this.footerIcp].filter(Boolean).join(' · '); },
    announcement() { return this.site && this.site.announcement_enabled ? String(this.site.announcement_text || '').trim() : ''; },
    navItems() {
      // 前后台分离（v1.9.33）：后台侧栏只留管理菜单 + 返回前台，前台不出现站点管理
      if (this.adminArea && this.isAdmin) return [
        ['admin-dashboard', '数据分析', 'chart'],
        ['admin-bank', '题库管理', 'database'],
        ['admin-records', '学习记录', 'history'],
        ['admin-oplogs', '操作记录', 'edit'],
        ['admin-loginlogs', '登录日志', 'shield'],
        ['admin', '站点管理', 'settings', [['users', '用户管理'], ['sessions', '考试场次'], ['site', '站点设置'], ['update', '系统更新']]],
        ['front', '返回前台', 'home']];
      return [['home', '首页', 'home'], ['practice', '刷题', 'edit'], ['exam', '考试', 'exam'],
        ['bank', '题库', 'database'], ['records', '学习记录', 'history'], ['wrong', '错题本', 'bookmark'],
        ['favorites', '收藏', 'star'], ['stats', '统计', 'chart'], ['settings', '设置', 'settings']];
    },
    // Phase 3：antd a-menu 选中态，谓词与原手写侧栏 active 完全一致（答题/报告时无选中；
    // 站点管理子项选中时返回 sub: 键，a-sub-menu 标题由组件自动高亮，同原父项 active）
    antdNavSelectedKeys() {
      if (this.quiz || this.report) return [];
      for (const [v, , , children] of this.navItems) {
        if (children) {
          const hit = children.find(([key]) => this.view === 'admin' && this.adminSection === key);
          if (hit) return ['sub:' + hit[0]];
          continue;
        }
        const active = v === 'admin-bank' ? this.view === 'bank'
          : v.startsWith('admin-') ? (this.view === 'admin' && this.adminSection === v.slice(6))
          : v === 'admin' ? (this.view === 'admin' && ['users', 'sessions', 'site', 'update'].includes(this.adminSection))
          : this.view === v;
        if (active) return [v];
      }
      return [];
    },
    bottomItems() {
      return [['home', '首页', 'home'], ['practice', '刷题', 'edit'], ['exam', '考试', 'exam'], ['wrong', '错题', 'bookmark'], ['stats', '统计', 'chart']];
    },
    crumbs() {
      const site=(this.site&&this.site.site_name)||'QuizLab';
      if (this.quiz) return [site, this.quiz.kind === 'exam' ? (this.quiz.attempt.session_id ? '考试' : '模拟考试') : '刷题', '答题中'];
      if (this.report) return [site, this.reportTitle || '报告'];
      const m = { home: '首页', practice: '刷题', exam: '考试', bank: '题库', wrong: '错题本', favorites: '收藏', stats: '统计', settings: '设置', admin: '站点管理', search: '搜索试题', records: '学习记录' };
      if (this.adminArea && this.view === 'bank' && this.bank.view !== 'list')
        return [site, '管理后台', '题库管理', this.bank.view === 'import' ? '导入试题' : this.bank.view === 'new' ? '新增试题' : '试题管理'];
      if (this.adminArea && this.view === 'bank') return [site, '管理后台', '题库管理'];
      if (this.view === 'bank' && this.bank.view !== 'list') return [site, '题库', '查看试题'];
      if (this.view === 'bank') return [site, '题库'];
      if (this.view === 'admin' && ['users', 'sessions', 'site', 'update'].includes(this.adminSection))
        return [site, '管理后台', '站点管理', { users: '用户管理', sessions: '考试场次', site: '站点设置', update: '系统更新' }[this.adminSection]];
      if (this.view === 'admin')
        return [site, '管理后台', { dashboard: '数据分析', records: '学习记录', oplogs: '操作记录', loginlogs: '登录日志' }[this.adminSection] || '数据分析'];
      return [site, m[this.view] || '首页'];
    },
    // 动态 h1（v1.9.43）：视觉隐藏的页面主标题供读屏导航，复用面包屑末项；
    // 认证页无面包屑，按 authView 给登录/注册/安装向导
    pageHeading() {
      if (!this.user) return this.authView === 'install' ? '安装向导' : this.authView === 'register' ? '注册账号' : '登录';
      const c = this.crumbs;
      return c[c.length - 1] || '首页';
    },
    examSummary() {
      const e = this.exam;
      const n = (+e.single_count || 0) + (+e.multiple_count || 0) + (+e.boolean_count || 0);
      const s = e.single_count * e.single_score + e.multiple_count * e.multiple_score + e.boolean_count * e.boolean_score;
      return `总题数 ${n} 题 · 总分 ${s} 分 · 时长 ${e.duration_min} 分钟`;
    },
    paperSummary() {
      const ids = Object.keys(this.paperPicks).filter(id => this.paperPicks[id]);
      const total = ids.reduce((sum, id) => sum + (+this.paperScores[id] || 0), 0);
      return `已选 ${ids.length} 题 · 总分 ${total} 分`;
    },
    curSubject() { return this.subjects.find(x => x.id == this.homeSubject) || null; },
    curSubjectName() { return this.curSubject ? this.curSubject.name : '全部科目'; },
    seqTotal() { return this.curSubject ? this.curSubject.qcount : (this.stats ? this.stats.question_count : 0); },
    seqDone() { return this.curSubject ? this.curSubject.done_count : (this.stats ? this.stats.done_count || 0 : 0); },
    curWrong() { return this.curSubject ? (this.curSubject.wrong_count || 0) : (this.stats ? this.stats.wrong_pending || 0 : 0); },
    // 移动端首页概况正确率：选科目时按该科（stats.by_subject），全部科目用累计
    homeAccuracy() {
      if (!this.stats) return 0;
      if (!this.homeSubject) return this.stats.accuracy || 0;
      const row = (this.stats.by_subject || []).find(x => x.id == this.homeSubject);
      return row && row.answered ? Math.round(row.correct / row.answered * 1000) / 10 : 0;
    },
    curFav() { return this.curSubject ? (this.curSubject.fav_count || 0) : (this.stats ? this.stats.fav_count || 0 : 0); },
    curQ() { return this.quiz ? this.quiz.attempt.questions[this.quiz.idx] : null; },
    reportQuestions() { if (!this.report) return []; return this.report.questions.map((q,i)=>({q,i})).filter(x=>this.reportTab==='all'||!x.q.is_correct); },
    reportPagedQuestions() { const a=(this.tablePage.report-1)*this.tablePageSize; return this.reportQuestions.slice(a,a+this.tablePageSize); },
    reportTypeStats() { if (!this.report) return []; return ['single','multiple','boolean'].map(t=>{ const qs=this.report.questions.filter(q=>q.type===t); return {type:t,label:TYPE[t],total:qs.length,correct:qs.filter(q=>q.is_correct).length,earned:qs.reduce((s,q)=>s+(+q.score||0),0),max:qs.reduce((s,q)=>s+(+q.max_score||0),0)}; }).filter(x=>x.total); },
    reportDuration() { if (!this.report||!this.report.submitted_at) return '—'; const s=Math.max(0,this.report.submitted_at-this.report.started_at); return Math.floor(s/60)+' 分 '+String(s%60).padStart(2,'0')+' 秒'; },
    pageKey() { return this.quiz ? 'quiz-' + this.quiz.attempt.id : this.report ? 'report' : (this.adminArea ? 'admin-' : '') + this.view + (this.view === 'bank' ? '-' + this.bank.view + '-' + (this.bank.currentId || '') : this.view === 'admin' ? '-' + this.adminSection : ''); },
    // 加载状态绑定当前场次：旧场次分块响应被丢弃后不会让新场次永久“加载中”
    quizLoading() { return !!(this.quiz && !this.quiz.attempt.questions[this.quiz.idx] && this.quiz.loadingChunks > 0); },
    currentChunkError() { return this.quiz?.chunkErrors?.[Math.floor(this.quiz.idx / 50) * 50] || null; },
    examSaveFailed() { return this.quiz ? (this.quiz.saveFailed || 0) : 0; },
    // 个人选项乱序偏好：未设置（null）时跟站点设置，设置后以个人为准
    effectiveShuffle() {
      return this.practicePrefs.shuffleOptions === null || this.practicePrefs.shuffleOptions === undefined
        ? !!(this.site && this.site.shuffle_options) : !!this.practicePrefs.shuffleOptions;
    },
    quizDone() {
      if (!this.quiz) return 0;
      if (this.quiz.states) return this.quiz.states.filter(c => c === 'a' || c === 'b').length;
      return this.quiz.attempt.questions.filter(q => q && q.selected.length).length;
    },
    quizCorrect() {
      if (!this.quiz) return 0;
      const local = this.quiz.attempt.questions.filter(q => q && q.is_correct).length;
      return this.quiz.chunked ? Math.max(local, this.quiz.attempt.correct_now || 0) : local;
    },
    isWideQuiz() { return this.winW >= 992; },
    quizProgressPct() {
      if (!this.quiz || !this.quiz.attempt.total_count) return 0;
      return Math.min(100, this.quizDone / this.quiz.attempt.total_count * 100);
    },
    // 百分比文案：已答但不足 10% 时保留一位小数，避免 7/1718 显示 0%
    quizProgressLabel() {
      const pct = this.quizProgressPct;
      if (!this.quizDone) return '0%';
      return (pct < 10 ? pct.toFixed(1) : Math.round(pct)) + '%';
    },
    // 进度条宽度：已答 >0 时至少 2% 可见，避免看着像卡住
    quizProgressBarPct() {
      return this.quizDone > 0 ? Math.max(2, this.quizProgressPct) : 0;
    },
    filteredBanks() {
      return this.subjects.filter(s =>
        (!this.bank.appliedName || s.name.includes(this.bank.appliedName)) &&
        (!this.bank.appliedType || (this.bank.appliedType === 'has' ? s.qcount > 0 : s.qcount === 0)));
    },
    bankListPaged() {
      const from = (this.tablePage.bankList - 1) * this.tablePageSize;
      return this.filteredBanks.slice(from, from + this.tablePageSize);
    },
    curBank() { return this.subjects.find(s => s.id == this.bank.currentId) || null; },
    bankAllSelected() { return this.bank.questions.length > 0 && this.bank.questions.every(q => this.bank.selectedIds.includes(q.id)); },
    bankSomeSelected() { return this.bank.questions.some(q => this.bank.selectedIds.includes(q.id)); },
    pageTitle() {
      const site = (this.site && this.site.site_name) || 'QuizLab';
      let page;
      if (!this.user) page = this.authView === 'install' ? '安装' : this.authView === 'register' ? '注册' : '登录';
      else if (this.quiz) page = (this.quiz.attempt.subject_name || '全部科目') + ' · 第' + (this.quiz.idx + 1) + '题';
      else if (this.report) page = this.reportTitle || '报告';
      else if (this.view === 'bank' && this.bank.view === 'questions')
        page = '试题管理' + (this.curBank ? '-' + this.curBank.name : '');
      else if (this.view === 'bank' && this.bank.view === 'import')
        page = '导入试题' + (this.curBank ? '-' + this.curBank.name : '');
      else if (this.view === 'bank' && this.bank.view === 'new')
        page = '新增试题' + (this.curBank ? '-' + this.curBank.name : '');
      else page = { home: '首页', practice: '刷题', exam: '考试', bank: this.adminArea ? '题库管理' : '题库', wrong: '错题本',
        favorites: '收藏', stats: '统计', admin: { dashboard: '数据分析', records: '学习记录管理', oplogs: '操作记录', loginlogs: '登录日志' }[this.adminSection] || '站点管理', settings: '设置', search: '搜索试题', records: '学习记录' }[this.view] || '首页';
      if (this.adminArea && this.isAdmin) page = '管理后台 · ' + page;
      return page + ' - ' + site;
    },
    paperPaged() {
      const from = (this.tablePage.paper - 1) * this.tablePageSize;
      return this.paperQuestions.slice(from, from + this.tablePageSize);
    },
    cardIndices() {
      // 答题卡筛选：全部 / 未答 / 收藏（收藏靠 fav_states 紧凑串，分块未加载题也能筛）
      if (!this.quiz) return [];
      const total = this.quiz.attempt.total_count, out = [];
      for (let i = 0; i < total; i++) {
        if (this.cardFilter === 'unanswered') {
          const done = this.quiz.states ? (this.quiz.states[i] === 'a' || this.quiz.states[i] === 'b')
            : !!(this.quiz.attempt.questions[i] && this.quiz.attempt.questions[i].selected.length);
          if (done) continue;
        } else if (this.cardFilter === 'fav') {
          const fav = this.quiz.favStates ? this.quiz.favStates[i] === 'f'
            : !!(this.quiz.attempt.questions[i] && this.quiz.attempt.questions[i].fav);
          if (!fav) continue;
        }
        out.push(i);
      }
      return out;
    },
    cardCounts() {
      if (!this.quiz) return { all: 0, unanswered: 0, fav: 0 };
      const total = this.quiz.attempt.total_count;
      let fav = 0;
      for (let i = 0; i < total; i++)
        if (this.quiz.favStates ? this.quiz.favStates[i] === 'f'
          : !!(this.quiz.attempt.questions[i] && this.quiz.attempt.questions[i].fav)) fav++;
      return { all: total, unanswered: total - this.quizDone, fav };
    },
    cardWindow() {
      // 答题卡窗口渲染：上千题只渲染当前题附近 121 个按钮，避免 DOM 卡顿
      if (!this.quiz) return [];
      const list = this.cardIndices;
      if (list.length <= 200) return list;
      let pos = list.indexOf(this.quiz.idx);
      if (pos < 0) pos = list.filter(i => i < this.quiz.idx).length;
      const from = Math.max(0, Math.min(list.length - 121, pos - 60));
      return list.slice(from, from + 121);
    },
  },
  watch: {
    pageTitle(v) { document.title = v; },
    // 导入预览绑定科目/章节/内容：任一变化就清空，必须重新预览才能提交，防串题库
    // 切科目/章节/改文本都视为换了导入来源或目标：旧预览一律作废（含在途请求）
    'bank.impSubject'() { this.clearPreview(); },
    'bank.impChapter'() { this.clearPreview(); },
    reportQuestions(v) { this.tableTotal.report = v.length; const n = Math.max(1, Math.ceil(v.length / this.tablePageSize)); if (this.tablePage.report > n) { this.tablePage.report = n; this.tableJump.report = n; } },
    tablePageSize() { if (this.report) { const n = Math.max(1, Math.ceil(this.reportQuestions.length / this.tablePageSize)); if (this.tablePage.report > n) this.tablePage.report = n; } },
  },
  async mounted() {
    document.title = this.pageTitle;
    window.addEventListener('keydown', e => {
      if (e.key === 'Escape') { if (this.dialog) { this.cancelDialog(); return; } this.configSheet = null; this.quizSheet = false; this.paperFormOpen = false; this.sessionFormOpen = false; this.userMenu = false; this.bank.importMenuOpen = false; if (window.innerWidth <= 768) this.showCard = false; this.drawerOpen = false; return; }
      // 答题页 ←/→ 切题：输入框/下拉/编辑区内不拦截，弹窗打开时不切题
      if (!this.quiz || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
      if (e.metaKey || e.ctrlKey || e.altKey || this.dialog || this.configSheet || this.quizSheet || this.userMenu) return;
      const t = e.target;
      if (t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return;
      e.preventDefault();
      this.move(e.key === 'ArrowLeft' ? -1 : 1);
    });
    window.addEventListener('resize', () => { this.winW = window.innerWidth; });
    try { const mq = matchMedia('(prefers-color-scheme: dark)'); const onSys = () => { if (this.themeMode === 'system') this.applyTheme(); }; if (mq.addEventListener) mq.addEventListener('change', onSys); else if (mq.addListener) mq.addListener(onSys); } catch (e) {}
    window.addEventListener('popstate', () => { if (this.user) this.applyRoute(this.parseRoute() || { view: 'home' }); });
    // 有未保存成功的考试作答时，刷新/关闭页面前提醒（记录已按场次存本机，续考可恢复重试）
    window.addEventListener('beforeunload', e => {
      if (this.quiz && this.quiz.kind === 'exam' && ((this.quiz.saveFailed || 0) > 0 || (this.quiz.savePending || 0) > 0 || (this.curQ && this.curQ._draft))) {
        e.preventDefault(); e.returnValue = '有作答尚未保存成功，确定离开吗？';
      }
    });
    try {
      const d = await this.api('me');
      this.user = d.user; this.site = d;
      if (this.user) { this.loadPracticePrefs(); this.loadHomeSubject(); await this.restoreRoute(); }
      else this.authView = d.installed ? 'login' : 'install';
    } catch (e) { this.toast(e.message); }
    finally { const b = document.getElementById('ql-boot'); if (b) b.remove(); }
  },
};
