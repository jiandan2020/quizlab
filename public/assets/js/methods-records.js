// 记录方法：错题本、收藏、统计、学习记录与格式化工具
const QL_METHODS_RECORDS = {
    async viewWrong(page = 1) {
      const seq = this.latestSeq('wrong');
      await this.loadSubjects(); await this.loadAllChapters();
      const d = await this.api('wrong_list&page=' + page + '&page_size=' + this.tablePageSize + this.filterQs(this.wrongFilter));
      if (!this.isLatest('wrong', seq)) return;
      this.wrongItems = d.items; this.wrongIds = d.ids || d.items.map(q => q.id);
      this.tableTotal.wrong = d.total; this.tablePage.wrong = d.page;
    },
    async viewFavorites(page = 1) {
      const seq = this.latestSeq('fav');
      await this.loadSubjects(); await this.loadAllChapters();
      const d = await this.api('favorite_list&page=' + page + '&page_size=' + this.tablePageSize + this.filterQs(this.favFilter));
      if (!this.isLatest('fav', seq)) return;
      this.favItems = d.items; this.favIds = d.ids || d.items.map(q => q.id);
      this.tableTotal.fav = d.total; this.tablePage.fav = d.page;
      const stats = await this.api('stats');
      if (this.isLatest('fav', seq)) this.stats = stats;
    },
    async unfav(q) {
      await this.toggleFav(q.id);
      await this.viewFavorites(this.favItems.length === 1 && this.tablePage.fav > 1 ? this.tablePage.fav - 1 : this.tablePage.fav);
    },
    async loadRecentRecords() {
      // 首页/统计「学习记录」卡最近 5 次（v1.9.84）：复用 practice_records 接口与 practiceRecords，
      // 失败只标记本卡错误、不拖垮首页/统计其余数据；已加载标记区分「真无记录」与「还没取到」
      if (this.recentRecordsLoading) return;
      this.recentRecordsLoading = true;
      try {
        this.practiceRecords = (await this.api('practice_records')).items;
        this.recentRecordsLoaded = true; this.recentRecordsError = false;
      } catch (e) { this.recentRecordsError = true; }
      finally { this.recentRecordsLoading = false; }
    },
    async viewStats() {
      const [stats] = await Promise.all([this.api('stats'), this.loadRecentRecords()]);
      this.stats = stats;
    },
    filteredRecords() {
      // ProTable 查询（v1.9.60）：类型页签 + 状态/科目/关键词，均为本机筛选，接口不变
      const f = this.recordsFilter, kw = (f.keyword || '').trim();
      const list = this.practiceRecords.filter(r =>
        (this.recordsTab === 'all' || r.kind === this.recordsTab)
        && (!f.status || r.status === f.status)
        && (!f.subject || (r.subject_name || '全部科目') === f.subject)
        && (!kw || (this.recordTitle(r) + ' ' + (r.subject_name || '')).includes(kw)));
      this.tableTotal.records = list.length;
      return list;
    },
    filteredRecordsPaged() {
      const list = this.filteredRecords();
      const maxPage = Math.max(1, Math.ceil(list.length / this.tablePageSize));
      const page = Math.min(this.tablePage.records, maxPage);
      return list.slice((page - 1) * this.tablePageSize, page * this.tablePageSize);
    },
    recordSubjects() {
      return [...new Set(this.practiceRecords.map(r => r.subject_name || '全部科目'))];
    },
    setRecordsTab(tab) { this.recordsTab = tab; this.tablePage.records = 1; this.tableJump.records = 1; },
    recordsFilterChanged() { this.tablePage.records = 1; this.tableJump.records = 1; },
    resetRecordsFilter() {
      this.recordsFilter = { keyword: '', status: '', subject: '' };
      this.setRecordsTab('all');
    },
    recordCount(kind) {
      return kind === 'all' ? this.practiceRecords.length
        : this.practiceRecords.filter(r => r.kind === kind).length;
    },
    recordTitle(r) {
      if (r.kind === 'exam') return r.paper_name ? '固定试卷 · ' + r.paper_name : '模拟考试';
      return r.title || MODES[r.mode] || r.mode || '练习';
    },
    async viewRecords() {
      this.recordsLoading = true;
      try { this.practiceRecords = (await this.api('practice_records')).items; this.recentRecordsLoaded = true; this.recentRecordsError = false; }
      catch (e) { this.toast(e.message); }
      finally { this.recordsLoading = false; }
    },
    async resumeRecord(r) {
      // 按记录 id 恢复该场练习，跳到第一道未答题
      try {
        // 与其他续考入口统一（v1.9.40）：带本机未保存题号，超时已交卷走未计入提示与上报
        const pending = r.kind === 'exam' ? this.readPendingSaves(r.id) : [];
        const d = await this.api('attempt_resume&attempt_id=' + r.id
          + (pending.length ? '&pending_question_ids=' + pending.map(e => e.qid).join(',') : ''));
        if (!d.attempt) {
          if (r.kind === 'exam') await this.reportClosedPending(r.id, d.expired);
          this.toast(d.expired ? '考试已超时，已自动交卷' : r.kind === 'exam' ? '这场考试已结束' : '这场练习已结束');
          await this.viewRecords(); return;
        }
        let idx = d.attempt.states ? d.attempt.states.split('').findIndex(c => c === '.' || c === 'm')
          : d.attempt.questions.findIndex(q => q && !q.selected.length);
        this.openQuiz(d.attempt, r.kind === 'exam' ? 'exam' : 'practice', idx < 0 ? 0 : idx);
      } catch (e) { this.toast(e.message); }
    },
    async viewRecordReport(r) {
      try {
        const d = await this.api('attempt_detail&id=' + r.id);
        this.showReport(d.attempt, this.recordTitle(r) + (r.kind === 'exam' ? ' · 考试报告' : ' · 练习报告'), '/records');
      } catch (e) { this.toast(e.message); }
    },
    async delRecord(r) {
      if (!(await this.askConfirm('删除这条' + (r.kind === 'exam' ? '考试' : '练习') + '记录？本场成绩与作答进度会一并删除，此操作不可恢复。\n累计答题、错题本与掌握度不受影响，不会重新计算。',
        { title: '删除记录', okText: '删除', danger: true }))) return;
      try {
        await this.api('practice_record_delete', 'POST', { attempt_id: r.id });
        this.practiceRecords = this.practiceRecords.filter(x => x.id !== r.id);
        if (this.practice.resume && this.practice.resume.id === r.id) this.practice.resume = null;
        if (this.exam.resume && this.exam.resume.id === r.id) this.exam.resume = null;
        this.toast('已删除');
      } catch (e) { this.toast(e.message); }
    },
    trendPoints() {
      const t = this.stats?.trend || [];
      if (t.length < 2) return '';
      const w = 640, h = 180, pad = 28;
      return t.map((e, i) => {
        const v = e.total_score ? e.earned_score / e.total_score * 100 : 0;
        return (pad + i * (w - 2 * pad) / (t.length - 1)) + ',' + (h - pad - v / 100 * (h - 2 * pad));
      }).join(' ');
    },
    trendDots() {
      const t = this.stats?.trend || [];
      if (t.length < 2) return [];
      const w = 640, h = 180, pad = 28;
      return t.map((e, i) => {
        const v = e.total_score ? e.earned_score / e.total_score * 100 : 0;
        return { x: pad + i * (w - 2 * pad) / (t.length - 1), y: h - pad - v / 100 * (h - 2 * pad), v: Math.round(v) };
      });
    },
    trendArea() { const d=this.trendDots(); if(!d.length) return ''; return 'M'+d.map(x=>x.x+','+x.y).join(' L')+' L'+d[d.length-1].x+',152 L'+d[0].x+',152 Z'; },
    dailyMax() { return Math.max(1, ...(this.stats?.daily||[]).map(d=>+d.answered||0)); },
    // 本周练习：stats.daily 为近 14 天有答题日期的 [{day:'YYYY-MM-DD',answered,correct}]，补齐周一至周日
    weekCheckin() {
      const map = {};
      (this.stats?.daily || []).forEach(d => { map[d.day] = +d.answered || 0; });
      const now = new Date(); now.setHours(0, 0, 0, 0);
      const monday = new Date(now); monday.setDate(now.getDate() - ((now.getDay() + 6) % 7));
      const labels = ['一', '二', '三', '四', '五', '六', '日'];
      const days = labels.map((label, i) => {
        const d = new Date(monday); d.setDate(monday.getDate() + i);
        const key = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        return { label, day: key, answered: map[key] || 0, isToday: d.getTime() === now.getTime(), isFuture: d > now };
      });
      const max = Math.max(1, ...days.map(d => d.answered));
      days.forEach(d => { d.barH = d.answered ? Math.round(6 + 38 * d.answered / max) : 0; });
      return days;
    },
    todayAnswered() { const t = this.weekCheckin().find(d => d.isToday); return t ? t.answered : 0; },
    pct(a, c) { return a ? Math.round(c / a * 100) : 0; },
    chapterGroups() { const g=[]; const m=new Map(); for (const x of (this.stats?.by_chapter||[])) { const k=x.subject_name||'未分类'; if(!m.has(k)){const o={subject:k,rows:[]};m.set(k,o);g.push(o);} m.get(k).rows.push(x);} return g; },
    fmtAns(q) { return fmtAns(q); },
    diffLabel(d) { return ['', '简单', '较易', '中等', '较难', '困难'][+d || 2] || '中等'; },
    pageCount(total) { return Math.max(1, Math.ceil((total || 0) / this.tablePageSize)); },
    // Ant Pro 分页页码（v1.9.55）：首尾 + 当前页前后各一，中间省略
    pageList(total, cur) {
      const n = this.pageCount(total);
      if (n <= 7) return Array.from({ length: n }, (_, i) => i + 1);
      const keep = [...new Set([1, 2, cur - 1, cur, cur + 1, n - 1, n].filter(x => x >= 1 && x <= n))].sort((a, b) => a - b);
      const out = [];
      keep.forEach((x, i) => { if (i && x - keep[i - 1] > 1) out.push('…'); out.push(x); });
      return out;
    },
    async toggleExpand(key, id) {
      // 收起正在编辑的题目前先确认未保存修改
      if (key === 'bank' && this.expandedQ.bank === id && this.bank.editId === id && !(await this.confirmDiscardEdit())) return;
      this.expandedQ[key] = this.expandedQ[key] === id ? null : id;
    },
    cycleTableDensity() {
      const order = ['default', 'middle', 'compact'];
      const names = { default: '默认', middle: '中等', compact: '紧凑' };
      const next = order[(order.indexOf(this.tableDensity) + 1) % order.length];
      this.tableDensity = next;
      if (this.toast) this.toast('表格密度：' + names[next]);
    },
    async setTablePage(key, p) {
      if (key === 'bank' && !(await this.confirmDiscardEdit())) return; // 翻页会丢弃编辑器，先确认
      p = Math.min(this.pageCount(this.tableTotal[key]), Math.max(1, parseInt(p) || 1));
      this.tablePage[key] = p; this.tableJump[key] = p; this.expandedQ[key] = null;
      if (key === 'bank') { this.bank.selectedIds = []; this.bank.batchChapter = ''; await this.loadQuestions(p); } // 翻页清批量选择，防作用于看不见的题
      else if (key === 'search') await this.doSearch(p);
      else if (key === 'wrong') await this.viewWrong(p);
      else if (key === 'fav') await this.viewFavorites(p);
      else if (key === 'records') { /* 学习记录本机分页，数据已在 filteredRecordsPaged 切片 */ }
      else if (key === 'adminRecords') await this.loadAdminRecords(p);
      else if (key === 'opLogs') await this.loadOpLogs(p);
      else if (key === 'loginLogs') await this.loadLoginLogs(p);
    },
    fmtTime(ts) { return new Date(ts * 1000).toLocaleString('zh-CN'); },
    exportUrl(format, subjectId, ids) { return this.base + 'api.php?action=export&format=' + format + (subjectId ? '&subject_id=' + subjectId : '') + (ids && ids.length ? '&ids=' + ids.join(',') : ''); },
    fmtDate(ts) { const d=new Date(ts*1000); return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); },
    async viewHistoryDetail(id) {
      try {
        const d = await this.api('attempt_detail&id=' + id);
        this.showReport(d.attempt, (d.attempt.paper_name ? '固定试卷 · ' + d.attempt.paper_name : '历史记录') + ' 详情', '/stats');
      } catch (e) { this.toast(e.message); }
    },
};
