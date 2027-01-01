# QuizLab 架构说明

轻量模块化单体：PHP 8.3+ + SQLite（PDO）+ Vue 3 全局版（本地 vendored），
无构建步骤、无 CDN、无外部服务依赖，上传即部署。个人部署、小规模多人使用，
不引入框架、MySQL、Redis 或前端构建链。

## 目录与职责

```text
quizlab/
├── public/                 网站根目录（唯一对外暴露的目录）
│   ├── index.php           SPA 外壳：注入版本号/站点名，按序加载前端模块
│   ├── api.php             JSON API 分发入口（?action=...，只分发不实现）
│   └── assets/
│       ├── css/            样式按职责拆分：tokens/base/layout/components/
│       │                   auth/practice/admin/responsive（index.php 按序加载）
│       ├── style.css       兼容文件（保留路径兼容旧更新器必需清单，不再引用）
│       ├── app.js          前端组装外壳（保留路径兼容旧更新器必需清单）
│       ├── js/             前端模块：core/icons/components/state/methods-*/pages-*
│       └── vue.global.prod.js / logo*.png / favicon.png
├── app/
│   ├── lib.php             后端加载入口（按序 require core/，兼容旧更新器清单）
│   ├── core/               基础库：database/http/auth/questions/grading/
│   │                       import_support/chapter_sort/attempts
│   ├── modules/            API action 实现：auth/bank/practice_exam/
│   │                       import_export/records/admin
│   ├── xlsx.php            纯 PHP xlsx 读写（仅需 zlib）
│   ├── update.php          站内更新（校验/备份/覆盖/回滚/manifest 校验）
│   └── manifest.json       更新包清单（版本/哈希/结构版本/废弃文件，发包时生成）
├── docs/                   文档（架构/API/数据库/设计/部署/文案规范）
├── CHANGELOG.md            历史版本记录
├── scripts/                本地工具，不随站内更新同步：backup.php（数据库一致性
│                           备份）、regression.php（后端回归测试）、
│                           regression-v1967.js（前端行为回归测试）、
│                           baseline-screenshots.mjs（基线截图）、
│                           make-manifest.php + obsolete-files.txt（生成 manifest）
└── data/                   SQLite 数据库与更新备份（自动生成，需可写，禁止 Web 访问）
```

文档与 CHANGELOG 放在顶层 `docs/`、`CHANGELOG.md`，不进站内更新包；
manifest 仍放在 `app/` 内，因为站内更新器的路径白名单只放行 `app/`、
`public/`、`VERSION`、`README.md`，更新包里出现顶层新文件会让旧站整包
拒绝、断掉升级路径。干净更新包由 `scripts/build-release-package.sh`
（CI 的 release workflow 调用）从仓库里只挑这四部分打包。

## 前后端职责

- 前端：Vue 3 全局版单页应用，原生 History API 路由（`/home`、`/practice`、
  `/quiz/:attemptId/:index` 等），状态在 `js/state.js`，方法按域拆
  `methods-*.js`，页面模板拆 `pages-*.js`，`index.php` 按固定顺序以普通
  script 加载（共享全局词法作用域），每文件带 `?v=版本-修改时间` 防缓存。
  未引入 Vue Router/Pinia/组件库，图标为内联 SVG，图表为内联 SVG + CSS。
- 后端：`api.php` 按 action 逐个模块分发，未知 action 返回 404；各模块
  自行做参数校验、权限（`require_user`/`require_admin`）与 JSON 响应。
  登录用 PHP Session，多用户 admin/user 两角色。
- 数据：SQLite WAL + 外键 + busy_timeout；题目选项/答案存 JSON；
  `attempt_questions.snapshot` 保存作答时题目快照，题库改动不破坏历史记录；
  考试保存用 `save_version` 防乱序覆盖；固定范围练习续做用 `scope_key`
  + 进行中唯一索引防重复场次。详见 DATABASE.md。

## 站内更新与兼容规则

管理员在站点管理上传 zip 更新包：更新器纯 PHP 解析 zip，路径白名单只覆盖
`app/`、`public/`、`VERSION`、`README.md`，`data/` 永不覆盖，`scripts/`
忽略；防路径穿越/符号链接/zip 炸弹，PHP 语法预检，更新前备份旧代码到
`data/backups/`（保留 5 份），覆盖后哈希与版本号校验，失败自动回滚。

兼容底线（改结构时必须守住）：

- 旧版更新器能装新包：新文件只能落在 `app/`、`public/` 白名单内，旧必需
  清单文件（`app/lib.php`、`public/assets/app.js`、`public/assets/style.css`
  等）不能删；新版更新器已不要求 style.css，待旧站都升上来后再清理。
- 新版更新器能装旧包：旧布局（无 core/modules、无 assets/js、无 manifest）
  照常接受，残留的新模块文件不被旧代码加载、无影响。
- 新布局包必须带齐模块文件，半套包整包拒绝（防 require/script 404）。
- 带 manifest 的包逐文件校验 sha256，包内多/少文件都拒绝；manifest 声明的
  数据库结构版本低于当前数据库时拒绝降级；更新成功后按 manifest 废弃清单
  清理历史残留（只删 `app/`、`public/` 下清单内普通文件，备份里有副本）。

## 改代码的规矩

- 入口维护检查在 `public/index.php` 与 `public/api.php` 重复内联：热更新时
  新入口可能先于 `app/update.php` 落盘，内联自包含是刻意的架构取舍，不要抽
  公共文件；修改任一处必须同步另一处（两处注释已互相标注）。
- 样式改 `public/assets/css/` 对应职责文件，不要在任何文件末尾追加版本
  覆盖层；加载顺序固定，移动规则前确认不改变同选择器级联胜负。
- 发包前跑 `php scripts/regression.php`（后端行为）和
  `node scripts/regression-v1967.js`（前端状态与交互行为），并与基线截图对比；
  所有文件定稿后跑 `php scripts/make-manifest.php` 重新生成 manifest，
  再打包（带 `quizlab/` 顶层目录、不含数据库）。
- 数据库结构变更要新增编号迁移并同步 `QL_SCHEMA_VERSION` 与 manifest，
  必须兼容现有库原地升级、不能要求重建库。详见 DATABASE.md。
