<?php
// 生产错误输出收口（v1.9.46）：入口第一行无条件关 display_errors、开
// log_errors，服务器误开时也不向页面输出路径/行号（见 DEPLOYMENT.md）
ini_set('display_errors', '0'); ini_set('log_errors', '1');
// 在维护拦截与模块加载前下发，错误和维护响应也使用相同保护。
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
// 更新维护状态（v1.9.4，v1.9.35 强化）：覆盖期间直接出维护页、不加载任何 JS，
// 避免新旧文件混用；与 api.php 同理内联自包含检查。心跳停滞超过 5 分钟视为
// 更新中断，触发按持久化状态补完/回滚恢复，校验通过才放行，不直接删标记。
// 注意：本段维护检查与 public/api.php 入口重复内联（热更新时新入口可能先于
// app/update.php 落盘，故不抽公共文件）；修改此处必须同步 api.php 对应段，反之亦然。
$qlMaintenanceFile = __DIR__ . '/../data/maintenance.json';
clearstatcache(true, $qlMaintenanceFile); // 防 realpath 负缓存让刚查过的进程看不到新标记
if (is_file($qlMaintenanceFile)) {
    $qlMaint = json_decode((string)@file_get_contents($qlMaintenanceFile), true);
    $qlPhase = is_array($qlMaint) ? (string)($qlMaint['phase'] ?? '') : '';
    $qlUpdated = is_array($qlMaint) ? (int)($qlMaint['updated_at'] ?? $qlMaint['started_at'] ?? 0) : 0;
    if ($qlUpdated <= 0) $qlUpdated = (int)@filemtime($qlMaintenanceFile);
    $qlRecovered = in_array($qlPhase, ['completed', 'rolled_back'], true);
    if ($qlRecovered) @unlink($qlMaintenanceFile);
    elseif (time() - $qlUpdated >= 300) {
        if (is_file(__DIR__ . '/../app/update.php')) require_once __DIR__ . '/../app/update.php';
        if (function_exists('ql_update_recover_stale'))
            $qlRecovered = ql_update_recover_stale(dirname(__DIR__));
        else {
            $qlManifest = json_decode((string)@file_get_contents(__DIR__ . '/../app/manifest.json'), true);
            $qlVersion = trim((string)@file_get_contents(__DIR__ . '/../VERSION'));
            $qlRecovered = is_array($qlManifest) && ($qlManifest['version'] ?? null) === $qlVersion
                && !empty($qlManifest['files']);
            if ($qlRecovered) foreach ((array)$qlManifest['files'] as $qlRel => $qlHash)
                if (@hash_file('sha256', dirname(__DIR__) . '/' . $qlRel) !== $qlHash) { $qlRecovered = false; break; }
            if ($qlRecovered) @unlink($qlMaintenanceFile);
        }
    }
    if (!$qlRecovered) {
        http_response_code(503);
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Retry-After: 30');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta http-equiv="refresh" content="15"><title>系统更新中</title>'
            . '<style>body{margin:0;min-height:100vh;display:flex;flex-direction:column;gap:12px;'
            . 'align-items:center;justify-content:center;background:#f4f6f9;color:#0f172a;'
            . 'font:15px system-ui,-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;text-align:center;padding:24px}'
            . 'h1{font-size:20px;margin:0}p{margin:0;color:#64748b}'
            . '@media(prefers-color-scheme:dark){body{background:#0b1220;color:#f8fafc}p{color:#aebdd1}}</style>'
            . '</head><body><h1>系统更新中</h1><p>正在更新，请稍后再试，页面会自动刷新。</p></body></html>';
        exit;
    }
}
require_once __DIR__ . '/../app/lib.php';
// Session 安全属性统一初始化 + CSRF Token 下发（v1.9.35）；function_exists 兜底同 api.php
if (function_exists('ql_session_start')) ql_session_start(); else session_start();
$qlCsrfToken = function_exists('ql_csrf_token') ? ql_csrf_token() : '';
// HTML 永不缓存 + 静态资源带版本参数：部署后用户普通刷新/导航即拿到新版，无需清浏览器缓存
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
$qlVersion = trim((string)@file_get_contents(__DIR__ . '/../VERSION')) ?: 'dev';
$assetVer = function (string $f) use ($qlVersion): string {
    $m = @filemtime(__DIR__ . '/assets/' . $f);
    return '?v=' . urlencode($qlVersion . ($m ? '-' . $m : ''));
};
// SPA 外壳：任意前端路由路径（/home /practice /quiz/1/2 等）经服务器 fallback 到这里时都能返回
$base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/';
// 首屏标题先用设置里的站点名（如智慧考试系统），JS 启动后再按页面改成「页面 - 站点名」
$siteName = 'QuizLab';
try {
    if (is_file(__DIR__ . '/../data/quizlab.sqlite') && function_exists('setting'))
        $siteName = trim(setting('site_name', 'QuizLab')) ?: 'QuizLab';
} catch (Throwable $e) { $siteName = 'QuizLab'; }
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></title>
<link rel="icon" type="image/png" href="<?= htmlspecialchars($base) ?>assets/favicon.png<?= $assetVer('favicon.png') ?>">
<style>.ql-boot{position:fixed;inset:0;z-index:200;display:flex;flex-direction:column;gap:16px;align-items:center;justify-content:center;background:#f4f6f9;color:#64748b;font:14px system-ui,sans-serif}html[data-theme=dark] .ql-boot{background:#0b1220}.ql-spin{position:relative;display:inline-block;width:32px;height:32px;animation:ql-spin-rotate 1.2s linear infinite}.ql-spin i{position:absolute;display:block;width:14px;height:14px;border-radius:100%;background:#2563eb;transform:scale(.75);opacity:.3;animation:ql-spin-move 1s linear infinite alternate}.ql-spin i:nth-child(1){top:0;left:0}.ql-spin i:nth-child(2){top:0;right:0;animation-delay:.4s}.ql-spin i:nth-child(3){right:0;bottom:0;animation-delay:.8s}.ql-spin i:nth-child(4){bottom:0;left:0;animation-delay:1.2s}@keyframes ql-spin-rotate{to{transform:rotate(405deg)}}@keyframes ql-spin-move{to{opacity:1}}@media(prefers-reduced-motion:reduce){.ql-spin,.ql-spin i{animation:none}.ql-spin i{opacity:.75}}</style>
<?php // 样式按职责拆分（v1.9.72）：固定顺序加载，级联与拆分前单文件一致；每文件带版本参数防缓存
foreach (['css/tokens.css','css/base.css','css/layout.css','css/components.css',
          'css/auth.css','css/practice.css','css/admin.css','css/responsive.css'] as $css): ?>
<link rel="stylesheet" href="<?= htmlspecialchars($base) ?>assets/<?= $css ?><?= $assetVer($css) ?>">
<?php endforeach; ?>
<script>window.QL_BASE = <?= json_encode($base) ?>;window.QL_VERSION = <?= json_encode($qlVersion) ?>;window.QL_CSRF = <?= json_encode($qlCsrfToken) ?>;document.documentElement.dataset.theme=localStorage.getItem('ql-theme')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')</script>
</head>
<body>
<div id="ql-boot" class="ql-boot" role="status" aria-label="加载中"><span class="ql-spin ql-spin-lg"><i></i><i></i><i></i><i></i></span><span>加载中…</span></div>
<div id="app" v-cloak></div>
<script src="<?= htmlspecialchars($base) ?>assets/vue.global.prod.js<?= $assetVer('vue.global.prod.js') ?>"></script>
<?php // Ant Design Vue Phase 1：本地 UMD（ant-design-vue 4.2.6 + dayjs 1.11.13，锁定版本、无 CDN，LICENSE 见 vendor/）；加载失败业务代码守卫降级，不白屏
foreach (['vendor/dayjs.min.js','vendor/locale/zh-cn.js','vendor/plugin/advancedFormat.js','vendor/plugin/customParseFormat.js','vendor/plugin/localeData.js','vendor/plugin/quarterOfYear.js','vendor/plugin/weekOfYear.js','vendor/plugin/weekYear.js','vendor/antd.min.js'] as $vendor): ?>
foreach (['vendor/dayjs.min.js','vendor/locale/zh-cn.js','vendor/plugin/advancedFormat.js','vendor/plugin/customParseFormat.js','vendor/plugin/localeData.js','vendor/plugin/quarterOfYear.js','vendor/plugin/weekOfYear.js','vendor/plugin/weekday.js','vendor/antd.min.js'] as $vendor): ?>
<script src="<?= htmlspecialchars($base) ?>assets/<?= $vendor ?><?= $assetVer($vendor) ?>"></script>
<?php endforeach; ?>
<?php // 前端模块（v1.9.2 起拆分）：普通 script 按序加载、共享全局作用域，无构建步骤；每个文件带版本参数防缓存
foreach (['js/core.js','js/icons.js','js/components.js','js/state.js',
          'js/methods-core.js','js/methods-home.js','js/methods-practice.js','js/methods-exam.js',
          'js/methods-bank.js','js/methods-records.js','js/methods-admin.js',
          'js/pages-auth.js','js/pages-layout.js','js/pages-quiz.js','js/pages-home.js','js/pages-exam.js',
          'js/pages-bank.js','js/pages-records.js','js/pages-admin.js','js/pages-config.js'] as $js): ?>
<script src="<?= htmlspecialchars($base) ?>assets/<?= $js ?><?= $assetVer($js) ?>"></script>
<?php endforeach; ?>
<script src="<?= htmlspecialchars($base) ?>assets/app.js<?= $assetVer('app.js') ?>"></script>
</body>
</html>
