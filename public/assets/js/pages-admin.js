// 设置与站点管理模板（含布局收尾：页脚、底栏）（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Ant Design Vue Phase 4：后台 a-table/a-pagination/a-form/a-card；每处 v-if="antdReady" 与原手写二选一降级，数据/事件/权限语义不变。
// 分页：a-pagination 绑定现有 tablePage/tableTotal/tablePageSize，翻页与改条数都走 setTablePage（改条数回第 1 页，与原 pager 一致）；降级原 pager。
const qlAdminPager = key => `
  <a-pagination v-if="antdReady" class="ql-antd-pagination" :current="tablePage.${key}" :page-size="tablePageSize" :total="tableTotal.${key}" :page-size-options="['10','20','50','100']" show-size-changer show-quick-jumper hide-on-single-page @change="(page,size)=>{ if(size!==tablePageSize){ tablePageSize=size; setTablePage('${key}',1); } else setTablePage('${key}',page); }"/>
  <template v-else>${pager(key)}</template>`;
// 场次表单项：antd 用 a-form-item（label/html-for），降级原 pro-form-item；控件共用一份字符串，
// a-form 不加 rules、校验仍在 saveSession，@submit.prevent 防回车提交刷新。
const qlSessionFormItem = (label, control, htmlFor = '') => `
  <a-form-item v-if="antdReady" label="${label || ' '}"${label ? '' : ' :colon="false"'}${htmlFor ? ` html-for="${htmlFor}"` : ''}>${control}</a-form-item>
  <div v-else class="pro-form-item">${htmlFor ? `<label class="pro-form-label" for="${htmlFor}">${label}</label>` : `<span class="pro-form-label">${label}</span>`}<div class="pro-form-control">${control}</div></div>`;
// 现场组卷区控件（antd 时外包 a-card 分区，降级原样平铺；选题/分值/分页事件不变）
const QL_PAPER_BUILD = `
  <a-select v-if="antdReady" v-model:value="paperForm.subject_id" @change="loadPaperQuestions"><a-select-option value="">全部科目</a-select-option><a-select-option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</a-select-option></a-select>
  <select v-else v-model="paperForm.subject_id" @change="loadPaperQuestions"><option value="">全部科目</option>
    <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</option></select>
  <div class="row"><button type="button" @click="paperSelectAll(true)">全选</button>
    <button type="button" @click="paperSelectAll(false)">全不选</button><span class="muted">{{ paperSummary }}</span></div>
  <div class="qtable-wrap" v-if="paperQuestions.length"><table class="qtable">
    <thead><tr><th class="col-check"></th><th>题干</th><th>科目</th><th>题型</th><th class="col-score">分值</th></tr></thead>
    <tbody><tr v-for="q in paperPaged" :key="q.id">
      <td class="col-check"><a-checkbox v-if="antdReady" v-model:checked="paperPicks[q.id]"/><input v-else type="checkbox" v-model="paperPicks[q.id]"></td>
      <td>{{ q.content }}</td><td>{{ q.subject_name }}</td>
      <td>{{ {single:'单选',multiple:'多选',boolean:'判断'}[q.type] || q.type }}</td>
      <td class="col-score"><a-input-number v-if="antdReady" class="paper-score" v-model:value="paperScores[q.id]" :min="0" :step="0.5" title="分值"/><input v-else type="number" class="paper-score" v-model.number="paperScores[q.id]" min="0" step="0.5" title="分值"></td>
    </tr></tbody></table></div>
  <div v-if="paperQuestions.length > tablePageSize" class="row">
    <button type="button" :disabled="tablePage.paper<=1" @click="tablePage.paper--">上一页</button>
    <span class="muted">{{ tablePage.paper }} / {{ Math.ceil(paperQuestions.length / tablePageSize) }}</span>
    <button type="button" :disabled="tablePage.paper>=Math.ceil(paperQuestions.length / tablePageSize)" @click="tablePage.paper++">下一页</button></div>
  <p v-if="!paperQuestions.length" class="muted"><button type="button" @click="loadPaperQuestions">加载试题</button></p>`;
// 场次表单全部字段（a-form 与降级 pro-form 共用同一份插值，同一时刻只渲染一支，无重复 id）
const QL_SESSION_FORM_ITEMS = `
  ${qlSessionFormItem('试卷', `
    <div v-if="!sessionForm.id" class="session-mode-row">
      <a-radio-group v-if="antdReady" v-model:value="sessionForm.mode" @change="e => { if (e.target.value === 'build') loadPaperQuestions(); }"><a-radio value="paper">选已有试卷</a-radio><a-radio value="build">现场组卷</a-radio></a-radio-group>
      <template v-else><label><input type="radio" value="paper" v-model="sessionForm.mode"> 选已有试卷</label>
      <label><input type="radio" value="build" v-model="sessionForm.mode" @change="loadPaperQuestions"> 现场组卷</label></template>
    </div>
    <a-select v-if="antdReady && sessionForm.mode==='paper'" id="sessionPaper" v-model:value="sessionForm.paper_id" @change="onSessionPaperChange"><a-select-option value="">请选择试卷</a-select-option><a-select-option v-if="sessionForm.paper_id && !papers.some(p=>p.id==sessionForm.paper_id)" :value="sessionForm.paper_id">{{ sessionForm.paper_name || '当前试卷' }}</a-select-option><a-select-option v-for="p in papers" :key="p.id" :value="p.id">{{ p.name }}（{{ p.qcount }}题）</a-select-option></a-select>
    <select v-else-if="sessionForm.mode==='paper'" id="sessionPaper" v-model="sessionForm.paper_id" @change="onSessionPaperChange"><option value="">请选择试卷</option>
      <option v-if="sessionForm.paper_id && !papers.some(p=>p.id==sessionForm.paper_id)" :value="sessionForm.paper_id">{{ sessionForm.paper_name || '当前试卷' }}</option>
      <option v-for="p in papers" :key="p.id" :value="p.id">{{ p.name }}（{{ p.qcount }}题）</option></select>
    <template v-else>
      <a-card v-if="antdReady" size="small" class="session-build-card">${QL_PAPER_BUILD}</a-card>
      <template v-else>${QL_PAPER_BUILD}</template>
    </template>`)}
  ${qlSessionFormItem('名称', `<a-input v-if="antdReady" id="sessionName" v-model:value="sessionForm.name" :maxlength="100" placeholder="选试卷后自动生成"/><input v-else id="sessionName" v-model="sessionForm.name" maxlength="100" placeholder="选试卷后自动生成">`, 'sessionName')}
  ${qlSessionFormItem('开考', `
    <div class="session-mode-row">
      <a-radio-group v-if="antdReady" v-model:value="sessionForm.start_mode"><a-radio value="now">立即开考</a-radio><a-radio value="scheduled">定时</a-radio></a-radio-group>
      <template v-else><label><input type="radio" value="now" v-model="sessionForm.start_mode"> 立即开考</label>
      <label><input type="radio" value="scheduled" v-model="sessionForm.start_mode"> 定时</label></template>
    </div>
    <input v-if="sessionForm.start_mode==='scheduled'" id="sessionStart" class="session-control" v-model="sessionForm.starts_at" type="datetime-local">`)}
  ${qlSessionFormItem('时长（分钟）', `<a-input-number v-if="antdReady" id="sessionDuration" class="session-control" v-model:value="sessionForm.duration_min" :min="1" :max="600"/><input v-else id="sessionDuration" class="session-control" v-model.number="sessionForm.duration_min" type="number" min="1" max="600" inputmode="numeric">`, 'sessionDuration')}
  ${qlSessionFormItem('', `<a-button v-if="antdReady" type="link" class="link-btn session-advanced-toggle" @click="sessionForm.advanced=!sessionForm.advanced">{{ sessionForm.advanced ? '收起高级选项' : '高级选项' }}</a-button><button v-else type="button" class="link-btn" @click="sessionForm.advanced=!sessionForm.advanced">{{ sessionForm.advanced ? '收起高级选项' : '高级选项' }}</button>`)}
  <template v-if="sessionForm.advanced">
    ${qlSessionFormItem('成绩公布', `<a-select v-if="antdReady" id="sessionResultMode" v-model:value="sessionForm.result_mode"><a-select-option value="immediate">交卷即看</a-select-option><a-select-option value="after_end">考试结束后统一公布</a-select-option></a-select><select v-else id="sessionResultMode" v-model="sessionForm.result_mode">
      <option value="immediate">交卷即看</option><option value="after_end">考试结束后统一公布</option></select>`, 'sessionResultMode')}
    ${qlSessionFormItem('迟到宽限（分钟）', `<a-input-number v-if="antdReady" id="sessionGrace" class="session-control" v-model:value="sessionForm.grace_min" :min="0" :max="600"/><input v-else id="sessionGrace" class="session-control" v-model.number="sessionForm.grace_min" type="number" min="0" max="600" inputmode="numeric">`, 'sessionGrace')}
    ${qlSessionFormItem('乱序', `<div class="session-shuffle"><template v-if="antdReady"><a-checkbox v-model:checked="sessionForm.shuffle_questions">题目乱序</a-checkbox><a-checkbox v-model:checked="sessionForm.shuffle_options">选项乱序</a-checkbox></template><template v-else><label><input type="checkbox" v-model="sessionForm.shuffle_questions"> 题目乱序</label><label><input type="checkbox" v-model="sessionForm.shuffle_options"> 选项乱序</label></template></div>`)}
  </template>`;
