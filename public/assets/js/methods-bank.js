// 题库方法：科目/章节管理、导入预览与提交、试题编辑与批量操作
const QL_METHODS_BANK = {
    async viewBank() {
      await this.loadSubjects();
      this.tableTotal.bankList = this.filteredBanks.length;
      if (this.bank.view === 'questions') await this.loadQuestions(this.tablePage.bank);
    },
    bankSearch() {
      this.bank.appliedName = this.bank.searchName.trim(); this.bank.appliedType = this.bank.searchType;
      this.tablePage.bankList = 1; this.tableTotal.bankList = this.filteredBanks.length;
    },
    bankReset() {
      this.bank.searchName = ''; this.bank.searchType = ''; this.bankSearch();
    },
    // 编辑试题未保存保护：edit 与打开编辑器时的快照不一致即 dirty，离开前确认
    async confirmDiscardEdit() {
      const editDirty = this.bank.editId != null && this.bank.editSnapshot
        && JSON.stringify(this.bank.edit) !== this.bank.editSnapshot;
      const newDirty = this.bank.view === 'new' && this.bank.newQ && this.bank.newSnapshot
        && JSON.stringify(this.bank.newQ) !== this.bank.newSnapshot;
      if (!editDirty && !newDirty) return true;
      if (!(await this.askConfirm(newDirty ? '新增试题尚未保存，确定放弃吗？' : '试题修改尚未保存，确定放弃吗？',
        { title: '放弃修改', okText: '放弃', danger: true }))) return false;
      this.bank.editId = null; this.bank.edit = {}; this.bank.editSnapshot = '';
      this.bank.newQ = null; this.bank.newSnapshot = '';
      return true;
    },
    blankNewQuestion(subjectId, keep = {}) {
      return {
        type: keep.type || 'single', subject_id: keep.subject_id ?? subjectId, chapter_id: keep.chapter_id ?? '',
        content: '', options: ['A','B','C','D'].map(id => ({ id, text: '' })),
        answerText: (keep.type || 'single') === 'boolean' ? '正确' : '',
        explanation: '', difficulty: keep.difficulty || 2,
      };
    },
    addNewOption() {
      const used = new Set(this.bank.newQ.options.map(o => o.id));
      for (let c = 65; c <= 90; c++) if (!used.has(String.fromCharCode(c))) {
        this.bank.newQ.options.push({ id: String.fromCharCode(c), text: '' }); return;
      }
      this.toast('选项过多');
    },
    removeNewOption(oi) {
      const [removed] = this.bank.newQ.options.splice(oi, 1);
      if (!removed || this.bank.newQ.type === 'boolean') return;
      const letters = this.bank.newQ.answerText.replace(/[^A-Za-z]/g, '').toUpperCase().split('');
      if (letters.includes(removed.id)) {
        this.bank.newQ.answerText = letters.filter(x => x !== removed.id).join('');
        this.toast('已删除正确选项 ' + removed.id + '，请重新选择正确答案');
      }
    },
    async saveNewQuestion(continueAdd) {
      if (this.bank.savingQuestion) return;
      const e = this.bank.newQ; if (!e) return;
      if (!e.content.trim()) return this.toast('请输入题干');
      const answer = e.type === 'boolean' ? [e.answerText.trim()]
        : [...new Set(e.answerText.replace(/[^A-Za-z]/g, '').toUpperCase().split(''))];
      if (e.type !== 'boolean') {
        const optIds = e.options.filter(o => o.text.trim()).map(o => o.id);
        if (optIds.length < 2) return this.toast('至少需要 2 个选项');
        if (!answer.length || answer.some(a => !optIds.includes(a)))
          return this.toast('请重新选择正确答案（答案必须对应现有选项）');
        if (e.type === 'single' && answer.length !== 1) return this.toast('单选题只能有 1 个正确答案，请重新选择');
        if (e.type === 'multiple' && answer.length < 2) return this.toast('多选题至少 2 个正确答案，请重新选择');
      }
      this.bank.savingQuestion = true;
      try {
        await this.api('question_create', 'POST', {
          type: e.type, subject_id: +e.subject_id, chapter_id: e.chapter_id || null,
          content: e.content.trim(),
          options: e.type === 'boolean' ? [] : e.options.map(o => ({ id: o.id, text: o.text.trim() })).filter(o => o.text),
          answer, explanation: e.explanation, difficulty: +e.difficulty,
        });
        this.toast('已添加');
        await this.loadSubjects(); // 题数刷新
        if (continueAdd) {
          this.bank.newQ = this.blankNewQuestion(e.subject_id, e); // 保留题型/科目/章节/难度
          this.bank.newSnapshot = JSON.stringify(this.bank.newQ);
          this.$nextTick(() => { const el = document.querySelector('#newContent'); if (el) el.focus(); });
        } else {
          const sid = +e.subject_id;
          this.bank.newQ = null; this.bank.newSnapshot = '';
          await this.openBank(sid, 'questions');
        }
      } catch (err) { this.toast(err.message); }
      finally { this.bank.savingQuestion = false; }
    },
    async cancelEdit() { if (await this.confirmDiscardEdit()) { this.bank.editId = null; this.bank.edit = {}; this.bank.editSnapshot = ''; } },
    bankNameClick(s) { // 手机点名称展开操作区，桌面直接进试题管理
      if (window.innerWidth <= 768) this.bank.expandedId = this.bank.expandedId === s.id ? null : s.id;
      else this.openBank(s.id, 'questions');
    },
    focusBankForm() {
      this.$nextTick(() => { const el = document.querySelector('#bankNameInput');
        if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.focus(); } });
    },
    newBank() {
      this.bank.importMenuOpen = false;
      if (this.bank.showCreate && !this.bank.editSubjectId) { this.bank.showCreate = false; return; }
      this.bank.showCreate = true; this.bank.editSubjectId = null;
      this.bank.newSubject = ''; this.bank.newDesc = ''; this.bank.newShared = true;
      this.focusBankForm();
    },
    async openBank(id, tab, opts = {}) {
      if (!this.bankAdmin && tab !== 'questions') tab = 'questions'; // 前台只读：导入/新增仅后台（v1.9.58）
      if (!this.bankAdmin && tab !== 'questions') tab = 'questions'; // 前台只读：导入/新增仅后台（v1.9.58）
      if (tab === 'new' && !this.isAdmin) tab = 'questions'; // 新增试题仅管理员
      if (tab === 'new' && this.view === 'bank' && this.bank.view === 'new' && this.bank.currentId == id && this.bank.newQ) return;
      if (!(await this.confirmDiscardEdit())) return;
      // 切题库立即清空旧章节/题目/编辑器并锁定操作，加载完成前不能误删误改旧题库数据
      const seq = ++this.bank.openSeq;
      const alive = () => seq === this.bank.openSeq && this.bank.currentId == id && this.view === 'bank';
      if (this.bank.currentId !== id && opts.push !== false) Object.assign(this.bank, { qKeyword: '', qType: '', qChapter: '', qDifficulty: '' });
      this.bank.currentId = id; this.bank.view = tab; this.bank.loading = true;
      this.bank.chapterSubject = id;
      this.manageChaptersList = []; this.bank.questions = [];
      this.bank.editId = null; this.bank.edit = {}; this.bank.editSnapshot = ''; this.expandedQ.bank = null; this.bank.selectedIds = []; this.bank.batchChapter = ''; this.bank.chapterOpen = false; this.bank.editingChapterId = null;
      this.tableTotal.bank = 0;
      this.clearPreview();
      this.bank.qSubject = id; this.bank.impSubject = id; this.bank.impChapter = '';
      if (tab === 'new') { this.bank.newQ = this.blankNewQuestion(id); this.bank.newSnapshot = JSON.stringify(this.bank.newQ); }
      this.view = 'bank';
      if (opts.push === false) this.persist(); else this.syncRoute();
      try {
        await this.loadChapters(id); if (!alive()) return;
        await this.loadAllChapters(); if (!alive()) return;
        if (tab === 'new') { await this.loadNewChapters(id); if (!alive()) return; }
        if (tab === 'questions') {
          await this.loadManageChapters(id); if (!alive()) return;
          await this.loadQuestions(1);
        }
        if (alive()) window.scrollTo(0, 0);
      } finally { if (seq === this.bank.openSeq) this.bank.loading = false; }
    },
    async backToBankList() {
      if (!(await this.confirmDiscardEdit())) return;
      this.bank.openSeq++; this.bank.loading = false;
      this.manageChaptersList = []; this.bank.questions = []; this.bank.editId = null; this.bank.newQ = null; this.bank.newSnapshot = '';
      this.clearPreview();
      this.bank.view = 'list'; this.bank.currentId = null; this.syncRoute(); this.viewBank();
    },
    editBank(s) {
      this.bank.editSubjectId = s.id; this.bank.newSubject = s.name; this.bank.newDesc = s.description || ''; this.bank.newShared = s.is_shared !== 0;
      this.bank.showCreate = true; this.focusBankForm(); // 表单在列表上方，滚动定位并聚焦名称
    },
    async addSubject() {
      const n = this.bank.newSubject.trim(); if (!n) return this.toast('请输入题库名称');
      await this.api('subjects', 'POST', { id: this.bank.editSubjectId || undefined, name: n, description: this.bank.newDesc.trim(), is_shared: this.bank.newShared ? 1 : 0 });
      this.bank.newSubject = ''; this.bank.newDesc = ''; this.bank.editSubjectId = null; this.bank.showCreate = false;
      this.toast('已保存'); this.viewBank();
    },
    async delSubject(s) {
      const subject = typeof s === 'object' && s ? s : this.subjects.find(x => x.id == s);
      const name = subject ? subject.name : '该题库';
      const count = subject ? subject.qcount : 0;
      if (!(await this.askConfirm(`删除题库「${name}」及其中 ${count} 题？此操作不可恢复。`,
        { title: '删除题库', okText: '删除', danger: true }))) return;
      try { await this.api('subjects&id=' + (subject ? subject.id : s), 'DELETE'); this.toast('已删除'); this.viewBank(); }
      catch (e) { this.toast(e.message); }
    },
    async toggleShared(s) {
      if (this.bank.sharingId != null) return; // 请求中禁用，防连点竞态
      this.bank.sharingId = s.id; // 确认弹窗打开前先占位，连点不会重复触发
      if (s.is_shared && !(await this.askConfirm(`取消共享题库「${s.name}」？取消后仅管理员可见，普通用户将看不到该题库。`,
        { title: '取消共享', okText: '取消共享', danger: true }))) { this.bank.sharingId = null; return; }
      try { await this.api('subjects', 'POST', { id: s.id, name: s.name, description: s.description || '', is_shared: s.is_shared ? 0 : 1 });
        s.is_shared = s.is_shared ? 0 : 1; this.toast(s.is_shared ? '已共享，全员可见' : '已取消共享，仅管理员可见');
      } catch (e) { this.toast(e.message); }
      finally { this.bank.sharingId = null; }
    },
    async manageChapters(sid) { this.bank.chapterSubject = sid; this.manageChaptersList = []; await this.loadManageChapters(sid); },
    async addChapter() {
      if (this.bank.loading || this.bank.currentId != this.bank.chapterSubject)
        return this.toast('题库加载中，请稍后再添加章节');
      const sid = this.bank.chapterSubject;
      const input = document.querySelector('#newChapter');
      const name = (input ? input.value : '').trim();
      if (!name) return this.toast('请输入章节名称');
      try {
        await this.api('chapters', 'POST', { subject_id: sid, name });
        if (input) input.value = '';
        this.toast('已添加');
        if (this.bank.currentId == sid) await Promise.all([this.manageChapters(sid), this.loadAllChapters()]);
      } catch (e) { this.toast(e.message); }
    },
    async delChapter(id) {
      if (this.bank.loading || this.bank.currentId != this.bank.chapterSubject)
        return this.toast('题库加载中，请稍后再删除章节');
      // 只删当前题库章节列表里确认存在、且所属科目一致的章节
      const target = this.manageChaptersList.find(c => c.id == id);
      if (!target || (target.subject_id != null && target.subject_id != this.bank.currentId)) {
        this.toast('章节列表已更新，请重新确认要删除的章节');
        return this.manageChapters(this.bank.chapterSubject);
      }
      if (!(await this.askConfirm(`删除章节「${this.cleanChapter(target.name)}」？其中 ${target.qcount || 0} 题将变为无章节，此操作不可恢复。`,
        { title: '删除章节', okText: '删除', danger: true }))) return;
      try {
        await this.api('chapters&id=' + id + '&subject_id=' + this.bank.chapterSubject, 'DELETE'); // 带所属科目，服务端校验归属
        this.manageChaptersList = this.manageChaptersList.filter(c => c.id != id);
        this.toast('已删除');
        await Promise.all([this.manageChapters(this.bank.chapterSubject), this.loadAllChapters(), this.loadQuestions(this.tablePage.bank)]);
      } catch (e) { this.toast(e.message); }
    },
    startRenameChapter(c) { this.bank.editingChapterId = c.id; this.bank.chapterEditName = (c.name || '').trim(); },
    async renameChapter(c) {
      const name = this.bank.chapterEditName.trim(); if (!name) return this.toast('请输入章节名称');
      await this.api('chapters', 'POST', { id: c.id, subject_id: this.bank.currentId, name });
      this.bank.editingChapterId = null; this.toast('已保存');
      await Promise.all([this.manageChapters(this.bank.currentId), this.loadAllChapters(), this.loadQuestions(this.tablePage.bank)]);
    },
    cleanChapter(name) { return (name || '').trim() || '—'; },
    toggleBankSelect(id, checked) {
      this.bank.selectedIds = checked ? [...new Set([...this.bank.selectedIds, id])] : this.bank.selectedIds.filter(x => x !== id);
    },
    toggleBankSelectAll(checked) {
      const pageIds = this.bank.questions.map(q => q.id);
      this.bank.selectedIds = checked ? [...new Set([...this.bank.selectedIds, ...pageIds])] : this.bank.selectedIds.filter(id => !pageIds.includes(id));
    },
    async batchMoveChapter() {
      if (!this.bank.selectedIds.length) return;
      if (!this.bank.batchChapter) return this.toast('请选择目标章节'); // '' 为未选占位，'__none__' 才是显式无章节
      const toNone = this.bank.batchChapter === '__none__';
      const target = toNone ? '无章节' : (this.manageChaptersList.find(c => c.id == this.bank.batchChapter)?.name || '所选章节');
      if (!(await this.askConfirm(`把已选 ${this.bank.selectedIds.length} 题移到「${target}」？`,
        { title: '移动试题', okText: '移动' }))) return;
      const d = await this.api('questions_batch', 'POST', { op: 'move', subject_id: this.bank.currentId, chapter_id: toNone ? null : this.bank.batchChapter, ids: this.bank.selectedIds });
      this.toast(`已移动 ${d.affected} 题`); this.bank.selectedIds = []; this.bank.batchChapter = '';
      await Promise.all([this.loadQuestions(this.tablePage.bank), this.manageChapters(this.bank.currentId), this.loadAllChapters(), this.loadSubjects()]);
    },
    async batchDeleteQuestions() {
      if (!this.bank.selectedIds.length) return;
      if (!(await this.askConfirm(`删除已选 ${this.bank.selectedIds.length} 题？此操作不可恢复。`,
        { title: '删除试题', okText: '删除', danger: true }))) return;
      const page = this.bank.questions.every(q => this.bank.selectedIds.includes(q.id)) && this.tablePage.bank > 1 ? this.tablePage.bank - 1 : this.tablePage.bank;
      const d = await this.api('questions_batch', 'POST', { op: 'delete', subject_id: this.bank.currentId, ids: this.bank.selectedIds });
      this.toast(`已删除 ${d.affected} 题`); this.bank.selectedIds = [];
      await Promise.all([this.loadQuestions(page), this.manageChapters(this.bank.currentId), this.loadAllChapters(), this.loadSubjects()]);
    },
    previewKey(source) {
      const f = impFileRaw;
      return JSON.stringify({ subject: String(this.bank.impSubject ?? ''), chapter: String(this.bank.impChapter ?? ''),
        source, file: source === 'file' && f ? f.name + '|' + f.size + '|' + f.lastModified : '' });
    },
    // 清空预览并作废所有在途预览请求（编号递增，旧响应回来一律丢弃）
    clearPreview() {
      this.bank.previewSeq++;
      this.bank.preview = null; this.bank.previewMeta = null;
    },
    clearPreviewIfStale() {
      if (!this.bank.preview || !this.bank.previewMeta) return;
      if (this.previewKey(this.bank.previewMeta.source) !== this.bank.previewMeta.key) this.clearPreview();
    },
    previewTargetLabel(preview) {
      // 以服务端解析出的实际目标汇总为准（表格科目列可能与所选默认题库不同）
      const targets = preview && Array.isArray(preview.targets) ? preview.targets : [];
      if (targets.length) return targets.map(t => '题库「' + t.subject_name + '」'
        + (t.chapter_name ? ' · 章节「' + t.chapter_name + '」' : '') + ' ' + t.count + ' 题').join('；');
      const subj = this.subjects.find(x => x.id == this.bank.impSubject);
      return subj ? '题库「' + subj.name + '」' : '全部科目（按表格科目列）';
    },
    acceptPreview(seq, source, key, d, sourceLabel) {
      // 只接受最后一次预览：切来源/切题库/改内容后编号已变，旧响应丢弃
      if (seq !== this.bank.previewSeq || this.previewKey(source) !== key) return false;
      this.bank.preview = d;
      this.bank.previewMeta = { source, key, seq, sourceLabel, targetLabel: this.previewTargetLabel(d) };
      return true;
    },
    fmtSize(n) { return n < 1024 ? n + ' B' : n < 1048576 ? (n/1024).toFixed(1) + ' KB' : (n/1048576).toFixed(2) + ' MB'; },
    pickImpFile(f) {
      if (!f) return;
      if (!/\.xlsx$/i.test(f.name)) return this.toast('只支持 .xlsx 文件');
      impFileRaw = f; this.bank.impFile = { name: f.name, size: f.size };
      this.clearPreview(); // 选文件即切换导入来源，旧文件预览一律作废
    },
    onImpFileChange(e) { this.pickImpFile(e.target.files[0]); },
    onImpDrop(e) { this.bank.impDrag = false; this.pickImpFile(e.dataTransfer.files[0]); },
    clearImpFile() { impFileRaw = null; this.bank.impFile = null; this.clearPreview(); const el = document.querySelector('#iFile'); if (el) el.value = ''; },
    async importFilePreview() {
      if (this.bank.impPreviewing || this.bank.impCommitting) return; // 预览/导入中防重复提交
      const f = impFileRaw || document.querySelector('#iFile').files[0];
      if (!f) return this.toast('请选择 .xlsx 文件');
      this.bank.impPreviewing = true;
      const fd = new FormData(); fd.append('file', f); fd.append('subject_id', this.bank.impSubject); fd.append('chapter_id', this.bank.impChapter);
      const seq = ++this.bank.previewSeq;
      this.bank.preview = null; this.bank.previewMeta = null;
      const key = this.previewKey('file');
      try {
        const d = await this.fetchJson((window.QL_BASE||'/') + 'api.php?action=import_file', { method: 'POST', body: fd }, 30000);
        if (this.acceptPreview(seq, 'file', key, d, 'Excel 文件「' + f.name + '」'))
          this.$nextTick(() => { const el = document.querySelector('#impPreview'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
      } catch (e) { if (seq === this.bank.previewSeq) this.toast(e.message); }
      finally { this.bank.impPreviewing = false; }
    },
    async importCommit() {
      if (this.bank.impCommitting) return;
      this.clearPreviewIfStale();
      if (!this.bank.preview || !this.bank.previewMeta) return this.toast('预览已失效，请重新预览后再导入');
      const meta = this.bank.previewMeta;
      if (!(await this.askConfirm(`确认将${meta.sourceLabel}的 ${this.bank.preview.total} 题导入到${meta.targetLabel}吗？`,
        { title: '导入试题', okText: '导入' }))) return;
      this.bank.impCommitting = true;
      try {
        const d = await this.api('import_commit', 'POST', {
          subject_id: this.bank.impSubject, chapter_id: this.bank.impChapter,
          questions: this.bank.preview.questions, duplicate_mode: this.bank.dupMode,
        });
        this.toast(`导入 ${d.added} 题，更新 ${d.updated || 0} 题，跳过 ${d.skipped} 题`);
        this.clearPreview(); this.viewBank();
      } catch (e) { this.toast(e.message); }
      finally { this.bank.impCommitting = false; }
    },
    templateUrl() { return this.base + 'api.php?action=import_template'; },
    pickBankImportFile() {
      this.bank.importMenuOpen = false;
      const el = document.querySelector('#bankImpFile');
      if (el) el.click();
    },
    async onBankImpFileChange(e) {
      const f = e.target.files && e.target.files[0];
      e.target.value = ''; // 清空以便再次选同一文件也能触发
      if (!f) return;
      if (!/\.xlsx$/i.test(f.name)) return this.toast('只支持 .xlsx 文件');
      // 序号校验（v1.9.39）：连续选两个文件，旧响应/旧失败/旧 finally 一律丢弃，预览与文件名同源
      const seq = ++this.bank.bankImpSeq;
      this.bank.bankImpFile = { name: f.name, size: f.size };
      this.bank.bankImpPreview = null; this.bank.bankImpLoading = true;
      try {
        const fd = new FormData(); fd.append('file', f);
        const d = await this.fetchJson((window.QL_BASE || '/') + 'api.php?action=import_bank_preview', { method: 'POST', body: fd }, 30000);
        if (seq !== this.bank.bankImpSeq) return;
        this.bank.bankImpPreview = d;
        this.$nextTick(() => { const el = document.querySelector('#bankImpPreview'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
      } catch (err) { if (seq === this.bank.bankImpSeq) { this.bank.bankImpFile = null; this.toast(err.message); } }
      finally { if (seq === this.bank.bankImpSeq) this.bank.bankImpLoading = false; }
    },
    cancelBankImport() { this.bank.bankImpSeq++; this.bank.bankImpFile = null; this.bank.bankImpPreview = null; this.bank.bankImpLoading = false; },
    async commitBankImport() {
      const preview = this.bank.bankImpPreview;
      if (!preview || this.bank.bankImpCommitting) return;
      if (!preview.total) return this.toast('暂无可导入试题');
      const existing = (preview.banks || []).filter(bk => bk.exists);
      const created = (preview.banks || []).filter(bk => !bk.exists);
      const parts = [];
      if (created.length) parts.push('新建题库：' + created.map(bk => `「${bk.subject_name}」${bk.count} 题`).join('、'));
      if (existing.length) parts.push('合并到已有题库：' + existing.map(bk => `「${bk.subject_name}」${bk.count} 题`).join('、'));
      if (!(await this.askConfirm(parts.join('；') + '。确定导入吗？',
        { title: '导入试题', okText: '导入' }))) return;
      this.bank.bankImpCommitting = true;
      try {
        const d = await this.api('import_commit', 'POST', {
          subject_id: 0, chapter_id: '', bank_import: 1,
          merge_subjects: existing.map(bk => bk.subject_name),
          questions: preview.questions, duplicate_mode: this.bank.dupMode,
        });
        this.toast(`导入 ${d.added} 题，更新 ${d.updated || 0} 题，跳过 ${d.skipped} 题`);
        this.cancelBankImport(); this.viewBank();
      } catch (e) { this.toast(e.message); }
      finally { this.bank.bankImpCommitting = false; }
    },
    async loadQuestions(page = 1) {
      const sid = this.bank.qSubject, seq = this.bank.openSeq;
      const qseq = this.latestSeq('bankQuestions'); // 同题库内快速改筛选/翻页也只认最新（v1.9.40）
      const d = await this.api(`questions&subject_id=${sid}&keyword=${encodeURIComponent(this.bank.qKeyword)}&type=${this.bank.qType}&chapter_id=${this.bank.qChapter}&difficulty=${this.bank.qDifficulty}&page=${page}&page_size=${this.tablePageSize}`);
      if (this.bank.qSubject !== sid || seq !== this.bank.openSeq || !this.isLatest('bankQuestions', qseq)) return; // 已切题库/有更新查询，丢弃旧响应
      this.bank.questions = d.questions; this.tableTotal.bank = d.total; this.tablePage.bank = d.page; this.tableJump.bank = d.page;
    },
    async editQuestion(q) {
      if (this.bank.loading) return this.toast('题库加载中，请稍后再编辑');
      if (this.bank.editId !== q.id && !(await this.confirmDiscardEdit())) return; // 切到另一题前确认未保存修改
      const bankId = this.bank.currentId;
      this.bank.editId = q.id; this.expandedQ.bank = q.id;
      this.bank.edit = {
        type: q.type, subject_id: q.subject_id, chapter_id: q.chapter_id || '',
        content: q.content, options: q.options.map(o => ({ id: o.id, text: o.text })),
        answerText: q.type === 'boolean' ? (q.answer[0] === 'true' ? '正确' : '错误') : q.answer.join(''),
        explanation: q.explanation || '', difficulty: q.difficulty,
      };
      this.bank.editSnapshot = JSON.stringify(this.bank.edit); // dirty 基线
      await this.loadEditChapters(q.subject_id); // 只填编辑器自己的章节列表，不动章节管理列表
      if (this.bank.currentId != bankId) { this.bank.editId = null; this.bank.edit = {}; this.bank.editSnapshot = ''; }
    },
    removeEditOption(oi) {
      const [removed] = this.bank.edit.options.splice(oi, 1);
      if (!removed || this.bank.edit.type === 'boolean') return;
      // 删掉正确选项时同步清除对应答案：之后新增选项即使复用同一字母，也不会悄悄变成正确答案
      const letters = this.bank.edit.answerText.replace(/[^A-Za-z]/g, '').toUpperCase().split('');
      if (letters.includes(removed.id)) {
        this.bank.edit.answerText = letters.filter(x => x !== removed.id).join('');
        this.toast('已删除正确选项 ' + removed.id + '，请重新选择正确答案');
      }
    },
    addEditOption() {
      const used = new Set(this.bank.edit.options.map(o => o.id));
      for (let c = 65; c <= 90; c++) if (!used.has(String.fromCharCode(c))) {
        this.bank.edit.options.push({ id: String.fromCharCode(c), text: '' }); return;
      }
      this.toast('选项过多');
    },
    async saveQuestion(id) {
      if (this.bank.savingQuestion) return; // 保存中防重复提交
      if (this.bank.loading) return this.toast('题库加载中，请稍后再保存');
      const bankId = this.bank.currentId;
      const e = this.bank.edit;
      const answer = e.type === 'boolean' ? [e.answerText.trim()]
        : [...new Set(e.answerText.replace(/[^A-Za-z]/g, '').toUpperCase().split(''))];
      if (e.type !== 'boolean') {
        const optIds = e.options.filter(o => o.text.trim()).map(o => o.id);
        if (!answer.length || answer.some(a => !optIds.includes(a)))
          return this.toast('请重新选择正确答案（答案必须对应现有选项）');
        if (e.type === 'single' && answer.length !== 1) return this.toast('单选题只能有 1 个正确答案，请重新选择');
        if (e.type === 'multiple' && answer.length < 2) return this.toast('多选题至少 2 个正确答案，请重新选择');
      }
      this.bank.savingQuestion = true;
      try {
        await this.api('questions', 'POST', {
          id, type: e.type, subject_id: +e.subject_id, chapter_id: e.chapter_id || null,
          content: e.content,
          // 带原始选项 ID 提交，非连续编号（A、C、D）答案指向不变
          options: e.options.map(o => ({ id: o.id, text: o.text.trim() })).filter(o => o.text),
          answer, explanation: e.explanation, difficulty: +e.difficulty,
        });
        this.toast('已保存'); this.bank.editId = null; this.bank.editSnapshot = ''; if (this.bank.currentId == bankId) this.loadQuestions(this.tablePage.bank);
      } catch (err) { this.toast(err.message); }
      finally { this.bank.savingQuestion = false; }
    },
    async delQuestion(id) {
      if (this.bank.loading) return this.toast('题库加载中，请稍后再删除');
      const bankId = this.bank.currentId;
      if (!(await this.askConfirm('删除这道题？此操作不可恢复。',
        { title: '删除试题', okText: '删除', danger: true }))) return;
      try {
        await this.api('questions&id=' + id, 'DELETE');
        this.toast('已删除');
        this.bank.selectedIds = this.bank.selectedIds.filter(x => x !== id);
        if (this.bank.currentId == bankId) this.loadQuestions(this.bank.questions.length === 1 && this.tablePage.bank > 1 ? this.tablePage.bank - 1 : this.tablePage.bank);
      } catch (e) { this.toast(e.message); }
    },
};
