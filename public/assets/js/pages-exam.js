// 刷题入口与模拟考试页模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Ant Design Vue Phase 5：刷题/模拟考试入口与固定试卷 a-button/a-card、试卷表单 a-input/a-input-number/a-select/a-checkbox、考试场次 a-card + a-tag + a-button；模拟考试仍在刷题模块，每处 v-if="antdReady" 降级，事件不变。
const QL_TPL_EXAM = `    <!-- 刷题入口 -->
    <template v-else-if="view==='practice'">
    <div class="card"><h2>刷题 · {{ curSubjectName }}</h2>
      <div v-if="practice.resume" class="resume-banner">
        <div class="resume-banner-text"><b>{{ practice.resume.title || MODES[practice.resume.mode] || practice.resume.mode }}未完成</b><span class="muted">已答 {{ practice.resume.answered_count || 0 }}/{{ practice.resume.total_count }} 题</span></div>
        <div class="resume-banner-ops"><a-button v-if="antdReady" type="primary" class="resume-banner-btn" @click="resumeQuiz('practice')">继续练习</a-button><button v-else class="primary resume-banner-btn" @click="resumeQuiz('practice')">继续练习</button><a-button v-if="antdReady" class="resume-banner-btn" @click="go('records')">学习记录</a-button><button v-else class="resume-banner-btn" @click="go('records')">学习记录</button></div>
      </div>
      <div v-else class="resume-banner resume-banner-plain">
        <div class="resume-banner-text"><span class="muted">暂无未完成的练习</span></div>
        <div class="resume-banner-ops"><a-button v-if="antdReady" class="resume-banner-btn" @click="go('records')">学习记录</a-button><button v-else class="resume-banner-btn" @click="go('records')">学习记录</button></div>
      </div>
      <div class="subject-row" :class="{'subject-row-scroll': subjects.length>2}">
        <template v-for="s in subjects" :key="s.id">
        <a-button v-if="antdReady" class="subject-chip" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" :title="s.name" @click="selectSubject(s.id)">
          <a-tag v-if="homeSubject==s.id" color="blue" class="ql-antd-tag subject-current-corner">当前</a-tag>
          <span class="subject-name">{{ s.name }}</span><span class="muted subject-chip-meta">{{ s.done_count }}/{{ s.qcount }} 题</span>
        </a-button>
        <button v-else class="subject-chip" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" :title="s.name" @click="selectSubject(s.id)">
          <span v-if="homeSubject==s.id" class="subject-pill current subject-current-corner">当前</span>
          <span class="subject-name">{{ s.name }}</span><span class="muted subject-chip-meta">{{ s.done_count }}/{{ s.qcount }} 题</span>
        </button>
        </template>
      </div>

${ENTRY_GRID}

    </div>
    <div class="card"><h2>模拟考试</h2>
      <h3>随机组卷</h3>
        <p v-if="exam.resume">{{ exam.resume.subject_name || '全部科目' }}有进行中的考试（已答 {{ exam.resume.answered_count || 0 }}/{{ exam.resume.total_count }} 题） <a-button v-if="antdReady" type="primary" @click="resumeQuiz('exam')">继续考试</a-button><button v-else class="primary" @click="resumeQuiz('exam')">继续考试</button></p>
        <p class="muted">{{ examSummary }}</p>
        <p><a-button v-if="antdReady" type="primary" @click="openExamConfig">开始考试</a-button><button v-else class="primary" @click="openExamConfig">开始考试</button></p>
      <h3>固定试卷</h3>
        <template v-for="p in papers" :key="p.id">
        <a-card v-if="antdReady" size="small" class="ql-paper-card"><b>{{ p.name }}</b>
          <span class="muted">{{ p.qcount }} 题 · {{ p.total_score }} 分 · {{ p.config?.duration_min || 60 }} 分钟</span>
          <a-button type="primary" @click="startPaperExam(p.id)">开始考试</a-button>
          <template v-if="isAdmin"><a-button @click="editPaper(p.id)">编辑</a-button>
          <a-button type="link" danger class="link-btn danger-link" @click="delPaper(p.id)">删除</a-button></template></a-card>
        <p v-else><b>{{ p.name }}</b>
          <span class="muted">{{ p.qcount }} 题 · {{ p.total_score }} 分 · {{ p.config?.duration_min || 60 }} 分钟</span>
          <button class="primary" @click="startPaperExam(p.id)">开始考试</button>
          <template v-if="isAdmin"><button @click="editPaper(p.id)">编辑</button>
          <button class="link-btn danger-link" @click="delPaper(p.id)">删除</button></template></p>
        </template>
        <a-empty v-if="antdReady && !papers.length" class="ql-antd-empty" description="暂无固定试卷"/>
        <p v-else-if="!papers.length" class="muted">暂无固定试卷</p>
        <p v-if="isAdmin"><a-button v-if="antdReady" type="primary" @click="openPaperForm">+ 新建试卷</a-button><button v-else class="primary" @click="openPaperForm">+ 新建试卷</button></p>
        <div v-if="isAdmin && paperFormOpen" class="cfg-mask" @click.self="paperFormOpen=false">
        <section class="cfg-sheet ql-form-sheet" role="dialog" aria-modal="true" :aria-label="paperForm.id ? '编辑试卷' : '新建试卷'">
          <header class="cfg-head"><h2>{{ paperForm.id ? '编辑试卷' : '新建试卷' }}</h2><button type="button" class="cfg-close" aria-label="关闭" @click="paperFormOpen=false" v-html="icon('close')"></button></header>
          <div class="cfg-body ql-form-body">
          <label for="paperName">试卷名称</label><a-input v-if="antdReady" id="paperName" v-model:value="paperForm.name" placeholder="例如：古代文学期中模拟"/><input v-else id="paperName" v-model="paperForm.name" placeholder="例如：古代文学期中模拟">
          <label for="paperDuration">时长（分钟）</label><a-input-number v-if="antdReady" id="paperDuration" class="ql-antd-input-number" :value="paperForm.duration_min === '' ? null : paperForm.duration_min" :min="1" @update:value="v => paperForm.duration_min = (v === null || v === undefined) ? '' : v"/><input v-else id="paperDuration" v-model.number="paperForm.duration_min" type="number" min="1" inputmode="numeric">
          <label for="paperSubject">选题科目</label>
          <a-select v-if="antdReady" id="paperSubject" class="ql-antd-select" v-model:value="paperForm.subject_id" @change="loadPaperQuestions"><a-select-option value="">全部科目</a-select-option>
            <a-select-option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</a-select-option></a-select>
          <select v-else id="paperSubject" v-model="paperForm.subject_id" @change="loadPaperQuestions"><option value="">全部科目</option>
            <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</option></select>
          <div class="row"><a-button v-if="antdReady" @click="paperSelectAll(true)">全选</a-button><button v-else @click="paperSelectAll(true)">全选</button>
            <a-button v-if="antdReady" @click="paperSelectAll(false)">全不选</a-button><button v-else @click="paperSelectAll(false)">全不选</button><span class="muted">{{ paperSummary }}</span></div>
          <div class="qtable-wrap" v-if="paperQuestions.length"><table class="qtable">
            <thead><tr><th class="col-check"></th><th class="col-no">序号</th><th>题干</th><th>科目</th><th>章节</th><th>题型</th><th>难度</th><th class="col-score">分值</th></tr></thead>
            <tbody>
              <template v-for="(q,i) in paperPaged" :key="q.id">
                <tr>
                  <td class="col-check"><a-checkbox v-if="antdReady" v-model:checked="paperPicks[q.id]"/><input v-else type="checkbox" v-model="paperPicks[q.id]"></td>
                  <td class="col-no">{{ (tablePage.paper-1)*tablePageSize + i + 1 }}</td>
                  ${stemCell('paper')}
                  <td class="col-subject" :title="q.subject_name">{{ q.subject_name }}</td><td>{{ q.chapter_name || '—' }}</td>
                  ${typeCell}${diffCell}
                  <td class="col-score"><a-input-number v-if="antdReady" class="paper-score ql-antd-input-number" :value="paperScores[q.id] === '' || paperScores[q.id] === undefined ? null : paperScores[q.id]" :min="0" :step="0.5" title="分值" @update:value="v => paperScores[q.id] = (v === null || v === undefined) ? '' : v"/><input v-else type="number" class="paper-score" v-model.number="paperScores[q.id]" min="0" step="0.5" title="分值"></td>
                </tr>
                ${detailRow('paper', 8, `<p><span class="q-detail-label">答案</span>{{ fmtAns(q) }}</p>`)}
              </template>
            </tbody></table></div>
          ${pager('paper')}
          <p v-if="!paperQuestions.length" class="muted"><a-button v-if="antdReady" @click="loadPaperQuestions">加载试题</a-button><button v-else type="button" @click="loadPaperQuestions">加载试题</button></p>
          <p><a-button v-if="antdReady" type="primary" @click="savePaper">保存试卷</a-button><button v-else class="primary" @click="savePaper">保存试卷</button>
          <a-button v-if="antdReady" @click="resetPaperForm">取消编辑</a-button><button v-else @click="resetPaperForm">取消编辑</button></p>
          </div>
        </section>
        </div>
    </div>
    </template>

    <!-- 考试场次（v1.9.78）：管理员发布、统一开考 -->
    <template v-else-if="view==='exam'">
      <div class="card"><h2>考试</h2>
        <a-empty v-if="antdReady && !examSessions.length" class="ql-antd-empty" description="暂无考试场次"/>
        <p v-else-if="!examSessions.length" class="muted">暂无考试场次</p>
        <template v-for="s in examSessions" :key="s.id">
        <a-card v-if="antdReady" class="resume-banner ql-antd-card-flat ql-session-card">
          <div class="resume-banner-text">
            <b>{{ s.name }}</b>
            <span class="muted">{{ fmtTime(s.starts_at) }} 开考 · {{ s.duration_min }} 分钟</span>
            <span v-if="s.phase==='submitted' && !s.result_hidden" class="muted">成绩 {{ s.my_score }} / {{ s.my_total }} 分 · 答对 {{ s.my_correct }} / {{ s.my_total_count }}</span>
            <span v-else-if="s.phase==='submitted' && s.result_hidden" class="muted">已交卷，成绩将在考试结束后公布</span>
          </div>
          <a-tag class="ql-antd-tag ql-session-tag" :color="s.phase==='open' || s.phase==='doing' ? 'processing' : s.phase==='submitted' ? 'success' : 'default'">{{ s.phase==='upcoming' ? sessionPhaseText(s) : ({open:'进行中',doing:'答题中',submitted:'已交卷',ended:'已结束'}[s.phase] || s.phase) }}</a-tag>
          <div class="resume-banner-ops">
            <a-button v-if="s.phase==='open'" type="primary" class="resume-banner-btn" @click="startSession(s)">进入考试</a-button>
            <a-button v-else-if="s.phase==='doing'" type="primary" class="resume-banner-btn" @click="startSession(s)">继续考试</a-button>
          </div>
        </a-card>
        <div v-else class="resume-banner">
          <div class="resume-banner-text">
            <b>{{ s.name }}</b>
            <span class="muted">{{ fmtTime(s.starts_at) }} 开考 · {{ s.duration_min }} 分钟</span>
            <span v-if="s.phase==='upcoming'" class="muted">{{ sessionPhaseText(s) }}</span>
            <span v-if="s.phase==='submitted' && !s.result_hidden" class="muted">成绩 {{ s.my_score }} / {{ s.my_total }} 分 · 答对 {{ s.my_correct }} / {{ s.my_total_count }}</span>
            <span v-else-if="s.phase==='submitted' && s.result_hidden" class="muted">已交卷，成绩将在考试结束后公布</span>
          </div>
          <div class="resume-banner-ops">
            <button v-if="s.phase==='open'" class="primary resume-banner-btn" @click="startSession(s)">进入考试</button>
            <button v-else-if="s.phase==='doing'" class="primary resume-banner-btn" @click="startSession(s)">继续考试</button>
          </div>
        </div>
        </template>
      </div>
    </template>
`;
