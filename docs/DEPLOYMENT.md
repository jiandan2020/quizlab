# QuizLab 部署与升级

## 环境要求

- PHP ≥ 8.3，扩展 `pdo_sqlite`、`session`、`json`（xlsx 读写另需 zlib，
  纯 PHP 实现，不依赖 ZipArchive/SimpleXML/PhpSpreadsheet）。
- Nginx / Apache / 普通虚拟主机均可；网站根目录指向 `public/`，
  不要把 `app/`、`data/` 暴露为可访问目录；`data/` 对 PHP 进程可写。
  运行时会在 `data/` 与 `data/backups/` 补齐 `.htaccess`/`web.config`/
  `index.html` 拒绝访问文件作兜底（Apache/IIS 生效）；Nginx 不认
  `.htaccess`，若根目录误指项目根，必须在站点配置加
  `location ^~ /data/ { deny all; }` 与 `location ^~ /app/ { deny all; }`。
  安装向导检测到 `data/` 位于 Web 根内会警告，先修正部署再安装。

### 生产 PHP 配置（重要）

生产环境必须关闭错误输出、开启错误日志，避免 Warning/异常把服务器
绝对路径与行号返回给客户端（信息泄露）：

```ini
display_errors = Off
display_startup_errors = Off
log_errors = On
```

宝塔面板在「软件商店 → PHP 设置 → 配置文件」里改上述三项后重启 PHP。
v1.9.46 起 `public/api.php` 与 `public/index.php` 入口第一行也会
`ini_set('display_errors','0')` + `ini_set('log_errors','1')` 兜底，
但入口文件自身的 parse error 与 PHP startup 阶段错误只能靠服务器
配置拦截，不能只依赖代码层。排障看 PHP error_log 与 `data/error.log`，
不要为调试在线上打开 display_errors。

### 注册限流与反向代理

注册限流只使用 PHP 收到的 `REMOTE_ADDR`，不直接采信客户端提交的转发头。
若有反代/CDN，请在 Web 服务器仅信任实际代理的地址，让其解析并传递真实
客户端地址；未配置时代理后的客户端会共用代理 IP 的注册配额。

页面和 API 会发送 `nosniff`、`SAMEORIGIN` 和 `strict-origin-when-cross-origin`
安全响应头。Apache 开启 `mod_headers` 时 `.htaccess` 同时覆盖静态资源；
其他服务器如需静态资源也带这些头，请在站点配置中设置。

## 首次部署

1. 上传全部文件（更新包带 `quizlab/` 顶层目录时注意不要套双层目录），
   根目录指 `public/`。
2. 访问站点自动建库（`data/quizlab.sqlite` + 示例科目 10 题），
   首次进入安装向导自设管理员账号与站点名（无默认账号密码）。

Nginx 示例：

```nginx
server {
    listen 80;
    server_name quiz.example.com;
    root /var/www/quizlab/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ { include fastcgi_params; fastcgi_pass unix:/run/php/php8.3-fpm.sock; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
}
```

Apache 将 DocumentRoot 指向 `public/`（自带 `.htaccess` 含 History 路由
fallback，需 `AllowOverride FileInfo` + `mod_rewrite`）。

### 路由与刷新恢复（重要）

前端用真实 History 路径（`/home`、`/practice`、`/quiz/:attemptId/:index`
等），刷新时按路径恢复页面。**宝塔面板（Nginx）必须设置伪静态**，否则
直接刷新子路径会 404（从 `/` 进入后站内导航不受影响）：
网站 → 设置 → 伪静态填 `location / { try_files $uri $uri/ /index.php?$query_string; }`。

## 升级

- **站内更新（推荐，v1.7.21 起）**：管理员登录 → 站点管理 → 系统更新，
  上传 `quizlab-vX.Y.Z.zip` 更新包。更新器校验结构/哈希、备份旧代码到
  `data/backups/`（保留 5 份）、只覆盖 `app/`、`public/`、`VERSION`、
  `README.md`，数据库永不覆盖，失败自动回滚；普通刷新即拿到新版
  （静态资源带版本参数防缓存）。站点目录需对 PHP 运行用户可写。
  更新全程写持久化状态 `data/update-state.json` 并维护拦截全部请求；
  进程异常中断时心跳停滞超 5 分钟后，下一个请求自动按状态补完或
  回滚并校验通过才解除维护，无法自动恢复时保持维护页——此时按
  `data/update-state.json` 的 backup 字段用 `data/backups/` 对应备份
  手动恢复代码，确认无误后删除 `data/maintenance.json`。
- **手动覆盖**：解压后覆盖源码文件即可，不要动 `data/`，不要套双层
  `quizlab/quizlab` 目录（会装上旧版）。数据库原地自动迁移，账号、题库、
  答题记录保留；升级前建议先做一致性备份（见 DATABASE.md）。
- 兼容性：旧版更新器可直接装新包；新版更新器可装旧包（无 manifest 的
  旧包照常接受）；带 manifest 的包会校验文件哈希并拦截数据库结构版本
  降级，更新成功后自动清理历史废弃文件残留。降级前请自行备份数据库。
- `scripts/` 不随站内更新同步（更新器忽略该目录），备份/回归/截图脚本
  只在本地源码里跑；线上需要备份脚本时手动上传 `scripts/backup.php`。

## 本地运行与验证

