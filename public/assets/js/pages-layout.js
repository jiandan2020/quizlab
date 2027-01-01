// 布局模板：侧栏、顶栏、面包屑、内容区开标签（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
const QL_TPL_LAYOUT = `  <!-- Ant Design Pro 布局（v1.9.55）：顶栏 logo+站名全宽，侧栏在顶栏下，面包屑在内容区 -->
  <div v-if="user" class="layout" :data-density="tableDensity" :class="{'quiz-mode': !!quiz, 'admin-area': adminArea && isAdmin, ['view-' + view]: true}">
    <header class="topbar">
        <button v-if="adminArea && isAdmin" type="button" class="admin-back-btn" @click="exitAdmin">‹ 返回前台</button>
        <span class="brand-desktop"><img :src="base + 'assets/logo.png?v=' + appVersion" alt=""><span class="brand-desktop-name">{{ site.site_name || 'QuizLab' }}</span></span>
        <span class="brand-mobile"><span class="brand-name">{{ adminArea && isAdmin ? '管理后台' : (site.site_name || 'QuizLab') }}</span></span>
        <div class="top-actions">
          <button @click="go('search')" title="搜索试题" aria-label="搜索试题" class="icon-btn" v-html="icon('search')"></button>
          <button type="button" class="icon-btn top-theme-btn" :title="theme==='dark' ? '切换浅色模式' : '切换深色模式'" :aria-label="theme==='dark' ? '切换浅色模式' : '切换深色模式'" @click="toggleTheme" v-html="icon(theme==='dark' ? 'sun' : 'moon')"></button>
          <div class="user-menu-wrap">
            <button type="button" class="avatar-btn" aria-haspopup="menu" :aria-expanded="userMenu" aria-label="账户菜单" @click="userMenu=!userMenu"><span class="avatar"><img v-if="user.avatar_url" :src="base + user.avatar_url" alt=""><template v-else>{{ avatarInitial }}</template></span><span class="top-user-name">{{ displayName }}</span></button>
            <div v-if="userMenu" class="user-menu-mask" @click="userMenu=false"></div>
            <div v-if="userMenu" class="user-menu" role="menu">
              <div class="user-menu-head"><span class="avatar"><img v-if="user.avatar_url" :src="base + user.avatar_url" alt=""><template v-else>{{ avatarInitial }}</template></span><span class="user-menu-id"><strong>{{ displayName }}</strong><small>{{ user.username }} · {{ isAdmin ? '管理员' : '普通用户' }}</small></span><button type="button" class="theme-toggle-btn" :title="theme==='dark' ? '切换浅色模式' : '切换深色模式'" :aria-label="theme==='dark' ? '切换浅色模式' : '切换深色模式'" @click.stop="toggleTheme" v-html="icon(theme==='dark' ? 'sun' : 'moon')"></button></div>
              <button type="button" role="menuitem" class="user-menu-mobile-only" @click="go('bank')"><span class="menu-ic" v-html="icon('database')"></span>题库</button>
              <button type="button" role="menuitem" @click="go('favorites')"><span class="menu-ic" v-html="icon('star')"></span>收藏</button>
              <button type="button" role="menuitem" class="user-menu-mobile-only" @click="go('settings')"><span class="menu-ic" v-html="icon('settings')"></span>设置</button>
              <button v-if="isAdmin && !adminArea" type="button" role="menuitem" @click="enterAdmin"><span class="menu-ic" v-html="icon('shield')"></span>管理后台</button>
              <button v-if="isAdmin && adminArea" type="button" role="menuitem" @click="exitAdmin"><span class="menu-ic" v-html="icon('home')"></span>返回前台</button>
              <button type="button" role="menuitem" class="user-menu-logout" @click="logout"><span class="menu-ic" v-html="icon('logout')"></span>退出登录</button>
            </div>
          </div>
        </div>
      </header>
    <div class="layout-body">
    <aside class="sider">
      <nav class="menu">
        <template v-for="[v,label,ic,children] in navItems" :key="v">
          <button class="menu-item" :class="{active: (v==='admin-bank' ? view==='bank' : v.startsWith('admin-') ? (view==='admin' && adminSection===v.slice(6)) : v==='admin' ? (view==='admin' && ['users','sessions','site','update'].includes(adminSection)) : view===v) && !quiz && !report}"
            :aria-expanded="children ? adminMenuOpen : undefined"
            @click="children ? adminMenuOpen=!adminMenuOpen : navGo(v)">
            <span class="menu-ic" v-html="icon(ic)"></span><span class="menu-label">{{ label }}</span>
            <span v-if="children" class="menu-arrow" :class="{open: adminMenuOpen}" v-html="icon('chevron')"></span>
          </button>
          <div v-if="children && adminMenuOpen" class="submenu">
            <button v-for="[key,sub] in children" :key="key" class="menu-item submenu-item"
              :class="{active: view==='admin' && adminSection===key && !quiz && !report}"
              @click="goAdmin(key)"><span>{{ sub }}</span></button>
          </div>
        </template>
      </nav>
      <div class="sider-foot">{{ displayName }} · {{ isAdmin ? '管理员' : '普通用户' }}</div>
    </aside>
    <div class="layout-main">
      <nav class="crumbs crumbs-bar" aria-label="面包屑"><template v-for="(c,i) in crumbs" :key="i"><span v-if="i" class="crumb-sep">/</span><span :class="{cur: i===crumbs.length-1}">{{ c }}</span></template></nav>
      <nav v-if="adminArea && isAdmin" class="admin-mobile-nav" aria-label="管理后台">
        <button type="button" :class="{active: view==='admin' && adminSection==='dashboard'}" @click="goAdmin('dashboard')">数据分析</button>
        <button type="button" :class="{active: view==='bank'}" @click="navGo('admin-bank')">题库管理</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='records'}" @click="goAdmin('records')">学习记录</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='oplogs'}" @click="goAdmin('oplogs')">操作记录</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='loginlogs'}" @click="goAdmin('loginlogs')">登录日志</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='users'}" @click="goAdmin('users')">用户管理</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='sessions'}" @click="goAdmin('sessions')">考试场次</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='site'}" @click="goAdmin('site')">站点设置</button>
        <button type="button" :class="{active: view==='admin' && adminSection==='update'}" @click="goAdmin('update')">系统更新</button>
      </nav>
      <div v-if="pageLoading" class="ql-page-loading" v-html="spin"></div>
      <main class="container page-anim" :key="pageKey" :class="{narrow: !!quiz || (!!report && reportMode==='result'), 'quiz-wide': !!quiz, 'report-wide': !!report && reportMode==='detail'}">
      <h1 class="sr-only">{{ pageHeading }}</h1>
`;
