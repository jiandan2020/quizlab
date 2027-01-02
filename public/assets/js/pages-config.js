// 练习/考试配置面板与通知模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Ant Design Vue Phase 5：配置内控件改 a-button/a-checkbox/a-segmented/a-switch/a-input/a-select/a-input-number，开始/取消 a-button；configSheet 外壳保留（手机底部抽屉动画、遮罩点击与页脚布局语义 a-drawer/a-modal 无法完整保留），每处 v-if="antdReady" 降级，绑定与事件不变（数量空值仍回写 ''）。
const QL_TPL_CONFIG = `  <div v-if="configSheet" class="cfg-mask" @click.self="closeConfig">
    <section class="cfg-sheet" :class="configSheet.kind==='practice' ? 'cfg-sheet-practice' : 'cfg-sheet-exam'" role="dialog" aria-modal="true" :aria-label="configSheet.title">
      <header class="cfg-head">
        <h2>{{ configSheet.title }}</h2>
        <button type="button" class="cfg-close" aria-label="关闭" :disabled="configStarting" @click="closeConfig" v-html="icon('close')"></button>
      </header>
      <div class="cfg-body" :class="{'cfg-body-practice': configSheet.kind==='practice'}">
        <template v-if="configSheet.kind==='practice'">
          <div class="cfg-form pro-form cfg-advanced-form">
            <section class="pro-form-group"><h3 class="pro-form-group-title">练习范围</h3><p class="pro-form-group-desc">选择科目与试题来源</p>
            <div class="cfg-row">
              <span class="cfg-label">科目</span>
              <div class="cfg-chips cfg-subject-chips" role="group" aria-label="科目">
                <a-button v-if="antdReady" class="cfg-chip-toggle" :class="{active: subjects.length && practice.subject_ids.length===subjects.length}" :aria-pressed="subjects.length && practice.subject_ids.length===subjects.length" @click="allPracticeSubjects">全部科目</a-button>
                <button v-else type="button" class="cfg-chip-toggle" :class="{active: subjects.length && practice.subject_ids.length===subjects.length}" :aria-pressed="subjects.length && practice.subject_ids.length===subjects.length" @click="allPracticeSubjects">全部科目</button>
                <template v-for="s in subjects" :key="s.id">
                <a-button v-if="antdReady" class="cfg-chip-toggle" :class="{active: practice.subject_ids.some(x => x == s.id)}" :aria-pressed="practice.subject_ids.some(x => x == s.id)" @click="togglePracticeSubject(s.id)">{{ s.name }}</a-button>
                <button v-else type="button" class="cfg-chip-toggle" :class="{active: practice.subject_ids.some(x => x == s.id)}" :aria-pressed="practice.subject_ids.some(x => x == s.id)" @click="togglePracticeSubject(s.id)">{{ s.name }}</button>
                </template>
                <span v-if="!subjects.length" class="muted">暂无科目</span>
              </div>
            </div>
            <div class="cfg-row">
              <span class="cfg-label">试题来源</span>
              <div class="cfg-source-group" role="group" aria-label="试题来源">
                <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.sources.includes('all')" @change="togglePracticeSource('all')"><span>全部试题</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.all }}</span></a-checkbox><label v-else class="cfg-check"><input type="checkbox" :checked="practice.sources.includes('all')" @change="togglePracticeSource('all')"><span>全部试题</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.all }}</span></label>
                <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.sources.includes('wrong')" @change="togglePracticeSource('wrong')"><span>错题</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.wrong }}</span></a-checkbox><label v-else class="cfg-check"><input type="checkbox" :checked="practice.sources.includes('wrong')" @change="togglePracticeSource('wrong')"><span>错题</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.wrong }}</span></label>
                <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.sources.includes('favorites')" @change="togglePracticeSource('favorites')"><span>收藏</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.favorites }}</span></a-checkbox><label v-else class="cfg-check"><input type="checkbox" :checked="practice.sources.includes('favorites')" @change="togglePracticeSource('favorites')"><span>收藏</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.favorites }}</span></label>
                <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.sources.includes('unseen')" @change="togglePracticeSource('unseen')"><span>未做题</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.unseen }}</span></a-checkbox><label v-else class="cfg-check"><input type="checkbox" :checked="practice.sources.includes('unseen')" @change="togglePracticeSource('unseen')"><span>未做题</span><span v-if="configPreview.sourceCounts" class="cfg-source-count">{{ configPreview.sourceCounts.unseen }}</span></label>
              </div>
            </div>
            </section>
            <section class="pro-form-group"><h3 class="pro-form-group-title">练习方式</h3><p class="pro-form-group-desc">排序与背题模式</p>
            <div class="cfg-row">
              <span class="cfg-label">排序</span>
              <a-segmented v-if="antdReady" class="ql-antd-segmented" aria-label="排序" :value="practice.sort" :options="[{label:'顺序',value:'sequential'},{label:'随机',value:'random'},{label:'智能',value:'smart'}]" @change="setPracticeSort"/>
              <div v-else class="cfg-segmented" role="radiogroup" aria-label="排序">
                <button type="button" role="radio" :aria-checked="practice.sort==='sequential'" :class="{active: practice.sort==='sequential'}" @click="setPracticeSort('sequential')">顺序</button>
                <button type="button" role="radio" :aria-checked="practice.sort==='random'" :class="{active: practice.sort==='random'}" @click="setPracticeSort('random')">随机</button>
                <button type="button" role="radio" :aria-checked="practice.sort==='smart'" :class="{active: practice.sort==='smart'}" @click="setPracticeSort('smart')">智能</button>
              </div>
            </div>
            <div class="cfg-row cfg-row-memorize">
              <span class="cfg-label">背题模式</span>
              <div class="cfg-memorize">
                <a-switch v-if="antdReady" class="ql-antd-switch" aria-label="背题模式" :checked="practice.memorize" @change="togglePracticeMemorize"/>
                <button v-else type="button" class="ant-switch" :class="{on: practice.memorize}" role="switch" aria-label="背题模式" :aria-checked="practice.memorize" @click="togglePracticeMemorize"><span class="switch-handle"></span></button>
                <small>直接显示答案与解析</small>
              </div>
            </div>
            </section>
            <section class="pro-form-group pro-form-group-chapter" :class="{open: configChaptersOpen}"><h3 class="pro-form-group-title">章节筛选</h3><p class="pro-form-group-desc">不选章节时包含全部章节</p>
            <div class="cfg-chapter-block" :class="{open: configChaptersOpen}">
              <button type="button" class="cfg-chapter-toggle" :aria-expanded="configChaptersOpen" @click="configChaptersOpen=!configChaptersOpen">
                <span class="cfg-chapter-title">按章节筛选</span>
                <span class="cfg-chapter-count">{{ practiceChapterSelectedCount() ? '已选 ' + practiceChapterSelectedCount() + ' 章' : '全部章节' }}</span>
                <span class="cfg-chapter-arrow" :class="{open: configChaptersOpen}" v-html="icon('chevron')"></span>
              </button>
              <div v-if="configChaptersOpen" class="cfg-chapter-panel">
                <div class="cfg-chapter-toolbar">
                  <a-input v-if="antdReady" v-model:value="configChapterSearch" placeholder="搜索章节" aria-label="搜索章节"/>
                  <input v-else v-model="configChapterSearch" type="search" placeholder="搜索章节" aria-label="搜索章节">
                  <a-button v-if="antdReady" class="cfg-chapter-tool" @click="selectAllPracticeChapters">全选</a-button>
                  <button v-else type="button" class="cfg-chapter-tool" @click="selectAllPracticeChapters">全选</button>
                  <a-button v-if="antdReady" class="cfg-chapter-tool" @click="clearPracticeChapters">清空</a-button>
                  <button v-else type="button" class="cfg-chapter-tool" @click="clearPracticeChapters">清空</button>
                </div>
                <div class="cfg-chapter-scroll">
                  <div v-for="s in subjects.filter(x => practice.subject_ids.some(id => id == x.id))" :key="s.id" class="cfg-chapter-group">
                    <div class="cfg-chapter-subject">{{ s.name }}</div>
                    <div class="cfg-chapter-list" role="group" :aria-label="s.name + '章节'">
                      <template v-for="c in filteredChaptersFor(s.id)" :key="c.id">
                      <a-checkbox v-if="antdReady" class="cfg-chapter-item" :class="{zero: configPreview.chapterCounts && !practiceChapterCount(c)}" :checked="(practice.chapters[s.id] || []).some(x => x == c.id)" @change="togglePracticeChapter(s.id, c.id)">
                        <span class="cfg-chapter-name">{{ c.name }}</span>
                        <span class="cfg-chapter-qcount">{{ practiceChapterCount(c) }} 题</span>
                      </a-checkbox>
                      <label v-else class="cfg-chapter-item" :class="{zero: configPreview.chapterCounts && !practiceChapterCount(c)}">
                        <input type="checkbox" :checked="(practice.chapters[s.id] || []).some(x => x == c.id)" @change="togglePracticeChapter(s.id, c.id)">
                        <span class="cfg-chapter-name">{{ c.name }}</span>
                        <span class="cfg-chapter-qcount">{{ practiceChapterCount(c) }} 题</span>
                      </label>
                      </template>
                      <span v-if="!filteredChaptersFor(s.id).length" class="muted cfg-chapter-empty">{{ configChapterSearch.trim() ? '未找到章节' : '暂无章节' }}</span>
                    </div>
                  </div>
                  <span v-if="!practice.subject_ids.length" class="muted cfg-chapter-empty">先选择科目</span>
                </div>
              </div>
            </div>
            </section>
            <section class="pro-form-group"><h3 class="pro-form-group-title">题型与数量</h3><p class="pro-form-group-desc">数量留空为全部</p>
            <div class="cfg-row cfg-row-last">
              <span class="cfg-label">题型与数量</span>
              <div class="cfg-type-rows" role="group" aria-label="题型与数量">
                <div class="cfg-type-row">
                  <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.types.includes('single')" @change="togglePracticeType('single')"><span>单选题</span></a-checkbox>
                  <label v-else class="cfg-check"><input type="checkbox" :checked="practice.types.includes('single')" @change="togglePracticeType('single')"><span>单选题</span></label>
                  <a-input-number v-if="antdReady" class="ql-antd-input-number" :value="practice.type_counts.single === '' ? null : practice.type_counts.single" :min="0" :max="10000" placeholder="全部" aria-label="单选题数量，留空为全部" :disabled="!practice.types.includes('single')" @update:value="v => { practice.type_counts.single = (v === null || v === undefined) ? '' : v; practiceChanged(); }"/>
                  <input v-else v-model.number="practice.type_counts.single" type="number" min="0" max="10000" inputmode="numeric" placeholder="全部" aria-label="单选题数量，留空为全部" :disabled="!practice.types.includes('single')" @input="practiceChanged">
                  <span class="cfg-type-unit">题</span>
                </div>
                <div class="cfg-type-row">
                  <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.types.includes('multiple')" @change="togglePracticeType('multiple')"><span>多选题</span></a-checkbox>
                  <label v-else class="cfg-check"><input type="checkbox" :checked="practice.types.includes('multiple')" @change="togglePracticeType('multiple')"><span>多选题</span></label>
                  <a-input-number v-if="antdReady" class="ql-antd-input-number" :value="practice.type_counts.multiple === '' ? null : practice.type_counts.multiple" :min="0" :max="10000" placeholder="全部" aria-label="多选题数量，留空为全部" :disabled="!practice.types.includes('multiple')" @update:value="v => { practice.type_counts.multiple = (v === null || v === undefined) ? '' : v; practiceChanged(); }"/>
                  <input v-else v-model.number="practice.type_counts.multiple" type="number" min="0" max="10000" inputmode="numeric" placeholder="全部" aria-label="多选题数量，留空为全部" :disabled="!practice.types.includes('multiple')" @input="practiceChanged">
                  <span class="cfg-type-unit">题</span>
                </div>
                <div class="cfg-type-row">
                  <a-checkbox v-if="antdReady" class="cfg-check" :checked="practice.types.includes('boolean')" @change="togglePracticeType('boolean')"><span>判断题</span></a-checkbox>
                  <label v-else class="cfg-check"><input type="checkbox" :checked="practice.types.includes('boolean')" @change="togglePracticeType('boolean')"><span>判断题</span></label>
                  <a-input-number v-if="antdReady" class="ql-antd-input-number" :value="practice.type_counts.boolean === '' ? null : practice.type_counts.boolean" :min="0" :max="10000" placeholder="全部" aria-label="判断题数量，留空为全部" :disabled="!practice.types.includes('boolean')" @update:value="v => { practice.type_counts.boolean = (v === null || v === undefined) ? '' : v; practiceChanged(); }"/>
                  <input v-else v-model.number="practice.type_counts.boolean" type="number" min="0" max="10000" inputmode="numeric" placeholder="全部" aria-label="判断题数量，留空为全部" :disabled="!practice.types.includes('boolean')" @input="practiceChanged">
                  <span class="cfg-type-unit">题</span>
                </div>
              </div>
            </div>
            </section>
            <p v-if="configPreview.error" class="cfg-preview cfg-preview-error" role="alert">{{ configPreview.error }}</p>
            <p v-else class="cfg-preview" aria-live="polite">
              <template v-if="configPreview.loading">加载中…</template>
              <template v-else-if="configPreview.total !== null">本次练习 {{ configPreview.practice }} 题，共 {{ configPreview.total }} 题</template>
            </p>
          </div>
        </template>
        <template v-else>
          <div class="pro-form cfg-exam-form">
            <section class="pro-form-group"><h3 class="pro-form-group-title">考试范围</h3>
              <div class="pro-form-item"><label class="pro-form-label" for="cfg-exam-subject">科目</label>
                <div class="pro-form-control"><a-select v-if="antdReady" id="cfg-exam-subject" class="ql-antd-select" v-model:value="exam.subject_id">
                  <a-select-option value="">全部科目</a-select-option>
                  <a-select-option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</a-select-option>
                </a-select><select v-else id="cfg-exam-subject" v-model="exam.subject_id">
                  <option value="">全部科目</option>
                  <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</option>
                </select></div></div>
              <div class="pro-form-item"><label class="pro-form-label" for="cfg-duration">考试时长</label>
                <div class="pro-form-control"><a-select v-if="antdReady" id="cfg-duration" class="ql-antd-select" v-model:value="exam.duration_min">
                  <a-select-option :value="30">30</a-select-option><a-select-option :value="60">60</a-select-option><a-select-option :value="90">90</a-select-option><a-select-option :value="120">120</a-select-option>
                </a-select><select v-else id="cfg-duration" v-model.number="exam.duration_min">
                  <option>30</option><option>60</option><option>90</option><option>120</option>
                </select><span class="pro-form-unit">分钟</span></div></div>
            </section>
            <section class="pro-form-group"><h3 class="pro-form-group-title">题型与分值</h3>
              <div class="cfg-exam-grid">
                <span></span><span>题量</span><span>每题分值</span>
                <label for="cfg-single-count">单选题</label>
                <a-input-number v-if="antdReady" id="cfg-single-count" class="ql-antd-input-number" :value="exam.single_count === '' ? null : exam.single_count" :min="0" @update:value="v => exam.single_count = (v === null || v === undefined) ? '' : v"/>
                <input v-else id="cfg-single-count" v-model.number="exam.single_count" type="number" min="0" inputmode="numeric">
                <a-input-number v-if="antdReady" class="ql-antd-input-number" :value="exam.single_score === '' ? null : exam.single_score" :min="0" :step="0.5" aria-label="单选题每题分值" @update:value="v => exam.single_score = (v === null || v === undefined) ? '' : v"/>
                <input v-else v-model.number="exam.single_score" type="number" min="0" step="0.5" aria-label="单选题每题分值" inputmode="decimal">
                <label for="cfg-multiple-count">多选题</label>
                <a-input-number v-if="antdReady" id="cfg-multiple-count" class="ql-antd-input-number" :value="exam.multiple_count === '' ? null : exam.multiple_count" :min="0" @update:value="v => exam.multiple_count = (v === null || v === undefined) ? '' : v"/>
                <input v-else id="cfg-multiple-count" v-model.number="exam.multiple_count" type="number" min="0" inputmode="numeric">
                <a-input-number v-if="antdReady" class="ql-antd-input-number" :value="exam.multiple_score === '' ? null : exam.multiple_score" :min="0" :step="0.5" aria-label="多选题每题分值" @update:value="v => exam.multiple_score = (v === null || v === undefined) ? '' : v"/>
                <input v-else v-model.number="exam.multiple_score" type="number" min="0" step="0.5" aria-label="多选题每题分值" inputmode="decimal">
                <label for="cfg-boolean-count">判断题</label>
                <a-input-number v-if="antdReady" id="cfg-boolean-count" class="ql-antd-input-number" :value="exam.boolean_count === '' ? null : exam.boolean_count" :min="0" @update:value="v => exam.boolean_count = (v === null || v === undefined) ? '' : v"/>
                <input v-else id="cfg-boolean-count" v-model.number="exam.boolean_count" type="number" min="0" inputmode="numeric">
                <a-input-number v-if="antdReady" class="ql-antd-input-number" :value="exam.boolean_score === '' ? null : exam.boolean_score" :min="0" :step="0.5" aria-label="判断题每题分值" @update:value="v => exam.boolean_score = (v === null || v === undefined) ? '' : v"/>
                <input v-else v-model.number="exam.boolean_score" type="number" min="0" step="0.5" aria-label="判断题每题分值" inputmode="decimal">
              </div>
            </section>
            <section class="pro-form-group"><h3 class="pro-form-group-title">答题偏好</h3>
              <div class="cfg-switches">
                <div class="cfg-switch-row"><span>自动下一题<small>练习答对自动下一题、答错停留，考试选答自动下一题</small></span>
                  <a-switch v-if="antdReady" class="ql-antd-switch" aria-label="自动下一题" :checked="practicePrefs.autoNext" @change="togglePracticePref('autoNext')"/>
                  <button v-else type="button" class="ant-switch" :class="{on: practicePrefs.autoNext}" role="switch" aria-label="自动下一题" :aria-checked="practicePrefs.autoNext" @click="togglePracticePref('autoNext')"><span class="switch-handle"></span></button></div>
                <div class="cfg-switch-row"><span>选项乱序<small>关闭后按 A、B、C、D 原顺序</small></span>
                  <a-switch v-if="antdReady" class="ql-antd-switch" aria-label="选项乱序" :checked="effectiveShuffle" @change="toggleShufflePref"/>
                  <button v-else type="button" class="ant-switch" :class="{on: effectiveShuffle}" role="switch" aria-label="选项乱序" :aria-checked="effectiveShuffle" @click="toggleShufflePref"><span class="switch-handle"></span></button></div>
              </div>
            </section>
            <p class="muted cfg-summary">{{ examSummary }}</p>
          </div>
        </template>
      </div>
      <footer class="cfg-foot">
        <template v-if="configSheet.kind==='practice'">
          <div class="cfg-foot-row cfg-foot-advanced">
            <span class="cfg-foot-preview" aria-live="polite"><template v-if="configPreview.error">{{ configPreview.error }}</template><template v-else-if="configPreview.loading">加载中…</template><template v-else-if="configPreview.total !== null">本次练习 {{ configPreview.practice }} 题，共 {{ configPreview.total }} 题</template></span>
            <a-button v-if="antdReady" class="cfg-cancel" :disabled="configStarting" @click="closeConfig">取消</a-button>
            <button v-else type="button" class="cfg-cancel" :disabled="configStarting" @click="closeConfig">取消</button>
            <a-button v-if="antdReady" type="primary" class="cfg-start" :loading="configStarting" :disabled="configStarting || configPreview.loading || !!configPreview.error || !configPreview.practice" @click="startConfigured(false)">{{ configStarting ? '加载中…' : (configResume ? '继续练习 ' + (configResume.answered_count || 0) + '/' + configResume.total_count : '开始练习') }}</a-button>
            <button v-else type="button" class="primary cfg-start" :disabled="configStarting || configPreview.loading || !!configPreview.error || !configPreview.practice" @click="startConfigured(false)">
              <span v-if="configStarting" v-html="btnSpin"></span>{{ configStarting ? '加载中…' : (configResume ? '继续练习 ' + (configResume.answered_count || 0) + '/' + configResume.total_count : '开始练习') }}
            </button>
          </div>
          <a-button v-if="antdReady && configResume" type="text" class="cfg-restart" :disabled="configStarting || configPreview.loading || !!configPreview.error || !configPreview.practice" @click="startConfigured(true)">重新开始</a-button>
          <button v-else-if="configResume" type="button" class="cfg-restart" :disabled="configStarting || configPreview.loading || !!configPreview.error || !configPreview.practice" @click="startConfigured(true)">重新开始</button>
        </template>
        <div v-else class="cfg-foot-row">
          <a-button v-if="antdReady" class="cfg-cancel cfg-cancel-exam" :disabled="configStarting" @click="closeConfig">取消</a-button>
          <button v-else type="button" class="cfg-cancel cfg-cancel-exam" :disabled="configStarting" @click="closeConfig">取消</button>
          <a-button v-if="antdReady" type="primary" class="cfg-start" :loading="configStarting" :disabled="configStarting" @click="startConfigured(false)">{{ configStarting ? '加载中…' : '开始考试' }}</a-button>
          <button v-else type="button" class="primary cfg-start" :disabled="configStarting" @click="startConfigured(false)">
            <span v-if="configStarting" v-html="btnSpin"></span>{{ configStarting ? '加载中…' : '开始考试' }}
          </button>
        </div>
      </footer>
    </section>
  </div>
  <!-- 通用确认/输入弹窗（v1.9.44）：替代原生 confirm/prompt -->
  <div v-if="dialog" class="cfg-mask ql-dialog-mask" @click.self="cancelDialog">
    <section class="cfg-sheet ql-dialog-sheet" role="alertdialog" aria-modal="true" :aria-label="dialog.title" :aria-describedby="dialog.message ? 'qlDialogMsg' : undefined">
      <header class="cfg-head"><h2>{{ dialog.title }}</h2>
        <button type="button" class="cfg-close" aria-label="关闭" @click="cancelDialog" v-html="icon('close')"></button></header>
      <div class="cfg-body ql-dialog-body">
        <p v-if="dialog.message" id="qlDialogMsg" class="ql-dialog-message">{{ dialog.message }}</p>
        <template v-if="dialog.kind==='prompt'">
          <label for="qlDialogInput">{{ dialog.label }}</label>
          <div class="affix"><span v-if="dialog.inputType==='password'" class="affix-ic" v-html="icon('lock')"></span><input id="qlDialogInput" class="ql-dialog-input" v-model="dialog.value" :style="dialog.inputType==='password' ? '' : 'padding-left:11px;padding-right:11px'" :type="dialog.inputType==='password' && !dialog.showValue ? 'password' : 'text'" autocomplete="new-password" :placeholder="dialog.placeholder" @keydown.enter="resolveDialog(true)"><button v-if="dialog.inputType==='password'" type="button" class="affix-btn ql-dialog-eye" :aria-label="dialog.showValue ? '隐藏密码' : '显示密码'" :aria-pressed="dialog.showValue" @click="dialog.showValue=!dialog.showValue" v-html="icon(dialog.showValue ? 'eyeoff' : 'eye')"></button></div>
          <p v-if="dialog.error" class="feedback bad ql-dialog-error" role="alert">{{ dialog.error }}</p>
        </template>
      </div>
      <footer class="cfg-foot ql-dialog-foot">
        <button type="button" class="ql-dialog-cancel" @click="cancelDialog">{{ dialog.cancelText }}</button>
        <button type="button" class="primary ql-dialog-ok" :class="{'ql-dialog-ok-danger': dialog.danger}" @click="resolveDialog(true)">{{ dialog.okText }}</button>
      </footer>
    </section>
  </div>
  <div class="ant-notification" aria-live="polite">
    <div v-for="n in notifications" :key="n.id" class="notification-card" :class="'notify-' + n.type">
      <span class="notify-icon" v-html="notifyIcon(n.type)"></span>
      <div class="notify-body">
        <div class="notify-title">{{ n.title }}</div>
        <div class="notify-desc">{{ n.desc }}</div>
      </div>
      <button type="button" class="notify-close" aria-label="关闭通知" @click="closeNotify(n.id)" v-html="icon('close')"></button>
    </div>
  </div>
  `;
