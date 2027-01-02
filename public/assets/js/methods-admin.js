// 管理方法：个人设置、站点管理、用户管理、站内更新
const QL_METHODS_ADMIN = {
    fmtTimeShort(ts) { const d = new Date(ts * 1000), p = n => String(n).padStart(2, '0'); return p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()); },
    async viewSettings() { this.profile.nickname = (this.user && this.user.nickname) || ''; this.settings = await this.api('settings'); if (this.settings.site_name) this.site.site_name = this.settings.site_name; },
    async saveProfile() {
      if (this.profile.saving) return;
      this.profile.saving = true;
      try {
        const d = await this.api('profile_update', 'POST', { nickname: this.profile.nickname.trim() });
        this.user = d.user; this.profile.nickname = d.user.nickname || ''; this.toast('已保存');
      } catch (e) { this.toast(e.message); }
      finally { this.profile.saving = false; }
    },
    async onAvatarChange(e) {
      const f = e.target.files && e.target.files[0]; e.target.value = '';
      if (!f || this.profile.avatarUploading) return;
      if (!/^image\/(png|jpeg|webp|gif)$/.test(f.type)) return this.toast('只支持 PNG、JPG、WebP、GIF 图片');
      if (f.size > 2 * 1024 * 1024) return this.toast('头像图片不超过 2MB');
      this.profile.avatarUploading = true;
      try {
        const fd = new FormData(); fd.append('file', f);
        const d = await this.fetchJson((window.QL_BASE || '/') + 'api.php?action=avatar_upload', { method: 'POST', body: fd }, 30000);
        this.user = d.user; this.toast('头像已更新');
      } catch (err) { this.toast(err.message); }
      finally { this.profile.avatarUploading = false; }
    },
    async removeAvatar() {
      if (this.profile.avatarUploading) return;
      this.profile.avatarUploading = true;
      try { this.user = (await this.api('avatar_delete', 'POST', {})).user; this.toast('头像已移除'); }
      catch (e) { this.toast(e.message); }
      finally { this.profile.avatarUploading = false; }
    },
    async saveSettings() {
      await this.api('settings', 'POST', {
        site_name: this.settings.site_name,
        registration_open: this.settings.registration_open === '1' || this.settings.registration_open === true ? '1' : '0',
        multi_strategy: this.settings.multi_strategy, multi_fixed_score: this.settings.multi_fixed_score,
        shuffle_options: this.settings.shuffle_options === '1' || this.settings.shuffle_options === true ? '1' : '0',
        footer_copyright: this.settings.footer_copyright || '', footer_icp: this.settings.footer_icp || '',
        announcement_enabled: this.settings.announcement_enabled === '1' || this.settings.announcement_enabled === true ? '1' : '0', announcement_text: this.settings.announcement_text || '', brand_title: this.settings.brand_title || 'QuizLab',
      });
      // 站点名立刻同步到顶栏与浏览器标题，不用刷新
      this.site.site_name = (this.settings.site_name || '').trim() || 'QuizLab';
      this.site.shuffle_options = this.settings.shuffle_options === '1' || this.settings.shuffle_options === true;
      this.site.footer_copyright = (this.settings.footer_copyright || '').trim();
      this.site.footer_icp = (this.settings.footer_icp || '').trim();
      this.settings.footer_copyright = this.site.footer_copyright;
      this.settings.footer_icp = this.site.footer_icp;
      this.site.announcement_enabled = this.settings.announcement_enabled === '1' || this.settings.announcement_enabled === true;
      this.site.announcement_text = (this.settings.announcement_text || '').trim();
      this.settings.announcement_enabled = this.site.announcement_enabled ? '1' : '0';
      this.settings.announcement_text = this.site.announcement_text;
      this.settings.site_name = this.site.site_name;
      this.site.brand_title = (this.settings.brand_title || '').trim() || 'QuizLab'; this.settings.brand_title = this.site.brand_title;
      this.toast('已保存');
    },
    async changePw() {
      try {
        await this.api('change_password', 'POST', { old: this.pw.old, new: this.pw.new });
        this.pw = { old: '', new: '' }; this.toast('密码已修改');
      } catch (e) { this.toast(e.message); }
    },
    // 站点管理子菜单（v1.9.4）：点子项直达对应子页；go() 会顺手关手机头像菜单
    goAdmin(section) {
      this.adminSection = ['dashboard', 'records', 'oplogs', 'loginlogs', 'users', 'sessions', 'site', 'update'].includes(section) ? section : 'dashboard';
      this.adminMenuOpen = true; this.adminArea = true;
      this.go('admin', { area: 'admin' });
    },
    async viewAdmin() {
      if (!this.isAdmin) return;
      if (this.adminSection === 'dashboard') { this.adminDash = await this.api('admin_dashboard'); this.checkUpdate(false); return; }
      if (this.adminSection === 'records') { await Promise.all([this.loadSubjects(), this.loadAdminRecords()]); return; }
      if (this.adminSection === 'oplogs') { await this.loadOpLogs(); return; }
      if (this.adminSection === 'loginlogs') { await this.loadLoginLogs(); return; }
      if (this.adminSection === 'sessions') { await Promise.all([this.loadAdminSessions(), this.loadPapers(), this.loadSubjects()]); return; }
      const [d, s] = await Promise.all([this.api('users'), this.api('settings')]);
      // _origRole 为角色原始快照，判断该行是否改动（v1.9.5）
      this.adminUsers = d.users.map(u => ({ ...u, _origRole: u.role }));
      this.settings = s;
      if (s.site_name) this.site.site_name = s.site_name;
      this.site.footer_copyright = s.footer_copyright || '';
      this.site.footer_icp = s.footer_icp || '';
      this.site.announcement_enabled = s.announcement_enabled === '1';
      this.site.announcement_text = s.announcement_text || '';
      this.site.brand_title = s.brand_title || 'QuizLab';
      if (this.adminSection === 'update') this.checkUpdate(false);
    },
    // 关闭记录详情弹窗并作废在途详情请求（筛选/翻页/删除后旧详情不再弹出，v1.9.42）
    closeAdminRecordDetail() {
      this.latestSeq('adminRecordDetail');
      this.adminRecordDetail = null; this.adminRecordDetailLoadingId = null; this.adminRecordDetailLimit = 100;
    },
    async loadAdminRecords(page = this.tablePage.adminRecords, _seq) {
      if (!_seq) this.closeAdminRecordDetail(); // 筛选/翻页清旧详情；越界重拉沿用序号不清
      const seq = _seq || this.latestSeq('adminRecords');
      const f = this.adminRecordFilter, q = new URLSearchParams();
      for (const k of ['keyword', 'kind', 'status', 'subject_id']) if (f[k]) q.set(k, f[k]);
      q.set('page', page); q.set('page_size', this.tablePageSize);
      const d = await this.api('admin_records&' + q.toString());
      if (!this.isLatest('adminRecords', seq)) return;
      // 删掉末页最后一条等情形页码越界：回最后一页重拉，不停在空页
      if (d.total > 0 && page > this.pageCount(d.total)) return this.loadAdminRecords(this.pageCount(d.total), seq);
      this.adminRecords = d.items; this.adminRecordTotal = d.total;
      this.tableTotal.adminRecords = d.total; this.tablePage.adminRecords = d.page; this.tableJump.adminRecords = d.page;
    },
    async viewAdminRecord(r) {
      if (this.adminRecordDetailLoadingId !== null) return;
      const seq = this.latestSeq('adminRecordDetail');
      this.adminRecordDetailLoadingId = r.id;
      try {
        const d = await this.api('admin_record_detail&id=' + r.id);
        if (this.isLatest('adminRecordDetail', seq)) { this.adminRecordDetailLimit = 100; this.adminRecordDetail = d.attempt; }
      } catch (e) { if (this.isLatest('adminRecordDetail', seq)) this.toast(e.message); }
      finally { if (this.isLatest('adminRecordDetail', seq) && this.adminRecordDetailLoadingId === r.id) this.adminRecordDetailLoadingId = null; }
    },
    async delAdminRecord(r) {
      if (!(await this.askConfirm('删除 ' + r.username + ' 的这条学习记录？本场成绩与作答进度会一并删除，此操作不可恢复。\n累计答题、错题本与掌握度不受影响，不会重新计算。',
        { title: '删除学习记录', okText: '删除', danger: true }))) return;
      try { await this.api('admin_record_delete', 'POST', { attempt_id: r.id }); this.toast('已删除'); this.closeAdminRecordDetail();
        this.loadAdminRecords(this.adminRecords.length === 1 && this.tablePage.adminRecords > 1 ? this.tablePage.adminRecords - 1 : this.tablePage.adminRecords); }
      catch (e) { this.toast(e.message); }
    },
    async loadOpLogs(page = this.tablePage.opLogs, _seq) {
      const seq = _seq || this.latestSeq('opLogs');
      const q = new URLSearchParams({ page, page_size: this.tablePageSize });
      if (this.opLogKeyword.trim()) q.set('keyword', this.opLogKeyword.trim());
      const d = await this.api('operation_logs&' + q.toString());
      if (!this.isLatest('opLogs', seq)) return;
      if (d.total > 0 && page > this.pageCount(d.total)) return this.loadOpLogs(this.pageCount(d.total), seq);
      this.opLogs = d.items; this.opLogTotal = d.total;
      this.tableTotal.opLogs = d.total; this.tablePage.opLogs = d.page; this.tableJump.opLogs = d.page;
    },
    async loadLoginLogs(page = this.tablePage.loginLogs, _seq) {
      const seq = _seq || this.latestSeq('loginLogs');
      const f = this.loginLogFilter, q = new URLSearchParams({ page, page_size: this.tablePageSize });
      if (f.keyword.trim()) q.set('keyword', f.keyword.trim());
      if (f.success !== '') q.set('success', f.success);
      const d = await this.api('login_logs&' + q.toString());
      if (!this.isLatest('loginLogs', seq)) return;
      if (d.total > 0 && page > this.pageCount(d.total)) return this.loadLoginLogs(this.pageCount(d.total), seq);
      this.loginLogs = d.items; this.loginLogTotal = d.total; this.loginFail24h = d.fail_24h || 0;
      this.tableTotal.loginLogs = d.total; this.tablePage.loginLogs = d.page; this.tableJump.loginLogs = d.page;
    },
    openCreateUser() { this.newUser = { username: '', password: '', role: 'user' }; this.createUserOpen = true; },
    async createUser() {
      try {
        await this.api('users', 'POST', { ...this.newUser });
        this.newUser = { username: '', password: '', role: 'user' };
        this.createUserOpen = false;
        this.toast('已创建'); this.viewAdmin();
      } catch (e) { this.toast(e.message); } // 失败留在弹窗内，表单不清空
    },
    async saveUser(u) {
      try { await this.api('users_update', 'POST', { id: u.id, role: u.role, status: +u.status }); u._origRole = u.role; this.toast('已保存'); this.viewAdmin(); }
      catch (e) { this.toast(e.message); this.viewAdmin(); }
    },
    async toggleUser(u) {
      try {
        await this.api('users_update', 'POST', { id: u.id, role: u.role, status: +u.status ? 0 : 1 });
        this.toast(+u.status ? '已禁用' : '已启用'); this.editUserOpen = false; this.viewAdmin();
      } catch (e) { this.toast(e.message); }
    },
    // 最后一个启用中的管理员（v1.9.84 编辑弹窗禁用态提示；后端 users_update/删除仍是最终保护）
    isLastEnabledAdmin(u) {
      return !!u && (u._origRole || u.role) === 'admin' && +((u._origStatus ?? u.status)) === 1
        && this.adminUsers.filter(x => x.role === 'admin' && +x.status).length <= 1;
    },
    async resetUserPw(u) {
      const pw = await this.askPrompt({ title: '重置密码', label: '为 ' + u.username + ' 输入新密码（至少 6 个字符，最多 72 字节）',
        placeholder: '输入新密码', inputType: 'password',
        validate: v => [...v].length < 6 ? '密码至少 6 位' : new TextEncoder().encode(v).length > 72 ? '密码不得超过 72 字节' : '' });
      if (!pw) return;
      try {
        await this.api('users_update', 'POST', { id: u.id, role: u.role, status: +u.status, new_password: pw });
        this.toast('密码已重置');
      } catch (e) { this.toast(e.message); }
    },
    // ---- 站内更新：上传 zip 更新包，XHR 报上传进度，服务端校验/备份/覆盖/回滚 ----
    pickUpdFile(f) {
      if (!f) return;
      if (!/\.zip$/i.test(f.name)) return this.toast('只支持 .zip 更新包');
      const maxMb = this.settings.update_max_mb || 20;
      if (f.size > maxMb * 1048576) return this.toast('更新包超过 ' + maxMb + 'MB 上限');
      updFileRaw = f; this.upd.file = { name: f.name, size: f.size };
      this.upd.result = null; this.upd.error = ''; this.upd.phase = ''; this.upd.progress = 0;
    },
    onUpdFileChange(e) { this.pickUpdFile(e.target.files[0]); },
    onUpdDrop(e) { this.upd.drag = false; this.pickUpdFile(e.dataTransfer.files[0]); },
    clearUpdFile() {
      updFileRaw = null; this.upd.file = null; this.upd.result = null; this.upd.error = '';
      document.querySelectorAll('.upd-file-input').forEach(el => { el.value = ''; });
    },
    async applyUpdate(csrfRetried = false, confirmedFile = null, confirmedUserId = null, csrfToken = null) {
      csrfRetried = csrfRetried === true; // 模板误传事件对象时不跳过确认（v1.9.44 截图验收发现）
      const f = csrfRetried ? confirmedFile : updFileRaw;
      const owner = csrfRetried ? confirmedUserId : this.csrfUserId();
      if (!f || updFileRaw !== f || this.upd.phase || (csrfRetried && !csrfToken)) return;
      if (!csrfRetried && !(await this.askConfirm('用「' + f.name + '」（' + this.fmtSize(f.size) + '）更新系统？\n请确认更新包来自可信来源、文件名与目标版本无误（更新包未做签名验证，服务端会校验包内文件哈希）。\n更新前会自动备份当前代码，数据库不动；失败自动回滚，更新期间站点短暂维护。',
        { title: '系统更新', okText: '确定更新' }))) return;
      if (updFileRaw !== f || this.upd.phase || this.csrfUserId() !== owner) return; // 文件/登录态变化不发送
      const fd = new FormData(); fd.append('file', f);
      const xhr = new XMLHttpRequest();
      this.upd.phase = 'uploading'; this.upd.progress = 0; this.upd.result = null; this.upd.error = '';
      xhr.open('POST', (window.QL_BASE || '/') + 'api.php?action=update_package');
      if (csrfToken !== null) xhr.setRequestHeader('X-CSRF-Token', csrfToken);
      else if (window.QL_CSRF) xhr.setRequestHeader('X-CSRF-Token', window.QL_CSRF); // CSRF（v1.9.35）
      xhr.timeout = 120000;
      xhr.upload.onprogress = e => {
        if (e.lengthComputable) this.upd.progress = Math.round(e.loaded / e.total * 100);
        if (this.upd.progress >= 100) this.upd.phase = 'installing';
      };
      xhr.onload = async () => {
        this.upd.phase = '';
        let d = null; try { d = JSON.parse(xhr.responseText); } catch (e) {}
        if (xhr.status === 403 && d && d.csrf && !csrfRetried) {
          // 重新校验同一账号，只重试用户已确认的原文件；换包或已启动新上传不重试
          try {
            const token = await this.refreshCsrfForUser(owner);
            if (updFileRaw === f && !this.upd.phase) await this.applyUpdate(true, f, owner, token);
          } catch (e) {
            if (updFileRaw === f && !this.upd.phase) { this.upd.error = e.message; this.toast(e.message); }
          }
          return;
        }
        if (d && d.csrf_token) window.QL_CSRF = d.csrf_token;
        if (xhr.status >= 200 && xhr.status < 300 && d && d.ok) {
          this.upd.result = d; this.settings.version = d.to_version;
          this.toast('更新成功，请刷新页面', 'success');
        } else {
          this.upd.error = (d && d.error) || ('更新失败（HTTP ' + xhr.status + '）');
          this.toast(this.upd.error);
        }
      };
      xhr.onerror = () => { this.upd.phase = ''; this.upd.error = '网络连接失败，更新结果未确认，请刷新后查看版本'; this.toast(this.upd.error); };
      xhr.ontimeout = () => { this.upd.phase = ''; this.upd.error = '更新超时，请刷新后查看版本'; this.toast(this.upd.error); };
      xhr.send(fd);
    },
    reloadAfterUpdate() { location.reload(); },
    // GitHub 版本检测（v1.9.77）：进后台懒检测（服务端缓存 6 小时），失败静默不打扰
    async checkUpdate(force) {
      if (this.upd.checking) return;
      this.upd.checking = true;
      try { this.upd.check = await this.api('update_check', 'POST', { force: !!force }, { timeout: 20000 }); }
      catch (e) { if (force) this.toast(e.message); }
      finally { this.upd.checking = false; }
    },
    async dismissUpdate() {
      if (!this.upd.check || !this.upd.check.version) return;
      try {
        await this.api('update_check_settings', 'POST', { dismissed_version: this.upd.check.version });
        this.upd.check.dismissed_version = this.upd.check.version;
      } catch (e) { this.toast(e.message); }
    },
    updateCheckEnabled() {
      if (this.upd.check && typeof this.upd.check.enabled === 'boolean') return this.upd.check.enabled;
      return this.settings.update_check_enabled !== '0';
    },
    async toggleUpdateCheck() {
      const on = !this.updateCheckEnabled();
      try {
        const d = await this.api('update_check_settings', 'POST', { enabled: on });
        this.settings.update_check_enabled = d.enabled ? '1' : '0';
        if (this.upd.check) this.upd.check.enabled = d.enabled;
        if (on) this.checkUpdate(true);
      } catch (e) { this.toast(e.message); }
    },
    async applyGithubUpdate() {
      const c = this.upd.check;
      if (!c || !c.has_update || this.upd.ghPhase || this.upd.phase) return;
      if (!(await this.askConfirm('从 GitHub 下载 v' + c.version + '（' + this.fmtSize(c.asset_size) + '）并更新系统？\n服务端会校验包哈希，更新前自动备份当前代码，数据库不动；失败自动回滚，更新期间站点短暂维护。',
        { title: '一键更新', okText: '确定更新' }))) return;
      this.upd.ghPhase = 'installing'; this.upd.result = null; this.upd.error = '';
      try {
        const d = await this.api('update_from_github', 'POST',
          { version: c.version, digest: c.asset_digest || '' }, { timeout: 180000 });
        if (d.to_version !== c.version) throw new Error('安装版本与确认版本不一致（v' + d.to_version + '），请刷新核对');
        this.upd.result = d; this.settings.version = d.to_version;
        if (this.upd.check) { this.upd.check.has_update = false; this.upd.check.current_version = d.to_version; }
        this.toast('更新成功，请刷新页面', 'success');
      } catch (e) {
        this.upd.error = e.message; this.toast(e.message);
      } finally { this.upd.ghPhase = ''; }
    },
    openEditUser(u) { this.editUser = { id: u.id, username: u.username, nickname: u.nickname || '', avatar_url: u.avatar_url || '', role: u.role, status: +u.status, _origRole: u.role, _origStatus: +u.status }; this.editUserOpen = true; },
    async saveEditUser() {
      if (!this.editUser || this.editUserSaving) return;
      this.editUserSaving = true;
      try { await this.api('users_update', 'POST', { id: this.editUser.id, role: this.editUser.role, status: this.editUser.status, nickname: this.editUser.nickname.trim() });
        this.toast('已保存'); this.editUserOpen = false; this.viewAdmin(); if (this.editUser.id === this.user.id) this.user.nickname = this.editUser.nickname.trim(); }
      catch (e) { this.toast(e.message); } finally { this.editUserSaving = false; }
    },
    async onAdminAvatarChange(e) {
      const f = e.target.files && e.target.files[0]; e.target.value = '';
      if (!f || !this.editUser || this.editUserSaving) return;
      if (!/^image\/(png|jpeg|webp|gif)$/.test(f.type)) return this.toast('只支持 PNG、JPG、WebP、GIF 图片');
      if (f.size > 2 * 1024 * 1024) return this.toast('头像图片不超过 2MB');
      this.editUserSaving = true;
      try { const fd = new FormData(); fd.append('file', f); fd.append('id', this.editUser.id);
        await this.fetchJson((window.QL_BASE || '/') + 'api.php?action=admin_avatar_upload', { method: 'POST', body: fd }, 30000);
        this.toast('头像已更新'); this.editUserOpen = false; this.viewAdmin(); }
      catch (err) { this.toast(err.message); } finally { this.editUserSaving = false; }
    },
    async resetAdminAvatar() {
      if (!this.editUser || this.editUserSaving) return;
      this.editUserSaving = true;
      try { await this.api('admin_avatar_delete', 'POST', { id: this.editUser.id }); this.editUser.avatar_url = ''; this.toast('头像已重置'); this.viewAdmin(); }
      catch (e) { this.toast(e.message); } finally { this.editUserSaving = false; }
    },
    async delUser(u) {
      if (!(await this.askConfirm('删除用户 ' + u.username + '？其练习、错题、收藏和成绩记录会一并删除。',
        { title: '删除用户', okText: '删除', danger: true }))) return;
      try { await this.api('users&id=' + u.id, 'DELETE'); this.toast('已删除'); this.editUserOpen = false; this.viewAdmin(); }
      catch (e) { this.toast(e.message); }
    },

    // ---- 考试场次管理（v1.9.78） ----
    async loadAdminSessions() {
      const d = await this.api('exam_sessions');
      this.examSessions = d.sessions; this.sessionsServerTime = d.server_time;
    },
    resetSessionForm() {
      this.sessionFormOpen = false;
      this.sessionForm = { id: null, name: '', paper_id: '', paper_name: '', mode: 'paper', start_mode: 'now', starts_at: '', duration_min: 60, grace_min: 0, advanced: false, result_mode: 'immediate', shuffle_questions: false, shuffle_options: false };
      this.resetPaperForm();
    },
    openSessionForm() { this.resetSessionForm(); this.sessionFormOpen = true; this.$nextTick(() => { const n = document.getElementById('sessionName'); if (n) n.focus({ preventScroll: true }); }); },
    onSessionPaperChange() {
      const paper = this.papers.find(x => x.id == this.sessionForm.paper_id);
      if (!paper) return;
      const d = new Date();
      if (!this.sessionForm.name.trim()) this.sessionForm.name = paper.name + ' ' + (d.getMonth() + 1) + '月' + d.getDate() + '日';
      this.sessionForm.duration_min = paper.config?.duration_min || 60;
    },
    editSession(s) {
      const local = ts => { const d = new Date(ts * 1000); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };
      this.sessionForm = { id: s.id, name: s.name, paper_id: s.paper_id, paper_name: s.paper_name || '', mode: 'paper',
        start_mode: 'scheduled', starts_at: local(s.starts_at), duration_min: s.duration_min,
        grace_min: Math.max(0, Math.round((s.ends_at - s.starts_at) / 60) - s.duration_min), advanced: true,
        result_mode: s.result_mode, shuffle_questions: !!s.shuffle_questions, shuffle_options: !!s.shuffle_options };
      this.sessionFormOpen = true;
    },
    async saveSession(publish) {
      const f = this.sessionForm;
      const startsAt = f.start_mode === 'now' ? Math.floor(Date.now() / 1000) : Math.floor(new Date(f.starts_at).getTime() / 1000);
      const duration = +f.duration_min || 0, grace = Math.max(0, +f.grace_min || 0);
      if (!startsAt || duration < 1 || duration > 600) return this.toast('请填写开考时间与时长（1–600 分钟）');
      try {
        let paperId = +f.paper_id;
        if (!f.id && f.mode === 'build') {
          const items = Object.keys(this.paperPicks).filter(id => this.paperPicks[id])
            .map(id => ({ question_id: +id, score: +this.paperScores[id] || 0 }));
          if (!items.length) return this.toast('请至少选择一道试题');
          const name = f.name.trim() || ('考试 ' + new Date().toLocaleDateString('zh-CN'));
          const d = await this.api('papers', 'POST', { name, duration_min: duration, session_only: true, items });
          paperId = d.id; if (!f.name.trim()) f.name = name;
        }
        if (!paperId) return this.toast('请选择试卷或现场组卷');
        if (!f.name.trim()) { const paper = this.papers.find(x => x.id == paperId); f.name = paper ? paper.name : '考试'; }
        const payload = { op: f.id ? 'update' : 'create', id: f.id, name: f.name.trim(), paper_id: paperId,
          starts_at: startsAt, ends_at: startsAt + (duration + grace) * 60, duration_min: duration,
          result_mode: f.result_mode, shuffle_questions: !!f.shuffle_questions, shuffle_options: !!f.shuffle_options };
        const d = await this.api('exam_sessions', 'POST', payload);
        if (publish) await this.api('exam_sessions', 'POST', { op: 'publish', id: d.id || f.id, name: payload.name });
        this.toast(publish ? '考试已发布' : '场次已保存（草稿）', 'success');
        this.resetSessionForm(); this.loadAdminSessions(); this.loadPapers();
      } catch (e) { this.toast(e.message); }
    },
    async sessionOp(s, op) {
      const labels = { publish: '发布', close: '关闭', delete: '删除' };
      if (!(await this.askConfirm(labels[op] + '场次「' + s.name + '」？' + (op === 'close' ? '进行中作答将自动交卷。' : ''),
        { title: labels[op] + '场次', okText: labels[op], danger: op !== 'publish' }))) return;
      try {
        await this.api('exam_sessions', 'POST', { op, id: s.id, name: s.name });
        this.toast('已' + labels[op], 'success'); this.loadAdminSessions();
      } catch (e) { this.toast(e.message); }
    },
    async loadSessionResults(s) {
      try {
        const d = await this.api('exam_session_results&id=' + s.id);
        this.sessionResults = d; this.sessionResultsFor = s.id;
      } catch (e) { this.toast(e.message); }
    },
    exportSessionCsv() {
      const d = this.sessionResults; if (!d) return;
      const esc = v => { const s = String(v ?? ''); return '"' + (/^[=+\-@\t\r]/.test(s) ? "'" + s : s).replaceAll('"', '""') + '"'; };
      const lines = [['用户名', '昵称', '状态', '得分', '总分', '答对', '总题数', '交卷时间'].join(',')];
      for (const r of d.results)
        lines.push([r.username, r.nickname || '', r.status === 'submitted' ? '已交卷' : '答题中', r.earned_score, r.total_score,
          r.correct_count, r.total_count, r.submitted_at ? this.fmtTime(r.submitted_at) : ''].map(esc).join(','));
      const blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob); a.download = (d.session.name || '考试场次') + '-成绩.csv'; a.click();
      URL.revokeObjectURL(a.href);
    },
};
