// 登录 / 注册 / 安装页模板（Vue 模板字符串片段，由 app.js 外壳按原顺序拼接）
const QL_TPL_AUTH = `
  <!-- 登录 / 注册 / 安装：桌面分栏大卡片，手机开放式 -->
<div v-if="!user && authView==='install'" class="auth-page auth-install"><h1 class="sr-only">{{ pageHeading }}</h1><div class="auth-card">
        <div class="auth-brand"><img class="auth-illustration" :src="base + 'assets/auth-illustration.webp?v=' + appVersion" alt="" aria-hidden="true">
          <div class="auth-logo"><picture><source media="(max-width:768px)" :srcset="base + 'assets/logo-mobile.png?v=' + appVersion"><img class="logo-img" :src="base + 'assets/logo.png?v=' + appVersion" alt="" aria-hidden="true"></picture><span class="auth-site-title">{{ site.site_name || 'QuizLab' }}</span><span class="auth-brand-title">{{ site.brand_title || 'QuizLab' }}</span></div>
          <div class="auth-brand-foot" v-if="appVersion || footerText"><div v-if="footerText">{{ footerText }}</div><div v-if="appVersion">v{{ appVersion }}</div></div>
        </div>
        <div class="auth-form"><div class="auth-mobile-welcome" aria-hidden="true"><div class="auth-mobile-welcome-hi">安装向导</div><div class="auth-mobile-welcome-site">{{ site.site_name || 'QuizLab' }}</div></div><h2>安装向导</h2>
          <p class="muted auth-install-intro">创建管理员账号。</p>
          <p v-if="site.data_warning" class="feedback bad">警告：data/ 目录位于网站根目录内，数据库可能被直接下载。请把网站根目录指向 public/，或按部署文档在服务器配置中禁止访问 data/ 后再安装。</p>
          <label for="installSiteName">站点名称</label><input id="installSiteName" class="auth-site-input" v-model="auth.site_name" placeholder="QuizLab">
          <label for="installUsername"><span class="req">*</span>管理员用户名（2-32 位，限字母/数字/下划线/中文）</label>
          <div class="affix"><span class="affix-ic" v-html="icon('user')"></span><input id="installUsername" v-model="auth.username" autocomplete="username" placeholder="请输入用户名"></div>
          <label for="installPassword"><span class="req">*</span>管理员密码（至少 6 个字符，最多 72 字节）</label>
          <div class="affix"><span class="affix-ic" v-html="icon('lock')"></span><input id="installPassword" v-model="auth.password" :type="showPw ? 'text' : 'password'" autocomplete="new-password" placeholder="请输入密码"><button type="button" class="affix-btn" :aria-label="showPw ? '隐藏密码' : '显示密码'" :aria-pressed="showPw" @click="showPw=!showPw" v-html="icon(showPw ? 'eyeoff' : 'eye')"></button></div>
          <label for="installPassword2"><span class="req">*</span>确认密码</label>
          <div class="affix"><span class="affix-ic" v-html="icon('lock')"></span><input id="installPassword2" v-model="auth.password2" :type="showPw2 ? 'text' : 'password'" autocomplete="new-password" placeholder="请再次输入密码" @keydown.enter="doInstall"><button type="button" class="affix-btn" :aria-label="showPw2 ? '隐藏确认密码' : '显示确认密码'" :aria-pressed="showPw2" @click="showPw2=!showPw2" v-html="icon(showPw2 ? 'eyeoff' : 'eye')"></button></div>
          <label class="check-line"><input type="checkbox" v-model="auth.registration_open"> 开放注册（之后可在管理后台关闭）</label>
          <button class="primary auth-submit" :disabled="authLoading" @click="doInstall"><span v-if="authLoading" v-html="btnSpin"></span>{{ authLoading ? '安装中…' : '完成安装' }}</button></div>
      </div><footer v-if="footerText" class="auth-mobile-footer">{{ footerText }}</footer></div>
<div v-if="!user && authView==='login'" class="auth-page auth-login" :class="{'auth-no-announce':!announcement}"><h1 class="sr-only">{{ pageHeading }}</h1><div class="auth-card">
        <div class="auth-brand"><img class="auth-illustration" :src="base + 'assets/auth-illustration.webp?v=' + appVersion" alt="" aria-hidden="true">
          <div class="auth-logo"><picture><source media="(max-width:768px)" :srcset="base + 'assets/logo-mobile.png?v=' + appVersion"><img class="logo-img" :src="base + 'assets/logo.png?v=' + appVersion" alt="" aria-hidden="true"></picture><span class="auth-site-title">{{ site.site_name || 'QuizLab' }}</span><span class="auth-brand-title">{{ site.brand_title || 'QuizLab' }}</span><div v-if="announcement" class="auth-announcement"><span class="auth-announcement-ic" v-html="icon('bell')"></span><div><b>公告</b><p>{{ announcement }}</p></div></div></div>
          <div class="auth-brand-foot" v-if="appVersion || footerText"><div v-if="footerText">{{ footerText }}</div><div v-if="appVersion">v{{ appVersion }}</div></div>
        </div>
        <div class="auth-form"><div class="auth-mobile-welcome" aria-hidden="true"><div class="auth-mobile-welcome-hi">欢迎登录</div><div class="auth-mobile-welcome-site">{{ site.site_name || 'QuizLab' }}</div></div><h2>登录</h2>
          <label for="loginUsername"><span class="req">*</span>用户名</label>
          <div class="affix"><span class="affix-ic" v-html="icon('user')"></span><input id="loginUsername" v-model="auth.username" autocomplete="username" placeholder="请输入用户名"></div>
          <label for="loginPassword"><span class="req">*</span>密码</label>
          <div class="affix"><span class="affix-ic" v-html="icon('lock')"></span><input id="loginPassword" v-model="auth.password" :type="showPw ? 'text' : 'password'" autocomplete="current-password" placeholder="请输入密码" @keydown.enter="doLogin"><button type="button" class="affix-btn" :aria-label="showPw ? '隐藏密码' : '显示密码'" :aria-pressed="showPw" @click="showPw=!showPw" v-html="icon(showPw ? 'eyeoff' : 'eye')"></button></div>
          <button class="primary auth-submit" :disabled="authLoading" @click="doLogin"><span v-if="authLoading" v-html="btnSpin"></span>{{ authLoading ? '登录中…' : '登录' }}</button>
          <p v-if="site.registration_open" class="auth-switch"><span>没有账号？</span><a href="#" @click.prevent="authView='register'">注册</a></p></div>
      </div><div v-if="announcement" class="auth-announcement-mobile"><span class="auth-announcement-ic" v-html="icon('bell')"></span><div><b>公告</b><p>{{ announcement }}</p></div></div><footer v-if="footerText" class="auth-mobile-footer">{{ footerText }}</footer></div>
<div v-if="!user && authView==='register'" class="auth-page auth-register"><h1 class="sr-only">{{ pageHeading }}</h1><div class="auth-card">
        <div class="auth-brand"><img class="auth-illustration" :src="base + 'assets/auth-illustration.webp?v=' + appVersion" alt="" aria-hidden="true">
          <div class="auth-logo"><picture><source media="(max-width:768px)" :srcset="base + 'assets/logo-mobile.png?v=' + appVersion"><img class="logo-img" :src="base + 'assets/logo.png?v=' + appVersion" alt="" aria-hidden="true"></picture><span class="auth-site-title">{{ site.site_name || 'QuizLab' }}</span><span class="auth-brand-title">{{ site.brand_title || 'QuizLab' }}</span></div>
          <div class="auth-brand-foot" v-if="appVersion || footerText"><div v-if="footerText">{{ footerText }}</div><div v-if="appVersion">v{{ appVersion }}</div></div>
        </div>
        <div class="auth-form"><div class="auth-mobile-welcome" aria-hidden="true"><div class="auth-mobile-welcome-hi">欢迎注册</div><div class="auth-mobile-welcome-site">{{ site.site_name || 'QuizLab' }}</div></div><h2>注册账号</h2>
          <label for="registerUsername"><span class="req">*</span>用户名（2-32 位，限字母/数字/下划线/中文）</label>
          <div class="affix"><span class="affix-ic" v-html="icon('user')"></span><input id="registerUsername" v-model="auth.username" autocomplete="username" placeholder="请输入用户名"></div>
          <label for="registerPassword"><span class="req">*</span>密码（至少 6 个字符，最多 72 字节）</label>
          <div class="affix"><span class="affix-ic" v-html="icon('lock')"></span><input id="registerPassword" v-model="auth.password" :type="showPw ? 'text' : 'password'" autocomplete="new-password" placeholder="请输入密码"><button type="button" class="affix-btn" :aria-label="showPw ? '隐藏密码' : '显示密码'" :aria-pressed="showPw" @click="showPw=!showPw" v-html="icon(showPw ? 'eyeoff' : 'eye')"></button></div>
          <label for="registerPassword2"><span class="req">*</span>确认密码</label>
          <div class="affix"><span class="affix-ic" v-html="icon('lock')"></span><input id="registerPassword2" v-model="auth.password2" :type="showPw2 ? 'text' : 'password'" autocomplete="new-password" placeholder="请再次输入密码" @keydown.enter="doRegister"><button type="button" class="affix-btn" :aria-label="showPw2 ? '隐藏确认密码' : '显示确认密码'" :aria-pressed="showPw2" @click="showPw2=!showPw2" v-html="icon(showPw2 ? 'eyeoff' : 'eye')"></button></div>
          <button class="primary auth-submit" :disabled="authLoading" @click="doRegister"><span v-if="authLoading" v-html="btnSpin"></span>{{ authLoading ? '注册中…' : '注册' }}</button>
          <p class="auth-switch"><span>已有账号？</span><a href="#" @click.prevent="authView='login'">登录</a></p></div>
      </div><footer v-if="footerText" class="auth-mobile-footer">{{ footerText }}</footer></div>

`;
