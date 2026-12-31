// 刷题入口与模拟考试页模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
const QL_TPL_EXAM = `    <!-- 刷题入口 -->
    <div v-else-if="view==='practice'" class="card"><h2>刷题 · {{ curSubjectName }}</h2>
      <div v-if="practice.resume" class="resume-banner">
        <div class="resume-banner-text"><b>{{ practice.resume.title || MODES[practice.resume.mode] || practice.resume.mode }}未完成</b><span class="muted">已答 {{ practice.resume.answered_count || 0 }}/{{ practice.resume.total_count }} 题</span></div>
        <div class="resume-banner-ops"><button class="primary resume-banner-btn" @click="resumeQuiz('practice')">继续练习</button><button class="resume-banner-btn" @click="go('records')">学习记录</button></div>
      </div>
      <div v-else class="resume-banner resume-banner-plain">
        <div class="resume-banner-text"><span class="muted">暂无未完成的练习</span></div>
        <div class="resume-banner-ops"><button class="resume-banner-btn" @click="go('records')">学习记录</button></div>
      </div>
      <div class="subject-row" :class="{'subject-row-scroll': subjects.length>2}">
        <button v-for="s in subjects" :key="s.id" class="subject-chip" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" :title="s.name" @click="selectSubject(s.id)">
          <span v-if="homeSubject==s.id" class="subject-pill current subject-current-corner">当前</span>
          <span class="subject-name">{{ s.name }}</span><span class="muted subject-chip-meta">{{ s.done_count }}/{{ s.qcount }} 题</span>
        </button>
      </div>

${ENTRY_GRID}

    </div>

    <!-- 考试 -->
    <template v-else-if="view==='exam'">
      <div class="card"><h2>模拟考试 · 随机组卷</h2>
        <p v-if="exam.resume">{{ exam.resume.subject_name || '全部科目' }}有进行中的考试（已答 {{ exam.resume.answered_count || 0 }}/{{ exam.resume.total_count }} 题） <button class="primary" @click="resumeQuiz('exam')">继续考试</button></p>
        <p class="muted">{{ examSummary }}</p>
        <p><button class="primary" @click="openExamConfig">开始考试</button></p>
      </div>
      <div class="card"><h2>固定试卷</h2>
        <p v-for="p in papers" :key="p.id"><b>{{ p.name }}</b>
          <span class="muted">{{ p.qcount }} 题 · {{ p.total_score }} 分 · {{ p.config?.duration_min || 60 }} 分钟</span>
          <button class="primary" @click="startPaperExam(p.id)">开始考试</button>
          <template v-if="isAdmin"><button @click="editPaper(p.id)">编辑</button>
          <button class="link-btn danger-link" @click="delPaper(p.id)">删除</button></template></p>
        <p v-if="!papers.length" class="muted">暂无固定试卷</p>
        <template v-if="isAdmin">
          <h3>{{ paperForm.id ? '编辑试卷' : '新建试卷' }}</h3>
          <label for="paperName">试卷名称</label><input id="paperName" v-model="paperForm.name" placeholder="例如：古代文学期中模拟">
          <label for="paperDuration">时长（分钟）</label><input id="paperDuration" v-model.number="paperForm.duration_min" type="number" min="1" inputmode="numeric">
          <label for="paperSubject">选题科目</label>
          <select id="paperSubject" v-model="paperForm.subject_id" @change="loadPaperQuestions"><option value="">全部科目</option>
            <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</option></select>
          <div class="row"><button @click="paperSelectAll(true)">全选</button>
            <button @click="paperSelectAll(false)">全不选</button><span class="muted">{{ paperSummary }}</span></div>
          <div class="qtable-wrap" v-if="paperQuestions.length"><table class="qtable">
            <thead><tr><th class="col-check"></th><th class="col-no">序号</th><th>题干</th><th>科目</th><th>章节</th><th>题型</th><th>难度</th><th class="col-score">分值</th></tr></thead>
            <tbody>
              <template v-for="(q,i) in paperPaged" :key="q.id">
                <tr>
                  <td class="col-check"><input type="checkbox" v-model="paperPicks[q.id]"></td>
                  <td class="col-no">{{ (tablePage.paper-1)*tablePageSize + i + 1 }}</td>
                  ${stemCell('paper')}
                  <td class="col-subject" :title="q.subject_name">{{ q.subject_name }}</td><td>{{ q.chapter_name || '—' }}</td>
                  ${typeCell}${diffCell}
                  <td class="col-score"><input type="number" class="paper-score" v-model.number="paperScores[q.id]" min="0" step="0.5" title="分值"></td>
                </tr>
                ${detailRow('paper', 8, `<p><span class="q-detail-label">答案</span>{{ fmtAns(q) }}</p>`)}
              </template>
            </tbody></table></div>
          ${pager('paper')}
          <p v-if="!paperQuestions.length" class="muted"><button type="button" @click="loadPaperQuestions">加载试题</button></p>
          <p><button class="primary" @click="savePaper">保存试卷</button>
          <button @click="resetPaperForm">取消编辑</button></p>
        </template>
      </div>
    </template>
`;
