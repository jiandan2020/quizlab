// QuizLab 前端外壳：组装根 Vue 应用。
// 业务代码已按职责拆到 assets/js/（core/icons/components/state/methods-*/pages-*），
// 由 index.php 按顺序以普通 script 加载（Vue 3 全局版 vendored、无构建步骤、
// 无 npm/Vite/TypeScript/Pinia/Vue Router）；本文件只负责拼装与挂载，
// 保留此路径是因为站内更新器必需清单包含 public/assets/app.js。
// Ant Design Vue Phase 1/2：本地 UMD 注册（window.antd）+ 中文包，加载失败守卫降级为原手写组件，不白屏。
if (window.dayjs) {
  ['advancedFormat','customParseFormat','localeData','quarterOfYear','weekOfYear','weekYear','weekday'].forEach(function (name) {
    var plugin = window['dayjs_plugin_' + name];
    if (plugin) window.dayjs.extend(plugin);
  });
  window.dayjs.locale('zh-cn');
}
var qlTemplate = QL_TPL_AUTH + QL_TPL_LAYOUT + QL_TPL_QUIZ + QL_TPL_HOME + QL_TPL_EXAM
  + QL_TPL_BANK + QL_TPL_RECORDS + QL_TPL_ADMIN + QL_TPL_CONFIG;
if (window.antd) qlTemplate = '<a-config-provider :theme="antdTheme" :locale="antdLocale" :auto-insert-space-in-button="false">' + qlTemplate + '</a-config-provider>';
var qlApp = createApp({
  ...QL_ROOT,
  methods: {
    ...QL_METHODS_CORE,
    ...QL_METHODS_HOME,
    ...QL_METHODS_PRACTICE,
    ...QL_METHODS_EXAM,
    ...QL_METHODS_BANK,
    ...QL_METHODS_RECORDS,
    ...QL_METHODS_ADMIN,
  },
  template: qlTemplate,
});
if (window.antd) qlApp.use(window.antd);
qlApp.mount('#app');
