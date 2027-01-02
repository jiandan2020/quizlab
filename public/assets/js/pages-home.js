// 首页与搜索试题模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Ant Design Vue Phase 5：继续/开始与入口 a-button、桌面欢迎区 a-card + a-statistic、续做进度 a-progress、科目 a-button/a-tag、空态 a-empty；每处 v-if="antdReady" 降级，数据与事件不变。
const QL_TPL_HOME = `    <!-- 首页：移动端列表版式；桌面端同规范列表化，见 style.css v1.5.0 统一层 -->
    <template v-else-if="view==='home' && stats">
      <section class="home-mobile" aria-label="首页">
        <h2 class="home-greeting">你好，{{ displayName }}！</h2>
        <div class="hm-overview">
          <div class="hm-stats" aria-label="练习概况">
            <div class="hm-stat"><span class="hm-num">{{ seqTotal }}</span><span class="hm-label">总题数</span></div>
            <div class="hm-stat"><span class="hm-num">{{ seqDone }}</span><span class="hm-label">已做题数</span></div>
            <div class="hm-stat"><span class="hm-num">{{ homeAccuracy }}%</span><span class="hm-label">{{ homeSubject ? '科目正确率' : '累计正确率' }}</span></div>
          </div>
          <div v-if="practice.resume" class="hm-resume">
            <div class="hm-resume-head">
              <p class="hm-resume-meta">{{ practice.resume.subject_name || '全部科目' }} · {{ practice.resume.title || MODES[practice.resume.mode] || practice.resume.mode }}</p>
              <span class="hm-resume-progress">已答 {{ practice.resume.answered_count || 0 }} / {{ practice.resume.total_count }}</span>
            </div>
            <a-progress v-if="antdReady" class="hm-resume-bar ql-antd-progress" :percent="(practice.resume.total_count ? (practice.resume.answered_count || 0) / practice.resume.total_count * 100 : 0)" :show-info="false" status="normal" :stroke-width="6" aria-label="上次练习进度"/>
            <span v-else class="hm-resume-bar" role="progressbar" aria-label="上次练习进度" :aria-valuenow="practice.resume.answered_count || 0" aria-valuemin="0" :aria-valuemax="practice.resume.total_count"><span :style="{width: (practice.resume.total_count ? (practice.resume.answered_count || 0) / practice.resume.total_count * 100 : 0) + '%'}"></span></span>
            <a-button v-if="antdReady" type="primary" class="hm-continue" block @click="resumeQuiz('practice')">继续练习<span class="hm-continue-ic" v-html="icon('arrow')"></span></a-button>
            <button v-else type="button" class="primary hm-continue" @click="resumeQuiz('practice')">继续练习<span class="hm-continue-ic" v-html="icon('arrow')"></span></button>
          </div>
          <template v-else>
          <a-button v-if="antdReady" type="primary" class="hm-continue" block @click="openPracticeConfig()">开始练习<span class="hm-continue-ic" v-html="icon('arrow')"></span></a-button>
          <button v-else type="button" class="primary hm-continue" @click="openPracticeConfig()">开始练习<span class="hm-continue-ic" v-html="icon('arrow')"></span></button>
          </template>
        </div>
        <div class="hm-section hm-practice-section">
          <div class="hm-section-head"><h2 class="hm-title">练习方式</h2><a-button v-if="antdReady" type="link" class="hm-more" @click="go('records')">学习记录<span class="hm-chevron" v-html="icon('chevron')"></span></a-button><button v-else type="button" class="hm-more" @click="go('records')">学习记录<span class="hm-chevron" v-html="icon('chevron')"></span></button></div>
          <div class="hm-entry-grid hm-entry-grid-2">
            <a-button v-if="antdReady" type="text" class="hm-entry" @click="openPracticeConfig()"><span class="hm-entry-ic ic-blue" v-html="icon('list')"></span><span>开始练习</span></a-button>
            <button v-else type="button" class="hm-entry" @click="openPracticeConfig()"><span class="hm-entry-ic ic-blue" v-html="icon('list')"></span><span>开始练习</span></button>
            <a-button v-if="antdReady" type="text" class="hm-entry" @click="openExamConfig"><span class="hm-entry-ic ic-purple" v-html="icon('exam')"></span><span>模拟考试</span></a-button>
            <button v-else type="button" class="hm-entry" @click="openExamConfig"><span class="hm-entry-ic ic-purple" v-html="icon('exam')"></span><span>模拟考试</span></button>
          </div>
        </div>
        <div class="hm-section hm-subjects-section">
          <div class="hm-section-head">
<h2 class="hm-title">我的科目</h2>
          </div>
          <div class="hm-subject-list" :class="{'hm-subject-scroll': subjects.length>2}">
            <template v-for="s in subjects" :key="s.id">
            <a-button v-if="antdReady" type="text" class="hm-subject-row" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" @click="selectSubject(s.id)">
              <span class="hm-subject-main">
                <span class="hm-subject-name" :title="s.name">{{ s.name }}</span>
                <span class="hm-subject-meta">已做 {{ s.done_count }} / {{ s.qcount }} · 错 {{ s.wrong_count || 0 }} 题</span>
                <a-progress class="hm-subject-progress ql-antd-progress" :percent="s.qcount ? (s.done_count || 0) / s.qcount * 100 : 0" :show-info="false" status="normal" :stroke-width="6" aria-hidden="true"/>
              </span>
              <a-tag v-if="homeSubject==s.id" color="blue" class="ql-antd-tag">当前</a-tag><span v-else class="hm-chevron" v-html="icon('chevron')"></span>
            </a-button>
            <button v-else type="button" class="hm-subject-row" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" @click="selectSubject(s.id)">
              <span class="hm-subject-main">
                <span class="hm-subject-name" :title="s.name">{{ s.name }}</span>
                <span class="hm-subject-meta">已做 {{ s.done_count }} / {{ s.qcount }} · 错 {{ s.wrong_count || 0 }} 题</span>
                <span class="hm-subject-progress" aria-hidden="true"><span :style="{width: s.done_count && s.qcount ? 'max(6px,' + (s.done_count / s.qcount * 100) + '%)' : '0'}"></span></span>
              </span>
              <span v-if="homeSubject==s.id" class="hm-current-pill">当前</span><span v-else class="hm-chevron" v-html="icon('chevron')"></span>
            </button>
            </template>
            <a-empty v-if="antdReady && !subjects.length" class="ql-antd-empty" description="暂无科目"/>
            <p v-else-if="!subjects.length" class="hm-empty">暂无科目</p>
          </div>
        </div>
        <div class="hm-section hm-week-section">
          <div class="hm-section-head">
            <h2 class="hm-title">本周练习</h2>
            <span class="hm-week-today">今日已答 {{ todayAnswered() }} 题</span>
          </div>
          <div class="hm-week" aria-label="本周每日答题情况">
            <div v-for="d in weekCheckin()" :key="d.day" class="hm-week-day" :class="{done: d.answered>0, today: d.isToday, future: d.isFuture}" :title="d.day + ' 已答 ' + d.answered + ' 题'" :aria-label="'周' + d.label + '已答 ' + d.answered + ' 题'">
              <span class="hm-week-count">{{ d.answered }}</span>
              <span class="hm-week-bar" aria-hidden="true"><span :style="{height: d.barH + 'px'}"></span></span>
              <span class="hm-week-label">{{ d.isToday ? '今天' : '周' + d.label }}</span>
            </div>
          </div>
        </div>
        <div class="hm-section hm-records-section">
          <div class="recent-records-card">${QL_RECENT_RECORDS}</div>
        </div>
      </section>
      <div class="home-desktop">
        <div class="pro-page-head">
          <h2 class="home-greeting">你好，{{ displayName }}！</h2>
          <a-button v-if="antdReady" type="link" class="link-btn" @click="go('records')">学习记录 ›</a-button><button v-else type="button" class="link-btn" @click="go('records')">学习记录 ›</button>
        </div>
        <a-card v-if="antdReady" class="pro-welcome-card ql-antd-card-flat">
          <div class="pro-welcome-main">
            <div class="hero-badge">当前科目</div>
            <h2 class="hero-title">{{ curSubjectName }}</h2>
            <div class="hero-kpis pro-stats-row">
              <a-statistic class="ql-antd-statistic" title="总题数" :value="seqTotal"/>
              <a-statistic class="ql-antd-statistic" title="已做题数" :value="seqDone"/>
              <a-statistic class="ql-antd-statistic" :title="homeSubject ? '科目正确率' : '累计正确率'" :value="homeAccuracy"><template #suffix><small>%</small></template></a-statistic>
            </div>
          </div>
          <div class="pro-welcome-side">
            <template v-if="practice.resume">
              <div class="hero-resume-top">
                <span class="hero-resume-tag">上次进度</span>
                <span class="hero-resume-num">已答 <b>{{ practice.resume.answered_count || 0 }}</b> / {{ practice.resume.total_count }} 题</span>
              </div>
              <div class="hero-resume-title">{{ practice.resume.subject_name || '全部科目' }} · {{ practice.resume.title || MODES[practice.resume.mode] || practice.resume.mode }}</div>
              <a-progress class="hero-bar ql-antd-progress" :percent="(practice.resume.total_count ? (practice.resume.answered_count || 0) / practice.resume.total_count * 100 : 0)" :show-info="false" status="normal" :stroke-width="6"/>
              <div class="hero-actions">
                <a-button type="primary" class="hero-cta" @click="resumeQuiz('practice')">继续练习<span class="btn-ic" v-html="icon('arrow')"></span></a-button>
              </div>
            </template>
            <template v-else>
              <div class="hero-actions">
                <a-button type="primary" class="hero-cta" @click="openPracticeConfig()">开始练习<span class="btn-ic" v-html="icon('arrow')"></span></a-button>
              </div>
            </template>
          </div>
        </a-card>
        <div v-else class="pro-welcome-card">
          <div class="pro-welcome-main">
            <div class="hero-badge">当前科目</div>
            <h2 class="hero-title">{{ curSubjectName }}</h2>
            <div class="hero-kpis pro-stats-row">
              <div class="pro-statistic"><span class="pro-statistic-title">总题数</span><span class="pro-statistic-val">{{ seqTotal }}</span></div>
              <div class="pro-statistic"><span class="pro-statistic-title">已做题数</span><span class="pro-statistic-val">{{ seqDone }}</span></div>
              <div class="pro-statistic"><span class="pro-statistic-title">{{ homeSubject ? '科目正确率' : '累计正确率' }}</span><span class="pro-statistic-val">{{ homeAccuracy }}<small>%</small></span></div>
            </div>
          </div>
          <div class="pro-welcome-side">
            <template v-if="practice.resume">
              <div class="hero-resume-top">
                <span class="hero-resume-tag">上次进度</span>
                <span class="hero-resume-num">已答 <b>{{ practice.resume.answered_count || 0 }}</b> / {{ practice.resume.total_count }} 题</span>
              </div>
              <div class="hero-resume-title">{{ practice.resume.subject_name || '全部科目' }} · {{ practice.resume.title || MODES[practice.resume.mode] || practice.resume.mode }}</div>
              <div class="bar hero-bar"><span :style="{width: (practice.resume.total_count ? (practice.resume.answered_count || 0) / practice.resume.total_count * 100 : 0) + '%'}"></span></div>
              <div class="hero-actions">
                <button class="primary hero-cta" @click="resumeQuiz('practice')">继续练习<span class="btn-ic" v-html="icon('arrow')"></span></button>
              </div>
            </template>
            <template v-else>
              <div class="hero-actions">
                <button class="primary hero-cta" @click="openPracticeConfig()">开始练习<span class="btn-ic" v-html="icon('arrow')"></span></button>
              </div>
            </template>
          </div>
        </div>
        <div class="pro-info-grid" aria-label="练习方式">
          <a-button v-if="antdReady" class="pro-info-card" @click="openPracticeConfig()">
            <span class="pro-info-head"><span class="pro-info-index">1</span><span class="pro-info-title">开始练习</span></span>
            <span class="pro-info-desc">已做 {{ seqDone }} / {{ seqTotal }} 题，支持按科目、章节与题型筛选。</span>
            <span class="bar pro-info-bar"><span :style="{width: (seqTotal ? seqDone / seqTotal * 100 : 0) + '%'}"></span></span>
            <span class="pro-info-link">前往练习 ›</span>
          </a-button>
          <button v-else type="button" class="pro-info-card" @click="openPracticeConfig()">
            <span class="pro-info-head"><span class="pro-info-index">1</span><span class="pro-info-title">开始练习</span></span>
            <span class="pro-info-desc">已做 {{ seqDone }} / {{ seqTotal }} 题，支持按科目、章节与题型筛选。</span>
            <span class="bar pro-info-bar"><span :style="{width: (seqTotal ? seqDone / seqTotal * 100 : 0) + '%'}"></span></span>
            <span class="pro-info-link">前往练习 ›</span>
          </button>
          <a-button v-if="antdReady" class="pro-info-card" @click="openExamConfig">
            <span class="pro-info-head"><span class="pro-info-index">2</span><span class="pro-info-title">模拟考试</span></span>
            <span class="pro-info-desc">支持随机组卷与固定试卷，交卷后统一判分。</span>
            <span class="pro-info-link">开始考试 ›</span>
          </a-button>
          <button v-else type="button" class="pro-info-card" @click="openExamConfig">
            <span class="pro-info-head"><span class="pro-info-index">2</span><span class="pro-info-title">模拟考试</span></span>
            <span class="pro-info-desc">支持随机组卷与固定试卷，交卷后统一判分。</span>
            <span class="pro-info-link">开始考试 ›</span>
          </button>
          <a-button v-if="antdReady" class="pro-info-card" @click="go('wrong')">
            <span class="pro-info-head"><span class="pro-info-index">3</span><span class="pro-info-title">错题本与收藏</span></span>
            <span class="pro-info-desc">待复习错题 {{ curWrong }} 题，已收藏 {{ curFav }} 题。</span>
            <span class="pro-info-link">查看错题本 ›</span>
          </a-button>
          <button v-else type="button" class="pro-info-card" @click="go('wrong')">
            <span class="pro-info-head"><span class="pro-info-index">3</span><span class="pro-info-title">错题本与收藏</span></span>
            <span class="pro-info-desc">待复习错题 {{ curWrong }} 题，已收藏 {{ curFav }} 题。</span>
            <span class="pro-info-link">查看错题本 ›</span>
          </button>
        </div>
        <div class="section-block">
          <div class="section-header"><h3>我的科目</h3></div>
          <div class="subject-row" :class="{'subject-row-scroll': subjects.length>2}">
            <template v-for="s in subjects" :key="s.id">
            <a-button v-if="antdReady" class="subject-chip" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" @click="selectSubject(s.id)">
              <span class="subject-chip-top">
                <span class="subject-name" :title="s.name">{{ s.name }}</span>
                <a-tag v-if="homeSubject==s.id" color="blue" class="ql-antd-tag">当前</a-tag>
                <a-tag v-if="s.wrong_count" color="orange" class="ql-antd-tag">错 {{ s.wrong_count }}</a-tag>
              </span>
              <span class="muted subject-chip-meta">已做 {{ s.done_count }} / {{ s.qcount }} 题</span>
              <span class="bar"><span :style="{width: s.done_count && s.qcount ? 'max(6px,' + (s.done_count/s.qcount*100) + '%)' : '0'}"></span></span>
            </a-button>
            <button v-else class="subject-chip" :class="{active: homeSubject==s.id}" :aria-pressed="homeSubject==s.id" @click="selectSubject(s.id)">
              <span class="subject-chip-top">
                <span class="subject-name" :title="s.name">{{ s.name }}</span>
                <span v-if="homeSubject==s.id" class="subject-pill current">当前</span>
                <span v-if="s.wrong_count" class="subject-pill warn">错 {{ s.wrong_count }}</span>
              </span>
              <span class="muted subject-chip-meta">已做 {{ s.done_count }} / {{ s.qcount }} 题</span>
              <span class="bar"><span :style="{width: s.done_count && s.qcount ? 'max(6px,' + (s.done_count/s.qcount*100) + '%)' : '0'}"></span></span>
            </button>
            </template>
            <a-empty v-if="antdReady && !subjects.length" class="ql-antd-empty" description="暂无科目"/>
            <p v-else-if="!subjects.length" class="muted">暂无科目</p>
          </div>
        </div>
        <div class="section-block">
          <div class="section-header"><h3>本周练习</h3><span class="muted">今日已答 {{ todayAnswered() }} 题</span></div>
          <div class="pro-week" aria-label="本周每日答题情况">
            <div v-for="d in weekCheckin()" :key="d.day" class="pro-week-day" :class="{done: d.answered>0, today: d.isToday, future: d.isFuture}" :title="d.day + ' 已答 ' + d.answered + ' 题'" :aria-label="'周' + d.label + '已答 ' + d.answered + ' 题'">
              <span class="pro-week-count">{{ d.answered }}</span>
              <span class="pro-week-bar" aria-hidden="true"><span :style="{height: d.barH + 'px'}"></span></span>
              <span class="pro-week-label">{{ d.isToday ? '今天' : '周' + d.label }}</span>
            </div>
          </div>
        </div>
        <div class="section-block recent-records-section">
          <div class="recent-records-card">${QL_RECENT_RECORDS}</div>
        </div>
      </div>
    </template>

    <!-- 搜索试题 -->
    <div v-else-if="view==='search'" class="card pro-page">
      <div class="page-head"><div><h2>搜索试题</h2><p class="muted page-sub" v-if="search.searched">共 {{ tableTotal.search }} 题</p></div>
        <a-button v-if="antdReady && search.searched" type="primary" :disabled="!search.ids.length" @click="practiceIds(search.ids)">开始练习（{{ search.ids.length }}）</a-button><button class="primary" v-else-if="search.searched" :disabled="!search.ids.length" @click="practiceIds(search.ids)">开始练习（{{ search.ids.length }}）</button></div>
      ${filterBar('search', 'search', { keyword: true, searchBtn: true })}
      ${emptyState('search', '输入关键词').replace('v-if="antdReady"', 'v-if="antdReady && !search.searched"').replace('<div v-else class="empty-state">', '<div v-else-if="!search.searched" class="empty-state">')}
      <template v-if="search.searched">
        ${tableHead('搜索结果', "applyFilter('search')")}
        <div class="qtable-wrap compact-qtable-wrap" v-if="search.results.length"><table class="qtable compact-qtable">
          <thead><tr><th class="col-no">序号</th><th class="col-stem-h">题干</th><th class="col-subject">科目</th><th class="col-chapter">章节</th><th class="col-type">题型</th><th class="col-diff">难度</th><th class="col-ans">答案</th><th class="col-ops">操作</th></tr></thead>
          <tbody>
            <template v-for="(q,i) in search.results" :key="q.id">
              <tr class="q-row-clickable" @click="toggleExpand('search', q.id)">
                <td class="col-no">{{ (tablePage.search-1)*tablePageSize + i + 1 }}</td>
                ${compactStemCell('search', 'search', `{{ TYPE[q.type] }}<span v-if="q.chapter_name"> · {{ q.chapter_name }}</span>`)}
                ${subjectCell}<td class="col-chapter">{{ q.chapter_name || '—' }}</td>
                ${typeCell}${diffCell}
                <td class="col-ans">{{ fmtAns(q) }}</td>
                <td class="col-ops"><a-button v-if="antdReady" type="link" size="small" class="link-btn" @click.stop="practiceIds([q.id])">练这题</a-button><button v-else class="link-btn" @click.stop="practiceIds([q.id])">练这题</button><a-button v-if="antdReady" type="link" size="small" class="link-btn" @click.stop="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</a-button><button v-else class="link-btn" @click.stop="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</button></td>
              </tr>
              ${detailRow('search', 8, `<p><span class="q-detail-label">答案</span>{{ fmtAns(q) }}</p>`, `<a-button v-if="antdReady" type="primary" @click="practiceIds([q.id])">练这题</a-button><button v-else class="primary" @click="practiceIds([q.id])">练这题</button><a-button v-if="antdReady" @click="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</a-button><button v-else @click="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</button>`)}
            </template>
          </tbody></table></div>
        ${pager('search')}
        <a-empty v-if="antdReady && !search.results.length" class="ql-antd-empty" description="未找到相关试题"><template #image><span class="empty-ic" v-html="icon('search')"></span></template></a-empty>
        <div class="empty-state" v-else-if="!search.results.length"><span class="empty-ic" v-html="icon('search')"></span><p>未找到相关试题</p></div>
      </template>
    </div>

`;
