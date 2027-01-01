<?php
declare(strict_types=1);
// 生产错误输出收口（v1.9.46）：入口第一行无条件关 display_errors、开
// log_errors，服务器 php.ini 误开 display_errors 时 Warning/异常也不再
// 把绝对路径与行号输出给客户端（startup/parse 阶段仍靠服务器配置，
// 见 DEPLOYMENT.md 生产 PHP 配置段）
ini_set('display_errors', '0'); ini_set('log_errors', '1');
// 在维护拦截与模块加载前下发，错误和维护响应也使用相同保护。
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
// 更新维护状态（v1.9.4，v1.9.35 强化）：覆盖期间 data/maintenance.json 存在时
// 全部请求在入口直接 503（含更新接口本身，防新代码在维护中连库迁移），不加载
// 业务模块、不连数据库，避免新旧代码混用。标记带持久化更新状态与心跳：
// completed/rolled_back 直接解除；心跳新鲜说明更新进行中；心跳停滞超过 5 分钟
// 视为进程中断，触发 ql_update_recover_stale() 按状态补完或回滚并校验通过后
// 才放行，绝不像旧版那样过期直接删标记放行新旧混合代码。此检查内联自包含——
// 旧站更新中途新 api.php 可能先于新 update.php 落盘，故恢复函数不存在时退而
// 按 manifest 哈希校验现行代码完整性，通过才解除，否则保持维护。
// 注意：本段维护检查与 public/index.php 入口重复内联（理由同上）；修改此处
// 必须同步 index.php 对应段，反之亦然。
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
            // 新入口先于新 update.php 落盘且更新中断：manifest 哈希全对才算代码完整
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
        header('Content-Type: application/json; charset=utf-8');
        header('Retry-After: 30');
        echo json_encode(['error' => '系统更新中，请稍后再试', 'maintenance' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
require_once __DIR__ . '/../app/lib.php';
// Session 安全属性统一初始化（HttpOnly/SameSite/Secure/严格模式，v1.9.35）；
// function_exists 兜底同上（新入口先于新 core 落盘时不 fatal，维护拦截已先行）
if (function_exists('ql_session_start')) ql_session_start(); else session_start();
// CSRF + 来源统一校验（状态变更方法强制 Token，含登录/注册/安装/上传/更新）
if (function_exists('ql_csrf_verify')) ql_csrf_verify();
require_once __DIR__ . '/../app/xlsx.php';
require_once __DIR__ . '/../app/update.php';
require_once __DIR__ . '/../app/modules/auth.php';
require_once __DIR__ . '/../app/modules/bank.php';
require_once __DIR__ . '/../app/modules/practice_exam.php';
require_once __DIR__ . '/../app/modules/import_export.php';
require_once __DIR__ . '/../app/modules/records.php';
require_once __DIR__ . '/../app/modules/admin.php';
$pdo = db();
// action 必须 string（v1.9.46）：?action[]=login 此前把数组传给 string
// 类型参数抛 TypeError、catch 再抛未捕获 fatal 泄露堆栈，现入口 400
$action = $_GET['action'] ?? '';
if (!is_string($action)) json_out(['error' => '请求参数类型不正确'], 400);
$b = body();

// API 入口（v1.9.1 起模块化）：地址与 action 名不变，各 action 的实现按职责拆到
// app/modules/ 下，逐个模块分发；都不认领的 action 与拆分前一样返回 404 未知操作。
// 操作记录（v1.9.34）：管理员关键写操作成功（2xx）后记一条，失败不记；
// detail 只取白名单字段（名称/编号/操作类型），不记密码与题干。
// update_package 不在此记（v1.9.41）：成功/失败均由 admin.php 带版本变化与
// 包 SHA256 主动记审计条，此处再记会与成功条重复
$qlOpMap = [
    'subjects' => '题库增删改', 'chapters' => '章节增删改', 'questions' => '试题增删改',
    'question_create' => '新增试题', 'questions_batch' => '试题批量操作',
    'import_commit' => '导入试题', 'users' => '用户增删', 'users_update' => '用户修改',
    'settings' => '站点设置', 'admin_avatar_upload' => '后台更换用户头像', 'admin_avatar_delete' => '后台重置用户头像', 'papers' => '固定试卷增删改',
    'admin_record_delete' => '删除学习记录', 'exam_sessions' => '考试场次管理',
];
if (($_SESSION['user']['role'] ?? '') === 'admin' && isset($qlOpMap[$action])
    && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'DELETE', 'PUT'], true)) {
    $qlOpLabel = $qlOpMap[$action] . '（' . ($_SERVER['REQUEST_METHOD'] ?? '') . '）';
    $qlOpParts = [];
    foreach (['name', 'username', 'op', 'role'] as $k)
        if (!empty($b[$k]) && is_scalar($b[$k])) $qlOpParts[] = $k . '=' . ql_utf8_substr((string)$b[$k], 0, 60);
    foreach (['id', 'subject_id', 'attempt_id'] as $k) {
        $v = $b[$k] ?? ($_GET[$k] ?? null);
        // 只记整数形态，数组等类型错误由模块校验回 400，此处不强转触发 Warning
        if (is_int($v) || (is_string($v) && preg_match('/^[+-]?\d+$/', trim($v))))
            $qlOpParts[] = $k . '=' . (int)$v;
    }
    if (!empty($b['ids']) && is_array($b['ids'])) $qlOpParts[] = 'ids=' . count($b['ids']) . '题';
    $qlOpDetail = implode(' ', $qlOpParts);
    register_shutdown_function(function () use ($qlOpLabel, $qlOpDetail) {
        $code = http_response_code();
        if ($code >= 200 && $code < 300) ql_log_operation($qlOpLabel, $qlOpDetail);
    });
}
// 分发内 error handler（v1.9.46）：残留 Warning/Notice/Deprecated 转
// ErrorException 走下方 500 通用收口并记日志，不污染 200 响应；尊重 @
// 抑制（error_reporting 掩码不含该级别时放行）。只挂分发段，不挂维护段
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    if (!(error_reporting() & $errno)) return false;
    if (in_array($errno, [E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE,
        E_DEPRECATED, E_USER_DEPRECATED, E_RECOVERABLE_ERROR], true))
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    return false;
});
try {
    $handled = ql_module_auth($pdo, $b, $action)
        || ql_module_bank($pdo, $b, $action)
        || ql_module_practice_exam($pdo, $b, $action)
        || ql_module_import_export($pdo, $b, $action)
        || ql_module_records($pdo, $b, $action)
        || ql_module_admin($pdo, $b, $action);
    if (!$handled) json_out(['error'=>'未知操作'],404);
} catch (Throwable $e) {
    // 500 收口（v1.9.35）：客户端只回通用文案，异常详情记服务端日志
    if (function_exists('ql_server_error')) ql_server_error($e, $action);
    json_out(['error'=>'服务器内部错误，请稍后重试'],500);
} finally {
    restore_error_handler();
}