```bash
php -S 127.0.0.1:8765 -t public        # 本地试运行，打开 http://127.0.0.1:8765
php scripts/regression.php             # 回归测试（临时库，不碰真实 data/）
node scripts/baseline-screenshots.mjs  # 基线截图（桌面/手机 × 浅/深色，需 Chromium）
node scripts/regression-css.mjs --baseline v1.9.71  # 计算样式对比（见下）
php scripts/make-manifest.php          # 暂存新增文件后，刷新 app/manifest.json
php scripts/make-manifest.php --check  # 只读检查清单是否最新
sh scripts/regression-release-package.sh # 在独立临时目录验证已提交代码的打包与更新
```

样式改动验收（自动化计算样式对比）：改 CSS 的 PR 合并前，跑
`node scripts/regression-css.mjs --baseline <上一版 tag>`，脚本以同一探针
DOM 在 390/768/769/1280 视口 × 浅/深色下对比基准与当前工作区的
`getComputedStyle` 关键属性及元素尺寸（优先 Playwright，未装则 Chromium
CDP 兜底，零新增依赖；要求 Node >= 22，CDP 兜底用全局 WebSocket）。无差异退出码 0；有意改动用 `--allow` 清单逐条
豁免（探针名 + 属性名）并在 PR 说明，未豁免差异退出码 1、不得合并。
截图验收（baseline-screenshots.mjs）照常保留，两者互补；本检查不进 CI
必过项（前端样式不进 CI 的既定规则不变），由改样式的人本地跑并贴结果。

## 发布规范（GitHub Release）

- 代码与文档编辑统一走 Pull Request，不直接推送 `main`；合并后再发版。
- 每个 GitHub Release 必须附干净更新包，不能只靠 GitHub 自动生成的
  源码包（Source code zip/tar.gz）：源码包带 `.gitignore`、`LICENSE`、
  `scripts/` 等仓库顶层文件，站内更新器会整包拒绝。
- 附件文件名固定为 `quizlab-v<版本号>.zip`（如 `quizlab-v1.9.67.zip`），
  不要加 `-update` 等后缀。
- 干净更新包由 CI 自动打、自动发：PR 合并到 `main` 后若 `VERSION`
  与合并前不同，`.github/workflows/release.yml` 自动检测新版本号，
  跑完 CI 回归后运行 `scripts/build-release-package.sh` 打包，并自动
  创建 `v<版本号>` tag 与 Release、附上干净更新包，不再需要手动推 tag。
  `VERSION` 未变的合并只跑普通 CI、不发包；同版本 Release 已存在时
  自动跳过、不覆盖。手动推送 `v<版本号>` tag 仍可触发同一流程（tag
  必须与 `VERSION` 一致），重跑会覆盖同名附件并刷新说明。手动打包时，
  先提交代码与最新 manifest，再运行 `sh scripts/build-release-package.sh`；
  本地未跟踪文件不入包。
- 干净更新包结构：顶层 `quizlab/` 目录，内含且仅含 `app/`、`public/`、
  `VERSION`、`README.md`；不含 `.gitignore`、`LICENSE`、`scripts/`、
  `data/`、数据库及任何敏感信息（密钥、令牌、账号凭据、站点私有配置）。
  QuizLab 与随包 Vue 的完整 MIT 版权与许可声明随 `README.md` 发布，不另加顶层文件。
- 发版前核对：包内 `VERSION` 与 Release tag 一致，`app/manifest.json`
  哈希与包内文件一致；上传后回读 Release 资产名称与大小确认。

- README 规范：README 不写当前版本号、不随每次发版改版本行；当前版本以
  `VERSION` 文件与 GitHub Releases 为准，历史记录在 `CHANGELOG.md`。
  README 只在功能、部署方式或界面演示变化时更新，演示图放在
  `docs/images/`（不进站内更新包）。

### Release 说明规范

每个 GitHub Release 的说明必须写清本版改了什么、修复了什么，不能只贴
自动生成的提交列表或一句「更新」。固定结构如下，四节标题齐全，
某一节无内容时写「无」，不要省略标题：

```markdown
## vX.Y.Z

一句话摘要（本版主题；注明 Schema 是否变化）。

### 新增
- 本版新功能、新接口或新页面（无则写「无」）。

### 修复
- 修复的问题：写清原现象与修复结果（无则写「无」）。

### 改动
- 重构、样式、文案、文档与工程化调整；涉及兼容性、升级路径或
  行为变化的必须在此写明。

### 包文件
- 附件 `quizlab-vX.Y.Z.zip`：顶层 `quizlab/`，仅含 `app/`、`public/`、
  `VERSION`、`README.md`；升级方式（站内更新/手动覆盖）与注意事项
  （如不要套双层目录、不要动 `data/`）。

本项目由 AI 辅助创作。
```

- 说明内容须与 `CHANGELOG.md` 对应版本条目一致：新增归「新增」、
  修复归「修复」、其余归「改动」，不要把修复混进改动里带过。
- Release 说明由 CI 用 `scripts/release-notes.py` 从 `CHANGELOG.md`
  对应版本条目自动生成四节：条目里写了「新增/修复/改动」小节就按
  小节归类，没写则按句分类（修复类句子归「修复」、新增类归「新增」、
  其余归「改动」），「包文件」节与 AI 辅助创作声明自动补齐。
  `CHANGELOG.md` 没有对应版本条目时 CI 直接失败、不发包，所以升
  `VERSION` 的 PR 必须同时写好该版 CHANGELOG 条目。
- 发版核对在原有包结构、版本与 manifest 检查之外，增加一项：
  Release 说明四节齐全且与 CHANGELOG 一致。
