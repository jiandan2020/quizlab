<?php
declare(strict_types=1);
/** JSON 响应、请求体解析与 Web 安全基础（v1.9.35：Session 安全属性、CSRF Token、
 *  请求来源校验、500 异常收口、data/ 目录访问保护文件）。
 *  由 app/lib.php 统一加载，勿单独 require 顺序依赖。 */

function json_out($data, int $code=200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    // 坏 UTF-8（导入题干/解析混入非法字节）用 U+FFFD 替代（v1.9.66）：
    // 此前 json_encode 直接返回 false、echo 出空响应，前端只报响应异常，
    // 分块加载时整块 50 题全失败；替代后至少整块可下发、坏字可见可定位。
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) { // INF/NAN/递归等仍编码不了：回通用错误 JSON，永不空响应
        http_response_code(500);
        $json = '{"error":"服务器响应异常，请稍后重试"}';
    }
    echo $json;
    exit;
}

/** 未登录统一响应：401 + unauthenticated 标记，前端据此回登录页（与登录失败的 401 区分） */
function json_unauthenticated(string $msg = '未登录'): never {
    json_out(['error' => $msg, 'unauthenticated' => true], 401);
}

function body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false) return [];
    if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3); // 剥 UTF-8 BOM（无参 POST 变体，v1.9.47）
    if (trim($raw) === '') return [];
    // multipart / 表单字段走 $_POST/$_FILES，不把表单原文当 JSON 解析
    $ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($ct, 'multipart/form-data') || str_contains($ct, 'application/x-www-form-urlencoded'))
        return [];
    $d = json_decode($raw, true);
    // JSON null 按空请求兼容（无参 POST 常见形态，v1.9.47）
    if ($d === null && json_last_error() === JSON_ERROR_NONE) return [];
    // 非法 JSON、顶层标量/非空列表一律 400，不再静默变空请求（v1.9.46 类型校验）；
    // 空数组 [] 与空对象 {} 解码后同为 []，按空请求兼容（无参 POST 常见形态）
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($d) || ($d !== [] && array_is_list($d)))
        json_out(['error' => '请求参数类型不正确'], 400);
    return $d;
}

/* ---------- 统一输入类型校验（v1.9.46） ----------
 * 此前各模块普遍 (string)/(int) 强转与 !empty() 真值判断：数组参数会触发
 * Array to string conversion Warning（生产 display_errors 开时泄露绝对
 * 路径+行号）、被当成 "Array" 落库、(int) 数组变 1 指向 1 号记录，或
 * 抛 TypeError 变 500。现全部请求字段经下面 helper 读取：类型不对统一
 * 400「请求参数类型不正确」。兼容口径：GET 数字字符串、settings/is_shared
 * 的 '1'/1、布尔开关、papers id:null、selected 字符串数组、判断题答案
 * 布尔（validate_question 内）照常通过；凭据与名称类只认 string，数字/
 * 布尔/数组一律拒。ql_val_* 抛 InvalidArgumentException 供
 * practice_normalize_config / validate_question 等自带错误通道复用，
 * ql_in_* 是其 json_out 版。 */
