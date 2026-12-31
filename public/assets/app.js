// QuizLab 前端外壳：组装根 Vue 应用。
// 业务代码已按职责拆到 assets/js/（core/icons/components/state/methods-*/pages-*），
// 由 index.php 按顺序以普通 script 加载（Vue 3 全局版 vendored、无构建步骤、
// 无 npm/Vite/TypeScript/Pinia/Vue Router/组件库）；本文件只负责拼装与挂载，
// 保留此路径是因为站内更新器必需清单包含 public/assets/app.js。
createApp({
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
  template: QL_TPL_AUTH + QL_TPL_LAYOUT + QL_TPL_QUIZ + QL_TPL_HOME + QL_TPL_EXAM
    + QL_TPL_BANK + QL_TPL_RECORDS + QL_TPL_ADMIN + QL_TPL_CONFIG,
}).mount('#app');
