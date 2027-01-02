// 考试方法：未保存作答持久化、自动保存队列、倒计时、交卷、报告、固定试卷
const QL_METHODS_EXAM = {
    // 待保存键归属：开考时捕获 owner 存入运行时（v1.9.39），登录失效后在途保存仍写回原用户键，不落 guest
    pendingOwner(quiz) {
      const rt = quiz ? runtimeOf(quiz) : null;
      if (rt && rt.owner != null) return rt.owner;
      return this.user ? (this.user.id || this.user.username) : 'guest';
    },
    pendingSavesKey(attemptId, owner) {
      return 'ql-pending-exam-saves-' + (owner != null ? owner : this.pendingOwner()) + '-' + attemptId;
    },
    readPendingSaves(attemptId, owner) {
      try {
        const list = JSON.parse(localStorage.getItem(this.pendingSavesKey(attemptId, owner)) || '[]');
        return Array.isArray(list) ? list.filter(e => e && e.qid && e.payload) : [];
      } catch (e) { return []; }
    },
    confirmedSavesKey(attemptId, owner) { return this.pendingSavesKey(attemptId, owner) + '-confirmed'; },
    readConfirmedSaves(attemptId, owner) {
      try {
        const m = JSON.parse(localStorage.getItem(this.confirmedSavesKey(attemptId, owner)) || '{}');
        return m && typeof m === 'object' && !Array.isArray(m) ? m : {};
      } catch (e) { return {}; }
    },
    markConfirmedSave(attemptId, qid, version, owner) {
      // 跨运行时登记已确认版本：旧运行时迟到失败时据此判断是否已被更新作答取代
      try {
        const m = this.readConfirmedSaves(attemptId, owner);
        if ((m[qid] || 0) < version) { m[qid] = version; localStorage.setItem(this.confirmedSavesKey(attemptId, owner), JSON.stringify(m)); }
      } catch (e) {}
    },
    isAttemptClosedLocally(attemptId, owner) {
      try { return !!localStorage.getItem(this.pendingSavesKey(attemptId, owner) + '-closed'); } catch (e) { return false; }
    },
    markAttemptClosedLocally(attemptId, owner) {
      try { localStorage.setItem(this.pendingSavesKey(attemptId, owner) + '-closed', '1'); } catch (e) {}
    },
    async handleClosedPending(attemptId, expired, owner) {
      // 服务端已自动交卷/已结束：本机未保存答案明确提示未计入，确认后才清理，不改正式成绩
      const list = this.readPendingSaves(attemptId, owner);
      this.markAttemptClosedLocally(attemptId, owner);
      if (!list.length) return;
      const n = new Set(list.map(e => e.qid)).size;
      const ok = await this.askConfirm('本场考试已' + (expired ? '超时自动交卷' : '结束') + '，本机有 ' + n
        + ' 道作答未保存到服务器，未计入成绩。确认后清理本机记录。',
        { title: '考试已结束', okText: '清理记录', danger: true });
      if (ok) { try { localStorage.removeItem(this.pendingSavesKey(attemptId, owner)); } catch (e) {} }
    },
    persistPendingSaves(quiz) {
      // 每条记录带唯一 opId；写入时与本机已有记录合并，只删自己已确认的 op，
      // 旧运行时迟到响应不会整表覆盖/删除新运行时尚未保存的记录
      const rt = runtimeOf(quiz);
      const owner = this.pendingOwner(quiz);
      const key = this.pendingSavesKey(quiz.attempt.id, owner);
      const closed = rt.closed || this.isAttemptClosedLocally(quiz.attempt.id, owner);
      const confirmed = this.readConfirmedSaves(quiz.attempt.id, owner);
      const byOp = new Map();
      for (const e of this.readPendingSaves(quiz.attempt.id, owner))
        if (e.opId && !((confirmed[e.qid] || 0) > (e.version || 0))) byOp.set(e.opId, e);
      for (const opId of Object.keys(rt.resolvedOpIds)) byOp.delete(opId);
      if (!closed) {
        for (const e of [...Object.values(rt.failedSaves), ...Object.values(rt.pendingSaves), ...Object.values(rt.stagedSaves)]) {
          if ((confirmed[e.qid] || 0) > e.version) continue; // 已被更新且确认保存的作答取代，旧失败不复活
          // 同题只留最新版本：旧 op 被新版本取代时一并清掉
          for (const [opId, old] of [...byOp]) if (old.qid === e.qid && (old.version || 0) < e.version) byOp.delete(opId);
          byOp.set(e.opId, { opId: e.opId, qid: e.qid, idx: e.idx, version: e.version, payload: e.payload,
            conflict: !!e.conflict, serverVersion: e.serverVersion || 0, serverSelected: e.serverSelected || null });
        }
      }
      try {
        const list = [...byOp.values()];
        if (list.length) localStorage.setItem(key, JSON.stringify(list));
        else localStorage.removeItem(key);
      } catch (err) {
        if (!rt.persistWarned) { rt.persistWarned = true; this.toast('本机存储写入失败，未保存作答可能无法在刷新后恢复，请勿关闭页面并尽快重试保存'); }
      }
    },
    loadPendingSaves(quiz) {
      const rt = runtimeOf(quiz);
      const owner = this.pendingOwner(quiz);
      const confirmed = this.readConfirmedSaves(quiz.attempt.id, owner);
      for (const e of this.readPendingSaves(quiz.attempt.id, owner)) {
        if ((confirmed[e.qid] || 0) > (e.version || 0)) continue; // 旧答案已被新答案确认保存取代
        const entry = { opId: e.opId || ('legacy-' + e.qid + '-' + (e.version || 0)), qid: e.qid, idx: e.idx,
          version: e.version || 0, payload: e.payload, conflict: !!e.conflict,
          serverVersion: e.serverVersion || 0, serverSelected: e.serverSelected || null };
        const old = rt.failedSaves[e.qid];
        if (!old || entry.version >= old.version) rt.failedSaves[e.qid] = entry;
        // 本地版本/服务器版本分开：服务器版本更高也不挡重试，下次请求版本取两者最大值+1
        rt.localVersions[e.qid] = Math.max(rt.localVersions[e.qid] || 0, entry.version);
        rt.serverVersions[e.qid] = Math.max(rt.serverVersions[e.qid] || 0, entry.serverVersion);
        this.applyPendingEntry(quiz, entry);
      }
      for (const q of quiz.attempt.questions) if (q) this.applyPendingSave(quiz, q);
      this.syncSaveCounts(quiz);
      if (quiz.saveFailed) this.toast('有 ' + quiz.saveFailed + ' 道作答上次未保存成功，已恢复，请点「重试保存」');
    },
    applyPendingEntry(quiz, e) {
      // 恢复时同步答题卡状态（含分块未加载题）：已答/存疑/计数与答案一致
      if (!quiz.states || !e.payload) return;
      let idx = Number.isInteger(e.idx) ? e.idx : quiz.attempt.questions.findIndex(q => q && q.id === e.qid);
      if (idx < 0 || idx >= quiz.states.length) return;
      const done = (e.payload.selected || []).length > 0, marked = !!e.payload.marked;
      quiz.states[idx] = done && marked ? 'b' : done ? 'a' : marked ? 'm' : '.';
    },
    applyPendingSave(quiz, q) {
      const e = runtimeOf(quiz).stagedSaves[q.id] || runtimeOf(quiz).failedSaves[q.id] || runtimeOf(quiz).pendingSaves[q.id];
      if (e && e.payload) {
        q.selected = [...(e.payload.selected || [])]; q.marked = !!e.payload.marked;
        if (!Number.isInteger(e.idx)) e.idx = quiz.attempt.questions.indexOf(q);
        this.applyPendingEntry(quiz, e);
      }
    },
    saveExam(q) {
      const quiz = this.quiz;
      if (!quiz || quiz.kind !== 'exam') return Promise.reject(new Error('不在考试中'));
      return this.enqueueExamSave(quiz, q.id, { selected: [...q.selected], marked: !!q.marked },
        quiz.attempt.questions.indexOf(q));
    },
    // 多选草稿即时落本地（v1.9.39）：点选先生成/更新待保存条目并持久化，网络请求仍防抖合并；
    // 400ms 内关页面/杀后台也不丢，续考按待保存恢复
    stageExamSave(quiz, qid, payload, idx) {
      const rt = runtimeOf(quiz);
      if (rt.closed || this.isAttemptClosedLocally(quiz.attempt.id, this.pendingOwner(quiz))) return null;
      let entry = rt.stagedSaves[qid];
      if (entry) { entry.payload = payload; entry.idx = idx; }
      else {
        const version = Math.max(rt.localVersions[qid] || 0, rt.serverVersions[qid] || 0) + 1;
        rt.localVersions[qid] = version;
        entry = { opId: 'op-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10),
          qid, idx, version, payload };
        rt.stagedSaves[qid] = entry;
      }
      this.syncSaveCounts(quiz); this.persistPendingSaves(quiz);
      return entry;
    },
    // 发送已落本地的草稿条目（防抖到期/切题/交卷/离开时调用）
    dispatchStagedSave(quiz, qid) {
      const rt = runtimeOf(quiz);
      const entry = rt.stagedSaves[qid];
      if (!entry) return null;
      delete rt.stagedSaves[qid];
      return this.dispatchExamEntry(quiz, entry);
    },
    enqueueExamSave(quiz, qid, payload, idx) {
      // 同题串行 + 版本取 max(本地,服务器)+1：冲突恢复、续考后都能继续重试覆盖
      const rt = runtimeOf(quiz);
      if (rt.closed || this.isAttemptClosedLocally(quiz.attempt.id, this.pendingOwner(quiz)))
        return Promise.reject(new Error('本场考试已结束，不能再保存作答'));
      const version = Math.max(rt.localVersions[qid] || 0, rt.serverVersions[qid] || 0) + 1;
      rt.localVersions[qid] = version;
      const entry = { opId: 'op-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10),
        qid, idx, version, payload };
      return this.dispatchExamEntry(quiz, entry);
    },
    dispatchExamEntry(quiz, entry) {
      const rt = runtimeOf(quiz);
      const qid = entry.qid, payload = entry.payload, version = entry.version;
      rt.pendingSaves[qid] = entry;
      this.syncSaveCounts(quiz); this.persistPendingSaves(quiz);
      const prev = rt.saveQueues[qid] || Promise.resolve();
      const promise = prev.catch(() => {}).then(async () => {
        try {
          const d = await this.api('exam_save', 'POST',
            { attempt_question_id: qid, selected: payload.selected, marked: payload.marked, save_version: version },
            { timeout: 10000, validate: x => x.ok === true && typeof x.save_version === 'number'
              && Array.isArray(x.selected) && typeof x.marked === 'boolean' });
          rt.serverVersions[qid] = Math.max(rt.serverVersions[qid] || 0, d.save_version || 0);
          if (d.ignored && (d.conflict || JSON.stringify(d.selected || []) !== JSON.stringify(payload.selected)
              || !!d.marked !== !!payload.marked)) {
            const err = new Error('作答保存冲突：服务器已存另一份答案（可能在其他标签页作答），请点「重试保存」以本页答案为准');
            err.conflict = true; err.serverVersion = d.save_version || 0; err.serverSelected = d.selected || [];
            throw err;
          }
          this.markConfirmedSave(quiz.attempt.id, qid, version, this.pendingOwner(quiz));
          if (rt.pendingSaves[qid] === entry) delete rt.pendingSaves[qid];
          if (rt.failedSaves[qid] && rt.failedSaves[qid].version <= version) {
            rt.resolvedOpIds[rt.failedSaves[qid].opId] = 1; delete rt.failedSaves[qid];
          }
          rt.resolvedOpIds[entry.opId] = 1;
          this.syncSaveCounts(quiz); this.persistPendingSaves(quiz);
          return d;
        } catch (e) {
          if (rt.pendingSaves[qid] === entry) delete rt.pendingSaves[qid];
          if (e.serverVersion) rt.serverVersions[qid] = Math.max(rt.serverVersions[qid] || 0, e.serverVersion);
          // 只保留最新本地版本的失败；已被更新作答取代的旧失败不再算数。
          // 跨运行时（退出重进/多标签）以本机已确认版本登记为准：新答案已确认保存，
          // 旧请求迟到失败直接丢弃，不重建待保存记录、不覆盖新答案。
          const superseded = (this.readConfirmedSaves(quiz.attempt.id, this.pendingOwner(quiz))[qid] || 0) > version;
          if (superseded) rt.resolvedOpIds[entry.opId] = 1;
          else if (rt.localVersions[qid] === version && !rt.closed) {
            if (e.conflict) { entry.conflict = true; entry.serverVersion = e.serverVersion || 0; entry.serverSelected = e.serverSelected || null; }
            rt.failedSaves[qid] = entry;
          }
          this.syncSaveCounts(quiz); this.persistPendingSaves(quiz);
          throw e;
        }
      });
      rt.saveQueues[qid] = promise;
      promise.catch(() => {});
      return promise;
    },
    async retryFailedSaves(quiz) {
      const rt = runtimeOf(quiz);
      for (let round = 0; round < 3; round++) {
        const failed = Object.values(rt.failedSaves)
          .filter(e => (rt.localVersions[e.qid] || 0) <= e.version);
        if (!failed.length) break;
        const jobs = failed.map(e => this.enqueueExamSave(quiz, e.qid, e.payload, e.idx));
        await Promise.allSettled(jobs);
        if (!Object.keys(rt.failedSaves).length) break;
      }
      return Object.keys(rt.failedSaves).length === 0;
    },
    async flushExamSaves(quiz, retry) {
      const rt = runtimeOf(quiz);
      for (const qid of Object.keys(rt.stagedSaves)) this.dispatchStagedSave(quiz, qid); // 未发草稿先发出再等
      await Promise.allSettled(Object.values(rt.saveQueues));
      if (retry && Object.keys(rt.failedSaves).length) await this.retryFailedSaves(quiz);
      await Promise.allSettled(Object.values(rt.saveQueues));
      return Object.keys(rt.failedSaves).length === 0 && Object.keys(rt.pendingSaves).length === 0 && Object.keys(rt.stagedSaves).length === 0;
    },
    startTimer() {
      const quiz = this.quiz;
      if (!quiz || quiz.kind !== 'exam') return;
      const rt = runtimeOf(quiz);
      if (rt.timerId) clearInterval(rt.timerId); // 计时器归本场次，旧场次关不掉新场次的
      // 基准只在开考/续考时捕获一次；保存失败、交卷失败后恢复计时继续用同一基准
      if (!rt.timerBase) rt.timerBase = { deadlineAt: quiz.attempt.deadline_at,
        serverTime: quiz.attempt.server_time || Math.floor(Date.now() / 1000), monoStart: performance.now() };
      const base = rt.timerBase;
      const tick = () => {
        if (this.quiz !== quiz) return; // 离开本场次后不再改全局倒计时显示
        const left = examRemaining(base.deadlineAt, base.serverTime, performance.now() - base.monoStart);
        if (left <= 0) {
          this.timerText = '00:00'; this.timerLow = true;
          if (!quiz.submittingExam) { if (rt.timerId) clearInterval(rt.timerId); rt.timerId = null; this.toast('时间到，自动交卷'); this.submitExam(true); }
          else quiz.deadlinePassed = true; // 交卷等待期间到点：等待结束后走自动交卷，不无限挂起
          return;
        }
        this.timerText = '' + String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
        this.timerLow = left < 300;
      };
      tick(); rt.timerId = setInterval(tick, 1000);
    },
    async submitExam(auto) {
      const quiz = this.quiz; // 进入交卷流程立即捕获场次，等待期间切场次也不会交错卷
      if (!quiz || quiz.kind !== 'exam' || quiz.submittingExam) return;
      if (auto) this.cancelDialogByTag('submit-exam'); // 到点自动交卷时关掉手动交卷确认
      if (!auto && !(await this.askConfirm('确定交卷吗？', { title: '确定交卷', okText: '交卷', tag: 'submit-exam' }))) return;
      if (this.quiz !== quiz || quiz.submittingExam) return; // 确认期间已自动交卷/切场次，不重复交
      quiz.submittingExam = true; // 锁定作答与重复交卷；倒计时继续走，到点不被等待吞掉
      quiz.saveState = 'saving';
      // 未落盘的多选草稿交卷前一并保存（取消待触发的防抖，直接保存）
      for (const q of quiz.attempt.questions) if (q && q._draft) {
        if (q._saveTimer) { clearTimeout(q._saveTimer); q._saveTimer = null; }
        q._draft = false;
        (this.dispatchStagedSave(quiz, q.id)
          || this.enqueueExamSave(quiz, q.id, { selected: [...q.selected], marked: !!q.marked },
            quiz.attempt.questions.indexOf(q))).catch(() => {});
      }
      try {
        // 等待保存有上限（手动 10 秒、自动 3 秒），请求本身也有超时，不无限等待
        let savesOk = await Promise.race([
          this.flushExamSaves(quiz, true),
          new Promise(r => setTimeout(() => r(false), auto ? 3000 : 10000)),
        ]);
        const rt = runtimeOf(quiz);
        const deadlinePassed = auto || quiz.deadlinePassed
          || (rt.timerBase && examRemaining(rt.timerBase.deadlineAt, rt.timerBase.serverTime, performance.now() - rt.timerBase.monoStart) <= 0);
        if (!savesOk && !deadlinePassed) {
          quiz.saveState = 'failed';
          this.toast('有作答保存失败或超时，已保留待重试；请检查网络后点「重试保存」或再次交卷');
          quiz.submittingExam = false;
          if (this.quiz === quiz) this.startTimer();
          return;
        }
        quiz.saveState = 'submitting';
        if (rt.timerId) clearInterval(rt.timerId); rt.timerId = null;
        const failedIds = [...new Set([...Object.keys(rt.failedSaves), ...Object.keys(rt.pendingSaves), ...Object.keys(rt.stagedSaves)])].map(Number);
        const d = await this.api('exam_submit', 'POST', { attempt_id: quiz.attempt.id,
          save_warning: !savesOk, failed_question_ids: failedIds },
          { timeout: 20000, validate: x => !!x.attempt && Array.isArray(x.attempt.questions) });
        // 交卷成功：标记本场关闭（迟到保存不再重建待保存记录）并清本场记录
        rt.closed = true; this.markAttemptClosedLocally(quiz.attempt.id, this.pendingOwner(quiz));
        try { localStorage.removeItem(this.pendingSavesKey(quiz.attempt.id, this.pendingOwner(quiz))); } catch (e) {}
        if (!savesOk) this.toast('有作答未能保存，已按服务器已存答案交卷');
        if (this.quiz === quiz) this.showReport(d.attempt, d.attempt.session_name || d.attempt.paper_name || quiz.attempt.session_name || quiz.attempt.paper_name || '模拟考试', '/exam', 'result');
        else this.toast('考试已交卷');
      } catch (e) {
        this.toast(e.message);
        quiz.submittingExam = false; quiz.saveState = quiz.saveFailed ? 'failed' : '';
        if (this.quiz === quiz) this.startTimer(); // 同一基准恢复，剩余时间不重置
      }
    },
    showReport(a, title, path = '/home', mode = 'detail') { this.reportLimit = 100; this.tablePage.report = 1; this.tableJump.report = 1; this.expandedQ.report = null; this.reportMode = mode; this.reportTab = 'all'; if (this.quiz) this.closeQuiz(this.quiz, { commit: false }); this.report = a; // 报告即场次已结束，只清计时器不重复提交
      this.reportTitle = title; this.view = path.slice(1); this.syncRoute(true); window.scrollTo(0, 0); },
    async reportClosedPending(attemptId, expired, owner) {
      // 考试列表等入口发现已超时自动交卷：把本机未保存题号上报记警告，再走未计入提示
      const pending = this.readPendingSaves(attemptId, owner);
      if (pending.length) {
        try { await this.api('attempt_resume&attempt_id=' + attemptId
          + '&pending_question_ids=' + pending.map(e => e.qid).join(',')); } catch (e) {}
      }
      await this.handleClosedPending(attemptId, expired, owner);
    },
    async viewExam() {
      // 考试页（v1.9.78）：只显示管理员发布的考试场次
      const d = await this.api('exam_sessions');
      this.examSessions = d.sessions; this.sessionsServerTime = d.server_time;
    },
    async loadMockExam() {
      // 模拟考试移入刷题模块（v1.9.78）：随机组卷 + 固定试卷，功能不变
      const [, d] = await Promise.all([this.loadSubjects(), this.api('attempt_resume&kind=exam'), this.loadPapers()]);
      this.exam.resume = d.attempt && !d.attempt.session_id ? d.attempt : null;
      if (!d.attempt && d.expired && d.attempt_id) {
        await this.reportClosedPending(d.attempt_id, true);
        this.toast('考试已超时，已自动交卷');
      }
    },
    sessionPhaseText(s) {
      const now = this.sessionsServerTime || Math.floor(Date.now() / 1000);
      if (s.phase === 'upcoming') {
        const left = Math.max(0, s.starts_at - now);
        const d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60);
        return '未开始 · ' + (d ? d + ' 天 ' : '') + h + ' 小时 ' + m + ' 分后开考';
      }
      return { open: '进行中，可进入', doing: '答题中', submitted: '已交卷', ended: '已结束' }[s.phase] || s.phase;
    },
    async startSession(s) {
      try {
        const d = await this.api('exam_session_start', 'POST', { session_id: s.id });
        this.openQuiz(d.attempt, 'exam', 0);
      } catch (e) { this.toast(e.message); this.viewExam(); }
    },
    async startExam() {
      try {
        const d = await this.api('exam_start', 'POST', { ...this.exam, shuffle_options: this.effectiveShuffle });
        this.openQuiz(d.attempt, 'exam', 0);
      } catch (e) { this.toast(e.message); }
    },
    async loadPapers() { this.papers = (await this.api('papers')).papers; },
    async loadPaperQuestions() {
      const sid = this.paperForm.subject_id;
      const seq = this.latestSeq('paperQuestions');
      this._paperQCache = this._paperQCache || {};
      if (this._paperQCache[sid]) { this.paperQuestions = this._paperQCache[sid]; this.tableTotal.paper = this.paperQuestions.length; this.tablePage.paper = 1; return; }
      const base = 'questions&page_size=500' + (sid ? '&subject_id=' + sid : '');
      let d = await this.api(base + '&page=1');
      const pages = Math.ceil(d.total / (d.page_size || 100));
      const rest = await Promise.all(Array.from({length: Math.max(0, pages-1)}, (_,i) => this.api(base + '&page=' + (i+2))));
      const all = [...d.questions, ...rest.flatMap(x => x.questions)];
      this._paperQCache[sid] = all; // 缓存按科目存有效，赋值只认最新查询
      if (!this.isLatest('paperQuestions', seq)) return;
      this.paperQuestions = all; this.tableTotal.paper = all.length; this.tablePage.paper = 1;
      for (const q of all) if (!(q.id in this.paperScores)) this.paperScores[q.id] = q.type === 'multiple' ? 2 : 1;
    },
    paperSelectAll(v) { for (const q of this.paperQuestions) this.paperPicks[q.id] = v; },
    async savePaper() {
      const items = Object.keys(this.paperPicks).filter(id => this.paperPicks[id])
        .map(id => ({ question_id: +id, score: +this.paperScores[id] || 0 }));
      try {
        const d = await this.api('papers', 'POST', { id: this.paperForm.id, name: this.paperForm.name, duration_min: +this.paperForm.duration_min, items });
        this.toast(`试卷已保存，${d.total_count} 题共 ${d.total_score} 分`);
        this.resetPaperForm(); this.loadPapers();
      } catch (e) { this.toast(e.message); }
    },
    resetPaperForm() { this.paperForm = { id: null, name: '', duration_min: 60, subject_id: '' }; this.paperPicks = {}; this.paperFormOpen = false; },
    openPaperForm() { this.resetPaperForm(); this.paperFormOpen = true; },
    async editPaper(id) {
      const seq = this.latestSeq('editPaper');
      const p = (await this.api('papers&id=' + id)).paper;
      if (!this.isLatest('editPaper', seq)) return;
      this.paperForm = { id: p.id, name: p.name, duration_min: p.config?.duration_min || 60, subject_id: '' }; this.paperFormOpen = true;
      await this.loadPaperQuestions();
      if (!this.isLatest('editPaper', seq)) return;
      this.paperPicks = {};
      for (const i of p.items) { this.paperPicks[i.question_id] = true; this.paperScores[i.question_id] = i.score; }
    },
    async delPaper(id) {
      if (await this.askConfirm('删除这张试卷？', { title: '删除试卷', okText: '删除', danger: true })) {
        await this.api('papers&id=' + id, 'DELETE'); this.loadPapers();
      }
    },
    async startPaperExam(id) {
      try {
        const d = await this.api('exam_start_paper', 'POST', { paper_id: id, shuffle_options: this.effectiveShuffle });
        this.openQuiz(d.attempt, 'exam', 0);
      } catch (e) { this.toast(e.message); }
    },
};