function ql_val_string(mixed $v, string $default = '', bool $strictNull = false): string {
    if ($v === null) {
        if ($strictNull) throw new InvalidArgumentException('请求参数类型不正确');
        return $default;
    }
    if (!is_string($v)) throw new InvalidArgumentException('请求参数类型不正确');
    return $v;
}
function ql_val_int(mixed $v, int $default = 0): int {
    if ($v === null || $v === '') return $default;
    if (is_int($v)) return $v;
    if (is_float($v) && is_finite($v) && floor($v) === $v
        && $v >= -9223372036854775808.0 && $v < 9223372036854775808.0) return (int)$v;
    if (is_string($v)) {
        $t = trim($v);
        if (preg_match('/^[+-]?\d+$/', $t)) {
            $digits = ltrim(ltrim($t, '+-'), '0');
            if (strlen($digits) < 19) return (int)$t;
            $n = filter_var($t, FILTER_VALIDATE_INT);
            if ($n !== false) return $n;
        }
    }
    throw new InvalidArgumentException('请求参数类型不正确');
}
function ql_val_float(mixed $v, float $default = 0.0): float {
    if ($v === null || $v === '') return $default;
    if ((is_int($v) || is_float($v)) && is_finite((float)$v)) return (float)$v;
    if (is_string($v) && is_numeric(trim($v)) && is_finite((float)trim($v))) return (float)trim($v);
    throw new InvalidArgumentException('请求参数类型不正确');
}
function ql_val_bool(mixed $v, bool $default = false): bool {
    if ($v === null || $v === '') return $default;
    if (is_bool($v)) return $v;
    if ($v === 1 || $v === '1') return true;
    if ($v === 0 || $v === '0') return false;
    throw new InvalidArgumentException('请求参数类型不正确');
}
function ql_val_int_list(mixed $v): array {
    if ($v === null) return [];
    if (!is_array($v) || !array_is_list($v)) throw new InvalidArgumentException('请求参数类型不正确');
    return array_map(fn($x) => ql_val_int($x), $v);
}
function ql_val_string_list(mixed $v): array {
    if ($v === null) return [];
    if (!is_array($v) || !array_is_list($v)) throw new InvalidArgumentException('请求参数类型不正确');
    return array_map(fn($x) => ql_val_string($x, '', true), $v);
}
/** {科目id:[章节id]} 映射：键须整数/数字字符串，值须整数列表 */
function ql_val_int_list_map(mixed $v): array {
    if ($v === null) return [];
    if (!is_array($v)) throw new InvalidArgumentException('请求参数类型不正确');
    $out = [];
    foreach ($v as $k => $list) $out[ql_val_int($k)] = ql_val_int_list($list);
    return $out;
}
/** {键:整数} 映射（如 type_counts）：键原样保留供调用方白名单校验，值须整数 */
function ql_val_int_map(mixed $v): array {
    if ($v === null) return [];
    if (!is_array($v)) throw new InvalidArgumentException('请求参数类型不正确');
    $out = [];
    foreach ($v as $k => $n) $out[$k] = ql_val_int($n);
    return $out;
}
/** 逗号分隔整数串（GET pending_question_ids / export ids）：空串为 []，任一非整数段 400 */
function ql_val_csv_ints(mixed $v): array {
    $s = ql_val_string($v);
    if (trim($s) === '') return [];
    return array_map(fn($x) => ql_val_int(trim($x)), explode(',', $s));
}
function ql_in_string(array $src, string $key, string $default = '', bool $strictNull = false): string {
    try { return ql_val_string($src[$key] ?? null, $default, $strictNull && array_key_exists($key, $src)); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
function ql_in_int(array $src, string $key, int $default = 0): int {
    try { return ql_val_int($src[$key] ?? null, $default); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
function ql_in_float(array $src, string $key, float $default = 0.0): float {
    try { return ql_val_float($src[$key] ?? null, $default); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
function ql_in_bool(array $src, string $key, bool $default = false): bool {
    try { return ql_val_bool($src[$key] ?? null, $default); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
function ql_in_int_list(array $src, string $key): array {
    try { return ql_val_int_list($src[$key] ?? null); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
function ql_in_string_list(array $src, string $key): array {
    try { return ql_val_string_list($src[$key] ?? null); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
function ql_in_csv_ints(array $src, string $key): array {
    try { return ql_val_csv_ints($src[$key] ?? null); }
    catch (InvalidArgumentException $e) { json_out(['error' => '请求参数类型不正确'], 400); }
}
/** 上传文件结构校验：$_FILES 项须为单文件数组且各字段类型正确，
 *  多文件（file[]）/普通字段冒充/字段为数组一律 400；未上传返回 null，
 *  错误码语义仍由调用方按原提示处理。error 为 OK 时须是真上传文件。 */
function ql_uploaded_file(string $key): ?array {
    // 普通表单字段冒充 file（$_POST 里同名字段）属类型错误，不当成「没选文件」
    if (!isset($_FILES[$key])) {
        if (array_key_exists($key, $_POST)) json_out(['error' => '请求参数类型不正确'], 400);
        return null;
    }
    $f = $_FILES[$key];
    if (!is_array($f)
        || !is_string($f['name'] ?? null) || !is_string($f['tmp_name'] ?? null)
        || !is_int($f['error'] ?? null) || !is_int($f['size'] ?? null)
        || (isset($f['type']) && !is_string($f['type']))
        || (isset($f['full_path']) && !is_string($f['full_path'])))
        json_out(['error' => '请求参数类型不正确'], 400);
    if ($f['error'] === UPLOAD_ERR_OK && !is_uploaded_file($f['tmp_name']))
        json_out(['error' => '请求参数类型不正确'], 400);
    return $f;
}

/* ---------- Session 安全初始化（v1.9.35） ----------
 * 统一入口 ql_session_start()：HttpOnly + SameSite=Lax 恒开；Secure 只在
 * HTTPS（含反向代理 X-Forwarded-Proto: https）时开，纯 HTTP 部署不加
 * Secure 以免浏览器拒收 Cookie 导致无法登录；use_strict_mode 拒绝未由
 * 服务端签发的会话 ID（防会话固定），use_only_cookies 禁止 URL 传会话。 */
function ql_is_https(): bool {
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off' && $https !== '0') return true;
    if (strtolower((string)($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') return true;
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) return true;
    $xfp = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    if ($xfp === 'https') return true;
    if ((int)trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PORT'] ?? ''))[0]) === 443) return true;
    return false;
}

function ql_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_start([
        'use_strict_mode' => '1',
        'use_only_cookies' => '1',
        'cookie_httponly' => '1',
        'cookie_samesite' => 'Lax',
        'cookie_secure' => ql_is_https() ? '1' : '0',
        'cookie_path' => '/',
    ]);
}

/* ---------- CSRF 防护（v1.9.35） ----------
 * Token 存服务端 Session（32 字节随机、hex 编码），经 index.php 注入
 * window.QL_CSRF 与 me/登录/注册/安装响应下发；前端公共请求层对所有
 * API 请求统一带 X-CSRF-Token 头（文件上传走 fetchJson/XHR 同样携带，
 * multipart 也可放 _csrf 表单字段兜底）。状态变更方法（POST/PUT/
 * PATCH/DELETE）在 api.php 入口统一校验，登录/注册/安装/登出/导入/
 * 站内更新无一例外；登录等身份变更后轮换 Token 并随响应下发新值。
 * 来源校验作第二道：Origin/Referer 存在时其 host 必须与 Host 一致，
 * Sec-Fetch-Site 为 cross-site 时直接拒绝（覆盖导出/模板等敏感 GET
 * 被跨站顶层导航触发的情形；同站与直接输入网址的 none 放行）。 */
function ql_csrf_token(): string {
    ql_session_start();
    $t = $_SESSION['csrf_token'] ?? '';
    if (!is_string($t) || strlen($t) < 32) {
        $t = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $t;
    }
    return $t;
}

/** 身份变更（登录/注册/安装/改密码）后轮换，旧 Token 立即失效 */
function ql_csrf_rotate(): string {
    ql_session_start();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function ql_request_host(): string {
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if (str_starts_with($host, '[')) {
        $end = strpos($host, ']');
        return $end === false ? $host : substr($host, 0, $end + 1);
    }
    return explode(':', $host)[0];
}

function ql_origin_ok(): bool {
    $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($fetchSite === 'cross-site') return false;
    $host = ql_request_host();
    if ($host === '') return true;
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $k) {
        $v = trim((string)($_SERVER[$k] ?? ''));
        if ($v === '') continue;
        $h = parse_url($v, PHP_URL_HOST);
        if (!is_string($h) || strtolower($h) !== $host) return false;
        return true;
    }
    return true;
}

/** api.php 入口统一校验：来源不对或状态变更缺/错 Token 一律 403（带 csrf 标记供前端刷新重试） */
function ql_csrf_verify(): void {
    if (!ql_origin_ok())
        json_out(['error' => '请求来源不合法，已拒绝', 'csrf' => true], 403);
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) return;
    $given = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    $expect = ql_csrf_token();
    // _csrf 传数组等非 string 直接 403，不强转触发 Warning（v1.9.46）
    if (!is_string($given) || $given === '' || !hash_equals($expect, $given))
        json_out(['error' => '安全校验失败，请刷新页面后重试', 'csrf' => true], 403);
}

/* ---------- 500 异常收口（v1.9.35） ----------
 * 客户端只回通用文案（响应结构不变，仍是 {error}），异常类/消息/位置/
 * 调用栈写入服务端日志：PHP error_log + data/error.log（data/ 已做访问
 * 保护；日志不记请求体/密码，栈帧不含参数值）。业务错误（400/401/403/
 * 404/409 等 json_out）不受影响，照常返回具体提示。 */
function ql_log_server_error(Throwable $e, string $action = ''): void {
    $line = '[' . date('Y-m-d H:i:s') . '] action=' . ($action !== '' ? $action : '-')
        . ' method=' . strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '-'))
        . ' ' . get_class($e) . ': ' . $e->getMessage()
        . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() . "\n";
    error_log('[QuizLab] ' . trim(strtok($line, "\n")));
    $dataDir = dirname(__DIR__, 2) . '/data';
    if (is_dir($dataDir) && is_writable($dataDir)) {
        $logFile = $dataDir . '/error.log';
        if (is_file($logFile) && (int)@filesize($logFile) > 5 * 1024 * 1024)
            @rename($logFile, $logFile . '.1');
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}

function ql_server_error(Throwable $e, string $action = ''): never {
    ql_log_server_error($e, $action);
    json_out(['error' => '服务器内部错误，请稍后重试'], 500);
}

/* ---------- data/ 目录访问保护（v1.9.35） ----------
 * 正确部署是网站根目录指向 public/，data/ 不在 Web 根内；但误把根目录
 * 指到项目根时，数据库/备份/日志可能被直接下载。运行时在 data/ 与
 * data/backups/ 补齐拒绝访问文件作兜底：Apache .htaccess（2.4/2.2 双写）、
 * IIS web.config、index.html 防目录列表。Nginx 不认 .htaccess，仍须在
 * 站点配置里 deny（见 DEPLOYMENT.md 示例），安装向导会按 data/ 是否落
 * 在 DOCUMENT_ROOT 内给出警告。只补缺失文件，不覆盖管理员已有配置。 */
function ql_ensure_data_protection(string $dataDir): void {
    if (!is_dir($dataDir)) return;
    $htaccess = "# QuizLab 数据目录禁止 Web 访问（网站根目录应指向 public/，这是误配置兜底）\n"
        . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n";
    $webConfig = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n"
        . "  <system.webServer>\n    <authorization>\n"
        . "      <deny users=\"*\" />\n    </authorization>\n"
        . "  </system.webServer>\n</configuration>\n";
    foreach ([$dataDir, $dataDir . '/backups'] as $dir) {
        if (!is_dir($dir)) continue;
        if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', $htaccess, LOCK_EX);
        if (!is_file($dir . '/web.config')) @file_put_contents($dir . '/web.config', $webConfig, LOCK_EX);
        if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '', LOCK_EX);
    }
}

/** data/ 是否落在 Web 根目录内（误部署检测，供安装向导警告；判断不了返回 false 不误报） */
function ql_data_dir_web_exposed(string $dataDir): bool {
    $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $dataReal = realpath($dataDir);
    if ($docRoot === false || $dataReal === false) return false;
    $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
    $dataReal = str_replace('\\', '/', $dataReal);
    return $dataReal === $docRoot || str_starts_with($dataReal, $docRoot . '/');
}
