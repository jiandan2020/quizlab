// 错题本、收藏、统计、学习记录模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Ant Design Vue Phase 5：错题/收藏入口与操作 a-button、掌握度 a-progress、空态 a-empty（展开详情行表格保留，筛选/分页/标签走公共组件）；学习记录筛选 a-input/a-select/a-button、桌面 a-table + 状态 a-tag + 进度 a-progress、手机列表同组件；统计卡 a-card、正确率 a-progress、近期考试 a-tag。每处 v-if="antdReady" 降级，数据与事件不变。
const QL_TPL_RECORDS = `    <!-- 错题本 -->
    <div v-else-if="view==='wrong'" class="card pro-page">
      <div class="page-head page-head-wrong"><div><h2>错题本</h2>
        <p class="muted page-sub">答错自动收录，连续答对 3 次后移出 · 共 {{ tableTotal.wrong }} 题</p></div>
        <a-button v-if="antdReady" type="primary" class="btn-practice-wrong" :disabled="!wrongIds.length" @click="practiceIds(wrongIds)">练错题<span class="btn-count-capsule">{{ wrongIds.length }}</span></a-button><button v-else class="btn-secondary-highlight" :disabled="!wrongIds.length" @click="practiceIds(wrongIds)">练错题<span class="btn-count-capsule">{{ wrongIds.length }}</span></button></div>
      ${filterBar('wrong', 'wrongFilter', { keyword: true, searchBtn: true })}
      ${tableHead('错题列表', "applyFilter('wrong')")}
      <div class="qtable-wrap compact-qtable-wrap" v-if="wrongItems.length"><table class="qtable compact-qtable">
        <thead><tr><th class="col-no">序号</th><th class="col-stem-h">题干</th><th class="col-subject">科目</th><th class="col-chapter">章节</th><th class="col-type">题型</th><th class="col-diff">难度</th><th class="col-ans">答案</th><th class="col-mastery">掌握度</th><th class="col-counts">错 / 对</th><th class="col-ops">操作</th></tr></thead>
        <tbody>
          <template v-for="(q,i) in wrongItems" :key="q.id">
            <tr class="q-row-clickable" @click="toggleExpand('wrong', q.id)">
              <td class="col-no">{{ (tablePage.wrong-1)*tablePageSize + i + 1 }}</td>
              ${compactStemCell('wrong', 'wrong', `{{ TYPE[q.type] }} · 连续答对 {{ q.streak || 0 }}/3 · 掌握度 {{ q.mastery }}%`)}
              ${subjectCell}<td class="col-chapter">{{ q.chapter_name || '—' }}</td>
              ${typeCell}${diffCell}
              <td class="col-ans">{{ fmtAns(q) }}</td>
              <td class="col-mastery"><a-progress v-if="antdReady" class="mastery-bar ql-antd-progress" :percent="q.mastery" :show-info="false" status="normal" :stroke-width="6"/><span v-else class="bar mastery-bar"><span :style="{width: q.mastery + '%'}"></span></span>{{ q.mastery }}%</td>
              <td class="col-counts">{{ q.wrong_count }} / {{ q.correct_count }}</td>
              <td class="col-ops"><a-button v-if="antdReady" type="link" size="small" class="link-btn" @click.stop="practiceIds([q.id])">练这题</a-button><button v-else class="link-btn" @click.stop="practiceIds([q.id])">练这题</button><a-button v-if="antdReady" type="link" size="small" class="link-btn" @click.stop="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</a-button><button v-else class="link-btn" @click.stop="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</button></td>
            </tr>
            ${detailRow('wrong', 10, `<p><span class="q-detail-label">答案</span>{{ fmtAns(q) }}</p>`, `<a-button v-if="antdReady" type="primary" @click="practiceIds([q.id])">练这题</a-button><button v-else class="primary" @click="practiceIds([q.id])">练这题</button><a-button v-if="antdReady" @click="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</a-button><button v-else @click="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</button>`)}
          </template>
        </tbody></table></div>
      ${pager('wrong')}
      <a-empty v-if="antdReady && !wrongItems.length" class="ql-antd-empty" :description="tableTotal.wrong ? '未找到符合条件的错题' : '暂无错题'"><template #image><span class="empty-ic" v-html="icon('check')"></span></template></a-empty>
      <div class="empty-state" v-else-if="!wrongItems.length"><span class="empty-ic" v-html="icon('check')"></span><p>{{ tableTotal.wrong ? '未找到符合条件的错题' : '暂无错题' }}</p></div>
    </div>


    <!-- 收藏 -->
    <div v-else-if="view==='favorites'" class="card pro-page">
      <div class="page-head"><div><h2>我的收藏</h2>
        <p class="muted page-sub">共 {{ tableTotal.fav }} 题</p></div>
        <a-button v-if="antdReady" type="primary" :disabled="!favIds.length" @click="practiceIds(favIds)">开始练习（{{ favIds.length }}）</a-button><button v-else class="primary" :disabled="!favIds.length" @click="practiceIds(favIds)">开始练习（{{ favIds.length }}）</button></div>
      ${filterBar('fav', 'favFilter', { keyword: true, searchBtn: true })}
      ${tableHead('收藏列表', "applyFilter('fav')")}
      <div class="qtable-wrap compact-qtable-wrap" v-if="favItems.length"><table class="qtable compact-qtable">
        <thead><tr><th class="col-no">序号</th><th class="col-stem-h">题干</th><th class="col-subject">科目</th><th class="col-chapter">章节</th><th class="col-type">题型</th><th class="col-diff">难度</th><th class="col-ans">答案</th><th class="col-ops">操作</th></tr></thead>
        <tbody>
          <template v-for="(q,i) in favItems" :key="q.id">
            <tr class="q-row-clickable" @click="toggleExpand('fav', q.id)">
              <td class="col-no">{{ (tablePage.fav-1)*tablePageSize + i + 1 }}</td>
              ${compactStemCell('fav', 'fav', `{{ TYPE[q.type] }}<span v-if="q.chapter_name"> · {{ q.chapter_name }}</span>`)}
              ${subjectCell}<td class="col-chapter">{{ q.chapter_name || '—' }}</td>
              ${typeCell}${diffCell}
              <td class="col-ans">{{ fmtAns(q) }}</td>
              <td class="col-ops"><a-button v-if="antdReady" type="link" size="small" class="link-btn" @click.stop="practiceIds([q.id])">练这题</a-button><button v-else class="link-btn" @click.stop="practiceIds([q.id])">练这题</button><a-button v-if="antdReady" type="link" size="small" danger class="link-btn danger-link" @click.stop="unfav(q)">取消收藏</a-button><button v-else class="link-btn danger-link" @click.stop="unfav(q)">取消收藏</button></td>
            </tr>
            ${detailRow('fav', 8, `<p><span class="q-detail-label">答案</span>{{ fmtAns(q) }}</p>`, `<a-button v-if="antdReady" type="primary" @click="practiceIds([q.id])">练这题</a-button><button v-else class="primary" @click="practiceIds([q.id])">练这题</button><a-button v-if="antdReady" danger @click="unfav(q)">取消收藏</a-button><button v-else class="danger-link" @click="unfav(q)">取消收藏</button>`)}
          </template>
        </tbody></table></div>
      ${pager('fav')}
      <a-empty v-if="antdReady && !favItems.length" class="ql-antd-empty" :description="tableTotal.fav ? '未找到符合条件的收藏' : '暂无收藏'"><template #image><span class="empty-ic" v-html="icon('star')"></span></template></a-empty>
      <div class="empty-state" v-else-if="!favItems.length"><span class="empty-ic" v-html="icon('star')"></span><p>{{ tableTotal.fav ? '未找到符合条件的收藏' : '暂无收藏' }}</p></div>
    </div>

    <!-- 统计 -->

    <!-- 学习记录：练习与考试合并，进行中可恢复、已结束看报告；桌面 ProTable（v1.9.60），手机卡片列表 -->
    <div v-else-if="view==='records'" class="card pro-page records-page">
      <div class="page-head"><div><h2>学习记录</h2></div></div>
      <div class="record-query pro-query" :class="{'pro-expanded': proQueryExpanded.records}">
        <span class="search-field"><label for="recordKeyword">关键词</label><a-input v-if="antdReady" id="recordKeyword" :value="recordsFilter.keyword" placeholder="请输入" aria-label="关键词" @update:value="v => { recordsFilter.keyword = v; recordsFilterChanged(); }"/><input v-else id="recordKeyword" v-model="recordsFilter.keyword" placeholder="请输入" aria-label="关键词" @input="recordsFilterChanged"></span>
        <span class="search-field"><label for="recordKind">类型</label><a-select v-if="antdReady" id="recordKind" class="ql-antd-select" aria-label="类型" :value="recordsTab" @change="setRecordsTab"><a-select-option value="all">全部类型</a-select-option><a-select-option value="practice">练习</a-select-option><a-select-option value="exam">考试</a-select-option></a-select><select v-else id="recordKind" aria-label="类型" :value="recordsTab" @change="setRecordsTab($event.target.value)"><option value="all">全部类型</option><option value="practice">练习</option><option value="exam">考试</option></select></span>
        <span class="search-field pro-filter-extra"><label for="recordStatus">状态</label><a-select v-if="antdReady" id="recordStatus" class="ql-antd-select" v-model:value="recordsFilter.status" aria-label="状态" @change="recordsFilterChanged"><a-select-option value="">全部状态</a-select-option><a-select-option value="doing">进行中</a-select-option><a-select-option value="submitted">已结束</a-select-option></a-select><select v-else id="recordStatus" v-model="recordsFilter.status" aria-label="状态" @change="recordsFilterChanged"><option value="">全部状态</option><option value="doing">进行中</option><option value="submitted">已结束</option></select></span>
        <span class="search-field pro-filter-extra"><label for="recordSubject">科目</label><a-select v-if="antdReady" id="recordSubject" class="ql-antd-select" v-model:value="recordsFilter.subject" aria-label="科目" @change="recordsFilterChanged"><a-select-option value="">全部科目</a-select-option><a-select-option v-for="name in recordSubjects()" :key="name" :value="name">{{ name }}</a-select-option></a-select><select v-else id="recordSubject" v-model="recordsFilter.subject" aria-label="科目" @change="recordsFilterChanged"><option value="">全部科目</option><option v-for="name in recordSubjects()" :key="name" :value="name">{{ name }}</option></select></span>
        <span class="pro-query-actions"><a-button v-if="antdReady" @click="resetRecordsFilter">重置</a-button><button v-else type="button" @click="resetRecordsFilter">重置</button><a-button v-if="antdReady" type="primary" @click="recordsFilterChanged">查询</a-button><button v-else type="button" class="primary" @click="recordsFilterChanged">查询</button><button type="button" class="pro-collapse-btn" :class="{'is-open': proQueryExpanded.records}" :aria-expanded="proQueryExpanded.records" @click="proQueryExpanded.records=!proQueryExpanded.records"><span>{{ proQueryExpanded.records ? '收起' : '展开' }}</span><span class="pro-collapse-ic" v-html="icon('chevron')"></span></button></span>
      </div>
      <div class="record-tabs" role="tablist" aria-label="记录类型">
        <button type="button" role="tab" :aria-selected="recordsTab==='all'" :class="{active: recordsTab==='all'}" @click="setRecordsTab('all')">全部<span>{{ recordCount('all') }}</span></button>
        <button type="button" role="tab" :aria-selected="recordsTab==='practice'" :class="{active: recordsTab==='practice'}" @click="setRecordsTab('practice')">练习<span>{{ recordCount('practice') }}</span></button>
        <button type="button" role="tab" :aria-selected="recordsTab==='exam'" :class="{active: recordsTab==='exam'}" @click="setRecordsTab('exam')">考试<span>{{ recordCount('exam') }}</span></button>
      </div>
      <p v-if="recordsLoading" class="muted ql-inline-loading"><a-spin v-if="antdReady" size="small"/><span v-else v-html="spin"></span>加载中…</p>
      <template v-else-if="filteredRecords().length">
      ${tableHead('学习记录', 'viewRecords()')}
      <div v-if="antdReady" class="pro-table-wrap records-table-wrap ql-antd-table-wrap"><a-table class="ql-antd-table" row-key="id" :data-source="filteredRecordsPaged()" :pagination="false" :size="tableDensity==='compact' ? 'small' : tableDensity==='middle' ? 'middle' : 'large'" :locale="{emptyText:'暂无记录'}" :columns="[{title:'记录',key:'name'},{title:'类型',key:'kind',width:64},{title:'状态',key:'status',width:96},{title:'进度',key:'progress',width:160},{title:'成绩',key:'score',width:130},{title:'时间',key:'time',width:160},{title:'操作',key:'ops',width:170}]">
        <template #bodyCell="{ column, record: r }">
          <template v-if="column.key==='name'"><span class="record-name-cell"><b>{{ recordTitle(r) }}</b><span class="record-subject">{{ r.subject_name || '全部科目' }}</span><a-tag v-if="r.save_warning" color="orange" class="ql-antd-tag" title="交卷时有作答未保存成功"><span class="badge-ic" v-html="icon('warn')"></span>有作答未保存</a-tag></span></template>
          <template v-else-if="column.key==='kind'">{{ r.kind==='exam' ? '考试' : '练习' }}</template>
          <template v-else-if="column.key==='status'"><a-tag class="ql-antd-tag" :color="r.status==='doing' ? 'processing' : 'default'">{{ r.status==='doing' ? '进行中' : '已结束' }}</a-tag></template>
          <template v-else-if="column.key==='progress'"><span class="record-progress"><a-progress class="ql-antd-progress ql-record-progress" :percent="r.total_count ? Math.max(r.answered_count ? 2 : 0, r.answered_count / r.total_count * 100) : 0" :show-info="false" status="normal" :stroke-width="4" :aria-label="r.kind==='exam' ? '考试进度' : '练习进度'"/><span class="record-pct">{{ r.answered_count }}/{{ r.total_count }}</span></span></template>
          <template v-else-if="column.key==='score'"><span class="nowrap"><template v-if="r.kind==='exam' && r.status==='submitted'">{{ r.earned_score }}/{{ r.total_score }} 分</template><template v-else-if="r.answered_count && r.kind!=='exam'">答对 {{ r.correct_count }} · {{ r.accuracy }}%</template><template v-else>—</template></span></template>
          <template v-else-if="column.key==='time'"><span class="nowrap">{{ fmtTime(r.submitted_at || r.last_answered_at || r.started_at) }}</span></template>
          <template v-else-if="column.key==='ops'"><div class="admin-ops">
            <a-button v-if="r.status==='doing'" type="link" size="small" class="link-btn" @click="resumeRecord(r)">{{ r.kind==='exam' ? '继续考试' : '继续练习' }}</a-button>
            <a-button v-else type="link" size="small" class="link-btn" @click="viewRecordReport(r)">查看报告</a-button>
            <a-button type="link" size="small" danger class="link-btn danger-link" @click="delRecord(r)">删除</a-button>
          </div></template>
        </template>
      </a-table></div>
      <div v-else class="pro-table-wrap records-table-wrap"><table class="records-table">
        <thead><tr><th>记录</th><th class="col-record-kind">类型</th><th class="col-record-status">状态</th><th class="col-record-progress">进度</th><th class="col-record-score">成绩</th><th class="col-record-time">时间</th><th class="col-record-ops">操作</th></tr></thead>
        <tbody><tr v-for="r in filteredRecordsPaged()" :key="r.id">
          <td class="record-name-cell"><b>{{ recordTitle(r) }}</b><span class="record-subject">{{ r.subject_name || '全部科目' }}</span>
            <span v-if="r.save_warning" class="badge tag-dup-diff" title="交卷时有作答未保存成功"><span class="badge-ic" v-html="icon('warn')"></span>有作答未保存</span></td>
          <td>{{ r.kind==='exam' ? '考试' : '练习' }}</td>
          <td><span class="status-dot" :class="r.status==='doing' ? 'is-processing' : 'is-default'">{{ r.status==='doing' ? '进行中' : '已结束' }}</span></td>
          <td><span class="record-progress"><span class="record-bar" role="progressbar" :aria-label="r.kind==='exam' ? '考试进度' : '练习进度'" :aria-valuenow="r.answered_count" aria-valuemin="0" :aria-valuemax="r.total_count"><span :style="{width: (r.total_count ? Math.max(r.answered_count ? 2 : 0, r.answered_count / r.total_count * 100) : 0) + '%'}"></span></span><span class="record-pct">{{ r.answered_count }}/{{ r.total_count }}</span></span></td>
          <td class="nowrap"><template v-if="r.kind==='exam' && r.status==='submitted'">{{ r.earned_score }}/{{ r.total_score }} 分</template><template v-else-if="r.answered_count && r.kind!=='exam'">答对 {{ r.correct_count }} · {{ r.accuracy }}%</template><template v-else>—</template></td>
          <td class="nowrap">{{ fmtTime(r.submitted_at || r.last_answered_at || r.started_at) }}</td>
          <td><div class="admin-ops">
            <button v-if="r.status==='doing'" type="button" class="link-btn" @click="resumeRecord(r)">{{ r.kind==='exam' ? '继续考试' : '继续练习' }}</button>
            <button v-else type="button" class="link-btn" @click="viewRecordReport(r)">查看报告</button>
            <button type="button" class="link-btn danger-link" @click="delRecord(r)">删除</button>
          </div></td>
        </tr></tbody></table></div>
      ${pager('records', '条')}
      <div class="record-list">
        <article v-for="r in filteredRecordsPaged()" :key="r.id" class="record-row">
          <div class="record-main">
            <div class="record-title">
              <a-tag v-if="antdReady" class="ql-antd-tag" :color="r.status==='doing' ? 'processing' : 'default'">{{ r.status==='doing' ? '进行中' : '已结束' }}</a-tag>
              <span v-else class="status-dot" :class="r.status==='doing' ? 'is-processing' : 'is-default'">{{ r.status==='doing' ? '进行中' : '已结束' }}</span>
              <b>{{ recordTitle(r) }}</b>
              <span class="record-subject">{{ r.subject_name || '全部科目' }}</span>
              <a-tag v-if="antdReady && r.save_warning" color="orange" class="ql-antd-tag" title="交卷时有作答未保存成功"><span class="badge-ic" v-html="icon('warn')"></span>有作答未保存</a-tag>
              <span v-else-if="r.save_warning" class="badge tag-dup-diff" title="交卷时有作答未保存成功"><span class="badge-ic" v-html="icon('warn')"></span>有作答未保存</span>
            </div>
            <p class="record-time muted">{{ fmtTime(r.submitted_at || r.last_answered_at || r.started_at) }}</p>
            <p class="record-metrics"><span class="record-metric"><b>{{ r.answered_count }}/{{ r.total_count }}</b> 题</span><span v-if="r.kind==='exam' && r.status==='submitted'" class="record-metric record-score">得分 <b>{{ r.earned_score }}/{{ r.total_score }}</b> 分</span><span v-if="r.answered_count && (r.kind!=='exam' || r.status==='submitted')" class="record-metric">答对 {{ r.correct_count }}<template v-if="r.kind!=='exam'"> · 正确率 <b>{{ r.accuracy }}%</b></template></span></p>
            <span class="record-progress"><a-progress v-if="antdReady" class="ql-antd-progress ql-record-progress" :percent="r.total_count ? Math.max(r.answered_count ? 2 : 0, r.answered_count / r.total_count * 100) : 0" :show-info="false" status="normal" :stroke-width="4" :aria-label="r.kind==='exam' ? '考试进度' : '练习进度'"/><span v-else class="record-bar" role="progressbar" :aria-label="r.kind==='exam' ? '考试进度' : '练习进度'" :aria-valuenow="r.answered_count" aria-valuemin="0" :aria-valuemax="r.total_count"><span :style="{width: (r.total_count ? Math.max(r.answered_count ? 2 : 0, r.answered_count / r.total_count * 100) : 0) + '%'}"></span></span><span class="record-pct">{{ r.total_count ? (r.answered_count >= r.total_count ? '100%' : (r.answered_count / r.total_count * 100).toFixed(1) + '%') : '0.0%' }}</span></span>
          </div>
          <div class="record-ops">
            <a-button v-if="antdReady && r.status==='doing'" type="primary" @click="resumeRecord(r)">{{ r.kind==='exam' ? '继续考试' : '继续练习' }}</a-button>
            <button v-else-if="r.status==='doing'" class="primary" @click="resumeRecord(r)">{{ r.kind==='exam' ? '继续考试' : '继续练习' }}</button>
            <a-button v-else-if="antdReady" @click="viewRecordReport(r)">查看报告</a-button>
            <button v-else @click="viewRecordReport(r)">查看报告</button>
            <a-button v-if="antdReady" type="link" danger class="link-btn danger-link record-del" @click="delRecord(r)">删除</a-button>
            <button v-else class="link-btn danger-link record-del" @click="delRecord(r)">删除</button>
          </div>
        </article>
      </div>
      </template>
      <a-empty v-else-if="antdReady && practiceRecords.length" class="ql-antd-empty" description="未找到符合条件的记录"><template #image><span class="empty-ic" v-html="icon('history')"></span></template><a-button type="primary" @click="resetRecordsFilter">重置筛选</a-button></a-empty>
      <div v-else-if="practiceRecords.length" class="empty-state"><span class="empty-ic" v-html="icon('history')"></span><p>未找到符合条件的记录</p>
        <button class="primary" @click="resetRecordsFilter">重置筛选</button></div>
      <a-empty v-else-if="antdReady" class="ql-antd-empty" :description="recordsTab==='exam' ? '暂无考试记录' : recordsTab==='practice' ? '暂无练习记录' : '暂无学习记录'"><template #image><span class="empty-ic" v-html="icon('history')"></span></template><a-button type="primary" @click="go(recordsTab==='exam' ? 'exam' : 'practice')">{{ recordsTab==='exam' ? '开始考试' : '开始练习' }}</a-button></a-empty>
      <div v-else class="empty-state"><span class="empty-ic" v-html="icon('history')"></span><p>{{ recordsTab==='exam' ? '暂无考试记录' : recordsTab==='practice' ? '暂无练习记录' : '暂无学习记录' }}</p>
        <button class="primary" @click="go(recordsTab==='exam' ? 'exam' : 'practice')">{{ recordsTab==='exam' ? '开始考试' : '开始练习' }}</button></div>
    </div>

    <div v-else-if="view==='stats' && stats" class="stats-page">
      <div class="card stats-hero">
        <div class="stats-hero-main">
          <h2>学习统计</h2>
          <p v-if="!stats.answered" class="muted">暂无答题记录</p>
          <div class="stats-cards">
            <a-card v-if="antdReady" class="stat-card c-blue ql-antd-card-flat"><span class="stat-ic" v-html="icon('edit')"></span><div><div class="muted">累计答题</div><div class="stat-num">{{ stats.answered }}</div></div></a-card>
            <div v-else class="stat-card c-blue"><span class="stat-ic" v-html="icon('edit')"></span><div><div class="muted">累计答题</div><div class="stat-num">{{ stats.answered }}</div></div></div>
            <a-card v-if="antdReady" class="stat-card c-green ql-antd-card-flat"><span class="stat-ic" v-html="icon('check')"></span><div><div class="muted">答对题数</div><div class="stat-num">{{ stats.correct }}</div></div></a-card>
            <div v-else class="stat-card c-green"><span class="stat-ic" v-html="icon('check')"></span><div><div class="muted">答对题数</div><div class="stat-num">{{ stats.correct }}</div></div></div>
            <a-card v-if="antdReady" class="stat-card c-orange ql-antd-card-flat"><span class="stat-ic" v-html="icon('flame')"></span><div><div class="muted">待复习错题</div><div class="stat-num">{{ stats.wrong_pending }}</div></div></a-card>
            <div v-else class="stat-card c-orange"><span class="stat-ic" v-html="icon('flame')"></span><div><div class="muted">待复习错题</div><div class="stat-num">{{ stats.wrong_pending }}</div></div></div>
            <a-card v-if="antdReady" class="stat-card c-purple ql-antd-card-flat"><span class="stat-ic" v-html="icon('exam')"></span><div><div class="muted">模拟考试</div><div class="stat-num">{{ stats.exam_count }}</div></div></a-card>
            <div v-else class="stat-card c-purple"><span class="stat-ic" v-html="icon('exam')"></span><div><div class="muted">模拟考试</div><div class="stat-num">{{ stats.exam_count }}</div></div></div>
          </div>
        </div>
        <div class="accuracy-ring">
          <a-progress v-if="antdReady" class="ql-accuracy-circle" type="circle" :percent="stats.accuracy" :size="winW<=768 ? 112 : 140" :stroke-width="8" status="normal" :format="() => stats.accuracy + '%'"/>
          <template v-else>
          <svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="52" class="ring-bg"/><circle cx="60" cy="60" r="52" class="ring-fg" :stroke-dasharray="(stats.accuracy/100*326.7)+' 326.7'"/></svg>
          <div class="ring-center"><b>{{ stats.accuracy }}%</b><span>累计正确率</span></div>
          </template>
          <div v-if="antdReady" class="accuracy-ring-label">累计正确率</div>
        </div>
      </div>
      <div class="card"><h3>各题型正确率</h3>
        <template v-for="(t,i) in stats.by_type" :key="t.type">
          <p>{{ TYPE[t.type] }} {{ pct(t.answered, t.correct) }}% <span class="muted">（{{ t.correct }}/{{ t.answered }}）</span></p>
          <a-progress v-if="antdReady" class="ql-antd-progress" :percent="pct(t.answered, t.correct)" :show-info="false" status="normal" :stroke-width="8"/>
          <div v-else class="bar colorful"><div :class="'bar-c'+(i%4)" :style="{width: pct(t.answered, t.correct) + '%'}"></div></div>
        </template>
        <a-empty v-if="antdReady && !stats.by_type.length" class="ql-antd-empty" description="暂无答题记录"/>
        <p v-else-if="!stats.by_type.length" class="muted">暂无答题记录</p>
      </div>
      <div class="card"><h3>考试成绩趋势（得分率）</h3>
        <svg v-if="trendDots().length" class="trend" viewBox="0 0 640 180" role="img" aria-label="考试成绩趋势">
          <line x1="28" y1="28" x2="612" y2="28" class="trend-grid"/><line x1="28" y1="77.6" x2="612" y2="77.6" class="trend-grid"/><line x1="28" y1="152" x2="612" y2="152" class="trend-grid"/>
          <text x="2" y="32" class="trend-text">100%</text><text x="2" y="81.6" class="trend-text">60%</text>
          <polyline :points="trendPoints()" class="trend-line"/>
          <circle v-for="(d,i) in trendDots()" :key="i" :cx="d.x" :cy="d.y" r="4" class="trend-dot"><title>{{ d.v }}%</title></circle>
        </svg>
        <p v-else class="muted">暂无趋势数据，至少完成 2 次考试后显示</p>
        <div v-if="stats.recent_exams && stats.recent_exams.length" class="recent-exams">
          <template v-for="e in stats.recent_exams.slice(0,5)" :key="e.id"><a-tag v-if="antdReady" class="ql-antd-tag">{{ fmtDate(e.submitted_at) }} · {{ e.earned_score }}/{{ e.total_score }} 分</a-tag><span v-else class="badge exam-tag">{{ fmtDate(e.submitted_at) }} · {{ e.earned_score }}/{{ e.total_score }} 分</span></template>
        </div>
      </div>
      <div class="card"><h3>近 14 天答题</h3>
        <div v-if="stats.daily.length" class="daily-bars">
          <div v-for="d in stats.daily" :key="d.day" class="daily-col" :title="d.day+' 答 '+d.answered+' 题，正确率 '+pct(d.answered,d.correct)+'%'">
            <span class="daily-val">{{ d.answered }}</span>
            <span class="daily-bar" :style="{height: Math.max(6, d.answered/dailyMax()*88)+'px'}"></span>
            <span class="daily-day">{{ d.day.slice(5) }}</span>
          </div>
        </div>
        <p v-else class="muted">近 14 天暂无答题记录</p>
      </div>
      <div class="card stats-accuracy"><h3>各科目正确率</h3>
        <div v-for="(x,i) in stats.by_subject" :key="x.id" class="acc-row">
          <div class="acc-line"><span class="acc-name" :title="x.name">{{ x.name }}</span><span class="acc-meta"><span v-if="x.answered">答{{ x.answered }} · 掌握{{ x.mastery }}%</span><b>{{ x.answered ? pct(x.answered, x.correct) + '%' : '暂无' }}</b></span></div>
          <a-progress v-if="antdReady" class="ql-antd-progress acc-bar" :percent="pct(x.answered, x.correct)" :show-info="false" status="normal" :stroke-width="4"/>
          <div v-else class="bar colorful acc-bar"><div :class="'bar-c'+(i%4)" :style="{width: pct(x.answered, x.correct) + '%'}"></div></div>
        </div>
        <h3 class="acc-chapter-title">各章节正确率</h3>
        <div v-for="g in chapterGroups()" :key="g.subject" class="acc-group">
          <div class="acc-group-head" :title="g.subject">{{ g.subject }}</div>
          <div v-for="(x,i) in g.rows" :key="x.id" class="acc-row acc-row-ch">
            <div class="acc-line"><span class="acc-name" :title="x.name">{{ x.name }}</span><span class="acc-meta"><span v-if="x.answered">答{{ x.answered }} · 掌握{{ x.mastery }}%</span><b>{{ x.answered ? pct(x.answered, x.correct) + '%' : '暂无' }}</b></span></div>
            <a-progress v-if="antdReady" class="ql-antd-progress acc-bar" :percent="pct(x.answered, x.correct)" :show-info="false" status="normal" :stroke-width="4"/>
            <div v-else class="bar colorful acc-bar"><div :class="'bar-c'+((i+1)%4)" :style="{width: pct(x.answered, x.correct) + '%'}"></div></div>
          </div>
        </div>
        <p v-if="!stats.by_chapter.length" class="muted">暂无章节</p>
      </div>
      <div class="card stats-records-link"><div class="recent-records-card">${QL_RECENT_RECORDS}</div></div>
    </div>

`;
