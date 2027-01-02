// 答题页与成绩报告模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Ant Design Vue Phase 5：仅换外围展示——结束/上一题/下一题/交卷与答题卡题号 a-button、顶部与答题卡进度 a-progress、题型 a-tag、设置 a-switch、加载 a-spin、报告按钮/a-tag；选项点击、计时显示、保存/判分/交卷逻辑与事件原样不动，沉浸答题保留。每处 v-if="antdReady" 降级。
const QL_TPL_QUIZ = `    <!-- 答题 -->
    <div v-if="quiz" class="card quiz-card">
      <!-- 答题专用顶栏：返回 + 练习名称 + 设置（自动提交/自动下一题收在设置里） -->
      <div class="qm-head">
        <button type="button" class="qm-icon-btn" aria-label="返回首页" @click="go('home')" v-html="icon('back')"></button>
        <div class="qm-title">{{ quiz.kind==='exam' ? (quiz.attempt.session_name || (quiz.attempt.paper_name ? '固定试卷 · '+quiz.attempt.paper_name : '模拟考试')) : (quiz.attempt.title || MODES[quiz.attempt.mode] || quiz.attempt.mode) }}</div>
        <a-button v-if="antdReady && quiz.kind==='practice'" class="qm-end-btn" :disabled="quiz.finishing" @click="finishPractice">{{ quiz.finishing ? '结束中…' : '结束练习' }}</a-button>
        <button v-else-if="quiz.kind==='practice'" type="button" class="qm-end-btn" :disabled="quiz.finishing" @click="finishPractice">{{ quiz.finishing ? '结束中…' : '结束练习' }}</button>
        <button type="button" class="qm-icon-btn" aria-label="答题设置" @click="quizSheet=true" v-html="icon('gear')"></button>
      </div>
      <!-- 本次进度：已答题数 / 总题数（沿用已答状态，跳题回看不重复计数） -->
      <a-progress v-if="antdReady" class="qm-progress qm-progress-top ql-antd-progress" :percent="quizProgressBarPct" :show-info="false" status="normal" :stroke-width="4" aria-label="本次已答进度"/>
      <div v-else class="qm-progress qm-progress-top" role="progressbar" aria-label="本次已答进度" aria-valuemin="0" :aria-valuemax="quiz.attempt.total_count" :aria-valuenow="quizDone">
        <span :style="{width: quizProgressBarPct + '%'}"></span>
      </div>
      <div v-if="quizSheet" class="qm-sheet-mask" @click.self="quizSheet=false">
        <div class="qm-sheet" role="dialog" aria-label="答题设置">
          <div class="qm-sheet-head"><span>答题设置</span>
            <button type="button" class="qm-icon-btn" aria-label="关闭" @click="quizSheet=false" v-html="icon('close')"></button></div>
          <div class="qm-sheet-row"><span>自动下一题</span>
            <a-switch v-if="antdReady" class="ql-antd-switch" aria-label="自动下一题" :checked="practicePrefs.autoNext" @change="togglePracticePref('autoNext')"/>
            <button v-else type="button" class="ant-switch" :class="{on: practicePrefs.autoNext}" role="switch" :aria-checked="practicePrefs.autoNext" @click="togglePracticePref('autoNext')"><span class="switch-handle"></span></button></div>
          <p class="muted qm-sheet-note">练习：单选/判断答对自动下一题、答错停留看反馈；多选点下一题先判分看反馈，再点下一题切题。{{ isMemorize() ? '背题模式直接显示参考答案。' : '' }}<br>考试：选答自动下一题；多选点选即自动保存，交卷后统一判分。</p>
        </div>
      </div>
      <div class="quiz-layout">
      <div class="quiz-main">
      <div class="qm-meta">
        <div class="qm-type-row">
          <a-tag v-if="antdReady" color="blue" class="ql-antd-tag">{{ curQ ? TYPE[curQ.type] : '加载中' }}</a-tag>
          <span v-else class="qm-type-pill">{{ curQ ? TYPE[curQ.type] : '加载中' }}</span>
          <a-tag v-if="antdReady && quiz.kind==='exam'" class="ql-antd-tag qm-timer-tag" :color="timerLow ? 'error' : 'blue'">{{ timerText }}</a-tag>
          <span v-else-if="quiz.kind==='exam'" class="qm-timer" :class="{low: timerLow}">{{ timerText }}</span>
          <span class="qm-count">已答 {{ quizDone }} / {{ quiz.attempt.total_count }} · 第 {{ quiz.idx+1 }} 题</span>
          <span v-if="curQ && curQ._grading" class="ql-grading"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>判分中</span>
          <button v-if="quiz.kind==='exam' && curQ" type="button" class="qm-fav-btn" :class="{active: curQ.marked}" :disabled="quiz.submittingExam" :aria-pressed="!!curQ.marked" :aria-label="curQ.marked ? '取消标记存疑' : '标记存疑'" :title="curQ.marked ? '已标记存疑' : '标记存疑'" @click="toggleMark"><span class="btn-ic" v-html="icon('wrongbook')"></span></button>
          <button v-if="curQ" type="button" class="qm-fav-btn" :class="{active: curQ.fav}" :aria-pressed="!!curQ.fav" :aria-label="curQ.fav ? '取消收藏本题' : '收藏本题'" :title="curQ.fav ? '已收藏' : '收藏'" @click="toggleFav(curQ.question_id)"><span class="btn-ic" v-html="icon('star')"></span></button>
        </div>
      </div>
      <div v-if="quiz.kind==='exam' && examSaveFailed" class="feedback bad">
        有 {{ examSaveFailed }} 道题的作答未保存成功，已保留待重试，保存成功前不能手动交卷。<template v-if="quiz.saveConflict">（含 {{ quiz.saveConflict }} 道与服务器答案不一致，可能在其他标签页作答过）</template>退出再续考也会恢复。
        <a-button v-if="antdReady" size="small" @click="retryFailedSaves(quiz)">重试保存</a-button><button v-else type="button" @click="retryFailedSaves(quiz)">重试保存</button>
      </div>
      <div v-if="quiz.kind==='practice' && quiz.practiceFailed" class="feedback bad">
        有 {{ quiz.practiceFailed }} 道作答未保存成功，请重试后再结束练习。
        <a-button v-if="antdReady" size="small" @click="retryPracticeFailures(quiz)">重试提交</a-button><button v-else type="button" @click="retryPracticeFailures(quiz)">重试提交</button>
      </div>
      <div v-if="quiz.submittingExam && quiz.saveState==='saving'" class="feedback ql-inline-loading"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>保存中…</div>
      <div v-else-if="quiz.submittingExam" class="feedback ql-inline-loading"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>交卷中，请勿重复操作</div>
      <div v-if="!curQ && currentChunkError" class="feedback bad" role="alert">试题加载失败，请检查网络后重试。<a-button v-if="antdReady" size="small" @click="ensureChunk(quiz.idx)">重试</a-button><button v-else type="button" @click="ensureChunk(quiz.idx)">重试</button></div>
      <div v-else-if="quizLoading || !curQ" class="q-content muted ql-inline-loading"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>加载中…</div>
      <div v-else class="q-anim" :key="quiz.attempt.id + '-' + quiz.idx" :class="quizDir >= 0 ? 'q-dir-next' : 'q-dir-prev'">
      <div class="q-content">{{ curQ.content }}</div>
      <div v-if="curQ.invalid_snapshot" class="feedback bad" role="alert">本题信息损坏，无法作答，请跳过。<span v-if="quiz.kind==='exam'">交卷时本题按零分结算，不计入累计练习与错题。</span></div>
      <button v-for="(o,i) in curQ.options" :key="o.id" :class="optClass(curQ,o)" :disabled="quiz.submittingExam || quiz.finishing || curQ._grading" :aria-busy="curQ._grading ? 'true' : undefined" :aria-pressed="curQ.selected.includes(o.id)" @click="pick(o.id)">
        <span class="opt-mark" :class="[{square: curQ.type==='multiple'}, optResult(curQ,o) ? optResult(curQ,o).cls : '']" aria-hidden="true"><span v-if="optResult(curQ,o)" class="opt-mark-icon" v-html="icon(optResult(curQ,o).icon)"></span></span><span class="letter">{{ curQ.type==='boolean' ? '' : String.fromCharCode(65+i)+'.' }}</span><span class="opt-text">{{ o.text }}</span>
        <span v-if="optTag(curQ,o)" class="opt-tag" :class="{missed: optTag(curQ,o)==='漏选'}">{{ optTag(curQ,o) }}</span>
        <span v-if="optResult(curQ,o)" class="opt-state" :class="optResult(curQ,o).cls" v-html="icon(optResult(curQ,o).icon)"></span>
      </button>
      <!-- 多选复盘图例：选对/漏选/选错与选项标签、边框对应 -->
      <div v-if="curQ.type==='multiple' && curQ.is_correct!==null" class="opt-legend" aria-label="选项状态说明">
        <span><i class="lg picked-correct"></i>选对</span><span><i class="lg missed"></i>漏选</span><span><i class="lg picked-wrong"></i>选错</span>
      </div>
      <!-- 反馈：简短文字+图标，正确答案同行，解析另起一段；卡片颜色随对错 -->
      <div v-if="showFeedback(curQ)" class="qm-feedback" :class="isMemorize() ? 'memorize' : feedbackState(curQ)">
        <div class="qm-feedback-row">
          <span v-if="!isMemorize()" class="qm-result" :class="feedbackState(curQ)">{{ feedbackState(curQ)==='ok' ? '回答正确' : feedbackState(curQ)==='partial' ? '回答不完整 · 漏选' : '回答错误' }}<span class="feedback-ic" :class="feedbackState(curQ)" v-html="icon(feedbackState(curQ)==='ok' ? 'check' : feedbackState(curQ)==='partial' ? 'warn' : 'error')"></span></span>
          <span v-else class="qm-result ok">参考答案</span>
          <span class="qm-answer">正确答案：{{ fmtAns(curQ) }}</span>
        </div>
        <div v-if="curQ.explanation" class="qm-exp"><h3>解析</h3><p>{{ curQ.explanation }}</p></div>
        <p v-else-if="!isMemorize()" class="qm-exp-none">本题未提供解析。</p>
      </div>
      <!-- 题库/章节标题在题目（选项与解析）下方，解析弹出时位于标题上方 -->
      <p v-if="curQ.subject_name || curQ.chapter_name" class="qm-chapter qm-chapter-below">{{ [curQ.subject_name, curQ.chapter_name].filter(Boolean).join(' · ') }}</p>
      </div>
      <p class="quiz-card-toggle"><a-button v-if="antdReady" type="text" @click="showCard=!showCard">{{ showCard ? '收起答题卡' : '展开答题卡' }}（已答 {{ quizDone }}/{{ quiz.attempt.total_count }}）</a-button><button v-else @click="showCard=!showCard">{{ showCard ? '收起答题卡' : '展开答题卡' }}（已答 {{ quizDone }}/{{ quiz.attempt.total_count }}）</button></p>
      <!-- 底部固定操作（练习/考试统一）：上一题 / 下一题 / 结束或交卷，无提交按钮；
           考试多选点选自动保存、下一题直接切；练习多选下一题先判分停留、再点切题；单选判断选答自动下一题 -->
      <div class="row quiz-actions">
        <a-button v-if="antdReady" @click="move(-1)" :disabled="quiz.idx===0">上一题</a-button>
        <button v-else @click="move(-1)" :disabled="quiz.idx===0">上一题</button>
        <template v-if="quiz.idx<quiz.attempt.total_count-1">
          <a-button v-if="antdReady" type="primary" @click="move(1)">下一题</a-button>
          <button v-else class="primary" @click="move(1)">下一题</button>
        </template>
        <template v-if="quiz.kind==='practice'">
          <template v-if="quiz.idx>=quiz.attempt.total_count-1">
            <a-button v-if="antdReady" type="primary" :disabled="quiz.finishing" @click="finishPractice">{{ quiz.finishing ? '结束中…' : '结束练习' }}</a-button>
            <button v-else class="primary" :disabled="quiz.finishing" @click="finishPractice">{{ quiz.finishing ? '结束中…' : '结束练习' }}</button>
          </template>
          <template v-else>
            <a-button v-if="antdReady" class="quiz-finish-btn" :disabled="quiz.finishing" @click="finishPractice">{{ quiz.finishing ? '结束中…' : '结束练习' }}</a-button>
            <button v-else class="quiz-finish-btn" :disabled="quiz.finishing" @click="finishPractice">{{ quiz.finishing ? '结束中…' : '结束练习' }}</button>
          </template>
        </template>
        <template v-else>
          <template v-if="quiz.idx>=quiz.attempt.total_count-1">
            <a-button v-if="antdReady" type="primary" :disabled="quiz.submittingExam" @click="submitExam(false)">{{ quiz.submittingExam ? '交卷中…' : '交卷' }}</a-button>
            <button v-else class="primary" :disabled="quiz.submittingExam" @click="submitExam(false)">{{ quiz.submittingExam ? '交卷中…' : '交卷' }}</button>
          </template>
          <template v-else>
            <a-button v-if="antdReady" :disabled="quiz.submittingExam" @click="submitExam(false)">{{ quiz.submittingExam ? '交卷中…' : '交卷' }}</a-button>
            <button v-else :disabled="quiz.submittingExam" @click="submitExam(false)">{{ quiz.submittingExam ? '交卷中…' : '交卷' }}</button>
          </template>
        </template>
      </div>
      </div>
      <!-- 答题卡：宽屏侧栏，窄屏底部抽屉 -->
      <aside v-if="showCard || isWideQuiz" class="answer-card-wrap" @click.self="showCard=false">
      <div class="answer-card-sheet" role="dialog" aria-label="答题卡">
      <div class="answer-card-head"><span>答题卡<span class="answer-card-head-count"> · 已答 {{ quizDone }}/{{ quiz.attempt.total_count }}</span></span><button type="button" class="qm-icon-btn answer-card-close" aria-label="关闭答题卡" @click="showCard=false" v-html="icon('close')"></button></div>
      <div class="answer-card-progress">
        <div class="answer-card-progress-row"><span>已答 {{ quizDone }} / {{ quiz.attempt.total_count }}</span><span>{{ quizProgressLabel }}</span></div>
        <a-progress v-if="antdReady" class="answer-card-progress-bar ql-antd-progress" :percent="quizProgressBarPct" :show-info="false" status="normal" :stroke-width="6" aria-label="答题卡已答进度"/>
        <div v-else class="answer-card-progress-bar" role="progressbar" aria-label="答题卡已答进度" aria-valuemin="0" :aria-valuemax="quiz.attempt.total_count" :aria-valuenow="quizDone"><span :style="{width: quizProgressBarPct + '%'}"></span></div>
      </div>
      <div class="answer-card-tabs" role="tablist" aria-label="答题卡筛选">
        <button type="button" role="tab" :aria-selected="cardFilter==='all'" :class="{active: cardFilter==='all'}" @click="cardFilter='all'">全部 {{ cardCounts.all }}</button>
        <button type="button" role="tab" :aria-selected="cardFilter==='unanswered'" :class="{active: cardFilter==='unanswered'}" @click="cardFilter='unanswered'">未答 {{ cardCounts.unanswered }}</button>
        <button type="button" role="tab" :aria-selected="cardFilter==='fav'" :class="{active: cardFilter==='fav'}" @click="cardFilter='fav'">收藏 {{ cardCounts.fav }}</button>
      </div>
      <div class="answer-card">
        <template v-for="i in cardWindow" :key="i">
        <a-button v-if="antdReady"
          :class="{done: quiz.states ? (quiz.states[i]==='a' || quiz.states[i]==='b') : (quiz.attempt.questions[i] && quiz.attempt.questions[i].selected.length), marked: quiz.states ? (quiz.states[i]==='m' || quiz.states[i]==='b') : (quiz.attempt.questions[i] && quiz.attempt.questions[i].marked), current: i===quiz.idx}"
          :aria-label="'第 '+(i+1)+' 题' + ((quiz.states && (quiz.states[i]==='a' || quiz.states[i]==='b')) ? '，已答' : '，未答') + ((quiz.states && (quiz.states[i]==='m' || quiz.states[i]==='b')) ? '，已标记' : '')" @click="jump(i)">{{ i+1 }}</a-button>
        <button v-else
          :class="{done: quiz.states ? (quiz.states[i]==='a' || quiz.states[i]==='b') : (quiz.attempt.questions[i] && quiz.attempt.questions[i].selected.length), marked: quiz.states ? (quiz.states[i]==='m' || quiz.states[i]==='b') : (quiz.attempt.questions[i] && quiz.attempt.questions[i].marked), current: i===quiz.idx}"
          :aria-label="'第 '+(i+1)+' 题' + ((quiz.states && (quiz.states[i]==='a' || quiz.states[i]==='b')) ? '，已答' : '，未答') + ((quiz.states && (quiz.states[i]==='m' || quiz.states[i]==='b')) ? '，已标记' : '')" @click="jump(i)">{{ i+1 }}</button>
        </template>
      </div>
      <div class="answer-card-legend" aria-label="答题卡状态说明">
        <span><i class="lg done"></i>已答</span><span><i class="lg current"></i>当前</span><span><i class="lg marked"></i>标记</span><span><i class="lg"></i>未答</span>
      </div>
      <p v-if="!cardWindow.length" class="muted answer-card-empty">{{ cardFilter==='fav' ? '本场暂无收藏试题' : '暂无未答试题' }}</p>
      <p v-if="quiz.attempt.total_count>200" class="muted answer-card-note">仅显示当前题附近题号</p>
      </div></aside>
      </div>
    </div>

    <!-- 报告：result 结果页（交卷/练习完成）与 detail 详情页（学习记录） -->
    <template v-else-if="report">
      <div v-if="reportMode==='result'" class="card report-result">
        <div class="result-icon" :class="report.save_warning ? 'warn' : 'ok'" v-html="icon(report.save_warning ? 'warn' : 'check')"></div>
        <h2>{{ report.save_warning ? (report.kind==='exam' ? '交卷成功，有作答未保存' : '练习完成，有作答未保存') : (report.kind==='exam' ? '交卷成功' : '练习完成') }}</h2>
        <p v-if="report.result_hidden" class="muted">成绩将在考试结束后公布。</p>
        <p v-else class="muted">得分 {{ report.earned_score }} / {{ report.total_score }} · 答对 {{ report.correct_count }} / {{ report.total_count }} · 正确率 {{ pct(report.total_count, report.correct_count) }}%</p>
        <div v-if="report.save_warning" class="feedback bad"><span class="feedback-ic bad" v-html="icon('warn')"></span>本场交卷时有 {{ (report.save_failed_question_ids || []).length || '' }} 道作答未能保存成功，成绩按服务器已保存的答案计算，未保存的作答不计分。</div>
        <div class="result-panel">
          <div class="desc-grid">
            <div><span class="desc-label">{{ report.kind==='exam' ? '考试名称' : '练习名称' }}：</span>{{ reportTitle }}</div>
            <div><span class="desc-label">科目：</span>{{ report.subject_name || '全部科目' }}</div>
            <div><span class="desc-label">用时：</span>{{ reportDuration }}</div>
          </div>
          <a-steps v-if="antdReady" class="result-steps" :current="1" size="small"><a-step title="已开始" :description="fmtTime(report.started_at)"/><a-step :title="report.kind==='exam' ? '已交卷' : '已完成'" :description="report.submitted_at ? fmtTime(report.submitted_at) : '—'"/></a-steps>
          <ol v-else class="steps">
            <li class="done"><span class="step-icon" aria-hidden="true" v-html="icon('tick')"></span><div class="step-main"><span class="step-title">已开始</span><small>{{ fmtTime(report.started_at) }}</small></div></li>
            <li class="done current"><span class="step-icon" aria-hidden="true" v-html="icon('tick')"></span><div class="step-main"><span class="step-title">{{ report.kind==='exam' ? '已交卷' : '已完成' }}</span><small>{{ report.submitted_at ? fmtTime(report.submitted_at) : '—' }}</small></div></li>
          </ol>
        </div>
        <p class="result-actions"><template v-if="!report.result_hidden"><a-button v-if="antdReady" type="primary" @click="reportMode='detail'; reportTab='all'">查看报告</a-button><button v-else class="primary" @click="reportMode='detail'; reportTab='all'">查看报告</button></template> <a-button v-if="antdReady" @click="go('home')">返回首页</a-button><button v-else @click="go('home')">返回首页</button> <a-button v-if="antdReady" @click="go('wrong')">看错题本</a-button><button v-else @click="go('wrong')">看错题本</button></p>
      </div>
      <template v-else>
      <div class="card report-head">
        <div class="report-head-top"><h2>{{ reportTitle }}</h2>
          <div class="report-head-ops"><a-button v-if="antdReady" @click="go('wrong')">看错题本</a-button><button v-else @click="go('wrong')">看错题本</button> <a-button v-if="antdReady" type="primary" @click="go(view==='records' ? 'records' : 'home')">{{ view==='records' ? '返回学习记录' : '返回首页' }}</a-button><button v-else class="primary" @click="go(view==='records' ? 'records' : 'home')">{{ view==='records' ? '返回学习记录' : '返回首页' }}</button></div>
        </div>
        <div v-if="report.save_warning" class="feedback bad"><span class="feedback-ic bad" v-html="icon('warn')"></span>本场交卷时有 {{ (report.save_failed_question_ids || []).length || '' }} 道作答未能保存成功，成绩按服务器已保存的答案计算，未保存的作答不计分。</div>
        <div class="report-head-body">
          <div class="desc-grid">
            <div><span class="desc-label">类型：</span>{{ report.kind==='exam' ? (report.session_id ? '考试场次' : '模拟考试') : '练习' }}</div>
            <div><span class="desc-label">科目：</span>{{ report.subject_name || '全部科目' }}</div>
            <div><span class="desc-label">开始时间：</span>{{ fmtTime(report.started_at) }}</div>
            <div><span class="desc-label">{{ report.kind==='exam' ? '交卷时间' : '完成时间' }}：</span>{{ report.submitted_at ? fmtTime(report.submitted_at) : '—' }}</div>
            <div><span class="desc-label">题量：</span>{{ report.total_count }} 题</div>
            <div><span class="desc-label">状态：</span><a-tag v-if="antdReady" color="success" class="ql-antd-tag">已完成</a-tag><span v-else class="status-dot is-success">已完成</span></div>
          </div>
          <div class="report-stats">
            <div><div class="muted">得分</div><div class="stat-num">{{ report.earned_score }}<span class="stat-suffix"> / {{ report.total_score }}</span></div></div>
            <div><div class="muted">正确率</div><div class="stat-num">{{ pct(report.total_count, report.correct_count) }}<span class="stat-suffix">%</span></div></div>
          </div>
        </div>
      </div>
      <div class="card"><h3 class="report-card-title">作答进度</h3>
        <ol class="steps">
          <li class="done"><span class="step-icon" aria-hidden="true" v-html="icon('tick')"></span><div class="step-main"><span class="step-title">已开始</span><small>{{ fmtTime(report.started_at) }}</small></div></li>
          <li class="done current"><span class="step-icon" aria-hidden="true" v-html="icon('tick')"></span><div class="step-main"><span class="step-title">{{ report.kind==='exam' ? '已交卷' : '已完成' }}</span><small>{{ report.submitted_at ? fmtTime(report.submitted_at) : '—' }}</small></div></li>
        </ol>
      </div>
      <div class="card"><h3 class="report-card-title">成绩概览</h3>
        <div class="desc-grid">
          <div v-for="t in reportTypeStats" :key="t.type"><span class="desc-label">{{ t.label }}：</span>答对 {{ t.correct }} / {{ t.total }} · 得分 {{ t.earned }} / {{ t.max }}</div>
        </div>
      </div>
      <div class="record-tabs report-tabs" role="tablist">
        <button type="button" role="tab" :aria-selected="reportTab==='all'" :class="{active: reportTab==='all'}" @click="reportTab='all'; tablePage.report=1; tableJump.report=1; expandedQ.report=null">全部试题 <span>{{ report.total_count }}</span></button>
        <button type="button" role="tab" :aria-selected="reportTab==='wrong'" :class="{active: reportTab==='wrong'}" @click="reportTab='wrong'; tablePage.report=1; tableJump.report=1; expandedQ.report=null">只看错题 <span>{{ report.total_count - report.correct_count }}</span></button>
      </div>
      <p v-if="!reportQuestions.length" class="muted">暂无错题</p>
      <template v-else>
      ${tableHead('试题列表', "tablePage.report=1; expandedQ.report=null")}
      <div class="qtable-wrap compact-qtable-wrap report-table-wrap"><table class="qtable compact-qtable report-qtable">
        <thead><tr><th class="col-no">序号</th><th class="col-stem-h">题干</th><th class="col-chapter">章节</th><th class="col-type">题型</th><th class="col-result">结果</th><th class="col-score">得分</th><th class="col-ops">操作</th></tr></thead>
        <tbody>
          <template v-for="item in reportPagedQuestions" :key="item.q.id">
            <tr>
              <td class="col-no">{{ item.i+1 }}</td>
              <td class="col-stem"><button type="button" class="stem-link" :title="item.q.content" :aria-expanded="expandedQ.report === item.q.id" @click="toggleExpand('report', item.q.id)"><span class="stem-no">{{ item.i+1 }}. </span><span class="stem-text">{{ item.q.content }}</span></button><div class="stem-meta"><span class="stem-meta-subject">{{ item.q.chapter_name || item.q.subject_name || '' }}</span><span class="stem-meta-rest"> · {{ TYPE[item.q.type] }} · {{ item.q.is_correct ? '正确' : '错误' }} · {{ item.q.score }}/{{ item.q.max_score }} 分</span></div></td>
              <td class="col-chapter" :title="item.q.chapter_name || ''"><span class="chapter-cell">{{ item.q.chapter_name || '—' }}</span></td>
              <td class="col-type"><a-tag v-if="antdReady" class="ql-antd-tag" :color="item.q.type==='single' ? 'blue' : item.q.type==='multiple' ? 'purple' : 'cyan'">{{ TYPE[item.q.type] }}</a-tag><span v-else class="badge type-tag compact-tag" :class="'tag-' + item.q.type">{{ TYPE[item.q.type] }}</span></td>
              <td class="col-result"><a-tag v-if="antdReady" class="ql-antd-tag" :color="item.q.is_correct ? 'success' : 'error'">{{ item.q.is_correct ? '正确' : '错误' }}<span class="badge-ic" v-html="icon(item.q.is_correct ? 'check' : 'error')"></span></a-tag><span v-else class="badge compact-tag" :class="item.q.is_correct ? 'tag-ok' : 'tag-bad'">{{ item.q.is_correct ? '正确' : '错误' }}<span class="badge-ic" v-html="icon(item.q.is_correct ? 'check' : 'error')"></span></span></td>
              <td class="col-score">{{ item.q.score }}/{{ item.q.max_score }} 分</td>
              <td class="col-ops"><a-button v-if="antdReady" type="link" size="small" class="link-btn" :aria-expanded="expandedQ.report === item.q.id" @click="toggleExpand('report', item.q.id)">{{ expandedQ.report === item.q.id ? '收起' : '展开' }}</a-button><button v-else type="button" class="link-btn" :aria-expanded="expandedQ.report === item.q.id" @click="toggleExpand('report', item.q.id)">{{ expandedQ.report === item.q.id ? '收起' : '展开' }}</button></td>
            </tr>
            <tr v-if="expandedQ.report === item.q.id" class="q-detail-row"><td colspan="7"><div class="q-detail">
              <div class="report-detail-tags">
                <template v-if="item.q.subject_name"><a-tag v-if="antdReady" class="ql-antd-tag" :title="item.q.subject_name">{{ item.q.subject_name }}</a-tag><span v-else class="badge tag-subject" :title="item.q.subject_name">{{ item.q.subject_name }}</span></template>
                <template v-if="item.q.chapter_name"><a-tag v-if="antdReady" class="ql-antd-tag" :title="item.q.chapter_name">{{ item.q.chapter_name }}</a-tag><span v-else class="badge tag-chapter" :title="item.q.chapter_name">{{ item.q.chapter_name }}</span></template>
                <a-tag v-if="antdReady" class="ql-antd-tag" :color="item.q.type==='single' ? 'blue' : item.q.type==='multiple' ? 'purple' : 'cyan'">{{ TYPE[item.q.type] }}</a-tag><span v-else class="badge" :class="'tag-' + item.q.type">{{ TYPE[item.q.type] }}</span>
                <a-tag v-if="antdReady" class="ql-antd-tag" :color="item.q.is_correct ? 'success' : 'error'">{{ item.q.is_correct ? '正确' : '错误' }} · {{ item.q.score }}/{{ item.q.max_score }} 分<span class="badge-ic" v-html="icon(item.q.is_correct ? 'check' : 'error')"></span></a-tag><span v-else class="badge" :class="item.q.is_correct ? 'tag-ok' : 'tag-bad'">{{ item.q.is_correct ? '正确' : '错误' }} · {{ item.q.score }}/{{ item.q.max_score }} 分<span class="badge-ic" v-html="icon(item.q.is_correct ? 'check' : 'error')"></span></span>
              </div>
              <div class="q-detail-stem">{{ item.i+1 }}. {{ item.q.content }}</div>
              <div class="q-detail-opts" v-if="item.q.options && item.q.options.length">
                <span v-for="(o,j) in item.q.options" :key="o.id" :class="{'opt-correct': item.q.answer.includes(o.id), 'opt-wrong': !item.q.answer.includes(o.id) && item.q.selected.includes(o.id)}"><b>{{ item.q.type==='boolean' ? '' : String.fromCharCode(65+j)+'.' }}</b> {{ o.text }}</span>
              </div>
              <div class="feedback" :class="item.q.is_correct ? 'ok' : 'bad'">
                你的答案：{{ fmtAns({type:item.q.type,options:item.q.options,answer:item.q.selected}) || '未答' }}；正确答案：{{ fmtAns(item.q) }}
                <div v-if="item.q.explanation">解析：{{ item.q.explanation }}</div>
              </div>
            </div></td></tr>
          </template>
        </tbody></table></div>
      ${pager('report')}
      </template>
      </template>
    </template>

`;
