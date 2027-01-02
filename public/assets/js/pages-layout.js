// 布局模板：侧栏、顶栏、面包屑、内容区开标签（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
// Phase 3：顶栏/侧栏/面包屑/用户菜单改真实 antd 组件（a-layout/a-layout-header/a-layout-sider/
// a-menu/a-breadcrumb/a-dropdown/a-avatar），v-if="antdReady" 与原手写布局二选一降级；
// 导航方法、选中谓词、权限显隐、手机底栏/后台横向菜单、答题沉浸（quiz-mode）条件均不变。
// a-layout 只作顶栏/侧栏的包裹（layout.css 中 display:contents），不改变共享骨架与
// pages-admin.js 的闭合标签，内容区仍由原 .layout/.layout-body/.layout-main 排布。
const QL_TPL_LAYOUT = `  <!-- Ant Design Pro 布局（v1.9.55）：顶栏 logo+站名全宽，侧栏在顶栏下，面包屑在内容区 -->
  <div v-if="user" class="layout" :data-density="tableDensity" :class="{'quiz-mode': !!quiz, 'admin-area': adminArea && isAdmin, ['view-' + view]: true}">
    <a-layout v-if="antdReady" class="ql-antd-layout">
      <a-layout-header class="topbar ql-antd-header">
        <button v-if="adminArea && isAdmin" type="button" class="admin-back-btn" @click="exitAdmin">‹ 返回前台</button>
        <span class="brand-desktop"><img :src="base + 'assets/logo.png?v=' + appVersion" alt=""><span class="brand-desktop-name">{{ site.site_name || 'QuizLab' }}</span></span>
        <span class="brand-mobile"><span class="brand-name">{{ adminArea && isAdmin ? '管理后台' : (site.site_name || 'QuizLab') }}</span></span>
        <div class="top-actions">
          <button @click="go('search')" title="搜索试题" aria-label="搜索试题" class="icon-btn" v-html="icon('search')"></button>
          <span class="theme-menu-wrap"><button type="button" class="icon-btn top-theme-btn" title="主题：跟随系统/浅色/深色" aria-label="主题设置" aria-haspopup="menu" :aria-expanded="themeMenu" @click="themeMenu=!themeMenu" v-html="icon(themeMode==='system' ? 'settings' : (theme==='dark' ? 'moon' : 'sun'))"></button><span v-if="themeMenu" class="user-menu-mask" @click="themeMenu=false"></span><span v-if="themeMenu" class="user-menu theme-menu" role="menu"><button type="button" role="menuitemradio" :aria-checked="themeMode==='system'" :class="{'theme-opt-on':themeMode==='system'}" @click="setThemeMode('system')">跟随系统</button><button type="button" role="menuitemradio" :aria-checked="themeMode==='light'" :class="{'theme-opt-on':themeMode==='light'}" @click="setThemeMode('light')">浅色</button><button type="button" role="menuitemradio" :aria-checked="themeMode==='dark'" :class="{'theme-opt-on':themeMode==='dark'}" @click="setThemeMode('dark')">深色</button></span></span>
          <a-dropdown v-model:open="userMenu" :trigger="['click']" placement="bottomRight">
            <button type="button" class="avatar-btn" aria-haspopup="menu" :aria-expanded="userMenu" aria-label="账户菜单"><a-avatar class="ql-antd-avatar" :size="36" :src="user.avatar_url ? base + user.avatar_url : undefined">{{ avatarInitial }}</a-avatar><span class="top-user-name">{{ displayName }}</span></button>
            <template #overlay>
              <div class="user-menu ql-antd-user-menu" role="menu">
                <div class="user-menu-head"><a-avatar class="ql-antd-avatar" :size="36" :src="user.avatar_url ? base + user.avatar_url : undefined">{{ avatarInitial }}</a-avatar><span class="user-menu-id"><strong>{{ displayName }}</strong><small>{{ user.username }} · {{ isAdmin ? '管理员' : '普通用户' }}</small></span><button type="button" class="theme-toggle-btn" :title="theme==='dark' ? '切换浅色模式' : '切换深色模式'" :aria-label="theme==='dark' ? '切换浅色模式' : '切换深色模式'" @click.stop="toggleTheme" v-html="icon(theme==='dark' ? 'sun' : 'moon')"></button></div>
                <a-menu class="ql-antd-user-menu-list" :selectable="false">
                  <a-menu-item key="bank" class="user-menu-mobile-only" @click="go('bank')"><template #icon><span class="menu-ic" v-html="icon('database')"></span></template>题库</a-menu-item>
                  <a-menu-item key="favorites" @click="go('favorites')"><template #icon><span class="menu-ic" v-html="icon('star')"></span></template>收藏</a-menu-item>
                  <a-menu-item key="settings" class="user-menu-mobile-only" @click="go('settings')"><template #icon><span class="menu-ic" v-html="icon('settings')"></span></template>设置</a-menu-item>
                  <a-menu-item v-if="isAdmin && !adminArea" key="enterAdmin" @click="enterAdmin"><template #icon><span class="menu-ic" v-html="icon('shield')"></span></template>管理后台</a-menu-item>
                  <a-menu-item v-if="isAdmin && adminArea" key="exitAdmin" @click="exitAdmin"><template #icon><span class="menu-ic" v-html="icon('home')"></span></template>返回前台</a-menu-item>
                  <a-menu-item key="logout" class="user-menu-logout" @click="logout"><template #icon><span class="menu-ic" v-html="icon('logout')"></span></template>退出登录</a-menu-item>
                </a-menu>
              </div>
            </template>
          </a-dropdown>
        </div>
      </a-layout-header>
    </a-layout>
    <header v-else class="topbar">
        <button v-if="adminArea && isAdmin" type="button" class="admin-back-btn" @click="exitAdmin">‹ 返回前台</button>
        <span class="brand-desktop"><img :src="base + 'assets/logo.png?v=' + appVersion" alt=""><span class="brand-desktop-name">{{ site.site_name || 'QuizLab' }}</span></span>
        <span class="brand-mobile"><span class="brand-name">{{ adminArea && isAdmin ? '管理后台' : (site.site_name || 'QuizLab') }}</span></span>
        <div class="top-actions">
          <button @click="go('search')" title="搜索试题" aria-label="搜索试题" class="icon-btn" v-html="icon('search')"></button>
          <span class="theme-menu-wrap"><button type="button" class="icon-btn top-theme-btn" title="主题：跟随系统/浅色/深色" aria-label="主题设置" aria-haspopup="menu" :aria-expanded="themeMenu" @click="themeMenu=!themeMenu" v-html="icon(themeMode==='system' ? 'settings' : (theme==='dark' ? 'moon' : 'sun'))"></button><span v-if="themeMenu" class="user-menu-mask" @click="themeMenu=false"></span><span v-if="themeMenu" class="user-menu theme-menu" role="menu"><button type="button" role="menuitemradio" :aria-checked="themeMode==='system'" :class="{'theme-opt-on':themeMode==='system'}" @click="setThemeMode('system')">跟随系统</button><button type="button" role="menuitemradio" :aria-checked="themeMode==='light'" :class="{'theme-opt-on':themeMode==='light'}" @click="setThemeMode('light')">浅色</button><button type="button" role="menuitemradio" :aria-checked="themeMode==='dark'" :class="{'theme-opt-on':themeMode==='dark'}" @click="setThemeMode('dark')">深色</button></span></span>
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
    <a-layout v-if="antdReady" class="ql-antd-layout">
      <a-layout-sider class="sider ql-antd-sider" theme="light" :width="232" breakpoint="lg" :collapsed-width="0" :trigger="null">
        <a-menu class="ql-antd-menu" mode="inline" theme="light" :selected-keys="antdNavSelectedKeys" :open-keys="adminMenuOpen ? ['admin'] : []" @open-change="adminMenuOpen = $event.includes('admin')">
          <template v-for="[v,label,ic,children] in navItems" :key="v">
            <a-sub-menu v-if="children" :key="v">
              <template #icon><span class="menu-ic" v-html="icon(ic)"></span></template>
              <template #title>{{ label }}</template>
              <a-menu-item v-for="[key,sub] in children" :key="'sub:' + key" @click="goAdmin(key)">{{ sub }}</a-menu-item>
            </a-sub-menu>
            <a-menu-item v-else :key="v" @click="navGo(v)"><template #icon><span class="menu-ic" v-html="icon(ic)"></span></template>{{ label }}</a-menu-item>
          </template>
        </a-menu>
      </a-layout-sider>
    </a-layout>
    <aside v-else class="sider">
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
    </aside>
    <div class="layout-main">
      <a-breadcrumb v-if="antdReady" class="crumbs-bar ql-antd-crumbs" separator="/" aria-label="面包屑"><a-breadcrumb-item v-for="(c,i) in crumbs" :key="i" :class="{cur: i===crumbs.length-1}">{{ c }}</a-breadcrumb-item></a-breadcrumb>
      <nav v-else class="crumbs crumbs-bar" aria-label="面包屑"><template v-for="(c,i) in crumbs" :key="i"><span v-if="i" class="crumb-sep">/</span><span :class="{cur: i===crumbs.length-1}">{{ c }}</span></template></nav>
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
      <div v-if="pageLoading" class="ql-loading-mask" role="status" aria-label="加载中"><a-spin v-if="antdReady" size="large"/><span v-else v-html="spin"></span><span class="ql-loading-text">加载中…</span></div>
      <main class="container page-anim" :key="pageKey" :class="{narrow: !!quiz || (!!report && reportMode==='result'), 'quiz-wide': !!quiz, 'report-wide': !!report && reportMode==='detail'}">
      <h1 class="sr-only">{{ pageHeading }}</h1>
`;
