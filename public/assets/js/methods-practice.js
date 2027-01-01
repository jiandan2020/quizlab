// 练习方法：开始/续做、分块加载、判分、切题、收藏标记
const QL_METHODS_PRACTICE = {
    async viewPractice() {
      await this.loadSubjects(); this.validateHomeSubject(); this.stats = await this.api('stats');
      if (this.homeSubject) await this.loadChapters(this.homeSubject);
      await this.loadResume(); await this.loadMockExam();
    },
    async startPractice(forceNew = false) {
      try {
        const d = await this.api('practice_start', 'POST', { ...this.practicePayload(),
          shuffle_options: this.effectiveShuffle, force_new: !!forceNew });
        if (d.resumed) this.toast('已恢复上次进度', 'success');
        this.openQuiz(d.attempt, 'practice', d.start_index || 0);
      } catch (e) { this.toast(e.message); }
    },
    async resumeQuiz(kind) {
      // 按卡片上那条记录的 id 续做，保证显示的科目和打开的是同一次练习
      const cur = kind === 'exam' ? this.exam.resume : this.practice.resume;
      const pending = cur && cur.id ? this.readPendingSaves(cur.id) : [];
      const d = await this.api('attempt_resume&kind=' + kind + (cur && cur.id ? '&attempt_id=' + cur.id : '')
        + (pending.length ? '&pending_question_ids=' + pending.map(e => e.qid).join(',') : ''));
      if (!d.attempt) {
        if (cur && cur.id) await this.handleClosedPending(cur.id, d.expired);
        else if (d.attempt_id) await this.reportClosedPending(d.attempt_id, d.expired);
        this.toast(d.expired ? '考试已超时，已自动交卷' : '暂无可继续的练习'); return;
      }
      let idx = d.attempt.states ? d.attempt.states.split('').findIndex(c => c === '.' || c === 'm')
        : d.attempt.questions.findIndex(q => q && !q.selected.length);
      this.openQuiz(d.attempt, kind, idx < 0 ? 0 : idx);
    },
    async ensureChunk(idx, opts = {}) {
      if (!this.quiz || !this.quiz.chunked) return;
      const quiz = this.quiz, attemptId = quiz.attempt.id; // 捕获当前练习，响应回来先核对
      const total = quiz.attempt.total_count;
      if (idx < 0 || idx >= total) return;
      const offset = Math.floor(idx / 50) * 50;
      const errors = quiz.chunkErrors || (quiz.chunkErrors = {});
      // 临近本块边界（最后 10 题）预取下一块（v1.9.66）：背题连翻到第 51 题
      // 不再现等一整块请求；预取失败不弹提示、不挡当前题，用户真翻过去时
      // ensureChunk 会再自动重试，失败态也留手动重试入口。
      if (!opts.prefetch && idx - offset >= 40 && offset + 50 < total
        && !quiz.attempt.questions[offset + 50]
        && !errors[offset + 50])
        this.ensureChunk(offset + 50, { prefetch: true });
      if (quiz.attempt.questions[idx]) return;
      const rt = runtimeOf(quiz);
      if (rt.chunkPromises[offset]) return rt.chunkPromises[offset]; // 同块不重复请求
      delete errors[offset]; // 重试先清当前块失败态
      quiz.loadingChunks++;
      const promise = (async () => {
        let lastError = null;
        // 自动重试 2 次、退避 400ms/1200ms（v1.9.66）：一次网络抖动/空响应
        // 不再直接把整块打成加载失败；校验不过（offset 对不上、题数不够、
        // 没覆盖当前 idx）同样算失败重试，防错块数据写进题目数组。
        for (let attempt = 0; attempt <= 2; attempt++) {
          if (attempt > 0) {
            await new Promise(r => setTimeout(r, attempt === 1 ? 400 : 1200));
            if (this.quiz !== quiz || quiz.attempt.id !== attemptId) break; // 已切换练习，停重试
          }
          try {
            const d = await this.api(`attempt_questions&attempt_id=${attemptId}&offset=${offset}&limit=50`, 'GET', null, {
              validate: x => x.offset === offset && Array.isArray(x.questions)
                && x.questions.length === Math.min(50, total - offset)
                && !!x.questions[idx - offset] });
            if (this.quiz !== quiz || quiz.attempt.id !== attemptId) { lastError = null; break; } // 已切换练习，丢弃旧响应
            delete errors[offset];
            d.questions.forEach((q, i) => {
              quiz.attempt.questions[offset + i] = q;
              rt.serverVersions[q.id] = Math.max(rt.serverVersions[q.id] || 0, q.save_version || 0);
              this.applyPendingSave(quiz, q); // 未保存成功的本地作答覆盖服务端旧答案显示
            });
            lastError = null;
            break;
          } catch (e) { lastError = e; }
        }
        if (lastError && this.quiz === quiz) {
          // 自动重试仍失败：记失败态保留手动重试入口（预取不弹提示，翻过去再报）
          errors[offset] = { offset, idx, message: lastError.message };
          if (!opts.prefetch) this.toast(lastError.message);
        }
        // 只清本场次的加载计数：旧请求晚到不影响新场次的加载状态
        quiz.loadingChunks = Math.max(0, quiz.loadingChunks - 1);
        delete rt.chunkPromises[offset];
      })();
      rt.chunkPromises[offset] = promise;
      return promise;
    },
    syncState() { if (this.quiz) this.syncStateAt(this.quiz, this.quiz.idx, this.curQ); },
    syncStateAt(quiz, idx, q) {
      // 按题目自身索引同步已答状态：跳题/回看/重复提交都只占一个位置，不虚增进度
      if (!quiz || !quiz.states || !q || idx < 0 || idx >= quiz.states.length) return;
      const done = q.selected.length > 0;
      quiz.states[idx] = done && q.marked ? 'b' : done ? 'a' : q.marked ? 'm' : '.';
    },
    isMemorize(quiz = this.quiz) { return !!(quiz && quiz.attempt && (quiz.attempt.memorize || quiz.attempt.mode === 'memorize')); },
    optClass(q, o) {
      const sel = q.selected.includes(o.id);
      let cls = 'opt' + (sel ? ' selected' : '');
      const reveal = (q.is_correct !== null || this.isMemorize()) && q.answer;
      if (reveal) {
        const isAns = q.answer.includes(o.id);
        if (isAns) cls += ' correct'; else if (sel) cls += ' wrong';
        // 复盘区分：选对 / 漏选（多选未选的正确项）/ 选错，不只靠底色
        if (q.is_correct !== null) {
          if (isAns && sel) cls += ' picked-correct';
          else if (isAns && !sel && q.type === 'multiple') cls += ' missed';
          else if (!isAns && sel) cls += ' picked-wrong';
        }
      }
      if (q._grading && this.quiz.kind === 'practice') cls += ' locked'; // 本题判分中锁定视觉（不锁其他题）
      return cls;
    },
    // 判分后选项小标签：你的选择 / 漏选（背题模式不标）
    optTag(q, o) {
      if (q.is_correct === null || !q.answer) return '';
      const sel = q.selected.includes(o.id), isAns = q.answer.includes(o.id);
      if (sel) return '你的选择';
      if (isAns && q.type === 'multiple') return '漏选';
      return '';
    },
    // 选项判题结果图标：左侧控件与右侧结果共用同一判定，保证图标与颜色一致
    optResult(q, o) {
      if (q.type === 'multiple' && q.is_correct !== null && q.answer && q.answer.includes(o.id) && !q.selected.includes(o.id)) return { icon: 'warn', cls: 'missed' };
      if (this.showFeedback(q) && q.answer.includes(o.id)) return { icon: 'check', cls: 'ok' };
      if (this.showFeedback(q) && q.selected.includes(o.id)) return { icon: 'error', cls: 'bad' };
      if (q.selected.includes(o.id)) return { icon: 'check', cls: 'sel' };
      return null;
    },
    showFeedback(q) {
      return !q.invalid_snapshot && (q.is_correct !== null || this.isMemorize()) && q.answer;
    },
    // 反馈状态：答对 ok；多选只漏选（已选非空且全对、未选满）partial 黄色；含错选/未答 bad 红色
    feedbackState(q) {
      if (!q || q.is_correct) return 'ok';
      if (q.type === 'multiple' && q.answer && q.selected && q.selected.length > 0
        && q.selected.length < q.answer.length
        && q.selected.every(id => q.answer.includes(id))) return 'partial';
      return 'bad';
    },
    async pick(id) {
      const q = this.curQ;
      if (!q || q.invalid_snapshot || this.quiz.submittingExam || this.quiz.finishing) return; // 交卷/结束期间锁定作答
      if (this.quiz.kind === 'practice' && (q.is_correct !== null || q._grading)) return;
      if (q.type === 'multiple') q.selected = q.selected.includes(id) ? q.selected.filter(x => x !== id) : [...q.selected, id];
      else q.selected = [id];
      this.syncState();
      // 保存逻辑恢复自动保存：考试多选点选即静默自动保存（防抖合并连点，不弹提示）；
      // 练习多选仍为草稿：点下一题先判分停留看反馈，再点下一题才切题；
      // 单选/判断点选即保存/判分；练习答对才自动下一题、答错停留，考试选答自动下一题（可在设置里关，最后一题不跳）
      if (q.type === 'multiple') {
        q._draft = true;
        if (this.quiz.kind === 'exam') this.scheduleExamAutoSave(this.quiz, q);
        return;
      }
      const quiz = this.quiz, idx = quiz.idx;
      if (quiz.kind === 'practice') {
        if (!this.isMemorize(quiz)) this.submitAnswer(quiz, q, [...q.selected]);
        // 背题模式不判分：同样自动下一题，节奏一致
        else if (this.practicePrefs.autoNext && idx < quiz.attempt.total_count - 1)
          this.scheduleAutoNext(quiz, () => { if (this.quiz === quiz && this.quiz.idx === idx) this.move(1); }, 350);
      } else {
        this.saveExam(q).catch(() => {}); // 静默保存，失败保留待重试
        if (this.practicePrefs.autoNext && idx < quiz.attempt.total_count - 1)
          this.scheduleAutoNext(quiz, () => { if (this.quiz === quiz && this.quiz.idx === idx) this.move(1); }, 350);
      }
    },
    // 考试多选自动保存：点选即时落本地待保存（v1.9.39），网络请求防抖 400ms 合并连点，静默无提示
    scheduleExamAutoSave(quiz, q) {
      if (!quiz || quiz.kind !== 'exam' || !q) return;
      const entry = this.stageExamSave(quiz, q.id, { selected: [...q.selected], marked: !!q.marked },
        quiz.attempt.questions.indexOf(q));
      if (q._saveTimer) clearTimeout(q._saveTimer);
      q._saveTimer = setTimeout(() => {
        q._saveTimer = null;
        if (runtimeOf(quiz).closed || quiz.submittingExam || !q._draft) return;
        const snapshot = JSON.stringify(q.selected) + '|' + !!q.marked;
        (this.dispatchStagedSave(quiz, q.id)
          || this.enqueueExamSave(quiz, q.id, { selected: [...q.selected], marked: !!q.marked },
            quiz.attempt.questions.indexOf(q)))
          .then(() => {
            // 保存期间没再改动才清草稿标记；改过则新一轮防抖已排队，不误清
            if (entry && runtimeOf(quiz).localVersions[q.id] === entry.version &&
                !runtimeOf(quiz).stagedSaves[q.id] &&
                JSON.stringify(q.selected) + '|' + !!q.marked === snapshot) q._draft = false;
          })
          .catch(() => { q._draft = true; }); // 保存失败恢复草稿标记，交卷/重试不丢
      }, 400);
    },
    // 离开当前题时落盘多选草稿：考试立即保存（不等防抖）、练习判分（回看时看反馈），切题/跳题/离开/结束/交卷都走这里
    commitCurrent(quiz) {
      if (!quiz) return;
      const q = quiz.attempt.questions[quiz.idx];
      if (!q || !q._draft) return;
      if (q._saveTimer) { clearTimeout(q._saveTimer); q._saveTimer = null; }
      q._draft = false;
      if (quiz.kind === 'exam') {
        (this.dispatchStagedSave(quiz, q.id)
          || this.enqueueExamSave(quiz, q.id, { selected: [...q.selected], marked: !!q.marked }, quiz.idx))
          .catch(() => { q._draft = true; }); // 保存失败恢复草稿标记，交卷/重试不丢
      } else if (!this.isMemorize(quiz) && q.is_correct === null && q.selected.length) {
        this.submitAnswer(quiz, q, [...q.selected]); // 后台判分，不锁新题；失败进 practiceFailures 可重试
      }
    },
    // 自动下一题定时器登记到本场次运行时，离开场次统一清理不串场（v1.9.39）
    scheduleAutoNext(quiz, fn, ms) {
      const rt = runtimeOf(quiz);
      const id = setTimeout(() => { rt.autoNextTimers.delete(id); fn(); }, ms);
      rt.autoNextTimers.add(id);
      return id;
    },
    // 统一收尾（v1.9.39）：提交全部多选草稿、清倒计时与自动下一题定时器；
    // go/openQuiz/路由切换/登出/登录失效/报告全走这里，前进后退直达另一场次也不漏。
    // keepOpen 只提交草稿不关场次（退出登录请求前用，失败可留在原页重试，v1.9.48）
    closeQuiz(quiz, opts = {}) {
      if (!quiz) return;
      const rt = runtimeOf(quiz);
      if (opts.commit !== false) {
        const curIdx = quiz.idx;
        for (let i = 0; i < quiz.attempt.questions.length; i++) {
          const q = quiz.attempt.questions[i];
          if (q && q._draft) { quiz.idx = i; this.commitCurrent(quiz); }
        }
        quiz.idx = curIdx;
        // 已落本地但草稿标记已被清的条目也一并发出去，不留在 staged 里
        for (const qid of Object.keys(rt.stagedSaves)) this.dispatchStagedSave(quiz, qid);
      }
      if (!opts.keepOpen) {
        if (rt.timerId) clearInterval(rt.timerId);
        rt.timerId = null;
        for (const id of rt.autoNextTimers) clearTimeout(id);
        rt.autoNextTimers.clear();
        if (this.quiz === quiz) this.quiz = null;
      }
    },
    move(d) {
      // 练习多选两步下一题：未判分时第一次点下一题只判分、停留看反馈，判分后再点才切题；
      // 考试多选已自动保存，下一题直接切；判分中重复点不切题、不重复判分
      const q = this.curQ;
      if (d > 0 && this.quiz.kind === 'practice' && !this.isMemorize(this.quiz)
        && q && !q.invalid_snapshot && q.type === 'multiple' && q.is_correct === null && q.selected.length) {
        if (!q._grading) { q._draft = false; this.submitAnswer(this.quiz, q, [...q.selected]); }
        return;
      }
      this.jump(this.quiz.idx + d);
    },
    async jump(i) {
      const n = Math.max(0, Math.min(this.quiz.attempt.total_count - 1, i));
      if (window.innerWidth <= 768) this.showCard = false;
      if (n === this.quiz.idx) return;
      this.commitCurrent(this.quiz); // 上一题/下一题/答题卡跳题：先保存多选草稿再切页
      this.quizDir = n > this.quiz.idx ? 1 : -1;
      this.quiz.idx = n; this.syncRoute(); await this.ensureChunk(n);
    },
    submitCurrentAnswer() {
      // 模板入口与内部重试分离：点击事件对象绝不能当题目参数传进来（v1.4.0 回归）
      if (!this.quiz || !this.curQ) return Promise.resolve(false);
      return this.submitAnswer(this.quiz, this.curQ, [...this.curQ.selected]);
    },
    submitAnswer(quiz, q, selectedArg) {
      if (!quiz || !q || q._grading || q.is_correct !== null) return Promise.resolve(false);
      const selected = selectedArg ? [...selectedArg] : [...q.selected];
      if (!selected.length) { this.toast('请选择答案'); return Promise.resolve(false); }
      q._grading = true; quiz.submitting = true;
      const idx = quiz.attempt.questions.indexOf(q);
      const rt = runtimeOf(quiz);
      const promise = (async () => {
        try {
          const d = await this.api('practice_answer', 'POST', { attempt_question_id: q.id, selected }, {
            validate: x => typeof x.correct === 'boolean' && Array.isArray(x.answer)
              && Array.isArray(x.selected) && 'explanation' in x });
          // 以服务器实际保存的选项为准：首次判分响应丢失后重试，显示不与判分依据脱节
          const serverSelected = [...d.selected];
          if (d.already && JSON.stringify(serverSelected) !== JSON.stringify(selected))
            this.toast('该题已按服务器首次提交的答案判分，显示已与服务器同步');
          q.selected = serverSelected;
          q.is_correct = d.correct; q.answer = d.answer; q.explanation = d.explanation;
          delete rt.practiceFailures[q.id]; quiz.practiceFailed = Object.keys(rt.practiceFailures).length;
          this.syncStateAt(quiz, idx, q);
          if (this.quiz === quiz) { if (d.correct && !d.already && quiz.attempt.correct_now !== undefined) quiz.attempt.correct_now++; }
          // 多选判分后不自动切题：停留看反馈，用户再点下一题才切（两步下一题）
          // 单选/判断答对才自动下一题；答错停留看反馈，用户手动点下一题
          if (q.type !== 'multiple' && d.correct && this.practicePrefs.autoNext && idx === quiz.idx && idx < quiz.attempt.total_count - 1) {
            this.scheduleAutoNext(quiz, () => { if (this.quiz === quiz && this.quiz.idx === idx) this.move(1); }, 800);
          }
          return true;
        } catch (e) {
          rt.practiceFailures[q.id] = { q, selected, idx };
          if (q.type === 'multiple') q._draft = true; // 判分失败：回看后再切题自动重试，也可点重试提交
          quiz.practiceFailed = Object.keys(rt.practiceFailures).length;
          this.toast(e.message); return false;
        } finally { q._grading = false; quiz.submitting = Object.values(rt.practicePromises).some(p => p && p._pending); }
      })();
      promise._pending = true; promise.finally(() => { promise._pending = false; });
      rt.practicePromise = promise; rt.practicePromises[q.id] = promise;
      return promise;
    },
    async retryPracticeFailures(quiz) {
      // 显式传目标场次：等待期间切练习也不会去检查/结束新场次
      if (!quiz) return false;
      const rt = runtimeOf(quiz);
      for (const f of Object.values(rt.practiceFailures)) {
        if (f.q.is_correct === null) await this.submitAnswer(quiz, f.q, f.selected);
        else delete rt.practiceFailures[f.q.id];
      }
      quiz.practiceFailed = Object.keys(rt.practiceFailures).length;
      return quiz.practiceFailed === 0;
    },
    async finishPractice() {
      const quiz = this.quiz;
      if (!quiz || quiz.finishing) return;
      quiz.finishing = true;
      try {
        this.commitCurrent(quiz); // 当前多选草稿先判分，再等全部判分完成
        const rt = runtimeOf(quiz);
        await Promise.allSettled(Object.values(rt.practicePromises));
        if (Object.keys(rt.practiceFailures).length && !(await this.retryPracticeFailures(quiz))) {
          this.toast('有 ' + Object.keys(rt.practiceFailures).length + ' 道作答未保存成功，请重试后再结束练习'); return;
        }
        const d = await this.api('attempt_finish', 'POST', { attempt_id: quiz.attempt.id },
          { validate: x => !!x.attempt && Array.isArray(x.attempt.questions) });
        if (this.quiz === quiz) this.showReport(d.attempt, '练习完成', '/home', 'result');
        else this.toast('练习已结束');
      } catch (e) { this.toast(e.message); }
      finally { quiz.finishing = false; }
    },
    async toggleFav(qid) {
      try {
        const d = await this.api('favorite', 'POST', { question_id: qid });
        this.toast(d.fav ? '已收藏' : '已取消收藏');
        for (const list of [this.bank.questions, this.search.results, this.wrongItems, this.favItems])
          for (const q of list) if (q.id === qid) q.fav = d.fav;
        if (this.quiz) this.quiz.attempt.questions.forEach((q, i) => {
          if (q && q.question_id === qid) { q.fav = d.fav; if (this.quiz.favStates) this.quiz.favStates[i] = d.fav ? 'f' : '.'; }
        });
        return d.fav;
      } catch (e) { this.toast(e.message); }
    },
    toggleMark() {
      if (!this.curQ || this.quiz.submittingExam) return;
      const q = this.curQ; q.marked = !q.marked; this.syncState();
      if (q.type === 'multiple') { q._draft = true; this.scheduleExamAutoSave(this.quiz, q); return; } // 标记随多选自动保存一起落盘
      this.saveExam(q).catch(() => {});
    },
    syncSaveCounts(quiz) {
      const rt = runtimeOf(quiz);
      quiz.savePending = new Set([...Object.values(rt.pendingSaves), ...Object.values(rt.stagedSaves)].map(e => e.qid)).size;
      quiz.saveFailed = new Set(Object.values(rt.failedSaves).map(e => e.qid)).size;
      quiz.saveConflict = new Set(Object.values(rt.failedSaves).filter(e => e.conflict).map(e => e.qid)).size;
      if (!quiz.submittingExam) quiz.saveState = quiz.saveFailed ? 'failed' : quiz.savePending ? 'saving' : '';
    },
};