const QL_TPL_ADMIN = `    <!-- 设置：只放个人相关 -->
    <template v-else-if="view==='settings'">
      <!-- 个人设置 account/settings（v1.9.61）：桌面左侧菜单 + 右侧表单，手机顶部页签 -->
      <div class="card account-settings">
        <nav class="account-menu" aria-label="个人设置">
          <button type="button" :class="{active: settingsTab==='basic'}" :aria-current="settingsTab==='basic' ? 'page' : undefined" @click="settingsTab='basic'">基本设置</button>
          <button type="button" :class="{active: settingsTab==='security'}" :aria-current="settingsTab==='security' ? 'page' : undefined" @click="settingsTab='security'">安全设置</button>
        </nav>
        <div class="account-main">
          <template v-if="settingsTab==='basic'">
            <h2>基本设置</h2>
            <div class="pro-form account-form">
              <div class="pro-form-item"><span class="pro-form-label">头像</span>
                <div class="pro-form-control"><span class="profile-avatar-row"><span class="avatar profile-avatar"><img v-if="user.avatar_url" :src="base + user.avatar_url" alt=""><template v-else>{{ avatarInitial }}</template></span><label class="profile-avatar-upload">{{ profile.avatarUploading ? '上传中…' : '上传头像' }}<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" hidden :disabled="profile.avatarUploading" @change="onAvatarChange"></label><button v-if="user.avatar_url" type="button" class="link-btn" :disabled="profile.avatarUploading" @click="removeAvatar">移除</button></span>
                <p class="pro-form-extra">支持 PNG、JPG、WebP、GIF，不超过 2MB。</p></div></div>
              <div class="pro-form-item"><label class="pro-form-label" for="profileNickname">昵称</label>
                <div class="pro-form-control"><span class="profile-nickname-row"><a-input v-if="antdReady" id="profileNickname" v-model:value="profile.nickname" :maxlength="32" placeholder="留空显示用户名"/><input v-else id="profileNickname" v-model="profile.nickname" maxlength="32" placeholder="留空显示用户名"><button type="button" class="primary" :disabled="profile.saving" @click="saveProfile">{{ profile.saving ? '保存中…' : '保存' }}</button></span></div></div>
              <div class="pro-form-item"><span class="pro-form-label">用户名</span>
                <div class="pro-form-control"><span class="account-value">{{ user.username }}</span></div></div>
              <div class="pro-form-item"><span class="pro-form-label">角色</span>
                <div class="pro-form-control"><span class="account-value">{{ isAdmin ? '管理员' : '普通用户' }}</span></div></div>
              <div class="pro-form-item"><span class="pro-form-label">选项乱序</span>
                <div class="pro-form-control"><button type="button" class="ant-switch" :class="{on: effectiveShuffle}" role="switch" aria-label="选项乱序" :aria-checked="effectiveShuffle" @click="toggleShufflePref"><span class="switch-handle"></span></button>
                <p class="pro-form-extra">默认跟随站点设置（当前：{{ site.shuffle_options ? '开' : '关' }}）；个人设置保存在本机，下一场练习/考试生效。</p></div></div>
              <div class="pro-form-item"><span class="pro-form-label">深色模式</span>
                <div class="pro-form-control"><button type="button" class="ant-switch" :class="{on: theme==='dark'}" role="switch" aria-label="深色模式" :aria-checked="theme==='dark'" @click="toggleTheme"><span class="switch-handle"></span></button></div></div>
              <div class="pro-form-item"><span class="pro-form-label">自动下一题</span>
                <div class="pro-form-control"><button type="button" class="ant-switch" :class="{on: practicePrefs.autoNext}" role="switch" aria-label="自动下一题" :aria-checked="practicePrefs.autoNext" @click="togglePracticePref('autoNext')"><span class="switch-handle"></span></button>
                <p class="pro-form-extra">练习答对自动下一题、答错停留，考试选答自动下一题。</p></div></div>
            </div>
          </template>
          <template v-else>
            <h2>安全设置</h2>
            <div class="pro-form account-form">
              <div class="pro-form-item"><span class="pro-form-label">当前账号</span>
                <div class="pro-form-control"><span class="account-value">{{ user.username }}（{{ isAdmin ? '管理员' : '普通用户' }}）</span></div></div>
              <div class="pro-form-item"><label class="pro-form-label" for="pwOld">原密码</label>
                <div class="pro-form-control"><a-input v-if="antdReady" id="pwOld" v-model:value="pw.old" type="password" autocomplete="current-password" placeholder="请输入原密码"/><input v-else id="pwOld" v-model="pw.old" type="password" autocomplete="current-password" placeholder="请输入原密码"></div></div>
              <div class="pro-form-item"><label class="pro-form-label" for="pwNew">新密码</label>
                <div class="pro-form-control"><a-input v-if="antdReady" id="pwNew" v-model:value="pw.new" type="password" autocomplete="new-password" placeholder="请输入新密码"/><input v-else id="pwNew" v-model="pw.new" type="password" autocomplete="new-password" placeholder="请输入新密码"></div></div>
              <div class="pro-form-item account-form-foot"><span class="pro-form-label" aria-hidden="true"></span>
                <div class="pro-form-control"><button class="primary" @click="changePw">修改密码</button></div></div>
            </div>
          </template>
        </div>
      </div>
    </template>

    <!-- 站点管理：子菜单三子页，只显示当前一张卡（v1.9.4） -->
    <template v-else-if="view==='admin' && isAdmin">
      <template v-if="adminSection==='dashboard' && adminDash">
        <div v-if="upd.check && upd.check.has_update && upd.check.dismissed_version!==upd.check.version" class="feedback ok admin-alert">QuizLab 有新版 v{{ upd.check.version }} 可用。<button type="button" class="link-btn" @click="goAdmin('update')">去更新</button></div>
        <div v-if="adminDash.login_fail_24h>=5" class="feedback bad admin-alert">近 24 小时登录失败 {{ adminDash.login_fail_24h }} 次<template v-if="adminDash.login_fail_top.length">，最多：{{ adminDash.login_fail_top[0].username }}（{{ adminDash.login_fail_top[0].ip }}）{{ adminDash.login_fail_top[0].c }} 次</template>。<button type="button" class="link-btn" @click="goAdmin('loginlogs')">查看登录日志</button></div>
        <div class="card"><h2>数据分析</h2>
          <div class="admin-stat-grid">
            <div class="admin-stat"><b>{{ adminDash.user_count }}</b><span>用户数</span></div>
            <div class="admin-stat"><b>{{ adminDash.subject_count }}</b><span>题库数</span></div>
            <div class="admin-stat"><b>{{ adminDash.question_count }}</b><span>试题总数</span></div>
            <div class="admin-stat"><b>{{ adminDash.today_practice }}</b><span>今日练习场次</span></div>
            <div class="admin-stat"><b>{{ adminDash.today_exam }}</b><span>今日考试场次</span></div>
            <div class="admin-stat"><b>{{ adminDash.today_answered }}</b><span>今日答题量</span></div>
            <div class="admin-stat"><b>{{ adminDash.accuracy }}%</b><span>平均正确率（{{ adminDash.correct }}/{{ adminDash.answered }}）</span></div>
            <div class="admin-stat"><b>{{ adminDash.login_fail_24h }}</b><span>近 24 小时登录失败</span></div>
          </div>
        </div>
        <div class="card"><h2>近 7 天活跃</h2>
          <div class="admin-trend">
            <div v-for="d in adminDash.trend" :key="d.day" class="admin-trend-col">
              <span class="admin-trend-num">{{ d.answered }}</span>
              <span class="admin-trend-bar" :style="{height: Math.max(4, d.answered / Math.max(1, ...adminDash.trend.map(x=>x.answered)) * 96) + 'px'}"></span>
              <span class="muted admin-trend-day">{{ String(d.day).slice(5) }}</span><span class="muted">{{ d.attempts }} 场</span>
            </div>
          </div>
        </div>
        <div class="card"><h2>科目题量分布</h2>
          <div v-for="s in adminDash.subjects" :key="s.id" class="admin-subject-row">
            <span class="admin-subject-name">{{ s.name }}</span>
            <span class="admin-subject-bar"><span :style="{width: (adminDash.question_count ? s.qcount / adminDash.question_count * 100 : 0) + '%'}"></span></span>
            <span class="admin-subject-count">{{ s.qcount }} 题</span>
          </div>
          <p v-if="!adminDash.subjects.length" class="muted">暂无题库</p>
        </div>
      </template>
      <div v-if="adminSection==='records'" class="card pro-page">
        <h2>学习记录管理</h2>
        <div class="admin-filter-row pro-query" :class="{'pro-expanded': proQueryExpanded.adminRecords}">
          <span class="search-field"><label>用户名</label><a-input v-if="antdReady" v-model:value="adminRecordFilter.keyword" placeholder="请输入" aria-label="用户名" @press-enter="loadAdminRecords(1)"/><input v-else v-model="adminRecordFilter.keyword" placeholder="请输入" aria-label="用户名" @keydown.enter="loadAdminRecords(1)"></span>
          <span class="search-field"><label>类型</label><a-select v-if="antdReady" v-model:value="adminRecordFilter.kind" aria-label="类型" @change="loadAdminRecords(1)"><a-select-option value="">全部类型</a-select-option><a-select-option value="practice">练习</a-select-option><a-select-option value="exam">考试</a-select-option></a-select><select v-else v-model="adminRecordFilter.kind" aria-label="类型" @change="loadAdminRecords(1)"><option value="">全部类型</option><option value="practice">练习</option><option value="exam">考试</option></select></span>
          <span class="search-field pro-filter-extra"><label>状态</label><a-select v-if="antdReady" v-model:value="adminRecordFilter.status" aria-label="状态" @change="loadAdminRecords(1)"><a-select-option value="">全部状态</a-select-option><a-select-option value="doing">进行中</a-select-option><a-select-option value="submitted">已结束</a-select-option></a-select><select v-else v-model="adminRecordFilter.status" aria-label="状态" @change="loadAdminRecords(1)"><option value="">全部状态</option><option value="doing">进行中</option><option value="submitted">已结束</option></select></span>
          <span class="search-field pro-filter-extra"><label>科目</label><a-select v-if="antdReady" v-model:value="adminRecordFilter.subject_id" aria-label="科目" @change="loadAdminRecords(1)"><a-select-option value="">全部科目</a-select-option><a-select-option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</a-select-option></a-select><select v-else v-model="adminRecordFilter.subject_id" aria-label="科目" @change="loadAdminRecords(1)"><option value="">全部科目</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></span>
          <span class="pro-query-actions"><a-button v-if="antdReady" @click="adminRecordFilter={keyword:'',kind:'',status:'',subject_id:''}; loadAdminRecords(1)">重置</a-button><button v-else type="button" @click="adminRecordFilter={keyword:'',kind:'',status:'',subject_id:''}; loadAdminRecords(1)">重置</button><a-button v-if="antdReady" type="primary" @click="loadAdminRecords(1)">查询</a-button><button v-else type="button" class="primary" @click="loadAdminRecords(1)">查询</button><button type="button" class="pro-collapse-btn" :class="{'is-open': proQueryExpanded.adminRecords}" :aria-expanded="proQueryExpanded.adminRecords" @click="proQueryExpanded.adminRecords=!proQueryExpanded.adminRecords"><span>{{ proQueryExpanded.adminRecords ? '收起' : '展开' }}</span><span class="pro-collapse-ic" v-html="icon('chevron')"></span></button></span>
        </div>
        <p class="muted">共 {{ adminRecordTotal }} 条</p>
        <div class="pro-table-head"><span class="pro-table-title">学习记录</span><span class="pro-table-tools"><button type="button" class="icon-btn" title="刷新" aria-label="刷新" @click="loadAdminRecords()" v-html="icon('reload')"></button><button type="button" class="icon-btn" :class="{active: tableDensity !== 'default'}" :title="'密度：' + ({default:'默认',middle:'中等',compact:'紧凑'}[tableDensity]) + '（点击切换）'" aria-label="切换表格密度" @click="cycleTableDensity" v-html="icon('density')"></button></span></div>
        <div v-if="antdReady" class="pro-table-wrap ql-antd-table-wrap"><a-table class="ql-antd-table ql-records-antd-table" row-key="id" :data-source="adminRecords" :pagination="false" :scroll="{x: winW<=768 ? 452 : 972}" :size="tableDensity==='compact' ? 'small' : tableDensity==='middle' ? 'middle' : 'large'" :locale="{emptyText:'暂无记录'}" :columns="[{title:'用户',key:'username',width:winW<=768?64:100,ellipsis:true},{title:'类型',key:'kind',width:winW<=768?104:170,ellipsis:true},{title:'科目',key:'subject',width:120,ellipsis:true,responsive:['md']},{title:'进度',key:'progress',width:winW<=768?52:72},{title:'正确率',key:'accuracy',width:72,responsive:['md']},{title:'状态',key:'status',width:winW<=768?76:112},{title:'时间',key:'time',width:168,responsive:['md']},{title:'操作',key:'ops',width:winW<=768?52:104}]">
          <template #bodyCell="{column,record:r}">
            <template v-if="column.key==='username'"><b :title="r.username">{{ r.username }}</b></template>
            <template v-else-if="column.key==='kind'"><span class="cell-ellipsis">{{ r.kind==='exam' ? '考试' : '练习' }}<span v-if="r.title" class="muted"> · {{ r.title }}</span><span v-if="r.paper_name" class="muted"> · {{ r.paper_name }}</span></span><small class="cell-sub">{{ r.subject_name }} · {{ r.accuracy }}%</small></template>
            <template v-else-if="column.key==='subject'">{{ r.subject_name }}</template>
            <template v-else-if="column.key==='progress'">{{ r.answered_count }}/{{ r.total_count }}</template>
            <template v-else-if="column.key==='accuracy'">{{ r.accuracy }}%</template>
            <template v-else-if="column.key==='status'"><a-tag :color="r.status==='doing' ? 'processing' : 'default'">{{ r.status==='doing' ? '进行中' : '已结束' }}</a-tag><small class="cell-sub">{{ fmtTimeShort(r.submitted_at || r.started_at) }}</small></template>
            <template v-else-if="column.key==='time'">{{ fmtTime(r.submitted_at || r.started_at) }}</template>
            <template v-else-if="column.key==='ops'"><div class="admin-ops"><button type="button" class="link-btn" :disabled="adminRecordDetailLoadingId!==null" @click="viewAdminRecord(r)"><a-spin v-if="adminRecordDetailLoadingId===r.id" size="small"/>{{ adminRecordDetailLoadingId===r.id ? '加载中…' : '查看' }}</button><button type="button" class="link-btn danger-link" @click="delAdminRecord(r)">删除</button></div></template>
          </template>
        </a-table></div>
        <template v-else><div class="pro-table-wrap"><table class="admin-table admin-records-table">
          <tr><th>用户</th><th>类型</th><th class="col-hide-mobile">科目</th><th>进度</th><th class="col-hide-mobile">正确率</th><th>状态</th><th class="col-hide-mobile">时间</th><th>操作</th></tr>
          <tr v-for="r in adminRecords" :key="r.id">
            <td class="cell-ellipsis"><b>{{ r.username }}</b></td>
            <td><span class="cell-ellipsis">{{ r.kind==='exam' ? '考试' : '练习' }}<span v-if="r.title" class="muted"> · {{ r.title }}</span><span v-if="r.paper_name" class="muted"> · {{ r.paper_name }}</span></span><small class="cell-sub">{{ r.subject_name }} · {{ r.accuracy }}%</small></td>
            <td class="col-hide-mobile">{{ r.subject_name }}</td>
            <td>{{ r.answered_count }}/{{ r.total_count }}</td>
            <td class="col-hide-mobile">{{ r.accuracy }}%</td>
            <td><span class="status-dot" :class="r.status==='doing' ? 'is-processing' : 'is-default'">{{ r.status==='doing' ? '进行中' : '已结束' }}</span><small class="cell-sub">{{ fmtTimeShort(r.submitted_at || r.started_at) }}</small></td>
            <td class="nowrap col-hide-mobile">{{ fmtTime(r.submitted_at || r.started_at) }}</td>
            <td><div class="admin-ops"><button type="button" class="link-btn" :disabled="adminRecordDetailLoadingId!==null" @click="viewAdminRecord(r)">{{ adminRecordDetailLoadingId===r.id ? '加载中…' : '查看' }}</button><button type="button" class="link-btn danger-link" @click="delAdminRecord(r)">删除</button></div></td>
          </tr>
        </table></div>
        <p v-if="!adminRecords.length" class="muted">暂无记录</p></template>
        ${qlAdminPager('adminRecords')}
      </div>
      <div v-if="adminSection==='oplogs'" class="card pro-page">
        <h2>操作记录</h2>
        <div class="admin-filter-row pro-query"><span class="search-field"><label>关键词</label><a-input v-if="antdReady" v-model:value="opLogKeyword" placeholder="账号 / 操作 / 对象" aria-label="关键词" @press-enter="loadOpLogs(1)"/><input v-else v-model="opLogKeyword" placeholder="账号 / 操作 / 对象" aria-label="关键词" @keydown.enter="loadOpLogs(1)"></span><span class="pro-query-actions"><a-button v-if="antdReady" @click="opLogKeyword=''; loadOpLogs(1)">重置</a-button><button v-else type="button" @click="opLogKeyword=''; loadOpLogs(1)">重置</button><a-button v-if="antdReady" type="primary" @click="loadOpLogs(1)">查询</a-button><button v-else type="button" class="primary" @click="loadOpLogs(1)">查询</button></span></div>
        <p class="muted">共 {{ opLogTotal }} 条，保留 180 天</p>
        <div class="pro-table-head"><span class="pro-table-title">操作记录</span><span class="pro-table-tools"><button type="button" class="icon-btn" title="刷新" aria-label="刷新" @click="loadOpLogs()" v-html="icon('reload')"></button><button type="button" class="icon-btn" :class="{active: tableDensity !== 'default'}" :title="'密度：' + ({default:'默认',middle:'中等',compact:'紧凑'}[tableDensity]) + '（点击切换）'" aria-label="切换表格密度" @click="cycleTableDensity" v-html="icon('density')"></button></span></div>
        <div class="pro-table-wrap"><table class="admin-table admin-log-table admin-oplog-table">
          <tr><th>时间</th><th>账号</th><th>操作</th><th>对象</th><th>IP</th></tr>
          <tr v-for="l in opLogs" :key="l.id" :class="{'is-expanded': expandedLogIds['op'+l.id]}" @click="expandedLogIds['op'+l.id]=!expandedLogIds['op'+l.id]"><td class="cell-time"><span class="time-full">{{ fmtTime(l.created_at) }}</span><span class="time-short">{{ fmtTimeShort(l.created_at) }}</span></td><td class="cell-ellipsis">{{ l.username }}</td><td class="cell-ellipsis">{{ l.action }}</td><td class="cell-ellipsis">{{ l.detail || '—' }}</td><td class="cell-ellipsis">{{ l.ip || '—' }}</td></tr>
        </table></div>
        <p v-if="!opLogs.length" class="muted">暂无记录</p>
        ${qlAdminPager('opLogs')}
      </div>
      <div v-if="adminSection==='loginlogs'" class="card pro-page">
        <h2>登录日志</h2>
        <div v-if="loginFail24h>=5" class="feedback bad admin-alert">近 24 小时登录失败 {{ loginFail24h }} 次，请留意异常尝试。</div>
        <div class="admin-filter-row pro-query">
          <span class="search-field"><label>关键词</label><a-input v-if="antdReady" v-model:value="loginLogFilter.keyword" placeholder="账号 / IP" aria-label="关键词" @press-enter="loadLoginLogs(1)"/><input v-else v-model="loginLogFilter.keyword" placeholder="账号 / IP" aria-label="关键词" @keydown.enter="loadLoginLogs(1)"></span>
          <span class="search-field"><label>结果</label><a-select v-if="antdReady" v-model:value="loginLogFilter.success" aria-label="结果" @change="loadLoginLogs(1)"><a-select-option value="">全部结果</a-select-option><a-select-option value="1">成功</a-select-option><a-select-option value="0">失败</a-select-option></a-select><select v-else v-model="loginLogFilter.success" aria-label="结果" @change="loadLoginLogs(1)"><option value="">全部结果</option><option value="1">成功</option><option value="0">失败</option></select></span>
          <span class="pro-query-actions"><a-button v-if="antdReady" @click="loginLogFilter={keyword:'',success:''}; loadLoginLogs(1)">重置</a-button><button v-else type="button" @click="loginLogFilter={keyword:'',success:''}; loadLoginLogs(1)">重置</button><a-button v-if="antdReady" type="primary" @click="loadLoginLogs(1)">查询</a-button><button v-else type="button" class="primary" @click="loadLoginLogs(1)">查询</button></span>
        </div>
        <p class="muted">共 {{ loginLogTotal }} 条，保留 180 天</p>
        <div class="pro-table-head"><span class="pro-table-title">登录日志</span><span class="pro-table-tools"><button type="button" class="icon-btn" title="刷新" aria-label="刷新" @click="loadLoginLogs()" v-html="icon('reload')"></button><button type="button" class="icon-btn" :class="{active: tableDensity !== 'default'}" :title="'密度：' + ({default:'默认',middle:'中等',compact:'紧凑'}[tableDensity]) + '（点击切换）'" aria-label="切换表格密度" @click="cycleTableDensity" v-html="icon('density')"></button></span></div>
        <div class="pro-table-wrap"><table class="admin-table admin-log-table admin-loginlog-table">
          <tr><th>时间</th><th>账号</th><th>结果</th><th>IP</th></tr>
          <tr v-for="l in loginLogs" :key="l.id" :class="{'is-expanded': expandedLogIds['login'+l.id]}" @click="expandedLogIds['login'+l.id]=!expandedLogIds['login'+l.id]"><td class="cell-time"><span class="time-full">{{ fmtTime(l.created_at) }}</span><span class="time-short">{{ fmtTimeShort(l.created_at) }}</span></td><td class="cell-ellipsis">{{ l.username }}</td><td><a-tag v-if="antdReady" :color="l.success ? 'success' : 'error'">{{ l.success ? '成功' : '失败' }}</a-tag><span v-else class="status-dot" :class="l.success ? 'is-success' : 'is-error'">{{ l.success ? '成功' : '失败' }}</span></td><td class="cell-ellipsis">{{ l.ip || '—' }}</td></tr>
        </table></div>
        <p v-if="!loginLogs.length" class="muted">暂无记录</p>
        ${qlAdminPager('loginLogs')}
      </div>
      <div v-if="adminSection==='users'" class="card admin-users-card pro-page">
        <div class="admin-card-head pro-table-head"><span class="pro-table-title">用户管理</span><span class="pro-table-tools"><a-button v-if="antdReady" type="primary" @click="openCreateUser">+ 新建用户</a-button><button v-else type="button" class="primary" @click="openCreateUser">+ 新建用户</button><button type="button" class="icon-btn" title="刷新" aria-label="刷新" @click="goAdmin('users')" v-html="icon('reload')"></button><button type="button" class="icon-btn" :class="{active: tableDensity !== 'default'}" :title="'密度：' + ({default:'默认',middle:'中等',compact:'紧凑'}[tableDensity]) + '（点击切换）'" aria-label="切换表格密度" @click="cycleTableDensity" v-html="icon('density')"></button></span></div>
        <div class="pro-table-wrap"><table class="admin-table admin-users-table admin-card-table">
          <tr><th>用户</th><th>角色</th><th>状态</th><th>答题数</th><th>场次</th><th>操作</th></tr>
          <tr v-for="u in adminUsers" :key="u.id">
            <td><span class="admin-user-cell"><span class="avatar admin-user-avatar"><img v-if="u.avatar_url" :src="base + u.avatar_url" alt=""><template v-else>{{ (u.nickname || u.username || '?').slice(0,1).toUpperCase() }}</template></span><span><span>{{ u.nickname || u.username }}<template v-if="u.id===user.id">（我）</template></span><small v-if="u.nickname" class="muted admin-user-username">{{ u.username }}</small></span></span></td>
            <td data-label="角色"><a-tag v-if="antdReady" class="ql-antd-tag" :color="u.role==='admin' ? 'blue' : 'default'">{{ u.role==='admin' ? '管理员' : '普通用户' }}</a-tag><span v-else>{{ u.role==='admin' ? '管理员' : '普通用户' }}</span></td>
            <td data-label="状态"><a-tag v-if="antdReady" :color="+u.status ? 'success' : 'error'">{{ +u.status ? '启用' : '已禁用' }}</a-tag><span v-else class="status-dot" :class="+u.status ? 'is-success' : 'is-error'">{{ +u.status ? '启用' : '已禁用' }}</span></td><td data-label="答题数">{{ u.answered }}</td><td data-label="场次">{{ u.attempt_count }}</td>
            <td data-label="操作"><div class="admin-ops"><a-button v-if="antdReady" type="link" @click="openEditUser(u)">编辑</a-button><button v-else type="button" class="link-btn" @click="openEditUser(u)">编辑</button></div></td>
          </tr>
        </table></div>
      </div>
      <a-modal v-if="antdReady && adminSection==='users'" :open="createUserOpen" title="新建用户" :width="440" :footer="null" destroy-on-close :keyboard="false" @cancel="createUserOpen=false">
        <a-form class="admin-create-form" layout="vertical" :model="newUser" @submit.prevent="createUser">
          <a-form-item label="用户名" html-for="newUserUsername"><a-input id="newUserUsername" v-model:value="newUser.username" placeholder="输入用户名" autocomplete="off"/></a-form-item>
          <a-form-item label="密码" html-for="newUserPassword"><a-input id="newUserPassword" v-model:value="newUser.password" type="password" placeholder="设置初始密码" autocomplete="off"/></a-form-item>
          <a-form-item label="角色" html-for="newUserRole"><a-select id="newUserRole" class="admin-create-role" v-model:value="newUser.role"><a-select-option value="user">普通用户</a-select-option><a-select-option value="admin">管理员</a-select-option></a-select></a-form-item>
          <div class="admin-create-foot"><a-button type="primary" html-type="submit" @click="createUser">创建</a-button></div>
        </a-form>
      </a-modal>
      <div v-else-if="adminSection==='users' && createUserOpen" class="cfg-mask" @click.self="createUserOpen=false">
        <section class="cfg-sheet admin-create-sheet" role="dialog" aria-modal="true" aria-label="新建用户">
          <header class="cfg-head admin-create-head"><h2>新建用户</h2>
            <button type="button" class="cfg-close" aria-label="关闭" @click="createUserOpen=false" v-html="icon('close')"></button></header>
          <div class="cfg-body admin-create-body">
            <label for="newUserUsername">用户名</label><input id="newUserUsername" class="admin-create-input" v-model="newUser.username" placeholder="输入用户名" autocomplete="off">
            <label for="newUserPassword">密码</label><input id="newUserPassword" class="admin-create-input" v-model="newUser.password" type="password" placeholder="设置初始密码" autocomplete="off">
            <label for="newUserRole">角色</label>
            <select id="newUserRole" class="admin-create-role admin-create-input" v-model="newUser.role"><option value="user">普通用户</option><option value="admin">管理员</option></select>
            <div class="admin-create-foot"><button type="button" class="primary" @click="createUser">创建</button></div>
          </div>
        </section>
      </div>
      <a-modal v-if="antdReady && adminSection==='users' && editUser" :open="editUserOpen" :title="'编辑用户 · ' + editUser.username" :width="480" :footer="null" destroy-on-close :keyboard="false" @cancel="editUserOpen=false">
        <a-form class="admin-edit-form" layout="vertical" :model="editUser" @submit.prevent="saveEditUser">
          <a-form-item label="编辑资料">
            <span class="profile-avatar-row"><span class="avatar profile-avatar"><img v-if="editUser.avatar_url" :src="base + editUser.avatar_url" alt=""><template v-else>{{ (editUser.nickname || editUser.username || '?').slice(0,1).toUpperCase() }}</template></span><label class="profile-avatar-upload">{{ editUserSaving ? '处理中…' : '上传头像' }}<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" hidden :disabled="editUserSaving" @change="onAdminAvatarChange"></label><a-button v-if="editUser.avatar_url" type="link" :disabled="editUserSaving" @click="resetAdminAvatar">重置头像</a-button></span>
          </a-form-item>
          <a-form-item label="昵称" html-for="editUserNickname"><span class="admin-edit-nickname"><a-input id="editUserNickname" v-model:value="editUser.nickname" :maxlength="32" placeholder="留空显示用户名" autocomplete="off"/><a-button @click="editUser.nickname=''">重置昵称</a-button></span></a-form-item>
          <a-form-item label="角色" html-for="editUserRole"><a-select id="editUserRole" class="admin-create-role" v-model:value="editUser.role" :disabled="isLastEnabledAdmin(editUser)" :title="isLastEnabledAdmin(editUser) ? '不能降级最后一个管理员' : ''"><a-select-option value="user">普通用户</a-select-option><a-select-option value="admin">管理员</a-select-option></a-select></a-form-item>
          <a-form-item label="状态"><span class="admin-edit-status"><a-tag class="ql-antd-tag" :color="+editUser.status ? 'success' : 'error'">{{ +editUser.status ? '启用' : '已禁用' }}</a-tag><a-button :disabled="editUser.id===user.id || (+editUser._origStatus && isLastEnabledAdmin(editUser))" :title="editUser.id===user.id ? '不能禁用当前登录账号' : (+editUser._origStatus && isLastEnabledAdmin(editUser) ? '不能禁用最后一个管理员' : '')" @click="toggleUser({...editUser, role: editUser._origRole, status: editUser._origStatus})">{{ +editUser._origStatus ? '禁用' : '启用' }}</a-button></span></a-form-item>
          <div class="admin-edit-foot">
            <span class="admin-edit-foot-left"><a-button @click="resetUserPw({...editUser, role: editUser._origRole, status: editUser._origStatus})">重置密码</a-button><a-button danger :disabled="editUser.id===user.id || isLastEnabledAdmin(editUser)" :title="editUser.id===user.id ? '不能删除当前登录账号' : (isLastEnabledAdmin(editUser) ? '不能删除最后一个管理员' : '')" @click="delUser(editUser)">删除</a-button></span>
            <a-button type="primary" html-type="submit" :loading="editUserSaving" :disabled="editUserSaving" @click="saveEditUser">{{ editUserSaving ? '保存中…' : '保存' }}</a-button>
          </div>
        </a-form>
      </a-modal>
      <div v-else-if="adminSection==='users' && editUserOpen && editUser" class="cfg-mask" @click.self="editUserOpen=false">
        <section class="cfg-sheet admin-create-sheet" role="dialog" aria-modal="true" aria-label="编辑用户">
          <header class="cfg-head admin-create-head"><h2>编辑用户 · {{ editUser.username }}</h2>
            <button type="button" class="cfg-close" aria-label="关闭" @click="editUserOpen=false" v-html="icon('close')"></button></header>
          <div class="cfg-body admin-create-body">
            <label>编辑资料</label>
            <span class="profile-avatar-row"><span class="avatar profile-avatar"><img v-if="editUser.avatar_url" :src="base + editUser.avatar_url" alt=""><template v-else>{{ (editUser.nickname || editUser.username || '?').slice(0,1).toUpperCase() }}</template></span><label class="profile-avatar-upload">{{ editUserSaving ? '处理中…' : '上传头像' }}<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" hidden :disabled="editUserSaving" @change="onAdminAvatarChange"></label><button v-if="editUser.avatar_url" type="button" class="link-btn" :disabled="editUserSaving" @click="resetAdminAvatar">重置头像</button></span>
            <label for="editUserNickname">昵称</label><span class="admin-edit-nickname"><input id="editUserNickname" class="admin-create-input" v-model="editUser.nickname" maxlength="32" placeholder="留空显示用户名" autocomplete="off"><button type="button" @click="editUser.nickname=''">重置昵称</button></span>
            <label for="editUserRole">角色</label>
            <select id="editUserRole" class="admin-create-role admin-create-input" v-model="editUser.role" :disabled="isLastEnabledAdmin(editUser)" :title="isLastEnabledAdmin(editUser) ? '不能降级最后一个管理员' : ''"><option value="user">普通用户</option><option value="admin">管理员</option></select>
            <label>状态</label>
            <span class="admin-edit-status"><span class="status-dot" :class="+editUser.status ? 'is-success' : 'is-error'">{{ +editUser.status ? '启用' : '已禁用' }}</span><button type="button" :disabled="editUser.id===user.id || (+editUser._origStatus && isLastEnabledAdmin(editUser))" :title="editUser.id===user.id ? '不能禁用当前登录账号' : (+editUser._origStatus && isLastEnabledAdmin(editUser) ? '不能禁用最后一个管理员' : '')" @click="toggleUser({...editUser, role: editUser._origRole, status: editUser._origStatus})">{{ +editUser._origStatus ? '禁用' : '启用' }}</button></span>
            <div class="admin-edit-foot">
              <span class="admin-edit-foot-left"><button type="button" @click="resetUserPw({...editUser, role: editUser._origRole, status: editUser._origStatus})">重置密码</button><button type="button" class="danger-link" :disabled="editUser.id===user.id || isLastEnabledAdmin(editUser)" :title="editUser.id===user.id ? '不能删除当前登录账号' : (isLastEnabledAdmin(editUser) ? '不能删除最后一个管理员' : '')" @click="delUser(editUser)">删除</button></span>
              <button type="button" class="primary" :disabled="editUserSaving" @click="saveEditUser">{{ editUserSaving ? '保存中…' : '保存' }}</button>
            </div>
          </div>
        </section>
      </div>
      <div v-if="adminSection==='sessions'" class="card pro-page">
        <div class="admin-card-head pro-table-head"><span class="pro-table-title">考试场次</span><span class="pro-table-tools"><a-button v-if="antdReady" type="primary" @click="resetSessionForm(); $nextTick(()=>{ const el=document.getElementById('sessionFormCard'); if(el) el.scrollIntoView({behavior:'smooth',block:'start'}); const n=document.getElementById('sessionName'); if(n) n.focus({preventScroll:true}); })">+ 新建场次</a-button><button v-else type="button" class="primary" @click="resetSessionForm(); $nextTick(()=>{ const el=document.getElementById('sessionFormCard'); if(el) el.scrollIntoView({behavior:'smooth',block:'start'}); const n=document.getElementById('sessionName'); if(n) n.focus({preventScroll:true}); })">+ 新建场次</button></span></div>
        <div v-if="antdReady" class="pro-table-wrap ql-antd-table-wrap"><a-table class="ql-antd-table" row-key="id" :data-source="examSessions" :pagination="false" :scroll="{x:952}" :size="tableDensity==='compact' ? 'small' : tableDensity==='middle' ? 'middle' : 'large'" :locale="{emptyText:'暂无场次'}" :columns="[{title:'场次',key:'name',width:164,ellipsis:true},{title:'状态',key:'phase',width:88},{title:'开考时间',key:'starts_at',width:160},{title:'时长',key:'duration',width:88},{title:'题数',key:'qcount',width:76},{title:'参与 / 已交卷',key:'participants',width:124},{title:'平均分',key:'avg',width:76},{title:'操作',key:'ops',width:176,fixed:winW>768?'right':undefined}]">
          <template #bodyCell="{column,record:s}">
            <template v-if="column.key==='name'"><b :title="s.name">{{ s.name }}</b></template>
            <template v-else-if="column.key==='phase'"><a-tag :color="s.phase==='ongoing' ? 'processing' : s.phase==='upcoming' ? 'success' : 'default'">{{ {draft:'草稿',upcoming:'未开始',ongoing:'进行中',ended:'已结束'}[s.phase] || s.phase }}</a-tag></template>
            <template v-else-if="column.key==='starts_at'">{{ fmtTime(s.starts_at) }}</template>
            <template v-else-if="column.key==='duration'">{{ s.duration_min }} 分钟</template>
            <template v-else-if="column.key==='qcount'">{{ s.qcount }} 题</template>
            <template v-else-if="column.key==='participants'">{{ s.participants }} / {{ s.submitted_count }}</template>
            <template v-else-if="column.key==='avg'">{{ s.avg_score!==null ? s.avg_score : '—' }}</template>
            <template v-else-if="column.key==='ops'"><div class="admin-ops session-table-ops">
              <button v-if="s.status==='draft'" type="button" class="link-btn" @click="editSession(s)">编辑</button>
              <button v-if="s.status==='draft'" type="button" class="link-btn" @click="sessionOp(s,'publish')">发布</button>
              <button v-if="s.status==='published'" type="button" class="link-btn" @click="sessionOp(s,'close')">关闭</button>
              <button type="button" class="link-btn" @click="loadSessionResults(s)">成绩</button>
              <button type="button" class="link-btn danger-link" @click="sessionOp(s,'delete')">删除</button>
            </div></template>
          </template>
        </a-table></div>
        <template v-else><p v-if="!examSessions.length" class="muted">暂无场次</p>
        <div v-for="s in examSessions" :key="s.id" class="session-row">
          <div class="session-row-head"><b>{{ s.name }}</b><span class="status-dot" :class="s.phase==='ongoing' ? 'is-processing' : s.phase==='upcoming' ? 'is-success' : 'is-default'">{{ {draft:'草稿',upcoming:'未开始',ongoing:'进行中',ended:'已结束'}[s.phase] || s.phase }}</span></div>
          <div class="session-row-meta">{{ fmtTime(s.starts_at) }} 开考 · {{ s.duration_min }} 分钟 · {{ s.qcount }} 题</div>
          <div class="session-row-meta">参与 {{ s.participants }} · 已交卷 {{ s.submitted_count }}<template v-if="s.avg_score!==null"> · 平均分 {{ s.avg_score }}</template></div>
          <div class="admin-ops session-row-ops">
            <button v-if="s.status==='draft'" type="button" class="link-btn" @click="editSession(s)">编辑</button>
            <button v-if="s.status==='draft'" type="button" class="link-btn" @click="sessionOp(s,'publish')">发布</button>
            <button v-if="s.status==='published'" type="button" class="link-btn" @click="sessionOp(s,'close')">关闭</button>
            <button type="button" class="link-btn" @click="loadSessionResults(s)">成绩</button>
            <button type="button" class="link-btn danger-link" @click="sessionOp(s,'delete')">删除</button>
          </div>
        </div>
        </template>
        <template v-if="sessionResults">
          <div class="admin-card-head pro-table-head session-results-head"><span class="pro-table-title">{{ sessionResults.session.name }} · 成绩名单</span><span class="pro-table-tools"><button type="button" @click="exportSessionCsv">导出 CSV</button></span></div>
          <p class="muted">参与 {{ sessionResults.stats.participants }} · 已交卷 {{ sessionResults.stats.submitted_count }}<template v-if="sessionResults.stats.avg_score!==null"> · 平均分 {{ sessionResults.stats.avg_score }} · 最高 {{ sessionResults.stats.max_score }} · 最低 {{ sessionResults.stats.min_score }}</template></p>
          <div v-if="antdReady" class="pro-table-wrap ql-antd-table-wrap"><a-table class="ql-antd-table" row-key="attempt_id" :data-source="sessionResults.results" :pagination="false" :scroll="{x:712}" :size="tableDensity==='compact' ? 'small' : tableDensity==='middle' ? 'middle' : 'large'" :locale="{emptyText:'暂无参与记录'}" :columns="[{title:'用户',key:'user',width:220,ellipsis:true},{title:'状态',key:'status',width:96},{title:'得分',key:'score',width:120},{title:'答对',key:'correct',width:100},{title:'交卷时间',key:'submitted_at',width:176}]">
            <template #bodyCell="{column,record:r}">
              <template v-if="column.key==='user'"><b>{{ r.nickname || r.username }}</b><span v-if="r.nickname" class="muted">（{{ r.username }}）</span></template>
              <template v-else-if="column.key==='status'"><a-tag :color="r.status==='submitted' ? 'success' : 'processing'">{{ r.status==='submitted' ? '已交卷' : '答题中' }}</a-tag></template>
              <template v-else-if="column.key==='score'">{{ r.earned_score }} / {{ r.total_score }}</template>
              <template v-else-if="column.key==='correct'">{{ r.correct_count }} / {{ r.total_count }}</template>
              <template v-else-if="column.key==='submitted_at'">{{ r.submitted_at ? fmtTime(r.submitted_at) : '—' }}</template>
            </template>
          </a-table></div>
          <template v-else><div class="pro-table-wrap"><table class="admin-table admin-card-table">
            <tr><th>用户</th><th>状态</th><th>得分</th><th>答对</th><th>交卷时间</th></tr>
            <tr v-for="r in sessionResults.results" :key="r.attempt_id">
              <td><b>{{ r.nickname || r.username }}</b><span v-if="r.nickname" class="muted">（{{ r.username }}）</span></td>
              <td data-label="状态"><span class="status-dot" :class="r.status==='submitted' ? 'is-success' : 'is-processing'">{{ r.status==='submitted' ? '已交卷' : '答题中' }}</span></td>
              <td data-label="得分">{{ r.earned_score }} / {{ r.total_score }}</td>
              <td data-label="答对">{{ r.correct_count }} / {{ r.total_count }}</td>
              <td data-label="交卷时间">{{ r.submitted_at ? fmtTime(r.submitted_at) : '—' }}</td>
            </tr>
          </table></div>
          <p v-if="!sessionResults.results.length" class="muted">暂无参与记录</p></template>
        </template>
        <a-card v-if="antdReady" id="sessionFormCard" class="session-form session-form-card" :bordered="true">
          <h3>{{ sessionForm.id ? '编辑场次（草稿）' : '新建场次' }}</h3>
          <a-form class="session-antd-form" :model="sessionForm" :layout="winW>=992 ? 'horizontal' : 'vertical'" :label-align="winW>=992 ? 'right' : 'left'" :label-col="winW>=992 ? {flex:'0 0 128px'} : undefined" :wrapper-col="winW>=992 ? {flex:'1 1 0'} : undefined" @submit.prevent>${QL_SESSION_FORM_ITEMS}</a-form>
          <div class="pro-form-foot session-form-foot"><a-button type="primary" @click="saveSession(true)">发布考试</a-button><a-button @click="saveSession(false)">存草稿</a-button><a-button @click="resetSessionForm">取消</a-button></div>
        </a-card>
        <div v-else id="sessionFormCard" class="session-form session-form-card">
          <h3>{{ sessionForm.id ? '编辑场次（草稿）' : '新建场次' }}</h3>
          <div class="pro-form">${QL_SESSION_FORM_ITEMS}</div>
          <div class="pro-form-foot session-form-foot"><button type="button" class="primary" @click="saveSession(true)">发布考试</button><button type="button" @click="saveSession(false)">存草稿</button><button type="button" @click="resetSessionForm">取消</button></div>
        </div>
      </div>
      <div v-if="adminSection==='site'" class="card pro-form-card"><h2>站点设置</h2>
        <div class="pro-form site-form">
          <section class="pro-form-group"><h3 class="pro-form-group-title">基本设置</h3>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsSiteName">站点名称</label>
              <div class="pro-form-control"><a-input v-if="antdReady" id="settingsSiteName" v-model:value="settings.site_name"/><input v-else id="settingsSiteName" v-model="settings.site_name"></div></div>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsBrandTitle">登录页标题</label>
              <div class="pro-form-control"><a-input v-if="antdReady" id="settingsBrandTitle" v-model:value="settings.brand_title" :maxlength="60" placeholder="QuizLab"/><input v-else id="settingsBrandTitle" v-model="settings.brand_title" maxlength="60" placeholder="QuizLab">
              <p class="pro-form-extra">登录页左上角，留空恢复 QuizLab。</p></div></div>
            <div class="pro-form-item"><span class="pro-form-label">开放注册</span>
              <div class="pro-form-control"><button type="button" class="ant-switch" :class="{on: settings.registration_open==='1'}" role="switch" aria-label="开放注册" :aria-checked="settings.registration_open==='1'" @click="settings.registration_open=settings.registration_open==='1'?'0':'1'"><span class="switch-handle"></span></button></div></div>
          </section>
          <section class="pro-form-group"><h3 class="pro-form-group-title">评分与作答</h3>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsMultiStrategy">多选评分</label>
              <div class="pro-form-control"><a-select v-if="antdReady" id="settingsMultiStrategy" v-model:value="settings.multi_strategy"><a-select-option value="strict">严格模式：全部选对才得分</a-select-option><a-select-option value="partial">部分得分：少选按比例，错选不得分</a-select-option><a-select-option value="fixed">固定得分：少选无错选得固定分</a-select-option></a-select><select v-else id="settingsMultiStrategy" v-model="settings.multi_strategy">
                <option value="strict">严格模式：全部选对才得分</option>
                <option value="partial">部分得分：少选按比例，错选不得分</option>
                <option value="fixed">固定得分：少选无错选得固定分</option></select></div></div>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsMultiFixedScore">固定得分</label>
              <div class="pro-form-control"><a-input-number v-if="antdReady" id="settingsMultiFixedScore" class="ql-antd-input-number" :value="settings.multi_fixed_score === '' || settings.multi_fixed_score === null || settings.multi_fixed_score === undefined ? null : +settings.multi_fixed_score" :step="0.5" @update:value="v=>settings.multi_fixed_score=(v===null||v===undefined)?'':v"/><input v-else id="settingsMultiFixedScore" v-model="settings.multi_fixed_score" type="number" step="0.5" inputmode="decimal"><span class="pro-form-unit">分</span></div></div>
            <div class="pro-form-item"><span class="pro-form-label">选项乱序</span>
              <div class="pro-form-control"><button type="button" class="ant-switch" :class="{on: settings.shuffle_options==='1'}" role="switch" aria-label="选项乱序" :aria-checked="settings.shuffle_options==='1'" @click="settings.shuffle_options=settings.shuffle_options==='1'?'0':'1'"><span class="switch-handle"></span></button>
              <p class="pro-form-extra">站点默认，用户可在个人偏好里改。</p></div></div>
          </section>
          <section class="pro-form-group"><h3 class="pro-form-group-title">页脚与公告</h3>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsFooterCopyright">页脚版权</label>
              <div class="pro-form-control"><a-input v-if="antdReady" id="settingsFooterCopyright" v-model:value="settings.footer_copyright" :maxlength="200" placeholder="© {year} {site} 版权所有"/><input v-else id="settingsFooterCopyright" v-model="settings.footer_copyright" maxlength="200" placeholder="© {year} {site} 版权所有">
              <p class="pro-form-extra">留空不显示，{year} 为年份、{site} 为站点名称。</p></div></div>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsFooterIcp">页脚备案号</label>
              <div class="pro-form-control"><a-input v-if="antdReady" id="settingsFooterIcp" v-model:value="settings.footer_icp" :maxlength="200" placeholder="例：苏ICP备xxxxxxxx号"/><input v-else id="settingsFooterIcp" v-model="settings.footer_icp" maxlength="200" placeholder="例：苏ICP备xxxxxxxx号">
              <p class="pro-form-extra">留空不显示。</p></div></div>
            <div class="pro-form-item"><span class="pro-form-label">登录页公告</span>
              <div class="pro-form-control"><button type="button" class="ant-switch" :class="{on: settings.announcement_enabled==='1'}" role="switch" aria-label="显示登录页公告" :aria-checked="settings.announcement_enabled==='1'" @click="settings.announcement_enabled=settings.announcement_enabled==='1'?'0':'1'"><span class="switch-handle"></span></button></div></div>
            <div class="pro-form-item"><label class="pro-form-label" for="settingsAnnouncementText">公告内容</label>
              <div class="pro-form-control"><a-textarea v-if="antdReady" id="settingsAnnouncementText" v-model:value="settings.announcement_text" :maxlength="500" :rows="3" placeholder="例：本周六晚维护，请提前保存进度"/><textarea v-else id="settingsAnnouncementText" v-model="settings.announcement_text" maxlength="500" rows="3" placeholder="例：本周六晚维护，请提前保存进度"></textarea>
              <p class="pro-form-extra">留空不显示，最多 500 字；页脚桌面端全站显示，手机端仅首页。</p></div></div>
          </section>
        </div>
        <div class="pro-form-foot"><a-button v-if="antdReady" type="primary" @click="saveSettings">保存站点设置</a-button><button v-else class="primary" @click="saveSettings">保存站点设置</button></div>
        <p class="muted">题库导入、试题编辑、固定试卷组卷仅管理员可用。数据库备份请使用 php scripts/backup.php，不要在运行期间直接复制数据库文件。</p>
      </div>
      <div v-if="adminSection==='update'" class="card update-card"><h2>系统更新</h2>
        <p class="muted">当前版本 <b>v{{ settings.version || '未知' }}</b>。上传 QuizLab 更新包（zip，上限 {{ settings.update_max_mb || 20 }}MB）。更新前自动备份代码，数据库不变；校验失败或覆盖出错自动回滚。</p>
        <div class="feedback" :class="upd.check && upd.check.has_update && upd.check.dismissed_version!==upd.check.version ? 'ok' : ''" style="margin-bottom:12px">
          <template v-if="upd.check && !updateCheckEnabled()">
            <span>自动检测更新已关闭。</span>
          </template>
          <template v-else-if="upd.check && upd.check.has_update">
            <span>发现新版 <b>v{{ upd.check.version }}</b>（{{ fmtSize(upd.check.asset_size) }}）。<template v-if="upd.check.check_error">最近一次检测失败（{{ upd.check.check_error }}），一键更新需检测成功后才能进行。</template></span>
            <a-button v-if="antdReady" type="primary" :disabled="!!upd.ghPhase || !!upd.phase || !!upd.check.check_error || !upd.check.asset_digest" @click="applyGithubUpdate">{{ upd.ghPhase ? '下载安装中…' : '一键更新' }}</a-button><button v-else type="button" class="primary" :disabled="!!upd.ghPhase || !!upd.phase || !!upd.check.check_error || !upd.check.asset_digest" @click="applyGithubUpdate">{{ upd.ghPhase ? '下载安装中…' : '一键更新' }}</button>
            <a :href="upd.check.release_url" target="_blank" rel="noopener">查看 Release</a>
            <button v-if="upd.check.dismissed_version!==upd.check.version" type="button" class="link-btn" @click="dismissUpdate">不再提醒此版本</button>
            <pre v-if="upd.check.notes" class="muted" style="white-space:pre-wrap;max-height:160px;overflow:auto">{{ upd.check.notes }}</pre>
          </template>
          <template v-else-if="upd.check && upd.check.check_error">
            <span>未能检查新版：{{ upd.check.check_error }}</span>
          </template>
          <template v-else>
            <span>{{ upd.check ? '已是最新版。' : '尚未检测新版。' }}</span>
          </template>
          <div style="margin-top:6px">
            <button v-if="updateCheckEnabled()" type="button" class="link-btn" :disabled="upd.checking" @click="checkUpdate(true)">{{ upd.checking ? '检测中…' : '立即检查' }}</button>
            <button type="button" class="link-btn" @click="toggleUpdateCheck">{{ updateCheckEnabled() ? '关闭自动检测' : '开启自动检测' }}</button>
          </div>
        </div>
        <div class="ant-upload-drag" :class="{'is-dragover': upd.drag}" role="button" tabindex="0"
          @click="$event.currentTarget.querySelector('.upd-file-input').click()"
          @keydown.enter.prevent="$event.currentTarget.querySelector('.upd-file-input').click()"
          @dragenter.prevent="upd.drag=true" @dragover.prevent="upd.drag=true"
          @dragleave.prevent="upd.drag=false" @drop.prevent="onUpdDrop">
          <p class="upload-icon" v-html="icon('upload')"></p>
          <p class="upload-text">点击或拖拽更新包到此处</p>
          <p class="upload-hint">quizlab-vX.Y.Z.zip；仅管理员可用</p>
          <input type="file" accept=".zip" class="upload-input upd-file-input" @click.stop @change="onUpdFileChange">
        </div>
        <div v-if="upd.file" class="upload-file-card">
          <span class="upload-file-icon" v-html="icon('file')"></span>
          <span class="upload-file-meta"><span class="upload-file-name">{{ upd.file.name }}</span><span class="muted">{{ fmtSize(upd.file.size) }}</span></span>
          <button v-if="!upd.phase" type="button" class="link-btn danger-link" @click="clearUpdFile">移除</button>
        </div>
        <div v-if="upd.phase" class="upd-progress" role="status">
          <div class="upd-progress-head">
            <span v-if="upd.phase==='uploading'">上传中… {{ upd.progress }}%</span>
            <span v-else class="ql-inline-loading"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>安装中，请勿关闭页面</span>
          </div>
          <div class="upd-bar"><span :style="{width: (upd.phase==='installing' ? 100 : upd.progress) + '%'}"></span></div>
        </div>
        <div v-if="upd.result" class="feedback ok upd-result">
          <p><b>更新成功：v{{ upd.result.from_version }} → v{{ upd.result.to_version }}</b></p>
          <p class="muted">覆盖 {{ upd.result.files }} 个文件<template v-if="upd.result.ignored">，忽略 {{ upd.result.ignored }} 个无关文件</template>；旧代码备份在 {{ upd.result.backup }}（保留最近 5 份），请刷新页面。</p>
          <p><button class="primary" @click="reloadAfterUpdate">刷新页面</button></p>
        </div>
        <div v-if="upd.error" class="feedback bad upd-result">{{ upd.error }}</div>
        <p><a-button v-if="antdReady" type="primary" :disabled="!upd.file || !!upd.phase" @click="applyUpdate()">{{ upd.phase ? '更新中…' : '开始更新' }}</a-button><button v-else class="primary" :disabled="!upd.file || !!upd.phase" @click="applyUpdate()">{{ upd.phase ? '更新中…' : '开始更新' }}</button></p>
      </div>
    </template>
      </main>
      <footer v-if="footerText" class="site-footer"><span v-if="footerCopyright">{{ footerCopyright }}</span><span v-if="footerCopyright && footerIcp" class="site-footer-sep">·</span><span v-if="footerIcp">{{ footerIcp }}</span></footer>
      <nav v-if="!adminArea" class="bottom-nav">
        <button v-for="[v,label,ic] in bottomItems" :key="v" :class="{active: view===v && !quiz && !report}" @click="go(v)">
          <span class="menu-ic" v-html="icon(ic)"></span><span>{{ label }}</span>
        </button>
      </nav>
    </div>
    </div>
  </div>
  <!-- 后台学习记录详情弹窗：挂在 main 之外，避免 page-anim 动画形成 fixed 包含块把遮罩困在卡片内（v1.9.42） -->
  <div v-if="adminRecordDetail" class="cfg-mask" @click.self="closeAdminRecordDetail">
    <section class="cfg-sheet admin-record-sheet" role="dialog" aria-modal="true" :aria-label="adminRecordDetail.username + ' 学习记录详情'">
      <header class="cfg-head"><h2>{{ adminRecordDetail.username }} · {{ adminRecordDetail.kind==='exam' ? '考试' : '练习' }}详情</h2>
        <button type="button" class="cfg-close" aria-label="关闭" @click="closeAdminRecordDetail" v-html="icon('close')"></button></header>
      <div class="cfg-body admin-record-body">
        <p class="muted">已答 {{ adminRecordDetail.questions.filter(q=>q.selected && q.selected.length).length }}/{{ adminRecordDetail.total_count }} 题</p>
        <div v-for="(q,i) in adminRecordDetail.questions.slice(0, adminRecordDetailLimit)" :key="q.id" class="admin-detail-q">
          <p><b>{{ i+1 }}.</b> {{ q.content }} <span :class="q.is_correct===true ? 'admin-ok' : q.is_correct===false ? 'admin-bad' : 'muted'">{{ q.is_correct===true ? '正确' : q.is_correct===false ? '错误' : '未判分' }}</span></p>
          <p class="muted">作答：{{ (q.selected||[]).join('、') || '未答' }}；答案：{{ (q.answer||[]).join('、') }}</p>
        </div>
        <p v-if="!adminRecordDetail.questions.length" class="muted">暂无试题</p>
        <p v-if="adminRecordDetail.questions.length>adminRecordDetailLimit" class="admin-record-more">
          <button type="button" class="primary" @click="adminRecordDetailLimit+=100">加载更多（已显示 {{ adminRecordDetailLimit }} / {{ adminRecordDetail.questions.length }}）</button></p>
      </div>
    </section>
  </div>
`;
