// 核心方法：API 请求、通知、偏好/主题、登录注册安装、路由
const QL_METHODS_CORE = {
    csrfUserId() { return this.user?.id == null ? null : String(this.user.id); },
    async refreshCsrfForUser(expectedUserId, timeoutMs = 15000) {
      const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      const timer = ctrl ? setTimeout(() => ctrl.abort(), timeoutMs) : null;
      try {
        const r = await fetch((window.QL_BASE || '/') + 'api.php?action=me', ctrl ? { signal: ctrl.signal } : {});
        const d = await r.json();
        const actualId = d?.user?.id == null ? null : String(d.user.id);
        if (!r.ok || !d || !Object.prototype.hasOwnProperty.call(d, 'user') || this.csrfUserId() !== expectedUserId || actualId !== expectedUserId)
          throw new Error('登录状态已变化，请刷新页面后重试');
        if (typeof d.csrf_token !== 'string' || !d.csrf_token) throw new Error('安全校验失败，请刷新页面后重试');
        window.QL_CSRF = d.csrf_token;
        return d.csrf_token;
      } catch (e) {
        if (e.name === 'AbortError' || e.name === 'TypeError') throw new Error('网络连接失败，请重试');
        throw e;
      } finally { if (timer) clearTimeout(timer); }
    },
    async fetchJson(url, options = {}, timeoutMs = 15000, validate = null, csrfRetried = false, csrfToken = null) {
      const requestUserId = this.csrfUserId();
      // 超时覆盖响应头+响应体读取+解析全程；HTTP 200 但非 JSON/结构不对/ok=false 一律算失败
      // CSRF（v1.9.35）：公共请求层统一带 X-CSRF-Token（api/文件导入都经这里），
      // 响应带新 csrf_token 时同步更新（登录/注册/安装/改密码后服务端轮换）
      const headers = { ...(options.headers || {}) };
      if (window.QL_CSRF) headers['X-CSRF-Token'] = window.QL_CSRF;
      if (csrfToken !== null) headers['X-CSRF-Token'] = csrfToken; // 重试绑定刚校验身份的 Token
      const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      const timer = ctrl ? setTimeout(() => ctrl.abort(), timeoutMs) : null;
      try {
        const r = await fetch(url, ctrl ? { ...options, headers, signal: ctrl.signal } : { ...options, headers });
        const text = await r.text();
        let d;
        try { d = JSON.parse(text); }
        catch (e) { throw new Error('服务器响应异常，操作结果未确认'); }
        if (r.status === 503 && d && d.maintenance) {
          // 更新维护中：统一横幅提示一次，错误仍抛出让调用方停下当前操作
          showMaintenanceNotice();
          const err = new Error(QL_MAINTENANCE_MESSAGE); err.maintenance = true; throw err;
        }
        if (r.status === 403 && d && d.csrf && !csrfRetried) {
          // 仅当 me 仍属于原账号，才以刚确认的 Token 重试一次（v1.9.67）
          const token = await this.refreshCsrfForUser(requestUserId, timeoutMs);
          return this.fetchJson(url, options, timeoutMs, validate, true, token);
        }
        if (d && typeof d.csrf_token === 'string' && d.csrf_token) window.QL_CSRF = d.csrf_token;
        if (r.status === 401 && d && d.unauthenticated) {
          // 会话过期/未登录：统一清登录态回登录页（只处理一次），不弹提示；
          // 登录失败也是 401 但无 unauthenticated 标记，不受影响
          this.handleUnauthenticated();
          const err = new Error(''); err.unauthenticated = true; throw err;
        }
        if (!r.ok || !d || typeof d !== 'object' || Array.isArray(d) || d.ok === false || d.error)
          throw new Error((d && d.error) || '网络连接失败，请重试');
        if (validate && !validate(d)) throw new Error('服务器响应异常，操作结果未确认');
        return d;
      } catch (e) {
        if (e && (e.name === 'AbortError' || e.name === 'TypeError')) throw new Error('网络连接失败，请重试');
        throw e;
      } finally { if (timer) clearTimeout(timer); }
    },
    async api(action, method = 'GET', data = null, opts = {}) {
      return this.fetchJson((window.QL_BASE||'/') + 'api.php?action=' + action, {
        method, headers: { 'Content-Type': 'application/json' },
        body: data ? JSON.stringify(data) : null,
      }, opts.timeout || 15000, opts.validate || null);
    },
    handleUnauthenticated() {
      if (this._unauthHandled && !this.user) return; // 同一次过期多个请求只处理一次
      this._unauthHandled = true;
      if (this.quiz) this.closeQuiz(this.quiz); // 先收尾再清登录态：草稿按开考 owner 落本地，不写 guest 键
      this.user = null; this.report = null;
      this.configSheet = null; this.quizSheet = false; this.userMenu = false;
      this.closeAllDialogs(); // 先清队列再关当前，排队弹窗不弹到登录页上（v1.9.45）
      this.notifications = []; this.authView = 'login'; this.auth.password = '';
      try { localStorage.removeItem('ql-state'); } catch (e) {}
      try { history.replaceState({}, '', this.base); } catch (e) {}
    },
    // 异步查询最新请求校验（v1.9.40）：同 key 只接受最后一次发出的响应，旧响应不覆盖新数据
    latestSeq(key) { this._latestSeqs = this._latestSeqs || {}; return this._latestSeqs[key] = (this._latestSeqs[key] || 0) + 1; },
    isLatest(key, seq) { return !!this._latestSeqs && this._latestSeqs[key] === seq; },
    // 通用确认/输入弹窗（v1.9.44）：替代原生 confirm/prompt，复用 cfg-sheet 样式
    // 深浅色一致。Promise 化：askConfirm 返回 bool，askPrompt 返回字符串或 null（取消）。
    // 同一弹窗重复触发（连点）后续调用直接按取消返回，防重复提交；不同弹窗排队依次打开。
    askConfirm(message, opts = {}) {
      const title = opts.title || '请确认';
      // v1.9.85 标题与内容不重复：内容以标题开头时去掉重复段
      if (message && title && message.startsWith(title)) message = message.slice(title.length).replace(/^[：:，,。\s]+/, '');
      return this.openDialog({ kind: 'confirm', title, message,
        okText: opts.okText || '确定', cancelText: opts.cancelText || '取消',
        danger: !!opts.danger, tag: opts.tag || '' });
    },
    askPrompt(opts = {}) {
      return this.openDialog({ kind: 'prompt', title: opts.title || '请输入', message: opts.message || '',
        label: opts.label || '', placeholder: opts.placeholder || '', inputType: opts.inputType || 'text',
        okText: opts.okText || '确定', cancelText: opts.cancelText || '取消', tag: opts.tag || '',
        validate: opts.validate || null });
    },
    openDialog(spec) {
      const key = spec.kind + '|' + spec.title + '|' + (spec.message || '') + '|' + (spec.label || '');
      if (this.dialog && this._dialogKey === key)
        return Promise.resolve(spec.kind === 'prompt' ? null : false); // 连点去重：只认第一次
      return new Promise(resolve => {
        const item = { spec, key, resolve };
        if (this.dialog) { (this._dialogQueue = this._dialogQueue || []).push(item); return; }
        this.showDialog(item);
      });
    },
    showDialog(item) {
      this._dialogKey = item.key; this._dialogResolve = item.resolve; this._dialogValidate = item.spec.validate || null;
      this._dialogPrevFocus = typeof document !== 'undefined' ? document.activeElement : null;
      this.dialog = { kind: item.spec.kind, title: item.spec.title, message: item.spec.message || '',
        label: item.spec.label || '', placeholder: item.spec.placeholder || '',
        inputType: item.spec.inputType || 'text', okText: item.spec.okText, cancelText: item.spec.cancelText,
        danger: !!item.spec.danger, tag: item.spec.tag || '', value: '', showValue: false, error: '' };
      this.$nextTick(() => {
        if (typeof document === 'undefined') return;
        const el = document.querySelector(this.dialog && this.dialog.kind === 'prompt' ? '.ql-dialog-input' : '.ql-dialog-cancel');
        if (el) el.focus();
      });
    },
    resolveDialog(ok) {
      const d = this.dialog; if (!d) return;
      if (ok && d.kind === 'prompt' && this._dialogValidate) {
        const err = this._dialogValidate(d.value);
        if (err) { d.error = err; return; } // 校验不过留在弹窗内，不关闭
      }
      const resolve = this._dialogResolve;
      const value = d.kind === 'prompt' ? (ok ? d.value : null) : !!ok;
      this.dialog = null; this._dialogResolve = null; this._dialogValidate = null; this._dialogKey = '';
      if (this._dialogPrevFocus && this._dialogPrevFocus.focus) this._dialogPrevFocus.focus();
      this._dialogPrevFocus = null;
      if (resolve) resolve(value);
      const next = (this._dialogQueue || []).shift();
      if (next) this.showDialog(next);
    },
    cancelDialog() { this.resolveDialog(false); },
    cancelDialogByTag(tag) { if (this.dialog && this.dialog.tag === tag) this.cancelDialog(); },
    // 关闭全部弹窗（v1.9.45）：先清空队列并逐个按取消值 resolve（confirm→false、
    // prompt→null，await 的流程不悬挂），再关当前弹窗——resolveDialog 末尾 shift
    // 队列时已为空，不会把排队弹窗打开（登录失效时曾弹到登录页上）
    closeAllDialogs() {
      const queued = this._dialogQueue || []; this._dialogQueue = [];
      queued.forEach(item => item.resolve(item.spec.kind === 'prompt' ? null : false));
      this.cancelDialog();
    },
    icon(name) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>'; },
    // Ant Design Notification：右上角堆叠卡片（图标 + 标题 + 描述 + 关闭 + 自动消失）
    toast(m, type) {
      if (!m || m === QL_MAINTENANCE_MESSAGE || m === '未登录') return; // 维护走统一横幅、未登录回登录页，均不 toast
      if (!type) {
        if (/^(已|导入|试卷已|用户已|密码已)/.test(m)) type = 'success';
        else if (/失败|错误|不一致|不足|异常|不存在|无法|拒绝|被禁用|密码错误|账号/.test(m)) type = 'error';
        else if (/输入|填|先选|先|没有|时间到|超时|已结束|至少/.test(m)) type = 'warning';
        else type = 'info';
      }
      // Phase 2：antd 可用时走静态 message API（window.antd.message[type]，UMD 全局形态），
      // 缺失/抛错回落下方原通知堆叠；静态 API 不继承 ConfigProvider 主题/语言，仅文案与类型一致
      const msgApi = (typeof window !== 'undefined' && window.antd && window.antd.message) || null;
      if (msgApi && typeof msgApi[type] === 'function') {
        try { msgApi[type](String(m), 4.5); return; } catch (e) { /* 回落原 toast */ }
      }
      const titles = { success: '成功', info: '提示', warning: '警告', error: '错误' };
      const id = ++this.notifySeq;
      this.notifications.push({ id, type, title: titles[type] || '提示', desc: String(m) });
      setTimeout(() => this.closeNotify(id), 4500);
    },
    notifyIcon(t) { return this.icon(t === 'success' ? 'check' : t === 'warning' ? 'warn' : t === 'error' ? 'error' : 'info'); },
    closeNotify(id) { this.notifications = this.notifications.filter(n => n.id !== id); },
    practicePrefsKey() { return 'ql-practice-prefs-' + (this.user ? (this.user.id || this.user.username) : 'guest'); },
    loadPracticePrefs() {
      try {
        const p = JSON.parse(localStorage.getItem(this.practicePrefsKey()) || 'null');
        // 自动下一题默认开（练习/考试统一）：只有明确关过才关，旧自动提交偏好不再使用
        this.practicePrefs = { autoNext: !(p && p.autoNext === false),
          shuffleOptions: p && typeof p.shuffleOptions === 'boolean' ? p.shuffleOptions : null };
      } catch (e) { this.practicePrefs = { autoNext: true, shuffleOptions: null }; }
    },
    homeSubjectKey() { return 'ql-home-subject-' + (this.user ? (this.user.id || this.user.username) : 'guest'); },
    loadHomeSubject() {
      // 首页记住上次选的科目：按用户存本机，刷新/重进/重新登录都恢复；科目不存在时在加载科目后回全部
      try { const v = localStorage.getItem(this.homeSubjectKey()); this.homeSubject = v === null ? '' : v; } catch (e) {}
    },
    saveHomeSubject() { try { localStorage.setItem(this.homeSubjectKey(), String(this.homeSubject ?? '')); } catch (e) {} },
    validateHomeSubject() {
      // 首页不再有「全部科目」：记住的科目有效就用它，否则默认第一个科目
      if (this.subjects.length && !this.subjects.some(x => x.id == this.homeSubject)) {
        this.homeSubject = this.subjects[0].id; this.saveHomeSubject();
      }
    },
    togglePracticePref(k) {
      this.practicePrefs[k] = !this.practicePrefs[k];
      try { localStorage.setItem(this.practicePrefsKey(), JSON.stringify(this.practicePrefs)); } catch (e) {}
    },
    toggleShufflePref() {
      // 从当前生效值翻转并存为个人偏好；之后新练习/考试按此创建（开考时快照）
      this.practicePrefs.shuffleOptions = !this.effectiveShuffle;
      try { localStorage.setItem(this.practicePrefsKey(), JSON.stringify(this.practicePrefs)); } catch (e) {}
      this.toast(this.practicePrefs.shuffleOptions ? '选项乱序已开，下一场生效' : '选项乱序已关，下一场按原顺序');
    },
    applyTheme() {
      const t = this.themeMode === 'system' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : this.themeMode;
      document.documentElement.dataset.theme = t; document.documentElement.dataset.themeMode = this.themeMode; this.theme = t;
    },
    setThemeMode(mode) {
      this.themeMode = ['system', 'light', 'dark'].includes(mode) ? mode : 'system';
      this.themeMenu = false;
      try { localStorage.setItem('ql-theme', this.themeMode); } catch (e) {}
      this.applyTheme();
    },
    toggleTheme() { this.setThemeMode(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark'); },
    async logout() {
      const quiz = this.quiz;
      this.userMenu = false;
      // 先提交多选草稿但保留场次/计时器：退出失败时仍停留在原页、登录态不变，可直接重试
      if (quiz) this.closeQuiz(quiz, { keepOpen: true });
      try {
        await this.api('logout', 'POST', {});
        if (quiz) this.closeQuiz(quiz, { commit: false });
        try { localStorage.removeItem('ql-state'); } catch (e) {}
        location.href = this.base;
      } catch (e) {
        // 服务端已明确会话失效时 fetchJson 已统一回登录页；其余失败不清本地登录态
        if (!e || !e.unauthenticated) this.toast('退出登录失败，请重试');
      }
    },
    async doLogin() {
      if (this.authLoading) return; this.authLoading = true;
      try { this.user = (await this.api('login', 'POST', { username: this.auth.username, password: this.auth.password })).user; this.loadPracticePrefs(); this.loadHomeSubject(); await this.restoreRoute(); }
      catch (e) { this.toast(e.message); }
      finally { this.authLoading = false; }
    },
    async doRegister() {
      if (this.auth.password !== this.auth.password2) return this.toast('两次密码不一致');
      if (this.authLoading) return; this.authLoading = true;
      try { this.user = (await this.api('register', 'POST', { username: this.auth.username, password: this.auth.password })).user; this.loadPracticePrefs(); this.loadHomeSubject(); this.go('home'); }
      catch (e) { this.toast(e.message); }
      finally { this.authLoading = false; }
    },
    async doInstall() {
      if (this.auth.password !== this.auth.password2) return this.toast('两次密码不一致');
      if (this.authLoading) return; this.authLoading = true;
      try {
        const d = await this.api('install', 'POST', {
          username: this.auth.username, password: this.auth.password,
          site_name: this.auth.site_name, registration_open: this.auth.registration_open,
        });
        this.user = d.user; this.loadPracticePrefs(); this.loadHomeSubject(); this.site.installed = true; this.site.site_name = this.auth.site_name || 'QuizLab';
        this.go('home');
      } catch (e) { this.toast(e.message); }
      finally { this.authLoading = false; }
    },
    // ---- History 路由：/home /practice /exam /bank /wrong /stats /settings /admin /search /quiz/:attemptId/:index ----
    filterQuery() {
      const q = new URLSearchParams();
      const put = (k, v) => { if (v !== '' && v != null) q.set(k, v); };
      if (this.view === 'bank' && this.bank.view === 'questions') {
        put('keyword', this.bank.qKeyword); put('type', this.bank.qType); put('chapter_id', this.bank.qChapter); put('difficulty', this.bank.qDifficulty);
      } else if (this.view === 'search') {
        put('keyword', this.search.keyword); put('subject_id', this.search.subject_id);
        put('chapter_id', this.search.chapter_id); put('type', this.search.type);
      } else if (this.view === 'wrong' || this.view === 'favorites') {
        const f = this.view === 'wrong' ? this.wrongFilter : this.favFilter;
        put('keyword', f.keyword); put('subject_id', f.subject_id); put('chapter_id', f.chapter_id); put('type', f.type);
      }
      const str = q.toString();
      return str ? '?' + str : '';
    },
    routePath() {
      if (this.quiz) return `/quiz/${this.quiz.attempt.id}/${this.quiz.idx}`;
      const bankBase = this.adminArea && this.isAdmin ? '/admin/bank' : '/bank';
      if (this.view === 'bank' && this.bank.view !== 'list' && this.bank.currentId)
        return `${bankBase}/${this.bank.currentId}/${['import','new'].includes(this.bank.view) ? this.bank.view : 'questions'}` + this.filterQuery();
      if (this.view === 'bank') return bankBase;
      if (this.view === 'admin') return { dashboard: '/admin', records: '/admin/records',
        oplogs: '/admin/logs/operations', loginlogs: '/admin/logs/logins' }[this.adminSection]
        || '/admin/site/' + this.adminSection;
      return '/' + this.view + this.filterQuery();
    },
    persist() {
      try {
        localStorage.setItem('ql-state', JSON.stringify({
          path: this.routePath(), view: this.view, homeSubject: this.homeSubject,
          quiz: this.quiz ? { kind: this.quiz.kind, attempt_id: this.quiz.attempt.id, idx: this.quiz.idx } : null,
        }));
      } catch (e) {}
    },
    syncRoute(replace = false) {
      const url = this.base.replace(/\/$/, '') + this.routePath();
      if (location.pathname + location.search !== url) history[replace ? 'replaceState' : 'pushState']({}, '', url);
      this.persist();
    },
    parseRoute(path) {
      // 解析完整 path+query：默认取 location.pathname+search，缓存路径/hash 路由自带
      // 的 ?keyword=…&type=… 等筛选参数也一并解析，不再只认当前地址栏的 search
      let raw = path || (location.pathname + location.search);
      if (raw.startsWith('#/')) raw = raw.slice(1);
      else if (/^https?:\/\//i.test(raw)) { try { const u = new URL(raw); raw = u.pathname + u.search + u.hash; } catch (e) {} }
      const qAt = raw.indexOf('?');
      let pth = (qAt >= 0 ? raw.slice(0, qAt) : raw).split('#')[0];
      const qs = qAt >= 0 ? raw.slice(qAt + 1).split('#')[0] : '';
      const b = this.base.replace(/\/$/, '');
      if (b && pth.startsWith(b)) pth = pth.slice(b.length);
      if ((!pth || pth === '/') && raw.includes('#/')) {
        const h = raw.slice(raw.indexOf('#') + 1);
        return this.parseRoute(h.includes('?') || !qs ? h : h + '?' + qs);
      }
      if ((!pth || pth === '/') && !path && location.hash.startsWith('#/')) {
        // hash 兜底：hash 自带 query 时用 hash 的，没有则保留地址栏 search 的筛选
        const h = location.hash.slice(1);
        return this.parseRoute(h.includes('?') || !location.search ? h : h + location.search);
      }
      const seg = pth.split('/').filter(Boolean);
      const query = Object.fromEntries(new URLSearchParams(qs));
      if (!seg.length) return null;
      if (seg[0] === 'quiz' && /^\d+$/.test(seg[1] || ''))
        return { quiz: true, attempt_id: +seg[1], idx: Math.max(0, parseInt(seg[2]) || 0) };
      // 后台路由（v1.9.33）：/admin、/admin/bank[/:id/questions|import|new]、/admin/site/:section
      if (seg[0] === 'admin') {
        if (seg[1] === 'bank' && /^\d+$/.test(seg[2] || '') && ['questions', 'import', 'new'].includes(seg[3]))
          return { view: 'bank', bankId: +seg[2], bankView: seg[3], admin: true, query };
        if (seg[1] === 'bank' && !seg[2]) return { view: 'bank', admin: true, query }; // /admin/bank 刷新直达题库列表（v1.9.40）
        if (seg[1] === 'site') return { view: 'admin', adminSection: ['users', 'site', 'update'].includes(seg[2]) ? seg[2] : 'users', admin: true, query };
        if (seg[1] === 'records') return { view: 'admin', adminSection: 'records', admin: true, query };
        if (seg[1] === 'logs' && seg[2] === 'operations') return { view: 'admin', adminSection: 'oplogs', admin: true, query };
        if (seg[1] === 'logs' && seg[2] === 'logins') return { view: 'admin', adminSection: 'loginlogs', admin: true, query };
        return { view: 'admin', adminSection: 'dashboard', admin: true, query };
      }
      // 前台题库地址（v1.9.58）：/bank 与 /bank/:id/questions 管理员也留前台只读；
      // 导入/新增是管理动作，旧地址按后台入口处理（普通用户被拦截回首页）
      if (seg[0] === 'bank' && /^\d+$/.test(seg[1] || '') && ['questions', 'import', 'new'].includes(seg[2]))
        return { view: 'bank', bankId: +seg[1], bankView: seg[2], admin: seg[2] !== 'questions', query };
      if (['home', 'practice', 'exam', 'bank', 'wrong', 'favorites', 'stats', 'settings', 'search', 'records'].includes(seg[0]))
        return { view: seg[0], query };
      return null;
    },
    async restoreRoute() {
      let route = this.parseRoute();
      if (!route) {
        try {
          const st = JSON.parse(localStorage.getItem('ql-state') || 'null');
          if (st) { route = this.parseRoute(st.path); }
        } catch (e) {}
      }
      if (route) await this.applyRoute(route);
      else this.go('home', { replace: true });
    },
    async applyRoute(route) {
      if (route.quiz) {
        if (this.quiz && this.quiz.attempt.id === route.attempt_id) {
          if (Math.min(this.quiz.attempt.total_count - 1, route.idx) !== this.quiz.idx) this.commitCurrent(this.quiz);
          const targetIdx = Math.min(this.quiz.attempt.total_count - 1, route.idx);
          this.quizDir = targetIdx >= this.quiz.idx ? 1 : -1;
          this.quiz.idx = targetIdx;
          this.ensureChunk(this.quiz.idx);
          this.persist(); return;
        }
        try {
          const pending = this.readPendingSaves(route.attempt_id);
          const d = await this.api('attempt_resume&attempt_id=' + route.attempt_id
            + (pending.length ? '&pending_question_ids=' + pending.map(e => e.qid).join(',') : ''));
          if (!d.attempt) {
            await this.handleClosedPending(route.attempt_id, d.expired);
            this.toast(d.expired ? '考试已超时，已自动交卷' : '上次练习已结束');
            if (this.quiz) this.closeQuiz(this.quiz);
            this.go('home', { replace: true }); return;
          }
          this.openQuiz(d.attempt, d.attempt.kind, route.idx, { push: false });
        } catch (e) { this.toast(e.message); this.go('home', { replace: true }); }
        return;
      }
      // 普通用户访问后台拦截回首页；前台题库地址不迁后台（v1.9.58）
      if (route.admin && !this.isAdmin) { this.adminArea = false; this.go('home', { replace: true }); return; }
      this.adminArea = !!this.isAdmin && !!route.admin;
      if (route.view === 'admin' && route.adminSection) this.adminSection = route.adminSection;
      const q = route.query || {};
      const type = ['single', 'multiple', 'boolean'].includes(q.type) ? q.type : '';
      if (route.view === 'bank' && route.bankId) {
        this.view = 'bank'; this.report = null; if (this.quiz) this.closeQuiz(this.quiz);
        this.bank.qKeyword = q.keyword || ''; this.bank.qType = type; this.bank.qChapter = q.chapter_id || ''; this.bank.qDifficulty = /^[1-5]$/.test(q.difficulty || '') ? q.difficulty : '';
        await this.loadSubjects();
        await this.openBank(route.bankId, route.bankView, { push: false });
        return;
      }
      if (route.view === 'search') Object.assign(this.search, { keyword: q.keyword || '', subject_id: q.subject_id || '', chapter_id: q.chapter_id || '', type });
      if (route.view === 'wrong') Object.assign(this.wrongFilter, { keyword: q.keyword || '', subject_id: q.subject_id || '', chapter_id: q.chapter_id || '', type });
      if (route.view === 'favorites') Object.assign(this.favFilter, { keyword: q.keyword || '', subject_id: q.subject_id || '', chapter_id: q.chapter_id || '', type });
      await this.go(route.view, { push: false, area: this.adminArea ? 'admin' : 'front' });
    },
};
