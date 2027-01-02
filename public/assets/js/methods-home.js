// 首页与配置方法：打开答题、科目章节加载、筛选、首页、练习/考试配置、搜索
const QL_METHODS_HOME = {
    openQuiz(attempt, kind, idx = 0, opts = {}) {
      if (this.quiz) this.closeQuiz(this.quiz); // 切场次先统一收尾旧场（草稿/计时器），不覆盖了事
      this.configSheet = null; this.configStarting = false;
      this.quizSheet = false;
      this.report = null;
      this.view = kind === 'exam' ? 'exam' : 'practice';
      const chunked = !!attempt.chunked;
      let states = null;
      if (chunked) {
        // 只保留已下发的一块，其余位置占位，按需分块加载（1154/1718 题不再一次渲染全部）
        const all = new Array(attempt.total_count).fill(null);
        (attempt.questions || []).forEach((q, i) => { all[(attempt.offset || 0) + i] = q; });
        attempt = { ...attempt, questions: all };
        states = (attempt.states || '').split('');
      }
      const favStates = (attempt.fav_states || '').length === attempt.total_count
        ? attempt.fav_states.split('')
        : attempt.questions.map(q => q && q.fav ? 'f' : '.');
      this.cardFilter = 'all'; this.quizDir = 1;
      this.quiz = { attempt, idx: Math.max(0, Math.min(attempt.total_count - 1, idx)), kind, chunked, states, favStates,
        loadingChunks: 0, chunkErrors: {}, submittingExam: false, finishing: false, submitting: false, savePending: 0, saveFailed: 0, saveConflict: 0, practiceFailed: 0, saveState: '' };
      const rt = runtimeOf(this.quiz);
      rt.owner = this.user ? (this.user.id || this.user.username) : 'guest'; // 待保存键归属开考时捕获（v1.9.39）
      // 服务器已确认版本从下发数据续起；本地版本与之分开维护，恢复冲突记录也能重试
      for (const q of attempt.questions) if (q) rt.serverVersions[q.id] = q.save_version || 0;
      // 恢复本场未保存成功的作答（按考试 ID 存本机）：退出再续考不丢，交卷前必须重试成功
      if (kind === 'exam') this.loadPendingSaves(this.quiz);
      // 倒计时基准只捕获一次：恢复计时继续用同一基准，不重新算满
      if (kind === 'exam') rt.timerBase = { deadlineAt: attempt.deadline_at,
        serverTime: attempt.server_time || Math.floor(Date.now() / 1000), monoStart: performance.now() };
      this.ensureChunk(this.quiz.idx);
      this.showCard = attempt.total_count <= 200 && window.innerWidth > 768; // 移动端答题卡是抽屉，默认收起不挡题
      if (kind === 'exam') this.startTimer();
      if (opts.push === false) this.persist(); else this.syncRoute(!!opts.replace);
      window.scrollTo(0, 0);
    },
    async go(v, opts = {}) {
      if (this.view === 'bank' && (v !== 'bank' || !opts.keepBank) && !(await this.confirmDiscardEdit())) return; // 离开题库前确认未保存的试题修改
      // 离开答题页：进度已存服务端（练习答案逐题保存、考试自动保存），后退/首页可继续练习
      if ((v === 'admin' || opts.area === 'admin') && !this.isAdmin) v = 'home';
      // 前后台分离（v1.9.58 修正）：只有后台入口（area:'admin'，如管理后台/后台侧栏题库管理）
      // 与站点管理页进后台；前台题库入口管理员也留在前台只读查看，不自动跳后台
      this.adminArea = !!this.isAdmin && opts.area !== 'front' && (opts.area === 'admin' || v === 'admin');
      if (this.quiz) this.closeQuiz(this.quiz); // 离开答题页统一收尾：草稿落盘、只关本场次计时器
      this.view = v; this.report = null;
      if (v === 'bank' && !opts.keepBank) { this.bank.view = 'list'; this.bank.currentId = null; }
      this.configSheet = null; this.drawerOpen = false; this.userMenu = false; this.quizSheet = false;
      if (opts.push === false) this.persist(); else this.syncRoute(!!opts.replace);
      const load = ({ home: this.viewHome, practice: this.viewPractice, exam: this.viewExam, bank: this.viewBank,
         wrong: this.viewWrong, favorites: this.viewFavorites, stats: this.viewStats, settings: this.viewSettings, admin: this.viewAdmin,
         search: this.viewSearch, records: this.viewRecords }[v] || this.viewHome)();
      if (load && load.finally) { this.pageLoading++; load.catch(() => {}).finally(() => { this.pageLoading = Math.max(0, this.pageLoading - 1); }); }
    },
    navGo(v) {
      if (v === 'front') return this.exitAdmin();
      if (v === 'admin-bank') { this.adminArea = true; return this.go('bank', { area: 'admin' }); }
      if (v.startsWith('admin-')) return this.goAdmin(v.slice(6));
      this.go(v);
    },
    enterAdmin() { this.userMenu = false; this.adminArea = true; this.goAdmin('dashboard'); },
    exitAdmin() { this.userMenu = false; this.adminArea = false; this.go('home'); },
    async loadSubjects() { this.subjects = (await this.api('subjects')).subjects; },
    async fetchChapters(sid) { return sid ? (await this.api('chapters&subject_id=' + sid)).chapters : []; },
    async loadChapters(sid) {
      const seq = (this._chaptersSeq = (this._chaptersSeq || 0) + 1);
      const list = await this.fetchChapters(sid);
      if (seq === this._chaptersSeq) this.chapters = list; // 迟到响应不覆盖新科目章节
    },
    // 章节管理 / 题目编辑器各自的章节列表：只写自己的状态，切科目不串扰对方；
    // 先清空再加载 + 序号校验，旧科目章节不会在加载中被误删/误选，迟到响应不覆盖新科目
    async loadManageChapters(sid) {
      const seq = ++this.bank.manageChapterSeq;
      this.manageChaptersList = [];
      const list = await this.fetchChapters(sid);
      if (seq === this.bank.manageChapterSeq && this.bank.chapterSubject == sid) this.manageChaptersList = list;
    },
    async loadEditChapters(sid) {
      const seq = ++this.bank.editChapterSeq;
      this.editChapters = [];
      const list = await this.fetchChapters(sid);
      if (seq === this.bank.editChapterSeq && this.bank.edit.subject_id == sid) this.editChapters = list;
    },
    async loadNewChapters(sid) {
      const seq = ++this.bank.newChapterSeq;
      this.newChapters = [];
      const list = await this.fetchChapters(sid);
      if (seq === this.bank.newChapterSeq && this.bank.newQ && this.bank.newQ.subject_id == sid) this.newChapters = list;
    },
    async loadAllChapters() { try { this.allChapters = (await this.api('chapters')).chapters; } catch (e) { this.allChapters = []; } },
    chaptersFor(sid) { return sid ? this.allChapters.filter(c => c.subject_id == sid) : this.allChapters; },
    chapterLabel(c, sid) { return (!sid && c.subject_name ? c.subject_name + ' · ' : '') + c.name + '（' + c.qcount + '题）'; },
    filterQs(f) {
      const q = new URLSearchParams();
      if (f.subject_id) q.set('subject_id', f.subject_id);
      if (f.chapter_id) q.set('chapter_id', f.chapter_id);
      if (f.type) q.set('type', f.type);
      if (f.keyword && f.keyword.trim()) q.set('keyword', f.keyword.trim());
      const str = q.toString();
      return str ? '&' + str : '';
    },
    onFilterSubject(kind) {
      const f = kind === 'search' ? this.search : kind === 'wrong' ? this.wrongFilter : this.favFilter;
      if (f.chapter_id && !this.chaptersFor(f.subject_id).some(c => c.id == f.chapter_id)) f.chapter_id = '';
      this.applyFilter(kind);
    },
    applyFilter(kind) {
      this.syncRoute(true);
      if (kind === 'bank') { this.bank.selectedIds = []; this.loadQuestions(1); }
      else if (kind === 'search') {
        if (this.search.keyword.trim()) this.doSearch(1);
        else { // 清除关键词同步清旧结果并作废在途搜索（v1.9.40），不能再按旧结果开始练习
          this.latestSeq('search');
          Object.assign(this.search, { results: [], ids: [], searched: false });
          this.tableTotal.search = 0; this.tablePage.search = 1;
        }
      }
      else if (kind === 'wrong') this.viewWrong(1);
      else if (kind === 'fav') this.viewFavorites(1);
    },
    resetFilter(kind) {
      if (kind === 'bank') Object.assign(this.bank, { qKeyword: '', qType: '', qChapter: '', qDifficulty: '', selectedIds: [] });
      else if (kind === 'search') { this.latestSeq('search'); Object.assign(this.search, { keyword: '', subject_id: '', chapter_id: '', type: '', results: [], ids: [], searched: false }); }
      else if (kind === 'wrong') Object.assign(this.wrongFilter, { subject_id: '', chapter_id: '', type: '', keyword: '' });
      else if (kind === 'fav') Object.assign(this.favFilter, { subject_id: '', chapter_id: '', type: '', keyword: '' });
      this.syncRoute(true);
      if (kind === 'bank') this.loadQuestions(1);
      else if (kind === 'wrong') this.viewWrong(1);
      else if (kind === 'fav') this.viewFavorites(1);
      else { this.tableTotal.search = 0; this.tablePage.search = 1; }
    },
    async loadResume(subjectId) {
      // 续做卡片跟随选中科目：选了科目只显示该科目的未完成练习，全部科目显示最近一次
      const sid = subjectId === undefined ? this.homeSubject : subjectId;
      const seq = this.latestSeq('loadResume');
      try {
        const d = await this.api('attempt_resume&kind=practice&summary=1' + (sid ? '&subject_id=' + sid : ''));
        if (this.isLatest('loadResume', seq)) this.practice.resume = d.attempt;
      } catch (e) { if (this.isLatest('loadResume', seq)) this.practice.resume = null; }
    },
    async viewHome() {
      const [, stats] = await Promise.all([this.loadSubjects(), this.api('stats'), this.loadRecentRecords()]);
      this.stats = stats; this.validateHomeSubject();
      await Promise.all([this.loadResume(), this.homeSubject ? this.loadChapters(this.homeSubject) : Promise.resolve()]);
    },
    async selectSubject(id) {
      const changed = String(this.homeSubject) !== String(id);
      this.homeSubject = id; this.saveHomeSubject(); this.persist();
      if (changed && window.innerWidth <= 768) {
        const name = id ? ((this.subjects.find(x => x.id == id) || {}).name || '该科目') : '全部科目';
        this.toast('当前科目：' + name, 'success');
      }
      await Promise.all([this.loadChapters(id), this.loadResume(id)]);
    },
    practicePayload() {
      const p = this.practice;
      const counts = {};
      for (const t of ['single', 'multiple', 'boolean'])
        counts[t] = p.types.includes(t) ? Math.max(0, Math.floor(+p.type_counts[t]) || 0) : 0;
      return { mode: 'unified', subject_ids: [...p.subject_ids],
        chapters_by_subject: JSON.parse(JSON.stringify(p.chapters || {})),
        types: [...p.types], type_counts: counts, sources: [...p.sources], sort: p.sort,
        memorize: !!p.memorize, request_id: p.request_id || '' };
    },
    newPracticeRequestId() {
      return 'r' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
    },
    async openPracticeConfig(preset = {}) {
      // 统一练习配置（v1.9.13）：默认当前科目、全部题目、顺序，可直接开始；
      // preset 仅供内部预选（如错题来源），入口本身只剩开始练习与模拟考试
      if (typeof preset === 'string') {
        preset = { sequential: {}, random: { sort: 'random' }, smart: { sort: 'smart' },
          wrong: { sources: ['wrong'] }, favorites: { sources: ['favorites'] },
          unseen: { sources: ['unseen'] }, memorize: { memorize: true, sort: 'random' } }[preset] || {};
      }
      try {
        if (!this.subjects.length) await this.loadSubjects();
        await this.loadAllChapters();
      } catch (e) { if (!e.unauthenticated) this.toast(e.message); return; } // 未登录已统一回登录页，不开弹窗不重复提示
      if (!this.user) return;
      const sid = this.homeSubject || (this.subjects[0] && this.subjects[0].id) || '';
      this.practice = { ...this.practice, subject_ids: sid ? [sid] : [], chapters: {},
        types: ['single', 'multiple', 'boolean'], type_counts: { single: '', multiple: '', boolean: '' },
        sources: ['all'], sort: 'sequential', memorize: false, ...preset,
        request_id: this.newPracticeRequestId() };
      this.configChaptersOpen = false; this.configChapterSearch = '';
      this.configPreview = { total: null, practice: null, sourceCounts: null, chapterCounts: null, loading: true, error: '' };
      this.configSheet = { kind: 'practice', title: '开始练习' };
      this.configResume = null;
      this.refreshPracticePreview(true);
    },
    async openExamConfig() {
      try { if (!this.subjects.length) await this.loadSubjects(); }
      catch (e) { if (!e.unauthenticated) this.toast(e.message); return; }
      if (!this.user) return;
      this.exam.subject_id = this.homeSubject || this.exam.subject_id || '';
      this.configResume = null;
      this.configSheet = { kind: 'exam', title: '模拟考试 · 随机组卷' };
    },
    closeConfig() { if (!this.configStarting) this.configSheet = null; },
    togglePracticeSubject(id) {
      const ids = this.practice.subject_ids;
      const i = ids.findIndex(x => x == id);
      if (i >= 0) { ids.splice(i, 1); delete this.practice.chapters[id]; }
      else ids.push(id);
      this.practiceChanged();
    },
    allPracticeSubjects() {
      // 全部科目快捷项：选中全部科目（已选科目的章节选择保留，新加入科目默认全部章节）
      this.practice.subject_ids = this.subjects.map(s => s.id);
      this.practiceChanged();
    },
    practiceChapterSelectedCount() {
      return Object.values(this.practice.chapters || {}).reduce((n, list) => n + list.length, 0);
    },
    practiceChapterCount(c) {
      // 章节题数随科目/来源/题型筛选联动（预览返回）；预览未到时先显示章节总题数
      const m = this.configPreview.chapterCounts;
      return m ? (m[c.id] || 0) : c.qcount;
    },
    filteredChaptersFor(sid) {
      const kw = this.configChapterSearch.trim();
      const list = this.chaptersFor(sid);
      return kw ? list.filter(c => c.name.includes(kw)) : list;
    },
    selectAllPracticeChapters() {
      // 全选当前搜索结果内的章节（无搜索即所选科目全部章节）
      for (const s of this.subjects.filter(x => this.practice.subject_ids.some(id => id == x.id))) {
        const ids = this.filteredChaptersFor(s.id).map(c => c.id);
        if (ids.length) this.practice.chapters[s.id] = ids;
      }
      this.practiceChanged();
    },
    clearPracticeChapters() { this.practice.chapters = {}; this.practiceChanged(); },
    togglePracticeChapter(sid, cid) {
      const list = this.practice.chapters[sid] || (this.practice.chapters[sid] = []);
      const i = list.findIndex(x => x == cid);
      if (i >= 0) list.splice(i, 1); else list.push(cid);
      if (!list.length) delete this.practice.chapters[sid];
      this.practiceChanged();
    },
    togglePracticeSource(src) {
      let list = this.practice.sources;
      if (src === 'all') list = ['all'];
      else {
        list = list.filter(x => x !== 'all');
        const i = list.indexOf(src);
        if (i >= 0) list.splice(i, 1); else list.push(src);
        if (!list.length) list = ['all'];
      }
      this.practice.sources = list;
      this.practiceChanged();
    },
    togglePracticeType(t) {
      const list = this.practice.types;
      const i = list.indexOf(t);
      if (i >= 0) list.splice(i, 1); else list.push(t);
      this.practiceChanged();
    },
    setPracticeSort(sort) { this.practice.sort = sort; this.practiceChanged(); },
    togglePracticeMemorize() { this.practice.memorize = !this.practice.memorize; this.practiceChanged(); },
    practiceChanged() {
      // 配置变化换新 request_id：同配置重复提交可去重，改配置是新意图
      this.practice.request_id = this.newPracticeRequestId();
      this.refreshPracticePreview();
    },
    // 数量预览与续做查重一次请求完成：防抖 250ms，序号丢弃过期响应，错误单独展示
    refreshPracticePreview(immediate = false) {
      if (!this.configSheet || this.configSheet.kind !== 'practice') return;
      clearTimeout(this._cfgPreviewTimer);
      // 改配置立即递增序号并置 loading（v1.9.40）：防抖窗口内旧预览响应不再被接受，
      // 开始/重新开始按钮状态随 loading 禁用，防抖只延迟发请求
      const seq = (this._cfgPreviewSeq = (this._cfgPreviewSeq || 0) + 1);
      this.configPreview = { ...this.configPreview, loading: true, error: '' };
      const run = async () => {
        try {
          const d = await this.api('practice_preview', 'POST', this.practicePayload());
          if (seq !== this._cfgPreviewSeq || !this.configSheet || this.configSheet.kind !== 'practice') return;
          this.configPreview = { total: d.total_count, practice: d.practice_count,
            sourceCounts: d.source_counts || null, chapterCounts: d.chapter_counts || null, loading: false, error: '' };
          this.configResume = d.resumable ? d.resumable.attempt : null;
        } catch (e) {
          if (seq !== this._cfgPreviewSeq) return;
          this.configPreview = { ...this.configPreview, total: null, practice: null, loading: false, error: e.message || '数量预览失败，请重试' };
          this.configResume = null;
        }
      };
      if (immediate) run(); else this._cfgPreviewTimer = setTimeout(run, 250);
    },
    checkConfigResume() { this.refreshPracticePreview(); },
    async startConfigured(forceNew = false) {
      if (this.configStarting || !this.configSheet) return;
      if (this.configSheet.kind === 'practice' && (this.configPreview.loading || this.configPreview.error || !this.configPreview.practice)) return;
      this.configStarting = true;
      try {
        if (this.configSheet.kind === 'exam') await this.startExam();
        else await this.startPractice(forceNew);
      } finally { this.configStarting = false; }
    },
    async viewSearch() {
      await this.loadSubjects(); await this.loadAllChapters();
      if (!this.search.subject_id && !this.search.keyword && this.homeSubject) this.search.subject_id = this.homeSubject;
      if (this.search.keyword.trim()) await this.doSearch(1);
    },
    async doSearch(page = 1) {
      if (!this.search.keyword.trim()) return this.toast('请输入关键词');
      const seq = this.latestSeq('search');
      try {
        const d = await this.api('search&keyword=' + encodeURIComponent(this.search.keyword.trim()) + this.filterQs(this.search) + '&page=' + page + '&page_size=' + this.tablePageSize);
        if (!this.isLatest('search', seq)) return;
        this.search.results = d.questions; this.search.ids = d.ids || d.questions.map(q => q.id);
        this.search.searched = true; this.tableTotal.search = d.total; this.tablePage.search = d.page;
      } catch (e) { if (this.isLatest('search', seq)) this.toast(e.message); }
    },
    async practiceIds(ids) {
      try {
        const d = await this.api('practice_start', 'POST', { mode: 'sequential', question_ids: ids, limit: ids.length, shuffle_options: this.effectiveShuffle });
        if (d.resumed) this.toast('已恢复上次进度', 'success');
        this.openQuiz(d.attempt, 'practice', d.start_index || 0);
      } catch (e) { this.toast(e.message); }
    },
};
