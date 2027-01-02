// 题库管理与导入模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
const QL_TPL_BANK = `    <!-- 题库：SurveyKing 式题库列表 -> 试题管理 / 导入试题 -->
    <template v-else-if="view==='bank'">
      <template v-if="bank.view==='list'">
        <div class="card pro-page">
          <div class="bank-head"><h2>我的题库</h2>
            <span class="bank-head-actions" v-if="bankAdmin"><a :href="exportUrl('xlsx')" download><button type="button">导出全部 Excel</button></a>
            <span class="bank-import-wrap">
              <button type="button" class="primary" :aria-expanded="bank.importMenuOpen" aria-haspopup="menu" @click.stop="bank.importMenuOpen=!bank.importMenuOpen">新建题库 <span class="bank-import-chevron" :class="{open: bank.importMenuOpen}">›</span></button>
              <span v-if="bank.importMenuOpen" class="bank-import-mask" @click.stop="bank.importMenuOpen=false"></span>
              <span v-if="bank.importMenuOpen" class="bank-import-menu" role="menu">
                <button type="button" role="menuitem" @click.stop="newBank">新建题库</button>
                <button type="button" role="menuitem" @click.stop="pickBankImportFile">导入题库</button>
                <a role="menuitem" :href="templateUrl()" download @click.stop="bank.importMenuOpen=false">下载题库模板</a>
              </span>
            </span>
            <input type="file" id="bankImpFile" accept=".xlsx" class="bank-imp-file-input" tabindex="-1" aria-hidden="true" @click.stop @change="onBankImpFileChange"></span>
            <span v-else class="muted">只读查看</span>
          </div>
          <div class="bank-search filter-bar filter-bar-compact" :class="{'filter-open': filterOpen.bankList}">
            <span class="search-field keyword-field"><label for="bankSearchName">名称</label><span class="search-prefix" v-html="icon('search')"></span><a-input v-if="antdReady" id="bankSearchName" v-model:value="bank.searchName" placeholder="题库名称" aria-label="名称" @press-enter="bankSearch"/><input v-else id="bankSearchName" v-model="bank.searchName" placeholder="题库名称" aria-label="名称" @keydown.enter="bankSearch"><button type="button" class="search-clear" v-if="bank.searchName" aria-label="清除搜索" @click="bank.searchName=''; bankSearch"><span v-html="icon('close')"></span></button></span>
            <button type="button" class="filter-toggle" :class="{'has-active': bank.searchType}" :aria-expanded="filterOpen.bankList" aria-label="筛选" title="筛选" @click="filterOpen.bankList=!filterOpen.bankList"><span class="filter-btn-ic" v-html="icon('filter')"></span><span class="filter-btn-text">筛选</span></button>
            <div class="filter-options"><span class="search-field"><label for="bankSearchType">类型</label>
              <a-select v-if="antdReady" id="bankSearchType" aria-label="类型" v-model:value="bank.searchType" @change="bankSearch"><a-select-option value="">全部类型</a-select-option><a-select-option value="has">有试题</a-select-option><a-select-option value="empty">空题库</a-select-option></a-select><select v-else id="bankSearchType" aria-label="类型" v-model="bank.searchType" @change="bankSearch"><option value="">全部类型</option><option value="has">有试题</option><option value="empty">空题库</option></select></span>
              <div class="filter-options-foot">
                <button type="button" class="filter-foot-reset" :disabled="!bank.searchType && !bank.searchName" @click="filterOpen.bankList=false; bankReset">重置</button>
                <button type="button" class="primary filter-foot-done" @click="filterOpen.bankList=false; bankSearch">完成</button>
              </div></div>
            <button class="primary filter-query" aria-label="查询" title="查询" @click="filterOpen.bankList=false; bankSearch"><span class="filter-btn-ic" v-html="icon('search')"></span><span class="filter-btn-text">查询</span></button>
            <button class="filter-reset" :class="{'has-active': bank.searchType || bank.searchName}" :disabled="!bank.searchType && !bank.searchName" aria-label="重置" title="重置" @click="filterOpen.bankList=false; bankReset"><span class="filter-btn-ic" v-html="icon('reload')"></span><span class="filter-btn-text">重置</span></button>
          </div>
          <div v-if="bank.showCreate" class="cfg-mask" @click.self="bank.showCreate=false; bank.editSubjectId=null">
          <section class="cfg-sheet ql-form-sheet ql-form-sheet-sm" role="dialog" aria-modal="true" :aria-label="bank.editSubjectId ? '编辑题库' : '新建题库'">
            <header class="cfg-head"><h2>{{ bank.editSubjectId ? '编辑题库' : '新建题库' }}</h2><button type="button" class="cfg-close" aria-label="关闭" @click="bank.showCreate=false; bank.editSubjectId=null" v-html="icon('close')"></button></header>
            <div class="cfg-body ql-form-body"><div class="bank-create ql-form-inner">
            <div class="row">
              <label for="bankNameInput">题库名称</label>
              <a-input v-if="antdReady" id="bankNameInput" v-model:value="bank.newSubject" placeholder="题库名称"/><input v-else id="bankNameInput" v-model="bank.newSubject" placeholder="题库名称">
              <label for="bankDescInput">描述</label>
              <a-input v-if="antdReady" id="bankDescInput" v-model:value="bank.newDesc" placeholder="描述（可选）"/><input v-else id="bankDescInput" v-model="bank.newDesc" placeholder="描述（可选）">
              <a-checkbox v-if="antdReady" v-model:checked="bank.newShared">共享给全部用户</a-checkbox><label v-else class="check-line"><input type="checkbox" v-model="bank.newShared" style="width:auto"> 共享给全部用户</label>
              <button class="primary" @click="addSubject">保存</button>
              <button @click="bank.showCreate=false; bank.editSubjectId=null">取消</button>
            </div>
            </div></div>
          </section>
          </div>
          <div v-if="bank.bankImpLoading || bank.bankImpPreview" id="bankImpPreview" class="bank-create bank-import-preview">
            <h3>导入题库预览</h3>
            <p v-if="bank.bankImpLoading" class="muted ql-inline-loading"><span v-html="spin"></span>加载中…</p>
            <template v-else-if="bank.bankImpPreview">
              <p class="muted">文件：{{ bank.bankImpFile ? bank.bankImpFile.name : '' }} · 共 {{ bank.bankImpPreview.total }} 题<template v-if="bank.bankImpPreview.duplicates">，重复 {{ bank.bankImpPreview.duplicates }} 题</template><template v-if="bank.bankImpPreview.errors.length">，错误 {{ bank.bankImpPreview.errors.length }} 条</template></p>
              <div v-for="e in bank.bankImpPreview.errors" :key="e" class="feedback bad">{{ e }}</div>
              <div class="qtable-wrap" v-if="bank.bankImpPreview.banks.length"><table class="qtable bank-import-table">
                <thead><tr><th>科目</th><th>题数</th><th>章节数</th><th>重复</th><th>导入方式</th></tr></thead>
                <tbody><tr v-for="bk in bank.bankImpPreview.banks" :key="bk.subject_name">
                  <td class="bank-name">{{ bk.subject_name }}</td><td>{{ bk.count }}</td><td>{{ bk.chapter_count }}</td><td>{{ bk.duplicates }}</td>
                  <td><span v-if="bk.exists" class="badge tag-dup">合并到已有题库（现有 {{ bk.existing_qcount }} 题）</span><span v-else class="badge tag-single">新建题库</span></td>
                </tr></tbody></table></div>
              <div class="dup-mode" v-if="bank.bankImpPreview.duplicates">
                <p><b>重复题处理</b><span class="muted">（同科目相同题干判定为重复）</span></p>
                <a-radio-group v-if="antdReady" v-model:value="bank.dupMode" class="dup-radio-group"><a-radio class="dup-option" value="skip"><span><b>跳过重复</b><span class="muted">已有试题保持不变，只导入新题</span></span></a-radio><a-radio class="dup-option" value="update"><span><b>更新已有试题</b><span class="muted">用导入数据覆盖已有题的选项、答案、解析、难度和章节</span></span></a-radio><a-radio class="dup-option" value="force"><span><b>仍然导入为新题</b><span class="muted">保留已有试题，重复题再导入一份</span></span></a-radio></a-radio-group>
                <template v-else>
                <label class="dup-option"><input type="radio" value="skip" v-model="bank.dupMode">
                  <span><b>跳过重复</b><span class="muted">已有试题保持不变，只导入新题</span></span></label>
                <label class="dup-option"><input type="radio" value="update" v-model="bank.dupMode">
                  <span><b>更新已有试题</b><span class="muted">用导入数据覆盖已有题的选项、答案、解析、难度和章节</span></span></label>
                <label class="dup-option"><input type="radio" value="force" v-model="bank.dupMode">
                  <span><b>仍然导入为新题</b><span class="muted">保留已有试题，重复题再导入一份</span></span></label>
                </template>
              </div>
              <p><button class="primary" :disabled="!bank.bankImpPreview.total || bank.bankImpCommitting" @click="commitBankImport"><span v-if="bank.bankImpCommitting" v-html="btnSpin"></span>{{ bank.bankImpCommitting ? '导入中…' : '确认导入' }}</button>
              <button :disabled="bank.bankImpCommitting" @click="cancelBankImport">取消</button></p>
            </template>
          </div>
          ${tableHead('题库列表', 'loadSubjects()')}
          <div class="qtable-wrap bank-compact-wrap" v-if="filteredBanks.length"><table class="qtable bank-table">
            <thead><tr><th>名称</th><th class="col-cat">分类</th><th class="col-banktype">类型</th><th class="col-shared">共享</th><th class="col-practice">练习</th><th class="col-qcount">试题数量</th><th class="col-date">创建时间</th><th class="col-ops-wide">操作</th></tr></thead>
            <tbody>
              <template v-for="s in bankListPaged" :key="s.id">
              <tr>
                <td class="bank-name"><button type="button" class="stem-link bank-name-link" :aria-expanded="bank.expandedId===s.id" @click="bankNameClick(s)">{{ s.name }}<span class="bank-row-chevron" :class="{open: bank.expandedId===s.id}">›</span></button>
                  <div v-if="s.description" class="muted bank-desc">{{ s.description }}</div>
                  <div class="bank-meta">{{ s.qcount }} 题 · {{ s.chapter_count }} 个章节 · 已做 {{ s.done_count }} · {{ s.is_shared ? '已共享' : '未共享' }}</div></td>
                <td class="col-cat">{{ s.chapter_count }} 个章节</td>
                <td class="col-banktype"><span class="badge tag-single">练习题库</span></td>
                <td class="col-shared"><template v-if="bankAdmin"><button type="button" class="ant-switch" :class="{on: s.is_shared}" role="switch" :aria-checked="!!s.is_shared" :aria-label="'共享「' + s.name + '」'" :disabled="bank.sharingId!=null" @click="toggleShared(s)"><span class="switch-handle"></span></button> <span class="status-dot" :class="s.is_shared ? 'is-success' : 'is-default'">{{ s.is_shared ? '已共享' : '未共享' }}</span></template><span v-else class="status-dot is-success">已共享</span></td>
                <td class="col-practice">{{ s.done_count }} / {{ s.qcount }}</td>
                <td class="col-qcount">{{ s.qcount }}</td>
                <td class="col-date nowrap">{{ s.created_at ? fmtDate(s.created_at) : '—' }}</td>
                <td class="col-ops-wide">
                  <button class="link-btn" @click="openBank(s.id,'questions')">{{ bankAdmin ? '试题管理' : '查看试题' }}</button>
                  <template v-if="bankAdmin">
                  <button class="link-btn" @click="openBank(s.id,'import')">导入试题</button>
                  <a class="link-btn export-link" :href="exportUrl('xlsx', s.id)" download>导出 Excel</a>
                  <button class="link-btn" @click="editBank(s)">编辑</button>
                  <button class="link-btn danger-link" @click="delSubject(s)">删除</button></template>
                </td>
              </tr>
              <tr v-if="bank.expandedId===s.id" class="bank-detail-row"><td colspan="8"><div class="bank-detail">
                <div class="bank-detail-shared" v-if="bankAdmin"><span>共享给全部用户</span>
                  <button type="button" class="ant-switch" :class="{on: s.is_shared}" role="switch" :aria-checked="!!s.is_shared" :aria-label="'共享「' + s.name + '」'" :disabled="bank.sharingId!=null" @click="toggleShared(s)"><span class="switch-handle"></span></button>
                  <span class="muted">{{ s.is_shared ? '已共享' : '未共享' }}</span></div>
                <div class="q-detail-actions bank-detail-actions">
                  <button class="primary" @click="openBank(s.id,'questions')">{{ bankAdmin ? '试题管理' : '查看试题' }}</button>
                  <template v-if="bankAdmin">
                  <button @click="openBank(s.id,'import')">导入试题</button>
                  <a :href="exportUrl('xlsx', s.id)" download><button type="button">导出 Excel</button></a>
                  <button @click="editBank(s)">编辑</button>
                  <button class="danger-link" @click="delSubject(s)">删除</button></template>
                </div>
              </div></td></tr>
              </template>
            </tbody></table></div>
          <div class="empty-state" v-if="!filteredBanks.length"><span class="empty-ic" v-html="icon('database')"></span><p>未找到符合条件的题库</p></div>
          <a-pagination v-if="antdReady && filteredBanks.length" class="ql-antd-pagination" :current="tablePage.bankList" :page-size="tablePageSize" :total="filteredBanks.length" :page-size-options="['10','20','50','100']" :show-total="(t) => '共 ' + t + ' 条'" show-size-changer show-quick-jumper hide-on-single-page @change="(page,size)=>{ if(size!==tablePageSize){ tablePageSize=size; tablePage.bankList=1; } else tablePage.bankList=page; }"/>
          <div v-else class="q-pagination" v-if="filteredBanks.length > tablePageSize">
            <span class="muted">第 {{ (tablePage.bankList-1)*tablePageSize + 1 }}-{{ Math.min(tablePage.bankList*tablePageSize, filteredBanks.length) }} 条 / 总共 {{ filteredBanks.length }} 条</span>
            <button class="pager-btn" aria-label="上一页" :disabled="tablePage.bankList<=1" @click="tablePage.bankList--"><span class="pager-txt">上一页</span><span class="pager-arrow">‹</span></button>
            <template v-for="n in pageList(filteredBanks.length, tablePage.bankList)" :key="n"><span v-if="n==='…'" class="pager-ellipsis">…</span><button v-else type="button" class="pager-btn pager-num" :class="{active: n===tablePage.bankList}" @click="tablePage.bankList=n">{{ n }}</button></template>
            <span class="page-num">{{ tablePage.bankList }} / {{ pageCount(filteredBanks.length) }}</span>
            <button class="pager-btn" aria-label="下一页" :disabled="tablePage.bankList>=pageCount(filteredBanks.length)" @click="tablePage.bankList++"><span class="pager-txt">下一页</span><span class="pager-arrow">›</span></button>
            <select class="page-size" v-model.number="tablePageSize" @change="tablePage.bankList=1">
              <option :value="10">10 条/页</option><option :value="20">20 条/页</option>
              <option :value="50">50 条/页</option><option :value="100">100 条/页</option>
            </select>
          </div>
        </div>
      </template>
      <template v-else>
        <div class="card bank-sub-head">
          <button @click="backToBankList">← 返回题库列表</button>
          <h2>{{ curBank ? curBank.name : '题库' }} · {{ bank.view==='import' ? '导入试题' : bank.view==='new' ? '新增试题' : '试题管理' }}</h2>
          <span class="muted" v-if="curBank">{{ curBank.qcount }} 题 · {{ curBank.chapter_count }} 个章节</span>
          <span class="bank-sub-actions">
            <button :class="{primary: bank.view==='questions'}" @click="openBank(bank.currentId,'questions')">{{ bankAdmin ? '试题管理' : '查看试题' }}</button>
            <template v-if="bankAdmin"><button :class="{primary: bank.view==='new'}" @click="openBank(bank.currentId,'new')">新增试题</button>
            <button :class="{primary: bank.view==='import'}" @click="openBank(bank.currentId,'import')">导入试题</button>
            <a :href="exportUrl('xlsx', bank.currentId)" download><button type="button">导出 Excel</button></a></template>
          </span>
        </div>
        <div class="card chapter-drawer" v-if="bank.view==='questions' && bankAdmin">
          <button type="button" class="chapter-drawer-head" :aria-expanded="bank.chapterOpen" @click="bank.chapterOpen=!bank.chapterOpen">
            <span><b>章节管理</b><span class="muted"> · {{ manageChaptersList.length }} 个章节 · {{ curBank ? curBank.qcount : 0 }} 题</span></span>
            <span class="chapter-drawer-toggle">{{ bank.chapterOpen ? '收起' : '展开' }} <span class="chapter-chevron" :class="{open: bank.chapterOpen}">›</span></span>
          </button>
          <div v-if="bank.chapterOpen" class="chapter-drawer-body">
            <p v-if="bank.loading" class="muted ql-inline-loading"><span v-html="spin"></span>加载中…</p>
            <p v-else-if="!manageChaptersList.length" class="muted">暂无章节</p>
            <div v-for="c in manageChaptersList" :key="c.id" class="chapter-row">
              <template v-if="bank.editingChapterId===c.id">
                <a-input v-if="antdReady" v-model:value="bank.chapterEditName" aria-label="章节名称" @press-enter="renameChapter(c)"/><input v-else v-model="bank.chapterEditName" aria-label="章节名称" @keydown.enter="renameChapter(c)">
                <button class="link-btn" @click="renameChapter(c)">保存</button>
                <button class="link-btn" @click="bank.editingChapterId=null">取消</button>
              </template>
              <template v-else>
                <span class="chapter-row-name" :title="cleanChapter(c.name)">{{ cleanChapter(c.name) }}</span>
                <span class="muted">{{ c.qcount }} 题</span>
                <span class="chapter-row-ops"><button class="link-btn" :disabled="bank.loading" @click="startRenameChapter(c)">改名</button>
                <button class="link-btn danger-link" :disabled="bank.loading" @click="delChapter(c.id)">删除</button></span>
              </template>
            </div>
            <div class="row chapter-add"><input id="newChapter" placeholder="新章节名称" @keydown.enter="addChapter">
              <button class="primary" :disabled="bank.loading" @click="addChapter">添加章节</button></div>
          </div>
        </div>
      <div class="card new-q-card" v-if="bank.view==='new' && bankAdmin && bank.newQ"><h2>新增试题</h2>
        <div class="new-q-grid">
          <div><label for="newType">题型</label>
            <a-select v-if="antdReady" id="newType" class="ql-antd-select" v-model:value="bank.newQ.type" :options="Object.entries(TYPE).map(([value,label])=>({value,label}))" @change="v=>{bank.newQ.type=v;bank.newQ.answerText=v==='boolean'?'正确':''}"/><select v-else id="newType" v-model="bank.newQ.type" @change="bank.newQ.answerText = bank.newQ.type==='boolean' ? '正确' : ''"><option v-for="(label,k) in TYPE" :key="k" :value="k">{{ label }}</option></select></div>
          <div><label for="newSubject">科目</label>
            <a-select v-if="antdReady" id="newSubject" class="ql-antd-select" v-model:value="bank.newQ.subject_id" :options="subjects.map(s=>({value:s.id,label:s.name}))" @change="v=>{bank.newQ.subject_id=v;bank.newQ.chapter_id='';loadNewChapters(v)}"/><select v-else id="newSubject" v-model="bank.newQ.subject_id" @change="bank.newQ.chapter_id=''; loadNewChapters($event.target.value)">
              <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></div>
          <div><label for="newChapterSel">章节</label>
            <a-select v-if="antdReady" id="newChapterSel" class="ql-antd-select" v-model:value="bank.newQ.chapter_id" :options="[{value:'',label:'无章节'},...newChapters.map(c=>({value:c.id,label:c.name}))]"/><select v-else id="newChapterSel" v-model="bank.newQ.chapter_id"><option value="">无章节</option>
              <option v-for="c in newChapters" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
          <div><label for="newDifficulty">难度</label>
            <a-select v-if="antdReady" id="newDifficulty" class="ql-antd-select" v-model:value="bank.newQ.difficulty" :options="[{value:1,label:'1 简单'},{value:2,label:'2 较易'},{value:3,label:'3 中等'},{value:4,label:'4 较难'},{value:5,label:'5 困难'}]"/><select v-else id="newDifficulty" v-model.number="bank.newQ.difficulty">
              <option :value="1">1 简单</option><option :value="2">2 较易</option><option :value="3">3 中等</option>
              <option :value="4">4 较难</option><option :value="5">5 困难</option></select></div>
        </div>
        <label for="newContent">题干</label><a-textarea v-if="antdReady" id="newContent" v-model:value="bank.newQ.content" :rows="3" placeholder="请输入题干"/><textarea v-else id="newContent" v-model="bank.newQ.content" rows="3" placeholder="请输入题干"></textarea>
        <template v-if="bank.newQ.type!=='boolean'">
          <label>选项</label>
          <div v-for="(o,oi) in bank.newQ.options" :key="o.id" class="opt-edit-row">
            <span class="badge">{{ o.id }}</span>
            <a-input v-if="antdReady" v-model:value="o.text" :placeholder="'选项 ' + o.id" :aria-label="'选项 ' + o.id"/><input v-else v-model="o.text" :placeholder="'选项 ' + o.id" :aria-label="'选项 ' + o.id">
            <button type="button" class="link-btn danger-link" :disabled="bank.newQ.options.length<=2" @click="removeNewOption(oi)">删除</button>
          </div>
          <p><button type="button" @click="addNewOption">添加选项</button></p>
        </template>
        <template v-if="bank.newQ.type==='boolean'">
          <label for="newAnswerBool">答案</label>
          <a-select v-if="antdReady" id="newAnswerBool" class="ql-antd-select" v-model:value="bank.newQ.answerText" :options="[{value:'正确',label:'正确'},{value:'错误',label:'错误'}]"/><select v-else id="newAnswerBool" v-model="bank.newQ.answerText"><option value="正确">正确</option><option value="错误">错误</option></select>
        </template>
        <template v-else>
          <label for="newAnswer">答案（{{ bank.newQ.type==='single' ? '单选填 B' : '多选填 ACD' }}）</label>
          <a-input v-if="antdReady" id="newAnswer" v-model:value="bank.newQ.answerText" :placeholder="bank.newQ.type==='single' ? '如 B' : '如 ACD'"/><input v-else id="newAnswer" v-model="bank.newQ.answerText" :placeholder="bank.newQ.type==='single' ? '如 B' : '如 ACD'">
        </template>
        <label for="newExplanation">解析（可选）</label><a-textarea v-if="antdReady" id="newExplanation" v-model:value="bank.newQ.explanation" :rows="2"/><textarea v-else id="newExplanation" v-model="bank.newQ.explanation" rows="2"></textarea>
        <p class="new-q-actions">
          <button class="primary" :disabled="bank.savingQuestion" @click="saveNewQuestion(true)"><span v-if="bank.savingQuestion" v-html="btnSpin"></span>{{ bank.savingQuestion ? '保存中…' : '保存并继续添加' }}</button>
          <button :disabled="bank.savingQuestion" @click="saveNewQuestion(false)">保存并返回</button>
          <button :disabled="bank.savingQuestion" @click="openBank(bank.currentId,'questions')">取消</button>
        </p>
      </div>
      <div class="card" v-if="bank.view==='import' && bankAdmin"><h2>导入试题</h2>
        <label for="impSubject">导入到科目</label>
        <a-select v-if="antdReady" id="impSubject" class="ql-antd-select" v-model:value="bank.impSubject" :options="[{value:'',label:'全部科目'},...subjects.map(s=>({value:s.id,label:s.name+'（'+s.qcount+'题）'}))]" @change="v=>{bank.impSubject=v;bank.impChapter='';loadChapters(v)}"/><select v-else id="impSubject" v-model="bank.impSubject" @change="bank.impChapter=''; loadChapters(bank.impSubject)">
          <option value="">全部科目</option>
          <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}（{{ s.qcount }}题）</option></select>
        <label for="impChapter">章节</label>
        <a-select v-if="antdReady" id="impChapter" class="ql-antd-select" v-model:value="bank.impChapter" :options="[{value:'',label:'全部章节'},...chapters.map(c=>({value:c.id,label:c.name+'（'+c.qcount+'题）'}))]"/><select v-else id="impChapter" v-model="bank.impChapter"><option value="">全部章节</option>
          <option v-for="c in chapters" :key="c.id" :value="c.id">{{ c.name }}（{{ c.qcount }}题）</option></select>
        <label for="iFile">上传 Excel 文件</label>
        <div class="ant-upload-drag" :class="{'is-dragover': bank.impDrag}" role="button" tabindex="0"
          @click="$refs.iFile.click()" @keydown.enter.prevent="$refs.iFile.click()" @keydown.space.prevent="$refs.iFile.click()"
          @dragenter.prevent="bank.impDrag=true" @dragover.prevent="bank.impDrag=true"
          @dragleave.prevent="bank.impDrag=false" @drop.prevent="onImpDrop">
          <p class="upload-icon" v-html="icon('upload')"></p>
          <p class="upload-text">点击或拖拽 Excel 文件到此处</p>
          <p class="upload-hint">支持 .xlsx；表头：科目、章节、题型、题干、选项A/选项B…分列、答案、解析、难度；旧版选项一栏用 | 分隔也兼容</p>
          <input type="file" id="iFile" ref="iFile" accept=".xlsx" class="upload-input" tabindex="-1" @click.stop @change="onImpFileChange">
        </div>
        <div v-if="bank.impFile" class="upload-file-card">
          <span class="upload-file-icon" v-html="icon('file')"></span>
          <span class="upload-file-meta"><span class="upload-file-name">{{ bank.impFile.name }}</span><span class="muted">{{ fmtSize(bank.impFile.size) }}</span></span>
          <button type="button" class="link-btn danger-link" @click="clearImpFile">移除</button>
        </div>
        <p><button class="primary" :disabled="bank.impPreviewing || bank.impCommitting" @click="importFilePreview"><span v-if="bank.impPreviewing" v-html="btnSpin"></span>{{ bank.impPreviewing ? '解析中…' : '文件导入预览' }}</button></p>
        <p class="muted">导入时按表格中的科目、章节自动创建；导出在页头「导出 Excel」。</p>
        <div v-if="bank.preview" id="impPreview">
          <p v-if="bank.previewMeta" class="muted">来源：{{ bank.previewMeta.sourceLabel }} · 导入到：{{ bank.previewMeta.targetLabel }}</p>
          <p>解析出 {{ bank.preview.total }} 题，重复 {{ bank.preview.duplicates }} 题<template v-if="bank.preview.diff_duplicates">（其中数据不同 {{ bank.preview.diff_duplicates }} 题）</template><template v-if="bank.preview.errors.length">，错误 {{ bank.preview.errors.length }} 条</template></p>
          <div v-for="e in bank.preview.errors" :key="e" class="feedback bad">{{ e }}</div>
          <div class="qtable-wrap"><table class="qtable">
            <thead><tr><th class="col-no">序号</th><th>题干</th><th>科目</th><th>章节</th><th>题型</th><th>难度</th><th>答案</th><th>状态</th></tr></thead>
            <tbody>
              <template v-for="(q,i) in bank.preview.questions.slice(0,20)" :key="i">
                <tr>
                  <td class="col-no">{{ i+1 }}</td>
                  <td class="col-stem"><button type="button" class="stem-link" :title="q.content" :aria-expanded="expandedQ.preview === i" @click="toggleExpand('preview', i)">{{ q.content }}</button></td>
                  <td>{{ q.target_subject_name || q.subject_name || '—' }}</td><td>{{ q.target_chapter_name || q.chapter_name || '—' }}</td>
                  ${typeCell}${diffCell}
                  <td class="col-ans">{{ fmtAns(q) }}</td>
                  <td><span v-if="q.duplicate && q.data_diff" class="badge tag-dup-diff" :title="'不同字段：' + (q.diff_fields || []).join('、')">重复 · 数据不同</span><span v-else-if="q.duplicate" class="badge tag-dup">重复 · 数据相同</span><span v-else class="muted">新题</span></td>
                </tr>
                <tr v-if="expandedQ.preview === i" class="q-detail-row"><td colspan="8"><div class="q-detail">
                  <div class="q-detail-stem">{{ q.content }}</div>
                  <div class="q-detail-opts" v-if="q.options && q.options.length"><span v-for="(o,oi) in q.options" :key="o.id"><b>{{ String.fromCharCode(65+oi) }}.</b> {{ o.text }}</span></div>
                  <p>答案：{{ fmtAns(q) }}</p>
                  <p v-if="q.explanation" class="muted">解析：{{ q.explanation }}</p>
                  <p v-if="q.data_diff" class="muted">与已有试题不同：{{ (q.diff_fields || []).join('、') }}</p>
                </div></td></tr>
              </template>
            </tbody></table></div>
          <p v-if="bank.preview.total > 20" class="muted">仅预览前 20 题</p>
          <div class="dup-mode" v-if="bank.preview.duplicates">
            <p><b>重复题处理</b><span class="muted">（同科目相同题干判定为重复）</span></p>
            <a-radio-group v-if="antdReady" v-model:value="bank.dupMode" class="dup-radio-group"><a-radio class="dup-option" value="skip"><span><b>跳过重复</b><span class="muted">已有试题保持不变，只导入新题</span></span></a-radio><a-radio class="dup-option" value="update"><span><b>更新已有试题</b><span class="muted">用导入数据覆盖已有题的选项、答案、解析、难度和章节</span></span></a-radio><a-radio class="dup-option" value="force"><span><b>仍然导入为新题</b><span class="muted">保留已有试题，重复题再导入一份</span></span></a-radio></a-radio-group>
            <template v-else>
            <label class="dup-option"><input type="radio" value="skip" v-model="bank.dupMode">
              <span><b>跳过重复</b><span class="muted">已有试题保持不变，只导入新题</span></span></label>
            <label class="dup-option"><input type="radio" value="update" v-model="bank.dupMode">
              <span><b>更新已有试题</b><span class="muted">用导入数据覆盖已有题的选项、答案、解析、难度和章节</span></span></label>
            <label class="dup-option"><input type="radio" value="force" v-model="bank.dupMode">
              <span><b>仍然导入为新题</b><span class="muted">保留已有试题，重复题再导入一份</span></span></label>
            </template>
          </div>
          <p><button class="primary" :disabled="bank.impCommitting || bank.impPreviewing" @click="importCommit"><span v-if="bank.impCommitting" v-html="btnSpin"></span>{{ bank.impCommitting ? '导入中…' : '确认导入到' + (bank.previewMeta ? bank.previewMeta.targetLabel : '目标题库') }}</button></p>
        </div>
      </div>
      <div class="card pro-page" v-if="bank.view==='questions'"><h2>{{ bankAdmin ? '试题管理' : '试题列表（只读）' }}</h2>
        <div class="filter-bar filter-bar-compact" :class="{'filter-open': filterOpen.bank, 'pro-expanded': proQueryExpanded.bank}">
          <span class="search-field keyword-field"><label for="bankQKeyword">关键词</label><span class="search-prefix" v-html="icon('search')"></span><a-input v-if="antdReady" id="bankQKeyword" v-model:value="bank.qKeyword" placeholder="搜索题干" aria-label="关键词" @press-enter="applyFilter('bank')"/><input v-else id="bankQKeyword" v-model="bank.qKeyword" placeholder="搜索题干" aria-label="关键词" @keydown.enter="applyFilter('bank')"><button type="button" class="search-clear" v-if="bank.qKeyword" aria-label="清除搜索" @click="bank.qKeyword=''; applyFilter('bank')"><span v-html="icon('close')"></span></button></span>
          <button type="button" class="filter-toggle" :class="{'has-active': [bank.qChapter,bank.qType,bank.qDifficulty].filter(Boolean).length}" :aria-expanded="filterOpen.bank" aria-label="筛选" title="筛选" @click="filterOpen.bank=!filterOpen.bank"><span class="filter-btn-ic" v-html="icon('filter')"></span><span class="filter-btn-text">筛选</span></button>
          <div class="filter-options">
          <span class="search-field field-chapter"><label for="bankQChapter">章节</label>
            <a-select v-if="antdReady" id="bankQChapter" class="ql-antd-select" aria-label="章节" v-model:value="bank.qChapter" :options="[{value:'',label:'全部章节'},...chaptersFor(bank.currentId).map(c=>({value:c.id,label:chapterLabel(c,bank.currentId)}))]" @change="applyFilter('bank')"/><select v-else id="bankQChapter" aria-label="章节" v-model="bank.qChapter" @change="applyFilter('bank')"><option value="">全部章节</option>
              <option v-for="c in chaptersFor(bank.currentId)" :key="c.id" :value="c.id">{{ chapterLabel(c, bank.currentId) }}</option></select></span>
          <span class="search-field field-type pro-filter-extra"><label for="bankQType">题型</label>
            <a-select v-if="antdReady" id="bankQType" class="ql-antd-select" aria-label="题型" v-model:value="bank.qType" :options="[{value:'',label:'全部题型'},{value:'single',label:'单选题'},{value:'multiple',label:'多选题'},{value:'boolean',label:'判断题'}]" @change="applyFilter('bank')"/><select v-else id="bankQType" aria-label="题型" v-model="bank.qType" @change="applyFilter('bank')">
              <option value="">全部题型</option><option value="single">单选题</option>
              <option value="multiple">多选题</option><option value="boolean">判断题</option></select></span>
          <span class="search-field field-difficulty pro-filter-extra"><label for="bankQDifficulty">难度</label>
            <a-select v-if="antdReady" id="bankQDifficulty" class="ql-antd-select" aria-label="难度" v-model:value="bank.qDifficulty" :options="[{value:'',label:'全部难度'},{value:'1',label:'简单'},{value:'2',label:'较易'},{value:'3',label:'中等'},{value:'4',label:'较难'},{value:'5',label:'困难'}]" @change="applyFilter('bank')"/><select v-else id="bankQDifficulty" aria-label="难度" v-model="bank.qDifficulty" @change="applyFilter('bank')">
              <option value="">全部难度</option><option value="1">简单</option><option value="2">较易</option>
              <option value="3">中等</option><option value="4">较难</option><option value="5">困难</option></select></span>
          <div class="filter-options-foot">
            <button type="button" class="filter-foot-reset" :disabled="![bank.qChapter,bank.qType,bank.qDifficulty,bank.qKeyword].filter(Boolean).length" @click="filterOpen.bank=false; resetFilter('bank')">重置</button>
            <button type="button" class="primary filter-foot-done" @click="filterOpen.bank=false; applyFilter('bank')">完成</button>
          </div>
          </div>
          <button class="primary filter-query" aria-label="查询" title="查询" @click="filterOpen.bank=false; applyFilter('bank')"><span class="filter-btn-ic" v-html="icon('search')"></span><span class="filter-btn-text">查询</span></button>
          <button class="filter-reset" :class="{'has-active': [bank.qChapter,bank.qType,bank.qDifficulty,bank.qKeyword].filter(Boolean).length}" :disabled="![bank.qChapter,bank.qType,bank.qDifficulty,bank.qKeyword].filter(Boolean).length" aria-label="重置" title="重置" @click="filterOpen.bank=false; resetFilter('bank')"><span class="filter-btn-ic" v-html="icon('reload')"></span><span class="filter-btn-text">重置</span></button>
          <button type="button" class="pro-collapse-btn" :class="{'is-open': proQueryExpanded.bank}" :aria-expanded="proQueryExpanded.bank" @click="proQueryExpanded.bank=!proQueryExpanded.bank"><span>{{ proQueryExpanded.bank ? '收起' : '展开' }}</span><span class="pro-collapse-ic" v-html="icon('chevron')"></span></button>
        </div>
        <p class="muted">共 {{ tableTotal.bank }} 题<template v-if="bankAdmin && bank.selectedIds.length"> · 已选 {{ bank.selectedIds.length }} 题</template></p>
        <div class="batch-bar" v-if="bankAdmin && bank.selectedIds.length">
          <b>已选 {{ bank.selectedIds.length }} 题</b>
          <a-select v-if="antdReady" class="ql-antd-select" aria-label="批量改到章节" v-model:value="bank.batchChapter" :options="[{value:'',label:'选择目标章节',disabled:true},{value:'__none__',label:'无章节'},...manageChaptersList.map(c=>({value:c.id,label:cleanChapter(c.name)+'（'+c.qcount+'题）'}))]"/><select v-else aria-label="批量改到章节" v-model="bank.batchChapter"><option value="" disabled>选择目标章节</option><option value="__none__">无章节</option>
            <option v-for="c in manageChaptersList" :key="c.id" :value="c.id">{{ cleanChapter(c.name) }}（{{ c.qcount }}题）</option></select>
          <button :disabled="!bank.batchChapter" @click="batchMoveChapter">批量改章节</button>
          <button class="danger-btn" @click="batchDeleteQuestions">批量删除</button>
          <a :href="exportUrl('xlsx', bank.currentId, bank.selectedIds)" download><button type="button">导出选中</button></a>
          <button class="link-btn" @click="bank.selectedIds=[]">清空选择</button>
        </div>
        ${tableHead('试题列表', "loadQuestions(tablePage.bank)")}
        <div class="qtable-wrap compact-qtable-wrap" v-if="bank.questions.length"><table class="qtable bank-qtable compact-qtable" :class="{'bank-qtable-admin': bankAdmin}">
          <thead><tr><th class="col-check" v-if="bankAdmin"><a-checkbox v-if="antdReady" aria-label="全选本页" :checked="bankAllSelected" :indeterminate="bankSomeSelected && !bankAllSelected" @change="toggleBankSelectAll($event.target.checked)"/><input v-else type="checkbox" aria-label="全选本页" :checked="bankAllSelected" :indeterminate.prop="bankSomeSelected && !bankAllSelected" @change="toggleBankSelectAll($event.target.checked)"></th><th class="col-no">序号</th><th class="col-stem-h">题干</th><th class="col-chapter">章节</th><th class="col-type">题型</th><th class="col-diff">难度</th><th class="col-ans">答案</th><th class="col-ops">操作</th></tr></thead>
          <tbody>
            <template v-for="(q,i) in bank.questions" :key="q.id">
              <tr :class="{'is-selected': bank.selectedIds.includes(q.id)}">
                <td class="col-check" v-if="bankAdmin"><a-checkbox v-if="antdReady" :aria-label="'选择第 ' + ((tablePage.bank-1)*tablePageSize + i + 1) + ' 题'" :checked="bank.selectedIds.includes(q.id)" @change="toggleBankSelect(q.id, $event.target.checked)"/><input v-else type="checkbox" :aria-label="'选择第 ' + ((tablePage.bank-1)*tablePageSize + i + 1) + ' 题'" :checked="bank.selectedIds.includes(q.id)" @change="toggleBankSelect(q.id, $event.target.checked)"></td>
                <td class="col-no">{{ (tablePage.bank-1)*tablePageSize + i + 1 }}</td>
                <td class="col-stem"><button type="button" class="stem-link" :title="q.content" :aria-expanded="expandedQ.bank === q.id" @click.stop="toggleExpand('bank', q.id)"><span class="stem-no">{{ (tablePage.bank-1)*tablePageSize + i + 1 }}. </span><span class="stem-text">{{ q.content }}</span></button><div class="stem-meta"><span class="stem-meta-subject">{{ cleanChapter(q.chapter_name) }}</span><span class="stem-meta-rest"> · {{ TYPE[q.type] }} · 答案 {{ fmtAns(q) }}</span></div></td>
                <td class="col-chapter" :title="cleanChapter(q.chapter_name)"><span class="chapter-cell">{{ cleanChapter(q.chapter_name) }}</span></td>
                ${typeCell}${diffCell}
                <td class="col-ans"><span class="badge compact-tag ans-tag">{{ fmtAns(q) }}</span></td>
                <td class="col-ops bank-ops">
                  <button v-if="bankAdmin" class="link-btn" :disabled="bank.loading" @click="editQuestion(q)">编辑</button>
                  <button class="link-btn" @click="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</button>
                  <button v-if="bankAdmin" class="link-btn danger-link" :disabled="bank.loading" @click="delQuestion(q.id)">删除</button>
                </td>
              </tr>
              <tr v-if="expandedQ.bank === q.id" class="q-detail-row"><td :colspan="bankAdmin ? 8 : 7" :class="{'q-detail-bank-admin': bankAdmin}"><div class="q-detail">
                <div class="q-detail-stem">{{ q.content }}</div>
                <div class="q-detail-opts" v-if="q.options && q.options.length"><span v-for="(o,oi) in q.options" :key="o.id"><b>{{ String.fromCharCode(65+oi) }}.</b> {{ o.text }}</span></div>
                <div class="q-detail-answer"><p><span class="q-detail-label">答案</span>{{ fmtAns(q) }}</p></div>
                <p v-if="q.explanation" class="q-detail-explain"><span class="q-detail-label">解析</span>{{ q.explanation }}</p>
                <div class="q-detail-actions">
                  <button v-if="bankAdmin" class="primary" :disabled="bank.loading" @click="editQuestion(q)">编辑</button>
                  <button @click="toggleFav(q.id)">{{ q.fav ? '已收藏' : '收藏' }}</button>
                  <button v-if="bankAdmin" class="danger-link" :disabled="bank.loading" @click="delQuestion(q.id)">删除</button>
                </div>
                <div v-if="bank.editId===q.id" class="q-edit">
                  <label for="editType">题型</label>
                  <a-select v-if="antdReady" id="editType" class="ql-antd-select" v-model:value="bank.edit.type" :options="Object.entries(TYPE).map(([value,label])=>({value,label}))"/><select v-else id="editType" v-model="bank.edit.type"><option v-for="(label,k) in TYPE" :key="k" :value="k">{{ label }}</option></select>
                  <label for="editSubject">科目</label>
                  <a-select v-if="antdReady" id="editSubject" class="ql-antd-select" v-model:value="bank.edit.subject_id" :options="subjects.map(s=>({value:s.id,label:s.name}))" @change="v=>{bank.edit.subject_id=v;bank.edit.chapter_id='';loadEditChapters(v)}"/><select v-else id="editSubject" v-model="bank.edit.subject_id" @change="bank.edit.chapter_id=''; loadEditChapters($event.target.value)">
                    <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select>
                  <label for="editChapter">章节</label>
                  <a-select v-if="antdReady" id="editChapter" class="ql-antd-select" v-model:value="bank.edit.chapter_id" :options="[{value:'',label:'无章节'},...editChapters.map(c=>({value:c.id,label:c.name}))]"/><select v-else id="editChapter" v-model="bank.edit.chapter_id"><option value="">无章节</option>
                    <option v-for="c in editChapters" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                  <label for="editContent">题干</label><a-textarea v-if="antdReady" id="editContent" v-model:value="bank.edit.content"/><textarea v-else id="editContent" v-model="bank.edit.content"></textarea>
                  <label>选项（保留原始编号，判断题可留空）</label>
                  <div v-for="(o,oi) in bank.edit.options" :key="o.id" class="opt-edit-row">
                    <span class="badge">{{ o.id }}</span>
                    <a-input v-if="antdReady" v-model:value="o.text" :placeholder="'选项 ' + o.id"/><input v-else v-model="o.text" :placeholder="'选项 ' + o.id">
                    <button type="button" class="link-btn danger-link" @click="removeEditOption(oi)">删除</button>
                  </div>
                  <p><button type="button" @click="addEditOption">添加选项</button></p>
                  <label for="editAnswer">答案（单选填 B，多选填 ACD，判断填 正确/错误）</label><a-input v-if="antdReady" id="editAnswer" v-model:value="bank.edit.answerText"/><input v-else id="editAnswer" v-model="bank.edit.answerText">
                  <label for="editExplanation">解析（可选）</label><a-textarea v-if="antdReady" id="editExplanation" v-model:value="bank.edit.explanation"/><textarea v-else id="editExplanation" v-model="bank.edit.explanation"></textarea>
                  <label for="editDifficulty">难度 1-5</label><a-input-number v-if="antdReady" id="editDifficulty" class="ql-antd-input-number" :value="bank.edit.difficulty === '' || bank.edit.difficulty === undefined ? null : bank.edit.difficulty" :min="1" :max="5" @update:value="v=>bank.edit.difficulty=(v===null||v===undefined)?'':v"/><input v-else id="editDifficulty" v-model.number="bank.edit.difficulty" type="number" min="1" max="5" inputmode="numeric">
                  <p><button class="primary" :disabled="bank.savingQuestion" @click="saveQuestion(q.id)"><span v-if="bank.savingQuestion" v-html="btnSpin"></span>{{ bank.savingQuestion ? '保存中…' : '保存修改' }}</button>
                  <button :disabled="bank.savingQuestion" @click="cancelEdit">取消</button></p>
                </div>
              </div></td></tr>
            </template>
          </tbody></table></div>
        ${pager('bank')}
        <p v-if="bank.loading" class="muted ql-inline-loading"><span v-html="spin"></span>加载中…</p><div class="empty-state" v-else-if="!bank.questions.length"><span class="empty-ic" v-html="icon('book')"></span><p>暂无试题</p></div>
      </div>
      </template>
    </template>

`;
