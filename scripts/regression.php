<?php
declare(strict_types=1);
/**
 * QuizLab 回归测试（架构整理基线，v1.8.40 起）
 *
 * 用法：php scripts/regression.php
 * 作用：把当前源码复制到临时目录，用 PHP 内置服务器 + 全新 SQLite 临时库
 *       跑一遍核心业务接口，逐条打印 PASS/FAIL，全部通过退出码 0，否则 1。
 * 覆盖：安装/注册/登录/登出、权限隔离（管理员 vs 普通用户、共享 vs 未共享题库）、
 *       固定范围练习续做查重（scope_key）、练习判分锁定、考试作答版本号
 *       （旧版本不覆盖新答案）与交卷判分/幂等、导入重复处理（skip/update/force）、
 *       站内更新包校验（合法包可更新且不动数据库、非法路径/缺文件/坏版本被拒）、
 *       更新维护状态（维护中全接口 503/维护页/中断按状态补完或回滚校验后恢复）、
 *       安全修复（CSRF Token/来源校验/Session 属性/500 收口/xlsx 解压上限/data 保护）、
 *       类型混淆矩阵（服务器 display_errors=1 误配置下原始响应仍为纯 JSON）、
 *       后端静态检查（无文本解析残留、更新器必需清单完整、坏 UTF-8 容错）。
 *       前端样式/文案/布局不在回归范围内，只查后端行为。
 * 说明：本脚本在 scripts/ 下，站内更新只覆盖 app/、public/、VERSION、README.md，
 *       scripts/ 会被更新器忽略，所以它不会随站内更新同步到线上——这是故意的，
 *       它只在本地/CI 源码仓库里跑，不影响线上部署。临时目录跑完自动删除，
 *       不碰真实 data/ 数据库。需要 PHP >= 8.3 + pdo_sqlite。
 */

$root = dirname(__DIR__);
$pass = 0; $fail = 0; $failures = [];
function check(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail, $failures;
    if ($cond) { $pass++; echo "PASS  $name\n"; }
    else { $fail++; $failures[] = $name . ($detail !== '' ? " — $detail" : '');
           echo "FAIL  $name" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}


// ---------- 后端静态检查 ----------
// 回归只查后端：前端样式/文案/布局/交互不在此列（改版靠截图验收）。
echo "== 后端静态检查 ==\n";
$importSupport = (string)@file_get_contents("$root/app/core/import_support.php");
check('后端无文本解析残留（parse_text_bank）', !str_contains($importSupport, 'function parse_text_bank'));
// 更新器必需清单与实际模块文件一致（漏列会导致更新包缺文件被拒或装出残缺版）
$updatePhp = (string)@file_get_contents("$root/app/update.php");
$moduleListOk = true;
foreach (array_merge(glob("$root/app/core/*.php") ?: [], glob("$root/app/modules/*.php") ?: []) as $f) {
    $rel = str_replace("$root/", '', $f);
    if (!str_contains($updatePhp, "'$rel'")) $moduleListOk = false;
}
foreach (glob("$root/public/assets/js/*.js") ?: [] as $f) {
    $rel = str_replace("$root/", '', $f);
    if (!str_contains($updatePhp, "'$rel'")) $moduleListOk = false;
}
check('更新器必需清单覆盖全部 core/modules/js（含 logs.php）', $moduleListOk);
// GitHub 版本检测解析（v1.9.77）：纯函数固定样本，不依赖网络
require_once "$root/app/update.php";
$relFixture = ['tag_name' => 'v9.9.9', 'draft' => false, 'prerelease' => false,
    'published_at' => '2027-01-01T00:00:00Z', 'body' => 'notes',
    'assets' => [['name' => 'quizlab-v9.9.9.zip', 'size' => 12345,
        'digest' => 'sha256:' . str_repeat('a', 64),
        'browser_download_url' => 'https://github.com/jiandan2020/quizlab/releases/download/v9.9.9/quizlab-v9.9.9.zip']]];
$parsed = ql_update_parse_release($relFixture, '1.9.77');
check('Release 解析识别新版', $parsed !== null && $parsed['has_update'] === true && $parsed['version'] === '9.9.9');
check('Release 解析同版不提示', ql_update_parse_release($relFixture, '9.9.9')['has_update'] === false);
$badFixture = $relFixture; $badFixture['assets'][0]['browser_download_url'] = 'https://evil.example/quizlab-v9.9.9.zip';
check('Release 解析拒绝非官方下载地址', ql_update_parse_release($badFixture, '1.9.77') === null);
$badFixture = $relFixture; $badFixture['prerelease'] = true;
check('Release 解析拒绝预发布', ql_update_parse_release($badFixture, '1.9.77') === null);
$installable = ['enabled' => true, 'has_update' => true, 'version' => '9.9.9',
    'asset_digest' => 'sha256:' . str_repeat('a', 64), 'current_version' => '1.9.77'];
$assertThrows = function (array $info, string $v, string $d): bool {
    try { ql_update_assert_installable($info, $v, $d); return false; }
    catch (RuntimeException) { return true; }
};
check('一键安装校验：确认一致可装', !$assertThrows($installable, '9.9.9', $installable['asset_digest']));
check('一键安装校验：版本变化拒绝', $assertThrows($installable, '9.9.8', $installable['asset_digest']));
check('一键安装校验：检测失败拒绝（缓存不装）', $assertThrows($installable + ['check_error' => 'net'], '9.9.9', $installable['asset_digest']));
check('一键安装校验：同版本摘要变化拒绝', $assertThrows($installable, '9.9.9', 'sha256:' . str_repeat('b', 64)));
check('一键安装校验：缺确认版本拒绝', $assertThrows($installable, '', $installable['asset_digest']));
check('一键安装校验：缺确认摘要拒绝', $assertThrows($installable, '9.9.9', ''));
$disabled = $installable; $disabled['enabled'] = false;
check('一键安装校验：关闭检测拒绝安装', $assertThrows($disabled, '9.9.9', $installable['asset_digest']));
$notNewer = $installable; $notNewer['has_update'] = false;
check('一键安装校验：非新版拒绝安装', $assertThrows($notNewer, '9.9.9', $installable['asset_digest']));
$noDigest = $installable; $noDigest['asset_digest'] = '';
check('一键安装校验：缺摘要拒绝', $assertThrows($noDigest, '9.9.9', $installable['asset_digest']));

check('Release 解析旧版不提示', ql_update_parse_release($relFixture, '10.0.0')['has_update'] === false);
$badFixture = $relFixture; $badFixture['draft'] = true;
check('Release 解析拒绝草稿', ql_update_parse_release($badFixture, '1.9.77') === null);
$badFixture = $relFixture; $badFixture['assets'][0]['size'] = QL_UPDATE_MAX_UPLOAD + 1;
check('Release 解析拒绝超限资产', ql_update_parse_release($badFixture, '1.9.77') === null);
$badFixture = $relFixture; $badFixture['assets'][0]['digest'] = 'sha256:not-a-hash';
check('Release 解析拒绝非法摘要', ql_update_parse_release($badFixture, '1.9.77') === null);
$badFixture = $relFixture; $badFixture['assets'][0]['name'] = 'source.zip';
check('Release 解析拒绝非正式附件', ql_update_parse_release($badFixture, '1.9.77') === null);
$noDigestFixture = $relFixture; unset($noDigestFixture['assets'][0]['digest']);
$parsedNoDigest = ql_update_parse_release($noDigestFixture, '1.9.77');
check('Release 缺摘要只允许展示', $parsedNoDigest !== null && $parsedNoDigest['has_update']
    && $assertThrows(['enabled' => true] + $parsedNoDigest, '9.9.9', $installable['asset_digest']));

// ---------- 临时安装 ----------
$tmp = sys_get_temp_dir() . '/quizlab-regression-' . getmypid() . '-' . bin2hex(random_bytes(3));
$copy = function (string $src, string $dst) use (&$copy): void {
    if (is_dir($src)) {
        mkdir($dst, 0775, true);
        foreach (scandir($src) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $copy($src . '/' . $f, $dst . '/' . $f);
        }
        return;
    }
    copy($src, $dst);
};
$rm = function (string $dir) use (&$rm): void {
    if (!file_exists($dir)) return;
    if (!is_dir($dir) || is_link($dir)) { @unlink($dir); return; }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        $rm($dir . '/' . $f);
    }
    @rmdir($dir);
};
mkdir($tmp, 0775, true);
foreach (['app', 'public'] as $d) $copy("$root/$d", "$tmp/$d");
foreach (['VERSION', 'README.md'] as $f) copy("$root/$f", "$tmp/$f");
mkdir("$tmp/data", 0775, true);
$baseVersion = trim((string)file_get_contents("$root/VERSION"));

// 找一个空闲端口起内置服务器
$port = 0;
for ($p = 18765; $p < 18865; $p++) {
    $s = @stream_socket_server("tcp://127.0.0.1:$p", $errno, $errstr);
    if ($s) { fclose($s); $port = $p; break; }
}
if (!$port) { fwrite(STDERR, "找不到空闲端口\n"); $rm($tmp); exit(1); }
// 故意模拟生产误配置 display_errors=1（v1.9.46）：入口代码必须自行收口，
// 类型矩阵据此断言原始响应无 Warning/绝对路径，而不是靠测试环境关错误显示
$proc = proc_open(
    [PHP_BINARY, '-d', 'upload_max_filesize=32M', '-d', 'post_max_size=40M',
     '-d', 'display_errors=1', '-d', 'display_startup_errors=1', '-d', 'log_errors=1',
     '-S', "127.0.0.1:$port", '-t', "$tmp/public"],
    [['pipe', 'r'], ['file', "$tmp/server.log", 'a'], ['file', "$tmp/server.log", 'a']],
    $pipes
);
if (!is_resource($proc)) { fwrite(STDERR, "无法启动 PHP 内置服务器\n"); $rm($tmp); exit(1); }
register_shutdown_function(function () use ($proc, $rm, $tmp) {
    @proc_terminate($proc); @proc_close($proc); $rm($tmp);
});
$base = "http://127.0.0.1:$port";

// ---------- HTTP 客户端（每用户一个 cookie 罐） ----------
final class Client {
    public array $cookies = [];
    public string $csrf = '';
    public array $lastHeaders = [];
    public string $lastRaw = '';
    public function __construct(private string $base) {}
    /** 无 Token 时先 GET me 取（模拟浏览器 index 注入 + 前端统一携带） */
    private function ensureCsrf(): void {
        if ($this->csrf !== '') return;
        $this->call('me');
    }
    /** @return array{0:int,1:array} [HTTP 状态码, JSON 解码结果]
     *  $opts: csrf=false 不带 Token / csrf='wrong' 带错 Token / headers 附加请求头 */
    public function call(string $action, string $method = 'GET', ?array $body = null, array $query = [], array $opts = []): array {
        if ($method !== 'GET' && !isset($opts['csrf'])) $this->ensureCsrf();
        $url = $this->base . '/api.php?action=' . urlencode($action);
        foreach ($query as $k => $v) $url .= '&' . urlencode((string)$k) . '=' . urlencode((string)$v);
        $headers = [];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) $pairs[] = "$k=$v";
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if (($opts['csrf'] ?? true) !== false && $this->csrf !== '')
            $headers[] = 'X-CSRF-Token: ' . (($opts['csrf'] ?? '') === 'wrong' ? str_repeat('0', 64) : $this->csrf);
        foreach ((array)($opts['headers'] ?? []) as $h) $headers[] = $h;
        $content = null;
        if ($body !== null) {
            $content = json_encode($body, JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
        }
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers),
            'content' => $content, 'ignore_errors' => true, 'timeout' => 30,
        ]]);
        $raw = @file_get_contents($url, false, $ctx);
        $this->lastRaw = (string)$raw;
        $status = 0;
        $this->lastHeaders = $http_response_header ?? [];
        foreach ($this->lastHeaders as $h) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $h, $m))
                $this->cookies[trim($m[1])] = trim($m[2]);
        }
        $json = json_decode((string)$raw, true);
        if (is_array($json) && !empty($json['csrf_token'])) $this->csrf = (string)$json['csrf_token'];
        return [$status, is_array($json) ? $json : ['_raw' => $raw]];
    }
    /** multipart 上传 zip（站内更新） */
    public function uploadZip(string $zipData, string $filename = 'update.zip', array $opts = []): array {
        if (!isset($opts['csrf'])) $this->ensureCsrf();
        $boundary = '----ql' . bin2hex(random_bytes(8));
        $content = "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"$filename\"\r\n"
                 . "Content-Type: application/zip\r\n\r\n" . $zipData . "\r\n--$boundary--\r\n";
        $headers = ['Content-Type: multipart/form-data; boundary=' . $boundary];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) $pairs[] = "$k=$v";
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if (($opts['csrf'] ?? true) !== false && $this->csrf !== '')
            $headers[] = 'X-CSRF-Token: ' . (($opts['csrf'] ?? '') === 'wrong' ? str_repeat('0', 64) : $this->csrf);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers),
            'content' => $content, 'ignore_errors' => true, 'timeout' => 60,
        ]]);
        $raw = @file_get_contents($this->base . '/api.php?action=update_package', false, $ctx);
        $this->lastRaw = (string)$raw;
        $status = 0;
        foreach ($http_response_header ?? [] as $h)
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
        $json = json_decode((string)$raw, true);
        return [$status, is_array($json) ? $json : ['_raw' => $raw]];
    }
    /** multipart 上传文件到指定 action（导入预览等），附带表单字段 */
    public function upload(string $action, string $data, string $filename, array $fields = [], array $opts = []): array {
        if (!isset($opts['csrf'])) $this->ensureCsrf();
        $boundary = '----ql' . bin2hex(random_bytes(8));
        $content = '';
        foreach ($fields as $k => $v)
            $content .= "--$boundary\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
        $content .= "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"$filename\"\r\n"
                 . "Content-Type: application/octet-stream\r\n\r\n" . $data . "\r\n--$boundary--\r\n";
        $headers = ['Content-Type: multipart/form-data; boundary=' . $boundary];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) $pairs[] = "$k=$v";
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if (($opts['csrf'] ?? true) !== false && $this->csrf !== '')
            $headers[] = 'X-CSRF-Token: ' . (($opts['csrf'] ?? '') === 'wrong' ? str_repeat('0', 64) : $this->csrf);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers),
            'content' => $content, 'ignore_errors' => true, 'timeout' => 60,
        ]]);
        $raw = @file_get_contents($this->base . '/api.php?action=' . urlencode($action), false, $ctx);
        $this->lastRaw = (string)$raw;
        $status = 0;
        foreach ($http_response_header ?? [] as $h)
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
        $json = json_decode((string)$raw, true);
        return [$status, is_array($json) ? $json : ['_raw' => $raw]];
    }
    /** 原始请求（类型矩阵用）：可发 action[]=、非法 JSON、表单数组字段等 call() 表达不了的形态。
     *  @return array{0:int,1:array,2:string} [状态码, JSON 解码结果, 原始响应体] */
    public function rawRequest(string $path, string $method = 'GET', ?string $content = null,
                               array $headers = [], bool $csrf = true): array {
        if ($method !== 'GET' && $csrf) $this->ensureCsrf();
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) $pairs[] = "$k=$v";
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if ($csrf && $this->csrf !== '') $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers),
            'content' => $content, 'ignore_errors' => true, 'timeout' => 30,
        ]]);
        $raw = @file_get_contents($this->base . $path, false, $ctx);
        $this->lastRaw = (string)$raw;
        $status = 0;
        $this->lastHeaders = $http_response_header ?? [];
        foreach ($this->lastHeaders as $h) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $h, $m))
                $this->cookies[trim($m[1])] = trim($m[2]);
        }
        $json = json_decode((string)$raw, true);
        if (is_array($json) && !empty($json['csrf_token'])) $this->csrf = (string)$json['csrf_token'];
        return [$status, is_array($json) ? $json : ['_raw' => $raw], (string)$raw];
    }
}

// 纯 PHP 造 zip（store 方式，更新器支持 method 0/8）
function make_zip(array $files): string {
    $out = ''; $cd = ''; $offset = 0;
    foreach ($files as $name => $data) {
        $crc = crc32($data) & 0xFFFFFFFF; $size = strlen($data);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0, $crc, $size, $size, strlen($name), 0) . $name . $data;
        $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0, $crc, $size, $size,
                    strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $out .= $local; $offset += strlen($local);
    }
    $count = count($files);
    return $out . $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($cd), $offset, 0);
}

// 等服务器起来
$up = false;
for ($i = 0; $i < 100; $i++) {
    $c = new Client($base);
    [$st] = $c->call('me');
    if ($st > 0) { $up = true; break; }
    usleep(100000);
}
if (!$up) { fwrite(STDERR, "临时服务器起不来，日志：\n" . @file_get_contents("$tmp/server.log") . "\n"); exit(1); }

$admin = new Client($base);
$user  = new Client($base);
$anon  = new Client($base);

// ---------- 类型混淆矩阵（v1.9.46）：原始响应断言 ----------
// 服务器以 display_errors=1 启动（模拟生产误配置）；下面每条都断言原始响应
// 是纯 JSON 且无 Warning/Fatal/绝对路径，类型错误统一 400（CSRF 数组 403）。
$pureJson = function (string $raw) use ($tmp): bool {
    $t = trim($raw);
    if ($t === '' || $t[0] !== '{' || !is_array(json_decode($t, true))) return false;
    foreach (['Warning', 'Fatal error', 'Parse error', 'Deprecated', 'Notice',
              'Array to string conversion', '<br', $tmp, '/www/wwwroot/'] as $bad)
        if (str_contains($raw, $bad)) return false;
    return true;
};
$typeReject = function (Client $c, string $name, string $action, string $method = 'POST',
                        ?array $body = null, array $query = [], int $expect = 400) use ($pureJson): void {
    [$st, $r] = $c->call($action, $method, $body, $query);
    check($name, $st === $expect && $pureJson($c->lastRaw)
        && ($expect !== 400 || ($r['error'] ?? '') === '请求参数类型不正确'),
        "got $st raw=" . substr($c->lastRaw, 0, 160));
};
$typeRawReject = function (Client $c, string $name, string $path, string $method = 'GET',
                           ?string $content = null, array $headers = [], bool $csrf = true,
                           int $expect = 400) use ($pureJson): void {
    [$st, $r, $raw] = $c->rawRequest($path, $method, $content, $headers, $csrf);
    check($name, $st === $expect && $pureJson($raw)
        && ($expect !== 400 || ($r['error'] ?? '') === '请求参数类型不正确'),
        "got $st raw=" . substr($raw, 0, 160));
};

// 安装前先测 install 类型矩阵（装完后再测只会撞「已安装」短路，测不到校验）
echo "== 类型混淆矩阵 v1.9.46（安装/入口） ==\n";
$badCreds = [['admin'], ['a' => 1], 123456, true, null];
foreach ($badCreds as $i => $bad) {
    $typeReject($anon, "install username 类型错误#$i 400 纯 JSON", 'install', 'POST',
        ['username' => $bad, 'password' => 'admin-pass-1']);
    $typeReject($anon, "install password 类型错误#$i 400 纯 JSON", 'install', 'POST',
        ['username' => 'admin1', 'password' => $bad]);
}
$typeReject($anon, 'install site_name 数组 400 纯 JSON', 'install', 'POST',
    ['username' => 'admin1', 'password' => 'admin-pass-1', 'site_name' => ['x']]);
$typeReject($anon, 'install registration_open 数组 400 纯 JSON', 'install', 'POST',
    ['username' => 'admin1', 'password' => 'admin-pass-1', 'registration_open' => ['x']]);
$typeReject($anon, 'install registration_open 字符串 false 400 纯 JSON', 'install', 'POST',
    ['username' => 'admin1', 'password' => 'admin-pass-1', 'registration_open' => 'false']);
// 入口层：action 数组此前未捕获 fatal 泄露堆栈；非法 JSON/顶层标量/列表此前静默变空请求
$typeRawReject($anon, 'action[]=login 400 纯 JSON（不 fatal）', '/api.php?action[]=login');
$typeRawReject($anon, '非法 JSON 400 纯 JSON', '/api.php?action=login', 'POST',
    '{bad json', ['Content-Type: application/json']);
$typeRawReject($anon, '顶层标量 JSON 400 纯 JSON', '/api.php?action=login', 'POST',
    '123', ['Content-Type: application/json']);
$typeRawReject($anon, '顶层列表 JSON 400 纯 JSON', '/api.php?action=login', 'POST',
    '[1,2]', ['Content-Type: application/json']);
$typeRawReject($anon, '_csrf 数组字段 403 纯 JSON', '/api.php?action=login', 'POST',
    '_csrf[]=x', ['Content-Type: application/x-www-form-urlencoded'], false, 403);

// ---------- 1. 安装 / 登录 / 注册 ----------
echo "== 安装与登录 ==\n";
[$st, $r] = $anon->call('me');
check('未安装时 me 返回 installed=false', $st === 200 && ($r['installed'] ?? null) === false);
[$st, $r] = $anon->call('subjects');
check('未登录访问 subjects 返回 401', $st === 401, "got $st");
check('未登录响应带 unauthenticated 标记', ($r['unauthenticated'] ?? null) === true && ($r['error'] ?? '') === '未登录', json_encode($r, JSON_UNESCAPED_UNICODE));
[$st, $r] = $admin->call('install', 'POST',
    ['username' => 'admin1', 'password' => 'admin-pass-1', 'site_name' => '回归测试站', 'registration_open' => true]);
check('安装向导创建管理员', $st === 200 && ($r['user']['role'] ?? '') === 'admin', json_encode($r, JSON_UNESCAPED_UNICODE));
[$st] = (new Client($base))->call('install', 'POST', ['username' => 'admin2', 'password' => 'admin-pass-2']);
check('重复安装被拒 400', $st === 400, "got $st");
[$st, $r] = $admin->call('subjects');
$seed = $r['subjects'][0] ?? null;
check('种子科目存在且 10 题', $seed && (int)$seed['qcount'] === 10, json_encode($seed, JSON_UNESCAPED_UNICODE));
[$st, $r] = (new Client($base))->call('login', 'POST', ['username' => 'admin1', 'password' => 'wrong-pass']);
check('错误密码登录 401', $st === 401, "got $st");
check('登录失败不带 unauthenticated 标记', empty($r['unauthenticated']), json_encode($r, JSON_UNESCAPED_UNICODE));
[$st, $r] = $user->call('register', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
check('开放注册普通用户', $st === 200 && ($r['user']['role'] ?? '') === 'user');
[$st] = (new Client($base))->call('register', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
check('重复用户名注册被拒 400', $st === 400, "got $st");
[$st, $r] = $user->call('profile_update', 'POST', ['nickname' => '小周同学']);
check('昵称可保存并随 user 下发', $st === 200 && ($r['user']['nickname'] ?? '') === '小周同学');
[, $r] = $user->call('me');
check('me 返回昵称与空头像地址', ($r['user']['nickname'] ?? '') === '小周同学' && ($r['user']['avatar_url'] ?? null) === '');
[$st] = $user->call('profile_update', 'POST', ['nickname' => str_repeat('昵', 33)]);
check('昵称超过 32 字符被拒', $st === 400, "got $st");
[$st, $r] = $user->call('profile_update', 'POST', ['nickname' => '']);
check('昵称可清空退回用户名显示', $st === 200 && ($r['user']['nickname'] ?? null) === '');
[, $rUsers] = $admin->call('users');
$studentRow = null; foreach (($rUsers['users'] ?? []) as $row) if (($row['username'] ?? '') === 'student1') $studentRow = $row;
[$st] = $admin->call('users_update', 'POST', ['id' => (int)$studentRow['id'], 'role' => 'user', 'status' => 1, 'nickname' => '后台昵称']);
[, $r] = $user->call('me');
check('后台可修改用户昵称', $st === 200 && ($r['user']['nickname'] ?? '') === '后台昵称');
[$st] = $admin->call('admin_avatar_delete', 'POST', ['id' => (int)$studentRow['id']]);
check('后台可重置用户头像', $st === 200);
[$st] = $user->call('admin_avatar_delete', 'POST', ['id' => (int)$studentRow['id']]);
check('普通用户不能重置他人头像', $st === 403, "got $st");
$png1x1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
[$st] = $admin->upload('admin_avatar_upload', $png1x1, 'avatar.png', ['id' => (int)$studentRow['id']]);
[, $r] = $user->call('me');
check('后台可上传用户头像', $st === 200 && ($r['user']['avatar_url'] ?? '') !== '', "got $st");
[$st] = $user->upload('admin_avatar_upload', $png1x1, 'avatar.png', ['id' => (int)$studentRow['id']]);
check('普通用户不能上传他人头像', $st === 403, "got $st");
// GitHub 检测开关（v1.9.77）：关闭后不外联直接返回；普通用户无权检测/一键更新
[$st] = $admin->call('update_check_settings', 'POST', ['enabled' => false]);
[$st, $r] = $admin->call('update_check', 'POST', ['force' => true]);
check('关闭自动检测后不外联', $st === 200 && ($r['enabled'] ?? null) === false && !array_key_exists('error', $r) && !array_key_exists('check_error', $r));
[$st, $r] = $admin->call('update_from_github', 'POST', ['version' => '9.9.9', 'digest' => $installable['asset_digest']]);
check('关闭检测后禁止管理员一键安装', $st === 400 && str_contains((string)($r['error'] ?? ''), '自动检测更新已关闭'), "got $st");
[$st] = $user->call('update_check', 'POST', []);
check('普通用户不能检测更新', $st === 403, "got $st");
[$st] = $user->call('update_from_github', 'POST', []);
check('普通用户不能一键更新', $st === 403, "got $st");
$admin->call('update_check_settings', 'POST', ['enabled' => true, 'dismissed_version' => '9.9.9']);

// 考试场次（v1.9.78）：建场次/发布/时间窗/一人一次/after_end 成绩隐藏/管理员名单
[, $r] = $admin->call('questions', 'GET', null, ['subject_id' => (int)$seed['id']]);
$seedQids = array_slice(array_column($r['questions'] ?? [], 'id'), 0, 2);
[, $r] = $admin->call('papers', 'POST', ['name' => '场次回归试卷', 'duration_min' => 30,
    'items' => array_map(fn($id) => ['question_id' => (int)$id, 'score' => 5], $seedQids)]);
$sessionPaperId = (int)($r['id'] ?? 0);
check('场次回归试卷创建', $sessionPaperId > 0);
[$st] = $user->call('exam_sessions', 'POST', ['op' => 'create', 'name' => '越权场次', 'paper_id' => $sessionPaperId,
    'starts_at' => time() - 60, 'ends_at' => time() + 3600, 'duration_min' => 30]);
check('普通用户不能建场次', $st === 403, "got $st");
[, $r] = $admin->call('exam_sessions', 'POST', ['op' => 'create', 'name' => '未开始场次', 'paper_id' => $sessionPaperId,
    'starts_at' => time() + 3600, 'ends_at' => time() + 7200, 'duration_min' => 30, 'result_mode' => 'immediate']);
$futureSessionId = (int)($r['id'] ?? 0);
$admin->call('exam_sessions', 'POST', ['op' => 'publish', 'id' => $futureSessionId]);
[$st] = $user->call('exam_session_start', 'POST', ['session_id' => $futureSessionId]);
check('未开始场次拒绝进入', $st === 400, "got $st");
[, $r] = $admin->call('exam_sessions', 'POST', ['op' => 'create', 'name' => '进行中场次', 'paper_id' => $sessionPaperId,
    'starts_at' => time() - 60, 'ends_at' => time() + 3600, 'duration_min' => 30, 'result_mode' => 'after_end']);
$liveSessionId = (int)($r['id'] ?? 0);
[$st] = $user->call('exam_session_start', 'POST', ['session_id' => $liveSessionId]);
check('草稿场次拒绝进入', $st === 400, "got $st");
$admin->call('exam_sessions', 'POST', ['op' => 'publish', 'id' => $liveSessionId]);
[$st, $r] = $user->call('exam_session_start', 'POST', ['session_id' => $liveSessionId]);
$sessionAttemptId = (int)($r['attempt']['id'] ?? 0);
check('场次进入成功', $st === 200 && $sessionAttemptId > 0, "got $st");
[$st, $r] = $user->call('exam_session_start', 'POST', ['session_id' => $liveSessionId]);
check('重复进入恢复同一作答', $st === 200 && (int)($r['attempt']['id'] ?? 0) === $sessionAttemptId && !empty($r['resumed']));
[, $r] = $user->call('exam_submit', 'POST', ['attempt_id' => $sessionAttemptId]);
check('after_end 交卷成绩隐藏', !empty($r['attempt']['result_hidden']) && (float)($r['attempt']['earned_score'] ?? -1) === 0.0
    && !isset($r['attempt']['questions'][0]['answer']));
[$st] = $user->call('exam_session_start', 'POST', ['session_id' => $liveSessionId]);
check('交卷后拒绝再进', $st === 400, "got $st");
[, $r] = $user->call('exam_sessions');
$liveRow = null; foreach (($r['sessions'] ?? []) as $row) if ((int)$row['id'] === $liveSessionId) $liveRow = $row;
check('after_end 列表成绩不可见', $liveRow && ($liveRow['my_score'] ?? null) === null && !empty($liveRow['result_hidden']));
[, $r] = $admin->call('exam_session_results', 'GET', null, ['id' => $liveSessionId]);
check('管理员成绩名单可见', ($r['stats']['submitted_count'] ?? 0) === 1
    && ($r['results'][0]['username'] ?? '') === 'student1');
[$st] = $user->call('exam_session_results', 'GET', null, ['id' => $liveSessionId]);
check('普通用户不能看成绩名单', $st === 403, "got $st");
[$st] = $user->call('practice_record_delete', 'POST', ['attempt_id' => $sessionAttemptId]);
check('正式场次记录不能删除', $st === 403, "got $st");
[$st] = $user->call('exam_start_paper', 'POST', ['paper_id' => $sessionPaperId]);
check('正式试卷不能模拟练习', $st === 403, "got $st");
[, $r] = $user->call('papers');
check('正式试卷不在固定试卷列表', !in_array($sessionPaperId, array_map(fn($p) => (int)$p['id'], $r['papers'] ?? []), true));
[, $r] = $user->call('exam_sessions');
check('场次列表不下发试卷快照', !isset($r['sessions'][0]['paper_snapshot']));
[, $r] = $user->call('stats');
check('每日统计保留普通练习', is_array($r['daily'] ?? null));
// 场次内组卷（v1.9.80）：session_only 试卷不进列表、不能模拟练习
[, $r] = $admin->call('papers', 'POST', ['name' => '场次内组卷', 'duration_min' => 30, 'session_only' => true,
    'items' => array_map(fn($id) => ['question_id' => (int)$id, 'score' => 5], $seedQids)]);
$sessionOnlyPaperId = (int)($r['id'] ?? 0);
check('场次内组卷建卷', $sessionOnlyPaperId > 0);
[, $r] = $admin->call('papers');
check('session_only 不在管理员试卷列表', !in_array($sessionOnlyPaperId, array_map(fn($p) => (int)$p['id'], $r['papers'] ?? []), true));
[, $r] = $admin->call('papers', 'GET', null, ['include_session_only' => 1]);
check('管理员带参数可见 session_only', in_array($sessionOnlyPaperId, array_map(fn($p) => (int)$p['id'], $r['papers'] ?? []), true));
[$st] = $admin->call('exam_start_paper', 'POST', ['paper_id' => $sessionOnlyPaperId]);
check('session_only 不能模拟练习', $st === 403, "got $st");

// 退出登录（v1.9.47）：正常 {}、JSON null、BOM 前缀均可退出；标量/列表仍 400 且不退出
$logoutClient = new Client($base);
$logoutClient->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
[$st, $r, $raw] = $logoutClient->rawRequest('/api.php?action=logout', 'POST', 'true', ['Content-Type: application/json']);
check('logout 顶层标量仍 400 纯 JSON', $st === 400 && $pureJson($raw)
    && ($r['error'] ?? '') === '请求参数类型不正确', "got $st raw=" . substr($raw, 0, 160));
[$st, $r, $raw] = $logoutClient->rawRequest('/api.php?action=logout', 'POST', '[1]', ['Content-Type: application/json']);
check('logout 顶层列表仍 400 纯 JSON', $st === 400 && $pureJson($raw)
    && ($r['error'] ?? '') === '请求参数类型不正确', "got $st raw=" . substr($raw, 0, 160));
[, $r] = $logoutClient->call('me');
check('logout 类型错误后仍保持登录', ($r['user']['username'] ?? '') === 'student1');
[$st, $r, $raw] = $logoutClient->rawRequest('/api.php?action=logout', 'POST', 'null', ['Content-Type: application/json']);
check('logout JSON null 按空请求退出', $st === 200 && $pureJson($raw) && ($r['ok'] ?? null) === true,
    "got $st raw=" . substr($raw, 0, 160));
[, $r] = $logoutClient->call('me');
check('logout null 后 me 未登录', empty($r['user']));
$logoutClient = new Client($base); // 退出已销毁会话，换新客户端取新 CSRF（前端靠整页刷新）
$logoutClient->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
[$st, $r, $raw] = $logoutClient->rawRequest('/api.php?action=logout', 'POST', "\xEF\xBB\xBF{}", ['Content-Type: application/json']);
check('logout BOM 前缀 {} 退出', $st === 200 && $pureJson($raw) && ($r['ok'] ?? null) === true,
    "got $st raw=" . substr($raw, 0, 160));
$logoutClient = new Client($base);
$logoutClient->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
[$st, $r, $raw] = $logoutClient->rawRequest('/api.php?action=logout', 'POST', '{}', ['Content-Type: application/json']);
check('logout 正常 {} 退出', $st === 200 && ($r['ok'] ?? null) === true, "got $st");
[, $r] = $logoutClient->call('me');
check('logout 后 me 未登录', empty($r['user']));

// ---------- 2. 题库搭建（共享 + 未共享） ----------
echo "== 题库与权限隔离 ==\n";
$mkSubject = function (string $name, bool $shared) use ($admin): int {
    [, $r] = $admin->call('subjects', 'POST', ['name' => $name, 'is_shared' => $shared]);
    return (int)($r['id'] ?? 0);
};
$sharedId = $mkSubject('回归共享科目', true);
$hiddenId = $mkSubject('回归未共享科目', false);
check('管理员建共享/未共享科目', $sharedId > 0 && $hiddenId > 0);
$mkQ = function (int $sid, string $type, string $content, array $options, array $answer) use ($admin): int {
    [, $r] = $admin->call('questions', 'POST', [
        'subject_id' => $sid, 'type' => $type, 'content' => $content,
        'options' => $options, 'answer' => $answer, 'explanation' => '解析：' . $content, 'difficulty' => 2,
    ]);
    return (int)($r['id'] ?? 0);
};
$opts = [['id' => 'A', 'text' => '甲'], ['id' => 'B', 'text' => '乙'], ['id' => 'C', 'text' => '丙'], ['id' => 'D', 'text' => '丁']];
$q1 = $mkQ($sharedId, 'single', '回归单选一：正确答案是甲', $opts, ['A']);
$q2 = $mkQ($sharedId, 'multiple', '回归多选一：正确答案是甲和丙', $opts, ['A', 'C']);
$q3 = $mkQ($sharedId, 'boolean', '回归判断一：这句话是对的', [], ['true']);
$q4 = $mkQ($sharedId, 'single', '回归单选二：正确答案是乙', $opts, ['B']);
$qHidden = $mkQ($hiddenId, 'single', '回归未共享题：普通用户看不到', $opts, ['A']);
check('管理员建题（单选/多选/判断/未共享）', $q1 && $q2 && $q3 && $q4 && $qHidden);

// 新增单题独立界面后端 action（v1.9.32）：单选/多选/判断、答案字母归一、id 忽略、权限
$newSid = $mkSubject('回归新增科目', true);
[, $r] = $admin->call('chapters', 'POST', ['subject_id' => $newSid, 'name' => '回归新增章节']);
$newCid = (int)($r['id'] ?? 0);
[, $r] = $admin->call('question_create', 'POST', ['id' => $q1, 'subject_id' => $newSid, 'chapter_id' => $newCid,
    'type' => 'single', 'content' => '新增单选：答案乙', 'options' => $opts, 'answer' => ['b'], 'difficulty' => 3]);
$nq1 = (int)($r['id'] ?? 0);
[, $r] = $admin->call('question_create', 'POST', ['subject_id' => $newSid,
    'type' => 'multiple', 'content' => '新增多选：答案甲丙', 'options' => $opts, 'answer' => ['A', 'C'], 'difficulty' => 2]);
$nq2 = (int)($r['id'] ?? 0);
[, $r] = $admin->call('question_create', 'POST', ['subject_id' => $newSid,
    'type' => 'boolean', 'content' => '新增判断：这句话是错的', 'options' => [], 'answer' => ['错误'], 'difficulty' => 1]);
$nq3 = (int)($r['id'] ?? 0);
[, $r] = $admin->call('questions', 'GET', null, ['subject_id' => $newSid]);
$nqs = [];
foreach ($r['questions'] ?? [] as $row) $nqs[(int)$row['id']] = $row;
check('question_create 新增单选/多选/判断（答案归一/判断别名/章节归属）',
    $nq1 && $nq2 && $nq3 && $nq1 !== $q1
    && ($nqs[$nq1]['answer'] ?? null) === ['B'] && (int)($nqs[$nq1]['chapter_id'] ?? 0) === $newCid
    && ($nqs[$nq2]['answer'] ?? null) === ['A', 'C']
    && ($nqs[$nq3]['answer'] ?? null) === ['false'] && count($nqs[$nq3]['options'] ?? []) === 2);
[, $r] = $admin->call('questions', 'GET', null, ['subject_id' => $sharedId, 'keyword' => '回归单选一']);
check('question_create 传 id 不误改已有题', ($r['questions'][0]['content'] ?? '') === '回归单选一：正确答案是甲');
[$st] = $admin->call('question_create', 'POST', ['subject_id' => $newSid, 'type' => 'single',
    'content' => '新增答案越界', 'options' => $opts, 'answer' => ['Z']]);
check('question_create 答案不在选项中 400', $st === 400, "got $st");
[$st] = $admin->call('question_create', 'GET');
check('question_create 仅 POST 405', $st === 405, "got $st");

[, $r] = $user->call('subjects');
$names = array_column($r['subjects'] ?? [], 'name');
check('普通用户看得到共享科目', in_array('回归共享科目', $names, true));
check('普通用户看不到未共享科目', !in_array('回归未共享科目', $names, true));
[, $r] = $user->call('questions', 'GET', null, ['subject_id' => $hiddenId]);
check('普通用户查未共享题库为空', (int)($r['total'] ?? -1) === 0);
[, $r] = $user->call('questions', 'GET', null, ['subject_id' => $sharedId]);
check('普通用户可读共享题库含答案', (int)($r['total'] ?? 0) === 4
    && isset($r['questions'][0]['answer']));
[, $r] = $user->call('search', 'GET', null, ['keyword' => '未共享题']);
check('普通用户搜索不到未共享题', (int)($r['total'] ?? -1) === 0);
[$st] = $user->call('subjects', 'POST', ['name' => '普通用户建的科目']);
check('普通用户建科目 403', $st === 403, "got $st");
[$st] = $user->call('question_create', 'POST', ['subject_id' => $newSid, 'type' => 'single',
    'content' => '普通用户新增题', 'options' => $opts, 'answer' => ['A']]);
check('普通用户新增试题 403', $st === 403, "got $st");
[$st] = $user->call('settings', 'POST', ['site_name' => '被改掉']);
check('普通用户改站点设置 403', $st === 403, "got $st");
[$st] = $user->call('import_bank_preview', 'POST', []);
check('普通用户导入题库预览 403', $st === 403, "got $st");
[$st] = $user->call('import_template');
check('普通用户下载题库模板 403', $st === 403, "got $st");
[$st] = $admin->call('import_preview', 'POST', ['format' => 'text', 'content' => 'x']);
check('文本导入入口已去除（import_preview 404）', $st === 404, "got $st");
[$st] = $user->call('users');
check('普通用户看用户列表 403', $st === 403, "got $st");
[$st] = $user->call('favorite', 'POST', ['question_id' => $qHidden]);
check('普通用户收藏未共享题 403', $st === 403, "got $st");
[, $r] = $admin->call('subjects');
check('管理员看得到未共享科目', in_array('回归未共享科目', array_column($r['subjects'] ?? [], 'name'), true));

// ---------- 3. 练习续做查重 ----------
echo "== 练习续做与判分 ==\n";
[, $r] = $user->call('practice_start', 'POST',
    ['mode' => 'sequential', 'subject_id' => $sharedId, 'shuffle_options' => false]);
$attempt1 = $r['attempt'] ?? [];
check('顺序练习开场 4 题', (int)($attempt1['total_count'] ?? 0) === 4 && empty($r['resumed']));
$aqs = $attempt1['questions'] ?? [];
// 答对第一题（按题干找单选一，答案 A）
$firstAq = null;
foreach ($aqs as $aq) if (str_contains($aq['content'], '单选一')) $firstAq = $aq;
[, $r] = $user->call('practice_answer', 'POST',
    ['attempt_question_id' => $firstAq['id'], 'selected' => ['A']]);
check('练习答对判分 correct', ($r['correct'] ?? null) === true);
// 首次提交锁定：改答案重交应返回已有结果
[, $r] = $user->call('practice_answer', 'POST',
    ['attempt_question_id' => $firstAq['id'], 'selected' => ['B']]);
check('练习已判题锁定不改写', ($r['correct'] ?? null) === true && !empty($r['already']));
// 同范围再次开始：应续同一场，不新建
[, $r] = $user->call('practice_start', 'POST',
    ['mode' => 'sequential', 'subject_id' => $sharedId, 'shuffle_options' => false]);
check('同范围顺序练习续做同一场', !empty($r['resumed'])
    && (int)($r['attempt']['id'] ?? 0) === (int)$attempt1['id']
    && (int)($r['attempt']['answered_count'] ?? 0) === 1);
check('续做定位到第一道未答题', (int)($r['start_index'] ?? -1) >= 1);
[, $r] = $user->call('practice_scope_check', 'POST',
    ['mode' => 'sequential', 'subject_id' => $sharedId]);
check('scope_check 报告可续做', !empty($r['resumable']));
// 随机模式每次新建
[, $ra] = $user->call('practice_start', 'POST', ['mode' => 'random', 'subject_id' => $sharedId, 'limit' => 2]);
[, $rb] = $user->call('practice_start', 'POST', ['mode' => 'random', 'subject_id' => $sharedId, 'limit' => 2]);
check('随机练习每次新建场次', (int)($ra['attempt']['id'] ?? 0) !== (int)($rb['attempt']['id'] ?? 0)
    && empty($rb['resumed']));
// force_new 重新开始：新场次，旧场次进记录
[, $r] = $user->call('practice_start', 'POST',
    ['mode' => 'sequential', 'subject_id' => $sharedId, 'shuffle_options' => false, 'force_new' => true]);
$seqAttemptId = (int)($r['attempt']['id'] ?? 0);
check('重新开始新建场次', empty($r['resumed']) && $seqAttemptId !== (int)$attempt1['id']);
[, $r] = $user->call('practice_records');
$recordIds = array_map(fn($x) => (int)$x['id'], $r['records'] ?? $r['items'] ?? []);
check('旧场次已进学习记录', in_array((int)$attempt1['id'], $recordIds, true),
    json_encode(array_keys($r), JSON_UNESCAPED_UNICODE));
// 普通用户练未共享科目：无题可练
[$st] = $user->call('practice_start', 'POST', ['mode' => 'sequential', 'subject_id' => $hiddenId]);
check('普通用户练未共享科目被拒', $st === 400, "got $st");

// ---------- 4. 考试保存版本号 + 交卷判分 ----------
echo "== 考试保存与交卷 ==\n";
[, $r] = $user->call('exam_start', 'POST', [
    'subject_id' => $sharedId, 'single_count' => 2, 'multiple_count' => 1, 'boolean_count' => 1,
    'single_score' => 2, 'multiple_score' => 4, 'boolean_score' => 1,
    'duration_min' => 30, 'shuffle_options' => false,
]);
$exam = $r['attempt'] ?? [];
check('模拟考试开考 4 题满分 9', (int)($exam['total_count'] ?? 0) === 4
    && abs((float)($exam['total_score'] ?? 0) - 9.0) < 0.001,
    json_encode($exam['total_score'] ?? null));
$answerOf = ['单选一' => ['A'], '单选二' => ['B'], '多选一' => ['A', 'C'], '判断一' => ['true']];
$examAqs = $exam['questions'] ?? [];
$target = null;
foreach ($examAqs as $aq) if (str_contains($aq['content'], '单选一')) $target = $aq;
// 先以 version=2 保存正确答案，再用旧 version=1 保存错误答案：旧版本不得覆盖
[, $r] = $user->call('exam_save', 'POST',
    ['attempt_question_id' => $target['id'], 'selected' => ['A'], 'save_version' => 2]);
check('考试保存 v2 成功', !empty($r['ok']) && empty($r['ignored']));
[, $r] = $user->call('exam_save', 'POST',
    ['attempt_question_id' => $target['id'], 'selected' => ['B'], 'save_version' => 1]);
check('旧版本号保存被忽略且回服务器答案', !empty($r['ignored'])
    && ($r['selected'] ?? null) === ['A'] && (int)($r['save_version'] ?? 0) === 2);
// 无版本号也不能覆盖已版本化保存
[, $r] = $user->call('exam_save', 'POST',
    ['attempt_question_id' => $target['id'], 'selected' => ['B']]);
check('无版本号保存不覆盖已版本化答案', !empty($r['ignored']) && ($r['selected'] ?? null) === ['A']);
// 其余题：多选少选（只选 A，严格策略 0 分）、单选二答对、判断答错
foreach ($examAqs as $aq) {
    if ((int)$aq['id'] === (int)$target['id']) continue;
    $sel = str_contains($aq['content'], '多选一') ? ['A']
         : (str_contains($aq['content'], '单选二') ? ['B'] : ['false']);
    $user->call('exam_save', 'POST',
        ['attempt_question_id' => $aq['id'], 'selected' => $sel, 'save_version' => 1]);
}
[, $r] = $user->call('exam_submit', 'POST', ['attempt_id' => $exam['id']]);
$done = $r['attempt'] ?? [];
// 单选一 2 分 + 单选二 2 分 + 多选少选严格 0 分 + 判断错 0 分 = 4 分，答对 2 题
check('交卷判分得分 4/9 答对 2 题', abs((float)($done['earned_score'] ?? -1) - 4.0) < 0.001
    && (int)($done['correct_count'] ?? -1) === 2,
    'earned=' . json_encode($done['earned_score'] ?? null) . ' correct=' . json_encode($done['correct_count'] ?? null));
[, $r] = $user->call('exam_submit', 'POST', ['attempt_id' => $exam['id']]);
check('重复交卷幂等不重复结算', abs((float)($r['attempt']['earned_score'] ?? -1) - 4.0) < 0.001);
[$st] = $user->call('exam_save', 'POST',
    ['attempt_question_id' => $target['id'], 'selected' => ['B'], 'save_version' => 99]);
check('交卷后保存被拒', $st === 400, "got $st");
// 错题本应收录判断题（答错），多选少选也算错
[, $r] = $user->call('wrong_list');
check('错题本收录答错题', (int)($r['total'] ?? 0) >= 2, 'total=' . json_encode($r['total'] ?? null));
// 学习记录合并（v1.9.12）：考试场次进同一列表带 kind/得分，删考试记录不影响错题统计
$wrongBefore = (int)($r['total'] ?? 0);
[, $r] = $user->call('practice_records');
$merged = $r['items'] ?? [];
$examRec = null; $practiceRec = null;
foreach ($merged as $x) {
    if ((int)$x['id'] === (int)$exam['id']) $examRec = $x;
    if (($x['kind'] ?? '') === 'practice') $practiceRec = $x;
}
check('学习记录合并含考试场次与得分', $examRec && ($examRec['kind'] ?? '') === 'exam'
    && abs((float)($examRec['earned_score'] ?? -1) - 4.0) < 0.001
    && abs((float)($examRec['total_score'] ?? -1) - 9.0) < 0.001
    && array_key_exists('paper_name', $examRec), json_encode($examRec, JSON_UNESCAPED_UNICODE));
check('学习记录合并含练习场次', $practiceRec !== null);
[$st] = $user->call('practice_record_delete', 'POST', ['attempt_id' => $exam['id']]);
check('删除考试记录成功', $st === 200, "got $st");
[, $r] = $user->call('practice_records');
check('删后学习记录无该考试场次', !in_array((int)$exam['id'],
    array_map(fn($x) => (int)$x['id'], $r['items'] ?? []), true));
[, $r] = $user->call('wrong_list');
check('删考试记录不影响错题统计', (int)($r['total'] ?? -1) === $wrongBefore,
    'before=' . $wrongBefore . ' after=' . json_encode($r['total'] ?? null));


// ---------- 4.5 统一练习配置多选（v1.9.13） ----------
echo "== 统一练习配置 ==\n";
$shared2Id = $mkSubject('回归共享科目二', true);
$mkChapter = function (int $sid, string $name) use ($admin): int {
    [, $r] = $admin->call('chapters', 'POST', ['subject_id' => $sid, 'name' => $name]);
    return (int)($r['id'] ?? 0);
};
$chapA = $mkChapter($sharedId, '回归章节甲');
$chapB = $mkChapter($shared2Id, '回归章节乙');
$chapC = $mkChapter($sharedId, '回归章节丙');
$mkQc = function (int $sid, int $cid, string $type, string $content, array $answer) use ($admin, $opts): int {
    [, $r] = $admin->call('questions', 'POST', [
        'subject_id' => $sid, 'chapter_id' => $cid, 'type' => $type, 'content' => $content,
        'options' => $type === 'boolean' ? [] : $opts, 'answer' => $answer,
        'explanation' => '解析：' . $content, 'difficulty' => 2,
    ]);
    return (int)($r['id'] ?? 0);
};
$q5 = $mkQc($shared2Id, $chapB, 'single', '回归科目二单选：正确答案是甲', ['A']);
$q6 = $mkQc($sharedId, $chapA, 'single', '回归章节甲单选：正确答案是甲', ['A']);
$q7 = $mkQc($sharedId, $chapC, 'boolean', '回归章节丙判断：这句话是对的', ['true']);
check('统一配置造数据（第二科目/章节/题）', $shared2Id && $chapA && $chapB && $chapC && $q5 && $q6 && $q7);
// 收藏 q1（答对）与 q3（答错）：错题={多选一,判断一}，收藏={单选一,判断一}，并集去重=3
$user->call('favorite', 'POST', ['question_id' => $q1]);
$user->call('favorite', 'POST', ['question_id' => $q3]);
$uni = fn(array $over = []): array => array_merge(['mode' => 'unified', 'subject_ids' => [$sharedId],
    'chapters_by_subject' => [], 'types' => [], 'sources' => ['all'],
    'sort' => 'sequential', 'memorize' => false, 'limit' => 0, 'shuffle_options' => false], $over);
[, $r] = $user->call('practice_preview', 'POST', $uni(['subject_ids' => [$sharedId, $shared2Id],
    'types' => ['single', 'boolean']]));
check('多科目多题型预览计数', (int)($r['total_count'] ?? -1) === 6 && (int)($r['practice_count'] ?? -1) === 6,
    json_encode($r, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_preview', 'POST', $uni(['subject_ids' => [$sharedId, $shared2Id],
    'chapters_by_subject' => [$sharedId => [$chapA]]]));
check('章节按科目限定（未选章节科目取全部）', (int)($r['total_count'] ?? -1) === 2,
    json_encode($r, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_preview', 'POST', $uni(['subject_ids' => [$sharedId, $shared2Id],
    'chapters_by_subject' => [$sharedId => [$chapA]], 'types' => ['boolean']]));
check('跨维度交集（章节甲单选 ∩ 判断 = 0）', (int)($r['total_count'] ?? -1) === 0);
[$st] = $user->call('practice_preview', 'POST', $uni(['chapters_by_subject' => [$sharedId => [$chapB]]]));
check('章节不属于所选科目被拒', $st === 400, "got $st");
[, $r] = $user->call('practice_preview', 'POST', $uni(['sources' => ['all', 'wrong']]));
check('全部题目与其他来源互斥', (int)($r['total_count'] ?? -1) === 6,
    json_encode($r, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_preview', 'POST', $uni(['sources' => ['wrong', 'favorites']]));
check('错题收藏并集去重预览 3 题', (int)($r['total_count'] ?? -1) === 3,
    json_encode($r, JSON_UNESCAPED_UNICODE));
// 来源计数（v1.9.14）：与逐个单来源预览一致，其余维度保持当前配置
[, $r] = $user->call('practice_preview', 'POST', $uni());
$sc = $r['source_counts'] ?? [];
$scOk = (int)($sc['all'] ?? -1) === (int)($r['total_count'] ?? -2)
    && (int)($sc['wrong'] ?? -1) === 2 && (int)($sc['favorites'] ?? -1) === 2;
foreach (['wrong', 'favorites', 'unseen'] as $src) {
    [, $one] = $user->call('practice_preview', 'POST', $uni(['sources' => [$src]]));
    $scOk = $scOk && (int)($sc[$src] ?? -1) === (int)($one['total_count'] ?? -2);
}
check('来源计数与单来源预览一致', $scOk, json_encode($sc, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_preview', 'POST', $uni(['types' => ['boolean']]));
check('来源计数随题型维度联动', (int)($r['source_counts']['wrong'] ?? -1) === 1
    && (int)($r['source_counts']['all'] ?? -1) === (int)($r['total_count'] ?? -2),
    json_encode($r['source_counts'] ?? null, JSON_UNESCAPED_UNICODE));
// 章节题数联动（v1.9.18）：随来源/题型筛选变化，且不含章节选择本身
[, $r] = $user->call('practice_preview', 'POST', $uni(['sources' => ['unseen']]));
$cc = $r['chapter_counts'] ?? [];
check('章节题数随来源联动（未做题章节甲/丙各 1）', (int)($cc[$chapA] ?? -1) === 1
    && (int)($cc[$chapC] ?? -1) === 1, json_encode($cc, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_preview', 'POST', $uni(['types' => ['boolean']]));
$cc = $r['chapter_counts'] ?? [];
check('章节题数随题型联动（判断仅章节丙 1、章节甲 0）', (int)($cc[$chapC] ?? -1) === 1
    && (int)($cc[$chapA] ?? 0) === 0, json_encode($cc, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_preview', 'POST', $uni(['types' => ['boolean'],
    'chapters_by_subject' => [$sharedId => [$chapA]]]));
$cc = $r['chapter_counts'] ?? [];
check('章节题数不含章节选择本身（已选甲时丙仍显示）', (int)($r['total_count'] ?? -1) === 0
    && (int)($cc[$chapC] ?? -1) === 1, json_encode($cc, JSON_UNESCAPED_UNICODE));
// 按题型数量（v1.9.15）：逐题型限量、不足取全部、预览与开场一致、范围键区分数量
$tcCfg = $uni(['types' => ['single', 'multiple', 'boolean'],
    'type_counts' => ['single' => 1, 'multiple' => 1, 'boolean' => 1]]);
[, $pv] = $user->call('practice_preview', 'POST', $tcCfg);
check('按题型数量预览本次 3 题共 6 题', (int)($pv['practice_count'] ?? -1) === 3
    && (int)($pv['total_count'] ?? -1) === 6, json_encode($pv, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_start', 'POST', array_merge($tcCfg, ['force_new' => true]));
$tcTypes = array_count_values(array_column($r['attempt']['questions'] ?? [], 'type'));
$tcAttemptId = (int)($r['attempt']['id'] ?? 0);
check('按题型数量开场构成各 1 题且与预览一致', $tcAttemptId > 0
    && (int)($r['attempt']['total_count'] ?? 0) === (int)($pv['practice_count'] ?? -1)
    && ($tcTypes['single'] ?? 0) === 1 && ($tcTypes['multiple'] ?? 0) === 1
    && ($tcTypes['boolean'] ?? 0) === 1, json_encode($tcTypes, JSON_UNESCAPED_UNICODE));
[, $pv] = $user->call('practice_preview', 'POST', $uni(['types' => ['single', 'multiple', 'boolean'],
    'type_counts' => ['single' => 99, 'multiple' => 99, 'boolean' => 99]]));
check('按题型数量不足取全部可用', (int)($pv['practice_count'] ?? -1) === 6
    && (int)($pv['total_count'] ?? -1) === 6, json_encode($pv, JSON_UNESCAPED_UNICODE));
$tcCfg2 = $uni(['types' => ['single', 'multiple', 'boolean'],
    'type_counts' => ['single' => 2, 'multiple' => 1, 'boolean' => 1]]);
[, $r] = $user->call('practice_start', 'POST', $tcCfg2);
$tcAttempt2Id = (int)($r['attempt']['id'] ?? 0);
check('范围键区分按题型数量新建场次', empty($r['resumed']) && $tcAttempt2Id > 0
    && $tcAttempt2Id !== $tcAttemptId && (int)($r['attempt']['total_count'] ?? 0) === 4);
[, $r] = $user->call('practice_start', 'POST', $tcCfg2);
check('相同按题型数量续同一场', !empty($r['resumed'])
    && (int)($r['attempt']['id'] ?? 0) === $tcAttempt2Id);
// 范围键规范化：科目/来源顺序不同，语义相同应续同一场
[, $r] = $user->call('practice_start', 'POST', $uni(['subject_ids' => [$shared2Id, $sharedId],
    'sources' => ['favorites', 'wrong'], 'request_id' => 'reg-uni-1']));
$uniAttemptId = (int)($r['attempt']['id'] ?? 0);
check('统一配置开场错题收藏并集 3 题', $uniAttemptId > 0
    && (int)($r['attempt']['total_count'] ?? 0) === 3 && ($r['attempt']['mode'] ?? '') === 'unified'
    && !empty($r['attempt']['title']));
[, $r] = $user->call('practice_start', 'POST', $uni(['subject_ids' => [$sharedId, $shared2Id],
    'sources' => ['wrong', 'favorites'], 'request_id' => 'reg-uni-2']));
check('规范化范围键相同续同一场', !empty($r['resumed'])
    && (int)($r['attempt']['id'] ?? 0) === $uniAttemptId);
// 预览与开场一致 + 多科顺序分组
$combo = $uni(['subject_ids' => [$sharedId, $shared2Id],
    'chapters_by_subject' => [$sharedId => [$chapA]], 'types' => ['single']]);
[, $pv] = $user->call('practice_preview', 'POST', $combo);
[, $r] = $user->call('practice_start', 'POST', array_merge($combo, ['force_new' => true]));
$comboContents = array_column($r['attempt']['questions'] ?? [], 'content');
check('预览与开场题数一致且按科目分组顺序', (int)($pv['practice_count'] ?? -1) === 2
    && (int)($r['attempt']['total_count'] ?? 0) === 2
    && str_contains($comboContents[0] ?? '', '章节甲')
    && str_contains($comboContents[1] ?? '', '科目二'),
    json_encode($comboContents, JSON_UNESCAPED_UNICODE));
// 旧场次兼容：统一默认配置应查重到旧顺序练习场次，force_new 同时结束旧场
[, $r] = $user->call('practice_preview', 'POST', $uni());
check('统一配置查重命中旧顺序场次', (int)($r['resumable']['attempt']['id'] ?? 0) === $seqAttemptId,
    json_encode($r['resumable'] ?? null, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('practice_start', 'POST', array_merge($uni(), ['force_new' => true]));
check('统一配置重新开始新建场次', empty($r['resumed'])
    && (int)($r['attempt']['id'] ?? 0) !== $seqAttemptId
    && (int)($r['attempt']['total_count'] ?? 0) === 6);
[, $r] = $user->call('practice_records');
$oldSeq = null;
foreach ($r['items'] ?? [] as $x) if ((int)$x['id'] === $seqAttemptId) $oldSeq = $x;
check('重新开始后旧场次已结束进记录', $oldSeq && ($oldSeq['status'] ?? '') === 'submitted');
// 智能排序保留 + request_id 防重复提交
[, $ra] = $user->call('practice_start', 'POST', $uni(['sources' => ['wrong'],
    'sort' => 'smart', 'limit' => 2, 'request_id' => 'reg-smart-1']));
[, $rb] = $user->call('practice_start', 'POST', $uni(['sources' => ['wrong'],
    'sort' => 'smart', 'limit' => 2, 'request_id' => 'reg-smart-1']));
check('智能练习开场且同 request_id 不重复建场', (int)($ra['attempt']['total_count'] ?? 0) === 2
    && (int)($rb['attempt']['id'] ?? 0) === (int)($ra['attempt']['id'] ?? 0) && !empty($rb['resumed']));
[, $rc] = $user->call('practice_start', 'POST', $uni(['sources' => ['wrong'],
    'sort' => 'smart', 'limit' => 2, 'request_id' => 'reg-smart-2']));
check('智能练习新 request_id 每次新建', (int)($rc['attempt']['id'] ?? 0) !== (int)($ra['attempt']['id'] ?? 0));
// 未做题 + 顺序续做
[, $ra] = $user->call('practice_start', 'POST', $uni(['subject_ids' => [$shared2Id],
    'sources' => ['unseen']]));
[, $rb] = $user->call('practice_start', 'POST', $uni(['subject_ids' => [$shared2Id],
    'sources' => ['unseen']]));
check('未做题顺序练习续做同一场', (int)($ra['attempt']['total_count'] ?? 0) === 1
    && !empty($rb['resumed']) && (int)($rb['attempt']['id'] ?? 0) === (int)($ra['attempt']['id'] ?? 0));
// 背题开关：config flag 下发答案
[, $r] = $user->call('practice_start', 'POST', $uni(['memorize' => true, 'limit' => 2,
    'force_new' => true]));
check('背题开关下发参考答案', !empty($r['attempt']['memorize'])
    && isset($r['attempt']['questions'][0]['answer']));
// 权限：未共享科目预览 0 题、开场被拒
[, $r] = $user->call('practice_preview', 'POST', $uni(['subject_ids' => [$hiddenId]]));
check('未共享科目预览 0 题', (int)($r['total_count'] ?? -1) === 0);
[$st] = $user->call('practice_start', 'POST', $uni(['subject_ids' => [$hiddenId]]));
check('未共享科目开场被拒', $st === 400, "got $st");

// ---------- 5. 导入重复处理（文件导入，v1.9.29 起无文本导入） ----------
echo "== 导入重复处理 ==\n";
$csv = "科目,章节,题型,题干,选项A,选项B,选项C,选项D,答案,解析,难度\n"
     . "回归共享科目,,单选,回归导入题一：答案是甲,甲,乙,丙,丁,A,导入解析一,2\n";
[, $r] = $admin->upload('import_file', $csv, 'import.csv', ['subject_id' => $sharedId, 'chapter_id' => '']);
check('文件导入预览解析 1 题无重复', (int)($r['total'] ?? 0) === 1 && (int)($r['duplicates'] ?? -1) === 0,
    json_encode($r['errors'] ?? [], JSON_UNESCAPED_UNICODE));
$previewQs = $r['questions'] ?? [];
[, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => $sharedId, 'questions' => $previewQs, 'duplicate_mode' => 'skip']);
check('导入提交新增 1 题', (int)($r['added'] ?? 0) === 1);
[, $r] = $admin->upload('import_file', $csv, 'import.csv', ['subject_id' => $sharedId, 'chapter_id' => '']);
check('再次预览标记重复', (int)($r['duplicates'] ?? 0) === 1);
$dupQs = $r['questions'] ?? [];
[, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => $sharedId, 'questions' => $dupQs, 'duplicate_mode' => 'skip']);
check('重复 skip 跳过不新增', (int)($r['skipped'] ?? 0) === 1 && (int)($r['added'] ?? -1) === 0);
// update：同题干改解析，应更新已有题
$updQs = $dupQs; $updQs[0]['explanation'] = '导入解析一（已更新）';
[, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => $sharedId, 'questions' => $updQs, 'duplicate_mode' => 'update']);
check('重复 update 更新已有题', (int)($r['updated'] ?? 0) === 1 && (int)($r['added'] ?? -1) === 0);
[, $r] = $admin->call('search', 'GET', null, ['keyword' => '回归导入题一']);
check('update 后仍只有 1 道同题干且解析已换', (int)($r['total'] ?? 0) === 1
    && str_contains((string)($r['questions'][0]['explanation'] ?? ''), '已更新'));
// force：仍然导入为新题
[, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => $sharedId, 'questions' => $dupQs, 'duplicate_mode' => 'force']);
check('重复 force 仍导入为新题', (int)($r['added'] ?? 0) === 1);
[, $r] = $admin->call('search', 'GET', null, ['keyword' => '回归导入题一']);
check('force 后同题干 2 道', (int)($r['total'] ?? 0) === 2);

// ---------- 5b. 导入题库与模板（v1.9.29） ----------
echo "== 导入题库与模板 ==\n";
// 添加章节不传 parent_id 不应静默失败（v1.9.29 修复）
[$st, $r] = $admin->call('chapters', 'POST', ['subject_id' => $sharedId, 'name' => '回归章节一']);
check('添加章节不传 parent_id 成功', $st === 200 && (int)($r['id'] ?? 0) > 0, "got $st " . json_encode($r, JSON_UNESCAPED_UNICODE));
[$st] = $admin->call('chapters', 'POST', ['subject_id' => $sharedId, 'name' => '  ']);
check('添加章节空名被拒 400', $st === 400, "got $st");
// 模板下载：管理员拿到 xlsx（zip 头 PK），含「填写说明」表逐字段说明（v1.9.31）
[, $r] = $admin->call('import_template');
$tpl = (string)($r['_raw'] ?? '');
check('下载题库模板为 xlsx', str_starts_with($tpl, 'PK'), 'len=' . strlen($tpl));
$tplTmp = tempnam(sys_get_temp_dir(), 'ql-tpl-') . '.xlsx';
file_put_contents($tplTmp, $tpl);
$zip = new ZipArchive();
$zip->open($tplTmp);
$wbXml = (string)$zip->getFromName('xl/workbook.xml');
$guideXml = (string)$zip->getFromName('xl/worksheets/sheet2.xml');
$zip->close();
@unlink($tplTmp);
check('模板含填写说明表与逐字段说明（科目合并/多科目/选项E/判断答案/难度范围/错误示例）',
    str_contains($wbXml, '填写说明') && str_contains($guideXml, '合并到已有题库')
    && str_contains($guideXml, '多个不同科目名') && str_contains($guideXml, '选项E')
    && str_contains($guideXml, '判断：填 正确') && str_contains($guideXml, '1～5')
    && str_contains($guideXml, '错误示例') && str_contains($guideXml, '完整示例'));
// 模板原样上传：题库表只有表头、说明表被忽略，不误导入示例题
[, $r] = $admin->upload('import_bank_preview', $tpl, 'quizlab-bank-template.xlsx');
check('模板原样上传不误导入（0 题、无示例科目）',
    (int)($r['total'] ?? -1) === 0 && empty($r['banks']),
    json_encode($r['banks'] ?? [], JSON_UNESCAPED_UNICODE));
// 自造 3 题 xlsx（示例科目）继续测导入题库新建/合并流程
$mkSheet = function (array $rows): string {
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $xml = '';
    foreach ($rows as $ri => $row) {
        $xml .= '<row r="' . ($ri + 1) . '">';
        foreach (array_values($row) as $ci => $v) {
            if ((string)$v === '') continue;
            $xml .= '<c r="' . chr(65 + $ci) . ($ri + 1) . '" t="inlineStr"><is><t>' . $esc($v) . '</t></is></c>';
        }
        $xml .= '</row>';
    }
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        . $xml . '</sheetData></worksheet>';
};
$tpl = make_zip([
    '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
    '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="题库" sheetId="1" r:id="rId1"/></sheets></workbook>',
    'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    'xl/worksheets/sheet1.xml' => $mkSheet([
        ['科目','章节','题型','题干','选项A','选项B','选项C','选项D','答案','解析','难度'],
        ['示例科目','示例章节','单选','示例单选题：下列哪一项正确？','选项甲','选项乙','选项丙','选项丁','A','示例解析','2'],
        ['示例科目','示例章节','多选','示例多选题：下列哪些正确？','选项甲','选项乙','选项丙','选项丁','AC','示例解析','3'],
        ['示例科目','示例章节','判断','示例判断题：这句话是对的。','','','','','正确','示例解析','1'],
    ]),
]);
[, $r] = $admin->upload('import_bank_preview', $tpl, 'quizlab-bank-template.xlsx');
$bank0 = $r['banks'][0] ?? [];
check('模板导入预览汇总科目/题数/章节数', (int)($r['total'] ?? 0) === 3
    && ($bank0['subject_name'] ?? '') === '示例科目' && (int)($bank0['count'] ?? 0) === 3
    && (int)($bank0['chapter_count'] ?? 0) === 1 && empty($bank0['exists']),
    json_encode($r['banks'] ?? [], JSON_UNESCAPED_UNICODE));
$tplQs = $r['questions'] ?? [];
[, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => 0, 'bank_import' => 1, 'merge_subjects' => [], 'questions' => $tplQs, 'duplicate_mode' => 'skip']);
check('导入题库新建科目并导入 3 题', (int)($r['added'] ?? 0) === 3, json_encode($r, JSON_UNESCAPED_UNICODE));
[, $r] = $admin->call('subjects');
$tplSubject = null;
foreach ($r['subjects'] ?? [] as $x) if (($x['name'] ?? '') === '示例科目') $tplSubject = $x;
check('新建题库出现在列表且 3 题', $tplSubject && (int)$tplSubject['qcount'] === 3);
// 同名已存在：预览标 exists，未确认合并提交 409，确认合并 + skip 则全跳过
[, $r] = $admin->upload('import_bank_preview', $tpl, 'quizlab-bank-template.xlsx');
$bank0 = $r['banks'][0] ?? [];
check('同名题库预览标明已存在与重复数', !empty($bank0['exists'])
    && (int)($bank0['existing_qcount'] ?? 0) === 3 && (int)($r['duplicates'] ?? 0) === 3);
$tplQs = $r['questions'] ?? [];
[$st, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => 0, 'bank_import' => 1, 'merge_subjects' => [], 'questions' => $tplQs, 'duplicate_mode' => 'skip']);
check('同名未确认合并被拒 409', $st === 409 && !empty($r['merge_required']), "got $st");
[, $r] = $admin->call('import_commit', 'POST',
    ['subject_id' => 0, 'bank_import' => 1, 'merge_subjects' => ['示例科目'], 'questions' => $tplQs, 'duplicate_mode' => 'skip']);
check('确认合并后重复全跳过不新增', (int)($r['skipped'] ?? 0) === 3 && (int)($r['added'] ?? -1) === 0);
// 多科目文件预览分库汇总（csv 不行，题库导入只收 xlsx）
[$st] = $admin->upload('import_bank_preview', $csv, 'import.csv');
check('导入题库只收 xlsx（csv 被拒 400）', $st === 400, "got $st");

// ---------- 6. 站内更新包校验 ----------
echo "== 站内更新包校验 ==\n";
$pkgFiles = function (string $version) use ($tmp): array {
    $files = [];
    // app/ 下全部 PHP（含 v1.9.1 起的 core/、modules/）都进包，与真实更新包一致；
    // 只带旧必需清单的半套新布局包会被更新器按模块完整性校验拒绝
    $appPhp = [];
    $walk = function (string $dir, string $rel) use (&$walk, &$appPhp): void {
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            if (is_dir("$dir/$f")) $walk("$dir/$f", "$rel/$f");
            elseif (str_ends_with($f, '.php')) $appPhp[] = "$rel/$f";
        }
    };
    $walk("$tmp/app", 'app');
    // public/assets/js/ 前端模块（v1.9.2 起）同样全进包，缺任一会被更新器拒绝
    $feJs = [];
    foreach (glob("$tmp/public/assets/js/*.js") ?: [] as $f)
        $feJs[] = 'public/assets/js/' . basename($f);
    // public/assets/css/ 样式拆分（v1.9.72 起）同样全进包，缺任一会被更新器拒绝；
    // style.css 兼容文件仍进包，满足旧版更新器必需清单
    $feCss = [];
    foreach (glob("$tmp/public/assets/css/*.css") ?: [] as $f)
        $feCss[] = 'public/assets/css/' . basename($f);
    foreach (array_merge($appPhp, $feJs, $feCss, ['public/index.php',
              'public/api.php', 'public/assets/app.js', 'public/assets/style.css']) as $rel)
        $files['quizlab/' . $rel] = (string)file_get_contents("$tmp/$rel");
    $files['quizlab/VERSION'] = $version . "\n";
    $files['quizlab/README.md'] = (string)file_get_contents("$tmp/README.md");
    return $files;
};
// 普通用户不能更新
[$st] = $user->uploadZip(make_zip($pkgFiles('9.9.9')));
check('普通用户上传更新包 403', $st === 403, "got $st");
// 非法路径（路径穿越）被拒
$bad = $pkgFiles('9.9.9'); $bad['quizlab/../evil.php'] = '<?php echo 1;';
[$st, $r] = $admin->uploadZip(make_zip($bad));
check('更新包路径穿越被拒', $st === 400, "got $st " . json_encode($r, JSON_UNESCAPED_UNICODE));
// 缺必需文件被拒
$bad = $pkgFiles('9.9.9'); unset($bad['quizlab/app/lib.php']);
[$st] = $admin->uploadZip(make_zip($bad));
check('更新包缺必需文件被拒', $st === 400, "got $st");
// 缺样式拆分文件被拒（v1.9.72：新布局包须带齐 public/assets/css 八文件）
$bad = $pkgFiles('9.9.9'); unset($bad['quizlab/public/assets/css/tokens.css']);
[$st] = $admin->uploadZip(make_zip($bad));
check('更新包缺样式文件被拒', $st === 400, "got $st");
// 坏版本号被拒
[$st] = $admin->uploadZip(make_zip($pkgFiles('not-a-version')));
check('更新包坏版本号被拒', $st === 400, "got $st");
// data/ 混入数据库文件：应被忽略、绝不覆盖现有库
$good = $pkgFiles('9.9.9');
$good['quizlab/data/quizlab.sqlite'] = 'FAKE-DB-SHOULD-NEVER-LAND';
$good['quizlab/scripts/regression.php'] = "<?php // ignored by updater\n";
[$st, $r] = $admin->uploadZip(make_zip($good));
check('合法更新包更新成功', $st === 200 && !empty($r['ok'])
    && ($r['to_version'] ?? '') === '9.9.9' && (int)($r['ignored'] ?? 0) >= 2,
    "got $st " . json_encode($r, JSON_UNESCAPED_UNICODE));
check('更新后 VERSION 已换', trim((string)file_get_contents("$tmp/VERSION")) === '9.9.9');
// 数据库未被覆盖：原账号还能登录、题库还在
$relogin = new Client($base);
[$st, $r] = $relogin->call('login', 'POST', ['username' => 'admin1', 'password' => 'admin-pass-1']);
check('更新后数据库完好可登录', $st === 200 && ($r['user']['role'] ?? '') === 'admin');
[, $r] = $relogin->call('settings');
check('更新后 settings 报告新版本', ($r['version'] ?? '') === '9.9.9');
$markerExists = function () use ($tmp): bool { clearstatcache(true, "$tmp/data/maintenance.json"); return is_file("$tmp/data/maintenance.json"); };
check('更新完成后维护标记已清除', !$markerExists());

// ---------- 7. 更新维护状态（v1.9.4） ----------
echo "== 更新维护状态 ==\n";
$rawGet = function (string $path) use ($base): array {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 30]]);
    $raw = @file_get_contents($base . $path, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h)
        if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
    return [$status, (string)$raw];
};
// 手工放新鲜维护标记+状态，模拟覆盖进行中（v1.9.35：全部接口 503，含更新接口）
$writeMaint = function (array $state) use ($tmp): void {
    $json = json_encode($state);
    file_put_contents("$tmp/data/maintenance.json", $json);
    file_put_contents("$tmp/data/update-state.json", $json);
};
$curVersion = trim((string)file_get_contents("$tmp/VERSION"));
$maintDb = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$maintSchema = (int)$maintDb->query('SELECT COALESCE(MAX(version),0) FROM schema_migrations')->fetchColumn();
$maintDb = null;
$writeMaint(['phase' => 'applying', 'from_version' => $curVersion, 'to_version' => '9.9.10',
    'started_at' => time(), 'updated_at' => time(), 'applied' => [], 'created' => [], 'files' => []]);
[$st, $r] = $relogin->call('subjects');
check('维护中业务接口 503 带 maintenance 标记', $st === 503 && !empty($r['maintenance'])
    && str_contains((string)($r['error'] ?? ''), '系统更新中'), "got $st");
[$st, $html] = $rawGet('/');
check('维护中页面出维护页且不加载 JS', $st === 503 && str_contains($html, '系统更新中')
    && !str_contains($html, 'assets/js/core.js') && !str_contains($html, 'vue.global'), "got $st");
$maintenanceHeaders = ['x-content-type-options: nosniff', 'x-frame-options: sameorigin',
    'referrer-policy: strict-origin-when-cross-origin'];
$maintenanceApiHeaders = array_map('strtolower', $relogin->lastHeaders);
[$maintStatus] = $relogin->rawRequest('/');
check('更新维护时页面和 API 保留安全响应头', $maintStatus === 503
    && !array_diff($maintenanceHeaders, $maintenanceApiHeaders)
    && !array_diff($maintenanceHeaders, array_map('strtolower', $relogin->lastHeaders)));
[$st] = $relogin->uploadZip(make_zip($pkgFiles('9.9.10')));
check('维护中更新接口同样 503（防维护中连库迁移）', $st === 503, "got $st");
check('维护标记仍在（未被自动删除放行）', $markerExists());
// 中断恢复·回滚路径：状态 applying、心跳过期、备份存在、一个文件已被覆盖成坏内容
$backupDir = "$tmp/data/backups/update-regression-rollback";
$copy("$tmp/app", "$backupDir/app"); $copy("$tmp/public", "$backupDir/public");
copy("$tmp/VERSION", "$backupDir/VERSION"); copy("$tmp/README.md", "$backupDir/README.md");
file_put_contents("$tmp/public/assets/style.css", "/* 半覆盖的坏文件 */\n");
$writeMaint(['phase' => 'applying', 'from_version' => $curVersion, 'to_version' => '9.9.10',
    'backup' => 'update-regression-rollback', 'started_at' => time() - 400, 'updated_at' => time() - 400,
    'applied' => ['public/assets/style.css'], 'created' => [],
    'files' => ['public/assets/style.css' => hash('sha256', '目标内容')], 'obsolete' => [],
    'db_schema_before' => $maintSchema, 'target_schema' => $maintSchema]);
[$st, $r] = $relogin->call('me');
check('中断恢复回滚校验通过后放行（坏文件已恢复、标记清除）',
    $st === 200 && ($r['user']['role'] ?? '') === 'admin' && !$markerExists()
    && !str_contains((string)file_get_contents("$tmp/public/assets/style.css"), '半覆盖'),
    "got $st marker=" . ($markerExists() ? 'exists' : 'gone'));
$stateAfter = json_decode((string)@file_get_contents("$tmp/data/update-state.json"), true);
check('恢复后持久化状态记 rolled_back', ($stateAfter['phase'] ?? '') === 'rolled_back');
// 中断恢复·补完路径：目标文件已全部覆盖且哈希对上，只差解除维护
$targetHash = hash_file('sha256', "$tmp/public/assets/style.css");
$writeMaint(['phase' => 'verifying', 'from_version' => '9.9.9', 'to_version' => $curVersion,
    'backup' => 'update-regression-rollback', 'started_at' => time() - 400, 'updated_at' => time() - 400,
    'applied' => ['public/assets/style.css'], 'created' => [],
    'files' => ['public/assets/style.css' => $targetHash], 'obsolete' => [],
    'db_schema_before' => $maintSchema, 'target_schema' => $maintSchema]);
[$st] = $relogin->call('subjects');
$stateAfter = json_decode((string)@file_get_contents("$tmp/data/update-state.json"), true);
check('中断恢复补完校验通过后放行（状态 completed）',
    $st === 200 && !$markerExists() && ($stateAfter['phase'] ?? '') === 'completed', "got $st");
// 中断恢复·无法恢复：无备份且文件对不上，保持维护不放行混合代码
file_put_contents("$tmp/public/assets/style.css", "/* 再次半覆盖 */\n");
$writeMaint(['phase' => 'applying', 'from_version' => $curVersion, 'to_version' => '9.9.10',
    'backup' => 'update-not-exists', 'started_at' => time() - 400, 'updated_at' => time() - 400,
    'applied' => ['public/assets/style.css'], 'created' => [],
    'files' => ['public/assets/style.css' => hash('sha256', '目标内容')], 'obsolete' => [],
    'db_schema_before' => $maintSchema, 'target_schema' => $maintSchema]);
[$st] = $relogin->call('subjects');
check('无法恢复时保持维护 503 不放行', $st === 503 && $markerExists(), "got $st");
// 人工修复文件并清标记（模拟管理员按备份手动恢复后），业务恢复
copy("$backupDir/public/assets/style.css", "$tmp/public/assets/style.css");
@unlink("$tmp/data/maintenance.json"); @unlink("$tmp/data/update-state.json");
[$st] = $relogin->call('subjects');
check('人工恢复后业务接口恢复', $st === 200, "got $st");
// 真更新成功后标记清除、状态 completed
[$st, $r] = $relogin->uploadZip(make_zip($pkgFiles('9.9.10')));
$stateAfter = json_decode((string)@file_get_contents("$tmp/data/update-state.json"), true);
check('真更新成功且标记清除、状态 completed', $st === 200 && !empty($r['ok'])
    && ($r['to_version'] ?? '') === '9.9.10' && !$markerExists()
    && ($stateAfter['phase'] ?? '') === 'completed',
    "got $st " . json_encode($r, JSON_UNESCAPED_UNICODE));
// 更新器必需清单含 logs.php：缺该文件的模块化包被拒（v1.9.35 补齐）
$bad = $pkgFiles('9.9.11'); unset($bad['quizlab/app/core/logs.php']);
[$st] = $relogin->uploadZip(make_zip($bad));
check('更新包缺 app/core/logs.php 被拒', $st === 400, "got $st");

// ---------- 后台新功能（v1.9.34）：数据分析/学习记录管理/操作与登录日志/schema v5 ----------
[$st, $r] = $relogin->call('admin_dashboard');
check('后台数据分析（用户/题库/题目/今日/正确率/7天趋势/科目分布）',
    $st === 200 && ($r['user_count'] ?? 0) >= 2 && ($r['subject_count'] ?? 0) >= 1
    && isset($r['today_practice'], $r['today_exam'], $r['today_answered'], $r['accuracy'])
    && count($r['trend'] ?? []) === 7 && !empty($r['subjects']), "got $st");
[$st] = $user->call('admin_dashboard');
check('普通用户访问数据分析 403', $st === 403, "got $st");
[$st, $r] = $relogin->call('admin_records');
$adminRec = $r['items'][0] ?? null;
check('学习记录管理列表（全站/带用户名）', $st === 200 && ($r['total'] ?? 0) >= 1 && !empty($adminRec['username']), "got $st");
if ($adminRec) {
    [$st, $r] = $relogin->call('admin_record_detail', 'GET', null, ['id' => $adminRec['id']]);
    check('学习记录详情（管理员看他人记录）', $st === 200 && !empty($r['attempt']['username']), "got $st");
    [$st] = $user->call('admin_record_delete', 'POST', ['attempt_id' => $adminRec['id']]);
    check('普通用户删学习记录 403', $st === 403, "got $st");
    [$st] = $relogin->call('admin_record_delete', 'POST', ['attempt_id' => $adminRec['id']]);
    [$st2, $r2] = $relogin->call('admin_record_detail', 'GET', null, ['id' => $adminRec['id']]);
    check('管理员删除学习记录后详情 404', $st === 200 && $st2 === 404, "got $st/$st2");
}
[$st, $r] = $relogin->call('operation_logs', 'GET', null, ['keyword' => '题库']);
check('操作记录（管理员关键操作已记录）',
    $st === 200 && ($r['total'] ?? 0) >= 1
    && array_filter($r['items'] ?? [], fn($l) => str_contains($l['action'], '题库')), "got $st");
(new Client($base))->call('login', 'POST', ['username' => 'student1', 'password' => 'wrong-pass-1']);
[$st, $r] = $relogin->call('login_logs', 'GET', null, ['success' => '0']);
check('登录日志（失败记录+24h计数）',
    $st === 200 && ($r['total'] ?? 0) >= 1 && ($r['fail_24h'] ?? 0) >= 1
    && ($r['items'][0]['success'] ?? 1) === 0, "got $st");
[$st] = $user->call('login_logs');
check('普通用户访问登录日志 403', $st === 403, "got $st");
$testDb = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$schemaVers = array_map('intval', $testDb->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN));
check('schema v5 迁移记录与日志表', in_array(5, $schemaVers, true)
    && (bool)$testDb->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='operation_logs'")->fetchColumn()
    && (bool)$testDb->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='login_logs'")->fetchColumn());
$testDb->prepare("INSERT INTO login_logs(username,success,ip,created_at) VALUES('olduser',0,'',?)")
    ->execute([time() - 181 * 86400]);
touch("$tmp/data/log-prune.stamp", time() - 7200); // 低频清理：标记过期才触发（v1.9.37）
(new Client($base))->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
check('日志保留 180 天自动清理',
    (int)$testDb->query("SELECT COUNT(*) FROM login_logs WHERE username='olduser'")->fetchColumn() === 0);
$testDb = null;


// ---------- 安全修复（v1.9.35）：CSRF/来源/Session/500/xlsx 上限/data 保护 ----------
echo "== 安全修复 v1.9.35 ==\n";
// Session Cookie 属性：新会话 me 响应 Set-Cookie 带 HttpOnly + SameSite=Lax，HTTP 下无 Secure
$fresh = new Client($base);
$fresh->call('me');
$setCookie = '';
foreach ($fresh->lastHeaders as $h) if (stripos($h, 'Set-Cookie:') === 0) $setCookie .= $h . "\n";
check('Session Cookie 带 HttpOnly + SameSite=Lax（HTTP 无 Secure）',
    str_contains($setCookie, 'PHPSESSID=') && stripos($setCookie, 'httponly') !== false
    && stripos($setCookie, 'samesite=lax') !== false && stripos($setCookie, '; secure') === false,
    trim($setCookie));
check('me 下发 csrf_token', strlen($fresh->csrf) === 64);
// CSRF：状态变更无 Token / 错 Token / 跨站来源一律 403 带 csrf 标记
[$st, $r] = $relogin->call('subjects', 'POST', ['name' => 'CSRF无Token科目'], [], ['csrf' => false]);
check('POST 无 CSRF Token 被拒 403', $st === 403 && !empty($r['csrf']), "got $st");
[$st, $r] = $relogin->call('subjects', 'POST', ['name' => 'CSRF错Token科目'], [], ['csrf' => 'wrong']);
check('POST 错 CSRF Token 被拒 403', $st === 403 && !empty($r['csrf']), "got $st");
[$st, $r] = $relogin->call('subjects', 'POST', ['name' => 'CSRF跨站科目'], [],
    ['headers' => ['Origin: https://evil.example.com']]);
check('跨站 Origin 即使带 Token 也被拒 403', $st === 403 && !empty($r['csrf']), "got $st");
[$st] = (new Client($base))->call('login', 'POST',
    ['username' => 'admin1', 'password' => 'admin-pass-1'], [], ['csrf' => false]);
check('登录无 CSRF Token 被拒 403', $st === 403, "got $st");
[$st] = $relogin->upload('import_file', $csv, 'import.csv', ['subject_id' => $sharedId], ['csrf' => false]);
check('文件导入无 CSRF Token 被拒 403', $st === 403, "got $st");
[$st] = $relogin->uploadZip(make_zip($pkgFiles('9.9.12')), 'update.zip', ['csrf' => false]);
check('站内更新无 CSRF Token 被拒 403', $st === 403, "got $st");
[$st] = $relogin->call('export', 'GET', null, [], ['headers' => ['Sec-Fetch-Site: cross-site']]);
check('跨站触发导出 GET 被拒 403', $st === 403, "got $st");
[, $r] = $relogin->call('subjects');
check('CSRF 被拒的科目未落库', !in_array('CSRF无Token科目', array_column($r['subjects'] ?? [], 'name'), true)
    && !in_array('CSRF跨站科目', array_column($r['subjects'] ?? [], 'name'), true));
// Token 轮换：重新登录后旧 Token 失效、新 Token 可用
$rotate = new Client($base);
$rotate->call('me'); $oldToken = $rotate->csrf;
[$st] = $rotate->call('login', 'POST', ['username' => 'admin1', 'password' => 'admin-pass-1']);
check('登录后 CSRF Token 轮换', $st === 200 && $rotate->csrf !== '' && $rotate->csrf !== $oldToken);
$rotate->csrf = $oldToken;
[$st] = $rotate->call('subjects', 'POST', ['name' => '旧Token科目']);
check('轮换后旧 Token 被拒 403', $st === 403, "got $st");
// 500 收口：子进程触发 ql_server_error，响应通用文案、详情进 data/error.log
$errScript = "$tmp/err-test.php";
file_put_contents($errScript, "<?php require '$tmp/app/core/http.php';"
    . "ql_server_error(new RuntimeException('SQLSTATE secret-table-structure'), 'test_action');");
$errOut = (string)shell_exec(PHP_BINARY . ' ' . escapeshellarg($errScript) . ' 2>/dev/null');
$errLog = (string)@file_get_contents("$tmp/data/error.log");
check('500 响应通用文案不泄露异常详情',
    str_contains($errOut, '服务器内部错误') && !str_contains($errOut, 'secret-table-structure'), $errOut);
check('500 异常详情写入服务端日志 data/error.log',
    str_contains($errLog, 'secret-table-structure') && str_contains($errLog, 'test_action'));
// xlsx 解压上限（单元级，含本进程 xlsx.php）：条目数/单条目/累计/截断/CRC/压缩炸弹
require_once "$root/app/xlsx.php";
$xlsxThrows = function (string $data): bool {
    try { zip_entries($data); return false; } catch (Throwable $e) { return true; }
};
$many = [];
for ($i = 0; $i < 501; $i++) $many["f$i.xml"] = 'x';
check('xlsx 条目数超上限被拒', $xlsxThrows(make_zip($many)));
$bomb = gzdeflate(str_repeat("\0", 40 * 1024 * 1024), 9);
$bombZip = make_zip(['xl/worksheets/sheet1.xml' => 'placeholder']);
// 手工造 deflate 条目：中央目录声明 usize 40MB（超单条目上限）
$mkDeflateZip = function (string $name, string $deflated, int $usize, int $crc): string {
    $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 8, 0, 0, $crc, strlen($deflated), $usize, strlen($name), 0) . $name . $deflated;
    $cd = pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 8, 0, 0, $crc, strlen($deflated), $usize,
        strlen($name), 0, 0, 0, 0, 0, 0) . $name;
    return $local . $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, 1, 1, strlen($cd), strlen($local), 0);
};
check('xlsx 单条目解压超上限被拒（声明大小）',
    $xlsxThrows($mkDeflateZip('xl/worksheets/sheet1.xml', $bomb, 40 * 1024 * 1024, crc32(str_repeat("\0", 40 * 1024 * 1024)) & 0xFFFFFFFF)));
check('xlsx 声明大小撒谎的压缩炸弹被实际限流拒绝',
    $xlsxThrows($mkDeflateZip('xl/worksheets/sheet1.xml', $bomb, 100, 0)));
$goodZip = make_zip(['xl/workbook.xml' => '<workbook/>']);
check('xlsx 截断包被拒', $xlsxThrows(substr($goodZip, 0, (int)(strlen($goodZip) / 2))));
$badCrc = $goodZip;
$badCrc[strpos($badCrc, '<workbook/>')] = 'X';
check('xlsx CRC 不符被拒', $xlsxThrows($badCrc));
check('正常 xlsx 仍可解析', zip_entries($goodZip) === ['xl/workbook.xml' => '<workbook/>']);
// data/ 访问保护文件运行时补齐（含 backups/）
check('data/ 与 data/backups/ 保护文件已补齐（.htaccess/web.config/index.html）',
    is_file("$tmp/data/.htaccess") && str_contains((string)file_get_contents("$tmp/data/.htaccess"), 'Require all denied')
    && is_file("$tmp/data/web.config") && is_file("$tmp/data/index.html")
    && is_file("$tmp/data/backups/.htaccess") && is_file("$tmp/data/backups/web.config"));

// ---------- v1.9.36：限流/撤回隐藏/背题边界/分页/正确率/注册竞态/UTF-8 ----------
echo "== v1.9.36 ==\n";
// 登录限流：成功清零（4 次失败→成功→再 4 次失败仍可登录）
(new Client($base))->call('register', 'POST', ['username' => 'limituser', 'password' => 'limit-pass-1']);
for ($i = 0; $i < 4; $i++) (new Client($base))->call('login', 'POST', ['username' => 'limituser', 'password' => 'bad']);
[$st] = (new Client($base))->call('login', 'POST', ['username' => 'limituser', 'password' => 'limit-pass-1']);
$okAfter4 = $st === 200;
for ($i = 0; $i < 4; $i++) (new Client($base))->call('login', 'POST', ['username' => 'limituser', 'password' => 'bad']);
[$st] = (new Client($base))->call('login', 'POST', ['username' => 'limituser', 'password' => 'limit-pass-1']);
check('登录成功清零失败计数（不误锁）', $okAfter4 && $st === 200, "got $st");
// 连续 5 次失败后第 6 次即使密码正确也 429 + Retry-After
for ($i = 0; $i < 5; $i++) (new Client($base))->call('login', 'POST', ['username' => 'limituser', 'password' => 'bad']);
$limited = new Client($base);
[$st, $r] = $limited->call('login', 'POST', ['username' => 'limituser', 'password' => 'limit-pass-1']);
$hasRetry = false;
foreach ($limited->lastHeaders as $h) if (stripos($h, 'Retry-After:') === 0) $hasRetry = true;
check('登录失败超阈值 429 + Retry-After（账号+IP）',
    $st === 429 && ($r['retry_after'] ?? 0) > 0 && ($r['retry_after'] ?? 9999) <= 600 && $hasRetry,
    "got $st " . json_encode($r, JSON_UNESCAPED_UNICODE));
// 其他账号同 IP 未达 IP 阈值仍可登录（不整 IP 误伤）
[$st] = (new Client($base))->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
check('单账号限流不误伤同 IP 其他账号', $st === 200, "got $st");
// UTF-8 截断与客户端 IP（单元级）
require_once "$root/app/core/logs.php";
check('UTF-8 按字符截断（中文不切半）', ql_utf8_substr('中文测试abc', 0, 3) === '中文测'
    && ql_utf8_substr('a中文b', 1, 2) === '中文');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';
$ipDirect = ql_client_ip();
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$ipProxy = ql_client_ip();
check('客户端 IP：公网直连不采信伪造 XFF、内网反代采信 XFF',
    $ipDirect === '203.0.113.9' && $ipProxy === '198.51.100.7', "$ipDirect/$ipProxy");
// 注册竞态分类（静态：唯一约束→业务错误，其他 DB 异常抛出）
$authPhp = (string)file_get_contents("$root/app/modules/auth.php");
check('并发注册唯一约束返回业务错误不误判其他 DB 异常',
    str_contains($authPhp, "'23000'") && str_contains($authPhp, 'users.username')
    && str_contains($authPhp, 'throw $e;'));
// 后台分页 API 真分页
[, $r] = $relogin->call('admin_records', 'GET', null, ['page' => 2, 'page_size' => 1]);
check('后台学习记录 API 分页（第 2 页）', (int)($r['page'] ?? 0) === 2 && count($r['items'] ?? []) === 1 && ($r['total'] ?? 0) >= 2);
[, $r] = $relogin->call('operation_logs', 'GET', null, ['page' => 1, 'page_size' => 2]);
check('操作记录 API 分页 page_size 生效', count($r['items'] ?? []) <= 2 && (int)($r['page_size'] ?? 0) === 2);
// 取消共享后撤回隐藏：续做/分块/答题/报告，保留成绩与记录，管理员不受影响，重新共享恢复
$wdSid = $mkSubject('回归撤回科目', true);
$wdQ1 = $mkQ($wdSid, 'single', '撤回题一：答案甲', $opts, ['A']);
$wdQ2 = $mkQ($wdSid, 'single', '撤回题二：答案乙', $opts, ['B']);
[, $r] = $user->call('practice_start', 'POST', ['mode' => 'sequential', 'subject_id' => $wdSid, 'shuffle_options' => false]);
$wdAttempt = $r['attempt'] ?? [];
$wdAqs = $wdAttempt['questions'] ?? [];
[, $r] = $user->call('practice_answer', 'POST', ['attempt_question_id' => $wdAqs[0]['id'], 'selected' => ['A']]);
check('撤回前练习答对', ($r['correct'] ?? null) === true);
$relogin->call('subjects', 'POST', ['id' => $wdSid, 'name' => '回归撤回科目', 'is_shared' => 0]);
[, $r] = $user->call('attempt_resume', 'GET', null, ['attempt_id' => $wdAttempt['id']]);
$wdQs = $r['attempt']['questions'] ?? [];
check('取消共享后普通用户续做看不到题干/选项/答案',
    count($wdQs) === 2 && !empty($wdQs[0]['withdrawn'])
    && !str_contains($wdQs[0]['content'] ?? '', '撤回题一') && ($wdQs[0]['options'] ?? null) === []
    && !isset($wdQs[0]['answer']) && !isset($wdQs[0]['explanation'])
    && ($wdQs[0]['is_correct'] ?? null) === true,
    json_encode($wdQs, JSON_UNESCAPED_UNICODE));
[, $r] = $user->call('attempt_questions', 'GET', null, ['attempt_id' => $wdAttempt['id'], 'offset' => 0, 'limit' => 50]);
check('取消共享后分块加载同样隐藏', !empty($r['questions'][0]['withdrawn']) && !isset($r['questions'][0]['answer']));
[$st, $r] = $user->call('practice_answer', 'POST', ['attempt_question_id' => $wdAqs[1]['id'], 'selected' => ['B']]);
check('取消共享后不能继续答撤回题（防响应泄露答案）', $st === 403 && !isset($r['answer']), "got $st");
[, $r] = $user->call('practice_answer', 'POST', ['attempt_question_id' => $wdAqs[0]['id'], 'selected' => ['A']]);
check('已答撤回题只回判分不回答案解析', ($r['correct'] ?? null) === true && ($r['answer'] ?? null) === null);
[, $r] = $user->call('attempt_finish', 'POST', ['attempt_id' => $wdAttempt['id']]);
check('撤回后结束报告隐藏内容但保留成绩',
    !empty($r['attempt']['questions'][0]['withdrawn'])
    && (int)($r['attempt']['correct_count'] ?? 0) === 1
    && abs((float)($r['attempt']['earned_score'] ?? 0) - 1.0) < 0.001,
    json_encode($r['attempt']['correct_count'] ?? null));
[, $r] = $user->call('attempt_detail', 'GET', null, ['id' => $wdAttempt['id']]);
check('历史报告撤回题隐藏、成绩保留',
    !empty($r['attempt']['questions'][0]['withdrawn']) && (int)($r['attempt']['correct_count'] ?? 0) === 1);
[, $r] = $user->call('practice_records');
$wdRec = null;
foreach ($r['items'] ?? [] as $row) if ((int)$row['id'] === (int)$wdAttempt['id']) $wdRec = $row;
check('撤回后学习记录保留（不删快照/记录）', $wdRec !== null && (int)$wdRec['answered_count'] === 1);
[, $r] = $relogin->call('admin_record_detail', 'GET', null, ['id' => $wdAttempt['id']]);
check('管理员查看撤回记录不受影响', str_contains($r['attempt']['questions'][0]['content'] ?? '', '撤回题一'));
$relogin->call('subjects', 'POST', ['id' => $wdSid, 'name' => '回归撤回科目', 'is_shared' => 1]);
[, $r] = $user->call('attempt_detail', 'GET', null, ['id' => $wdAttempt['id']]);
check('重新共享后历史报告恢复可见', str_contains($r['attempt']['questions'][0]['content'] ?? '', '撤回题一')
    && isset($r['attempt']['questions'][0]['answer']));
// 考试背题边界：配置注入 memorize 无效，篡改库内 config 也无效
[, $r] = $user->call('exam_start', 'POST', ['subject_id' => $sharedId, 'single_count' => 1,
    'duration_min' => 30, 'memorize' => true, 'mode' => 'memorize', 'shuffle_options' => false]);
$injExam = $r['attempt'] ?? [];
check('考试配置注入 memorize 不下发答案', empty($injExam['memorize'])
    && !isset($injExam['questions'][0]['answer']) && !isset($injExam['questions'][0]['explanation']));
$db36 = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$db36->prepare("UPDATE attempts SET config=? WHERE id=?")
    ->execute([json_encode(['memorize' => true]), $injExam['id']]);
[, $r] = $user->call('attempt_resume', 'GET', null, ['attempt_id' => $injExam['id']]);
check('篡改考试 config 为背题仍不下发答案（服务端按场次类型判定）',
    empty($r['attempt']['memorize']) && !isset($r['attempt']['questions'][0]['answer']));
[, $r] = $user->call('attempt_questions', 'GET', null, ['attempt_id' => $injExam['id'], 'offset' => 0, 'limit' => 50]);
check('未交卷考试分块不下发答案', !isset($r['questions'][0]['answer']));
$db36 = null;
// 后台正确率按实际已作答：考试 2 题答对 1 题未答 1 题，分母只 +1，成绩全卷计分
[, $r] = $relogin->call('subjects', 'POST', ['name' => '正确率回归科目', 'is_shared' => 1]);
$accSid = (int)($r['id'] ?? 0);
foreach (['正确率单选一', '正确率单选二'] as $accContent)
    $relogin->call('questions', 'POST', ['subject_id' => $accSid, 'type' => 'single',
        'content' => $accContent, 'options' => $opts, 'answer' => ['A'], 'difficulty' => 2]);
[, $dashBefore] = $relogin->call('admin_dashboard');
[, $r] = $user->call('exam_start', 'POST', ['subject_id' => $accSid, 'single_count' => 2,
    'single_score' => 5, 'duration_min' => 30, 'shuffle_options' => false]);
$accExam = $r['attempt'] ?? [];
$accTarget = null;
foreach ($accExam['questions'] ?? [] as $aq) if (str_contains($aq['content'], '正确率单选一')) $accTarget = $aq;
$user->call('exam_save', 'POST', ['attempt_question_id' => $accTarget['id'], 'selected' => ['A'], 'save_version' => 1]);
[, $r] = $user->call('exam_submit', 'POST', ['attempt_id' => $accExam['id']]);
[, $dashAfter] = $relogin->call('admin_dashboard');
check('后台正确率按实际已作答（未答不进分母）且考试全卷计分不变',
    (int)$dashAfter['answered'] === (int)$dashBefore['answered'] + 1
    && (int)$dashAfter['correct'] === (int)$dashBefore['correct'] + 1
    && abs((float)($r['attempt']['earned_score'] ?? 0) - 5.0) < 0.001
    && abs((float)($r['attempt']['total_score'] ?? 0) - 10.0) < 0.001,
    json_encode([$dashBefore['answered'] ?? null, $dashAfter['answered'] ?? null]));

// ---------- v1.9.37：删除确认/日志低频清理/N+1/密码字符/改密会话/CSV/LIKE/索引/更新审计 ----------
echo "== v1.9.37 ==\n";
// 删除记录不重算累计/错题/掌握度（行为）：答错一题后删记录，错题与累计保留
[, $r] = $user->call('practice_start', 'POST', ['mode' => 'random', 'subject_id' => $sharedId, 'limit' => 1, 'shuffle_options' => false]);
$delAttempt = $r['attempt'] ?? [];
$delAq = $delAttempt['questions'][0] ?? [];
[, $statsBefore] = $user->call('stats');
$user->call('practice_answer', 'POST', ['attempt_question_id' => $delAq['id'], 'selected' => ['Z']]);
[, $statsMid] = $user->call('stats');
$user->call('practice_record_delete', 'POST', ['attempt_id' => $delAttempt['id']]);
[, $statsAfter] = $user->call('stats');
check('删除学习记录不重算累计/错题（进度保留）',
    (int)$statsMid['answered'] === (int)$statsBefore['answered'] + 1
    && (int)$statsAfter['answered'] === (int)$statsMid['answered']
    && (int)$statsAfter['wrong_pending'] === (int)$statsMid['wrong_pending'],
    json_encode([$statsBefore['answered'] ?? null, $statsMid['answered'] ?? null, $statsAfter['answered'] ?? null]));
// 日志低频清理：标记新鲜时不删、标记过期后写入触发清理（保留 180 天规则不变）
$db37 = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$schemaVers37 = array_map('intval', $db37->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN));
$idx37 = $db37->query("SELECT name FROM sqlite_master WHERE type='index'")->fetchAll(PDO::FETCH_COLUMN);
check('schema v6 迁移记录与性能索引齐全', in_array(6, $schemaVers37, true)
    && count(array_intersect(['idx_questions_subject_status','idx_attempts_user_recent','idx_attempts_recent','idx_login_logs_pair','idx_login_logs_ip'], $idx37)) === 5,
    json_encode($schemaVers37));
$db37->prepare("INSERT INTO login_logs(username,success,ip,created_at) VALUES('pruneuser',0,'',?)")
    ->execute([time() - 181 * 86400]);
touch("$tmp/data/log-prune.stamp"); // 标记新鲜：本次写入不触发清理
(new Client($base))->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
$keptFresh = (int)$db37->query("SELECT COUNT(*) FROM login_logs WHERE username='pruneuser'")->fetchColumn();
touch("$tmp/data/log-prune.stamp", time() - 7200); // 标记过期：下次写入清理
(new Client($base))->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
$keptStale = (int)$db37->query("SELECT COUNT(*) FROM login_logs WHERE username='pruneuser'")->fetchColumn();
check('日志清理低频触发（每小时最多一次、180 天规则不变）', $keptFresh === 1 && $keptStale === 0,
    "$keptFresh/$keptStale");
$db37 = null;
// 学习记录批量科目（行为+静态无逐行查询）
[, $r] = $user->call('practice_records');
check('学习记录科目显示正常（批量查询）',
    array_filter($r['items'] ?? [], fn($x) => ($x['subject_name'] ?? '') !== '') !== []);
$recordsPhp = (string)file_get_contents("$root/app/modules/records.php");
$adminPhp37 = (string)file_get_contents("$root/app/modules/admin.php");
check('学习记录去 N+1（前后台共用批量科目查询）',
    str_contains($recordsPhp, 'attempt_subject_names(array_column($rows')
    && str_contains($adminPhp37, 'attempt_subject_names(array_column($rows'));
// 密码长度按字符：5 个中文（15 字节）太短被拒，6 个中文可注册且可登录
[$st] = (new Client($base))->call('register', 'POST', ['username' => 'cnuser1', 'password' => '中文密码五']);
check('密码按字符计（5 个中文不足 6 位被拒）', $st === 400, "got $st");
[$st] = (new Client($base))->call('register', 'POST', ['username' => 'cnuser1', 'password' => '中文密码六个字']);
check('密码按字符计（6 个中文可注册）', $st === 200, "got $st");
[$st] = (new Client($base))->call('login', 'POST', ['username' => 'cnuser1', 'password' => '中文密码六个字']);
check('中文密码可登录（已有登录不受影响）', $st === 200, "got $st");
// 改密重生 Session ID + 其他会话失效 + 当前会话继续有效
$devA = new Client($base); $devB = new Client($base);
$devA->call('login', 'POST', ['username' => 'cnuser1', 'password' => '中文密码六个字']);
$devB->call('login', 'POST', ['username' => 'cnuser1', 'password' => '中文密码六个字']);
$sidBefore = $devA->cookies['PHPSESSID'] ?? '';
[$st, $r] = $devA->call('change_password', 'POST', ['old' => '中文密码六个字', 'new' => '新密码七个字呀']);
check('改密成功且同步新 CSRF', $st === 200 && strlen($devA->csrf) === 64, "got $st");
$sidAfter = $devA->cookies['PHPSESSID'] ?? '';
check('改密后 Session ID 重生', $sidBefore !== '' && $sidAfter !== '' && $sidAfter !== $sidBefore,
    "$sidBefore -> $sidAfter");
[$st] = $devA->call('me');
check('改密后当前会话继续有效', $st === 200, "got $st");
[$st, $r] = $devB->call('practice_records');
check('改密后其他会话失效（明确策略）', $st === 401 && !empty($r['unauthenticated']), "got $st");
[$st] = (new Client($base))->call('login', 'POST', ['username' => 'cnuser1', 'password' => '新密码七个字呀']);
check('新密码可重新登录', $st === 200, "got $st");
// CSV 公式注入：导出转义 + 重导入完整往返（单元级）
require_once "$root/app/xlsx.php";
$csvRows = [['=1+1', '-2+3', '@SUM(A1)', '+代码', "'=原文引号", '正常题干', "\t=制表"]];
$csvBack = csv_rows(csv_build($csvRows));
check('CSV 公式注入转义且重导入完整往返（数学/代码题不改）',
    $csvBack === $csvRows && str_contains(csv_build($csvRows), "'=1+1"),
    json_encode($csvBack, JSON_UNESCAPED_UNICODE));
// LIKE 字面匹配：% 与 _ 不再当通配符
$likeSid = $mkSubject('回归LIKE科目', true);
$mkQ($likeSid, 'single', '折扣100%怎么算', $opts, ['A']);
$mkQ($likeSid, 'single', '折扣1000怎么算', $opts, ['A']);
$mkQ($likeSid, 'single', '变量a_b的值', $opts, ['A']);
$mkQ($likeSid, 'single', '变量axb的值', $opts, ['A']);
[, $r] = $user->call('search', 'GET', null, ['keyword' => '100%']);
$likePct = array_column($r['questions'] ?? $r['items'] ?? [], 'content');
[, $r] = $user->call('search', 'GET', null, ['keyword' => 'a_b']);
$likeUnd = array_column($r['questions'] ?? $r['items'] ?? [], 'content');
check('LIKE %/_ 按字面匹配（ESCAPE）',
    in_array('折扣100%怎么算', $likePct, true) && !in_array('折扣1000怎么算', $likePct, true)
    && in_array('变量a_b的值', $likeUnd, true) && !in_array('变量axb的值', $likeUnd, true),
    json_encode([$likePct, $likeUnd], JSON_UNESCAPED_UNICODE));
// 更新审计（服务端记包哈希）
check('更新审计记录包 SHA256 与版本变化',
    str_contains($adminPhp37, "ql_log_operation('系统更新'") && str_contains($adminPhp37, 'package_sha256'));

// ---------- v1.9.41：更新单条日志 / 管理员重置自己密码轮换 CSRF ----------
// 站内更新成功只写一条操作日志：admin.php 带版本与包哈希的审计条保留，
// api.php shutdown 的 opMap 不再含 update_package（此前成功时重复两条）
$db41 = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$updLogCount = fn(): int => (int)$db41->query(
    "SELECT COUNT(*) FROM operation_logs WHERE action='系统更新' OR action LIKE '系统更新（%'")->fetchColumn();
$updBefore = $updLogCount();
[$st, $r] = $relogin->uploadZip(make_zip($pkgFiles('9.9.13')));
$updAfter = $updLogCount();
$lastUpd = $db41->query("SELECT action,detail FROM operation_logs ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$apiPhp41 = (string)file_get_contents("$root/public/api.php");
check('站内更新成功只记一条操作日志（带版本与包哈希）',
    $st === 200 && $updAfter === $updBefore + 1
    && ($lastUpd['action'] ?? '') === '系统更新'
    && str_contains((string)($lastUpd['detail'] ?? ''), '包SHA256:')
    && !str_contains($apiPhp41, "'update_package' =>"),
    "got $st logs $updBefore->$updAfter " . json_encode($lastUpd, JSON_UNESCAPED_UNICODE));
$db41 = null;
// 管理员经 users_update 重置他人密码时自己 CSRF 不变，重置自己时轮换且旧 Token 失效
$relogin->call('me'); $tok41 = $relogin->csrf;
[, $r] = $relogin->call('users');
$uid41 = [];
foreach ($r['users'] ?? [] as $u) $uid41[$u['username']] = (int)$u['id'];
[$stOther] = $relogin->call('users_update', 'POST',
    ['id' => $uid41['student1'] ?? 0, 'new_password' => 'student-pass-1']);
$tokAfterOther = $relogin->csrf;
[$stSelf] = $relogin->call('users_update', 'POST',
    ['id' => $uid41['admin1'] ?? 0, 'new_password' => 'admin-pass-1']);
$tokAfterSelf = $relogin->csrf;
$relogin->csrf = $tok41;
[$stOld] = $relogin->call('subjects', 'POST', ['name' => '旧Token科目']);
$relogin->csrf = $tokAfterSelf;
[$stNew] = $relogin->call('subjects', 'POST', ['name' => 'CSRF轮换验证科目']);
check('管理员重置自己密码轮换 CSRF（重置他人不变、旧 Token 失效）',
    $stOther === 200 && $tokAfterOther === $tok41
    && $stSelf === 200 && $tokAfterSelf !== '' && $tokAfterSelf !== $tok41
    && $stOld === 403 && $stNew === 200,
    "other $stOther self $stSelf old $stOld new $stNew");

// ---------- v1.9.66 后端：坏 UTF-8 与快照容错（静态） ----------
$httpPhp = (string)@file_get_contents("$root/app/core/http.php");
$attemptsPhp = (string)@file_get_contents("$root/app/core/attempts.php");
check('json_out 坏UTF-8替代不空响应+attempt_item快照缺字段容错（v1.9.66）',
    str_contains($httpPhp, 'JSON_INVALID_UTF8_SUBSTITUTE')
    && str_contains($attemptsPhp, 'function attempt_item(array $a, array $r, mixed $snap, bool $withdrawn)')
    && str_contains($attemptsPhp, '（本题内容缺失）')
    && str_contains($attemptsPhp, 'JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE'));

// ---------- v1.9.46：类型混淆全站矩阵（display_errors=1 原始响应） ----------
echo "== 类型混淆矩阵 v1.9.46（全站） ==\n";
// v1.9.41 管理员重置 student1 密码已使旧 $user 会话失效，矩阵用新登录会话
$user = new Client($base);
$user->call('login', 'POST', ['username' => 'student1', 'password' => 'student-pass-1']);
$db46 = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$cnt46 = fn(string $sql): int => (int)$db46->query($sql)->fetchColumn();
$loginLogBefore46 = $cnt46("SELECT COUNT(*) FROM login_logs");
$settingsBefore46 = $db46->query("SELECT key,value FROM settings ORDER BY key")->fetchAll(PDO::FETCH_KEY_PAIR);

// auth：login/register/change_password 凭据只认 string（数组/对象/数字/布尔/null）
foreach ($badCreds as $i => $bad) {
    $typeReject(new Client($base), "login username 类型错误#$i 400 纯 JSON", 'login', 'POST',
        ['username' => $bad, 'password' => 'x']);
    $typeReject(new Client($base), "login password 类型错误#$i 400 纯 JSON", 'login', 'POST',
        ['username' => 'admin1', 'password' => $bad]);
    $typeReject(new Client($base), "register username 类型错误#$i 400 纯 JSON", 'register', 'POST',
        ['username' => $bad, 'password' => 'student-pass-9']);
    $typeReject(new Client($base), "register password 类型错误#$i 400 纯 JSON", 'register', 'POST',
        ['username' => 'typebad' . $i, 'password' => $bad]);
    $typeReject($user, "change_password old 类型错误#$i 400 纯 JSON", 'change_password', 'POST',
        ['old' => $bad, 'new' => 'student-pass-1']);
    $typeReject($user, "change_password new 类型错误#$i 400 纯 JSON", 'change_password', 'POST',
        ['old' => 'student-pass-1', 'new' => $bad]);
}
check('类型错误登录不记日志（限流/日志前拦截）',
    $cnt46("SELECT COUNT(*) FROM login_logs") === $loginLogBefore46
    && $cnt46("SELECT COUNT(*) FROM login_logs WHERE username='Array'") === 0
    && $cnt46("SELECT COUNT(*) FROM users WHERE username='Array'") === 0);
[$st] = (new Client($base))->call('login', 'POST', ['username' => 'admin1', 'password' => 'admin-pass-1']);
check('类型矩阵后正常登录不受限流影响', $st === 200, "got $st");

// GET 数组参数（keyword/id/page 等此前 Warning 污染或 (int) 数组变 1）
$getArrayCases46 = [
    [$user, 'search keyword[]', '/api.php?action=search&keyword[]=x'],
    [$user, 'search subject_id[]', '/api.php?action=search&keyword=x&subject_id[]=1'],
    [$user, 'search page[]', '/api.php?action=search&keyword=x&page[]=1'],
    [$relogin, 'questions keyword[]', '/api.php?action=questions&keyword[]=x'],
    [$relogin, 'questions difficulty[]', '/api.php?action=questions&difficulty[]=1'],
    [$user, 'chapters subject_id[]', '/api.php?action=chapters&subject_id[]=1'],
    [$user, 'favorite_list keyword[]', '/api.php?action=favorite_list&keyword[]=x'],
    [$user, 'wrong_list page[]', '/api.php?action=wrong_list&page[]=1'],
    [$user, 'history kind[]', '/api.php?action=history&kind[]=exam'],
    [$user, 'attempt_detail id[]', '/api.php?action=attempt_detail&id[]=1'],
    [$user, 'attempt_resume attempt_id[]', '/api.php?action=attempt_resume&attempt_id[]=1'],
    [$user, 'attempt_resume pending_question_ids[]', '/api.php?action=attempt_resume&pending_question_ids[]=1'],
    [$user, 'attempt_questions offset[]', '/api.php?action=attempt_questions&attempt_id=1&offset[]=0'],
    [$relogin, 'admin_records keyword[]', '/api.php?action=admin_records&keyword[]=x'],
    [$relogin, 'admin_records page[]', '/api.php?action=admin_records&page[]=1'],
    [$relogin, 'admin_record_detail id[]', '/api.php?action=admin_record_detail&id[]=1'],
    [$relogin, 'operation_logs keyword[]', '/api.php?action=operation_logs&keyword[]=x'],
    [$relogin, 'login_logs success[]', '/api.php?action=login_logs&success[]=1'],
    [$relogin, 'export subject_id[]', '/api.php?action=export&subject_id[]=1'],
    [$relogin, 'export ids[]', '/api.php?action=export&ids[]=1'],
    [$user, 'papers id[]', '/api.php?action=papers&id[]=1'],
];
foreach ($getArrayCases46 as [$c46, $name46, $path46])
    $typeRawReject($c46, "GET $name46 400 纯 JSON", $path46);
// DELETE id[] 此前 (int) 数组变 1 会删 1 号记录
foreach (['subjects', 'questions', 'users', 'papers'] as $act46)
    $typeRawReject($relogin, "DELETE $act46 id[] 400 纯 JSON", "/api.php?action=$act46&id[]=x", 'DELETE');
$typeRawReject($relogin, 'DELETE chapters id[] 400 纯 JSON',
    '/api.php?action=chapters&id[]=x&subject_id=1', 'DELETE');
check('DELETE id[] 未误删 1 号科目/用户/试题',
    $cnt46("SELECT COUNT(*) FROM subjects WHERE id=1") === 1
    && $cnt46("SELECT COUNT(*) FROM users WHERE id=1") === 1
    && $cnt46("SELECT COUNT(*) FROM questions WHERE id=1") === 1);

// 普通用户：收藏/练习配置/答题保存/交卷嵌套类型
$typeReject($user, 'favorite question_id 数组 400', 'favorite', 'POST', ['question_id' => [1]]);
$typeReject($user, 'favorite question_id 布尔 400', 'favorite', 'POST', ['question_id' => true]);
$typeReject($user, 'favorite question_id 带尾巴字符串 400', 'favorite', 'POST', ['question_id' => '1x']);
$uni46 = ['mode' => 'unified', 'subject_ids' => [1], 'sources' => ['all'], 'sort' => 'sequential'];
foreach ([
    'mode 数组' => ['mode' => ['unified']],
    'limit 数组' => ['limit' => [1]],
    'limit 布尔' => ['limit' => true],
    'question_ids 嵌套' => ['question_ids' => [[1]]],
    'request_id 数组' => ['request_id' => ['x']],
    'subject_ids 嵌套' => ['subject_ids' => [[1]]],
    'chapters_by_subject 嵌套' => ['chapters_by_subject' => [1 => [[1]]]],
    'chapter_ids 嵌套' => ['chapter_ids' => [[1]]],
    'types 嵌套' => ['types' => [['single']]],
    'type_counts 嵌套' => ['type_counts' => ['single' => [1]]],
    'sources 嵌套' => ['sources' => [['all']]],
    'sort 数组' => ['sort' => ['sequential']],
    'memorize 数组' => ['memorize' => [1]],
    'memorize 字符串 false' => ['memorize' => 'false'],
] as $name46 => $over46)
    $typeReject($user, "practice_preview $name46 400", 'practice_preview', 'POST', array_merge($uni46, $over46));
$typeReject($user, 'practice_start force_new 数组 400', 'practice_start', 'POST',
    array_merge($uni46, ['force_new' => [1]]));
$typeReject($user, 'practice_start shuffle_options 数组 400', 'practice_start', 'POST',
    array_merge($uni46, ['shuffle_options' => [1]]));
$typeReject($user, 'exam_start subject_id 数组 400', 'exam_start', 'POST',
    ['subject_id' => [1], 'single_count' => 1]);
$typeReject($user, 'exam_start single_count 数组 400', 'exam_start', 'POST',
    ['subject_id' => 1, 'single_count' => [1]]);
$typeReject($user, 'exam_start single_score 数组 400', 'exam_start', 'POST',
    ['subject_id' => 1, 'single_count' => 1, 'single_score' => [1]]);
$typeReject($user, 'exam_start duration_min 布尔 400', 'exam_start', 'POST',
    ['subject_id' => 1, 'single_count' => 1, 'duration_min' => true]);
$typeReject($user, 'attempt_finish attempt_id 数组 400', 'attempt_finish', 'POST', ['attempt_id' => [1]]);
$typeReject($user, 'practice_record_delete attempt_id 数组 400', 'practice_record_delete', 'POST',
    ['attempt_id' => [1]]);
$typeReject($user, 'exam_submit failed_question_ids 嵌套 400', 'exam_submit', 'POST',
    ['attempt_id' => 1, 'failed_question_ids' => [[1]]]);
$typeReject($user, 'exam_submit save_warning 数组 400', 'exam_submit', 'POST',
    ['attempt_id' => 1, 'save_warning' => [1]]);
// selected 嵌套：需未答练习题/进行中考试题才走到校验，现场各开一场
[, $r] = $user->call('practice_start', 'POST', array_merge($uni46, ['limit' => 1, 'force_new' => true]));
$aq46 = (int)($r['attempt']['questions'][0]['id'] ?? 0);
$typeReject($user, 'practice_answer selected 嵌套数组 400', 'practice_answer', 'POST',
    ['attempt_question_id' => $aq46, 'selected' => [['A']]]);
$typeReject($user, 'practice_answer attempt_question_id 数组 400', 'practice_answer', 'POST',
    ['attempt_question_id' => [$aq46], 'selected' => ['A']]);
[, $r] = $user->call('exam_start', 'POST', ['subject_id' => 1, 'single_count' => 1, 'duration_min' => 60]);
$examAq46 = (int)($r['attempt']['questions'][0]['id'] ?? 0);
$typeReject($user, 'exam_save selected 嵌套数组 400', 'exam_save', 'POST',
    ['attempt_question_id' => $examAq46, 'selected' => [['A']], 'save_version' => 1]);
$typeReject($user, 'exam_save save_version 数组 400', 'exam_save', 'POST',
    ['attempt_question_id' => $examAq46, 'selected' => ['A'], 'save_version' => [1]]);
$typeReject($user, 'exam_save marked 数组 400', 'exam_save', 'POST',
    ['attempt_question_id' => $examAq46, 'selected' => ['A'], 'marked' => [1]]);

// 管理员：用户/设置/题库/章节/试题/批量/试卷/导入/记录删除
$typeReject($relogin, 'users 新建 username 数组 400', 'users', 'POST',
    ['username' => ['x'], 'password' => 'student-pass-9']);
$typeReject($relogin, 'users 新建 password 数字 400', 'users', 'POST',
    ['username' => 'typebad9', 'password' => 123456]);
$typeReject($relogin, 'users 新建 role 数组 400', 'users', 'POST',
    ['username' => 'typebad9', 'password' => 'student-pass-9', 'role' => ['user']]);
$typeReject($relogin, 'users_update id 数组 400', 'users_update', 'POST', ['id' => [1]]);
$typeReject($relogin, 'users_update new_password 数组 400', 'users_update', 'POST',
    ['id' => 2, 'new_password' => ['x']]);
$typeReject($relogin, 'users_update role 数组 400', 'users_update', 'POST',
    ['id' => 2, 'role' => ['user']]);
$typeReject($relogin, 'users_update status 数组 400', 'users_update', 'POST',
    ['id' => 2, 'status' => [1]]);
$typeReject($relogin, 'users_update status 字符串 false 400', 'users_update', 'POST',
    ['id' => 2, 'status' => 'false']);
foreach ([
    'site_name 数组' => ['site_name' => ['x']],
    'brand_title 数组' => ['brand_title' => ['x']],
    'announcement_text 数组' => ['announcement_text' => ['x']],
    'registration_open 数组' => ['registration_open' => [1]],
    'shuffle_options 字符串 false' => ['shuffle_options' => 'false'],
    'multi_strategy 数组' => ['multi_strategy' => ['strict']],
    'multi_fixed_score 数组' => ['multi_fixed_score' => [1]],
    'multi_fixed_score 非数字字符串' => ['multi_fixed_score' => 'x'],
] as $name46 => $body46)
    $typeReject($relogin, "settings $name46 400", 'settings', 'POST', $body46);
check('settings 类型错误未落库（无 Array 值、设置不变）',
    $db46->query("SELECT key,value FROM settings ORDER BY key")->fetchAll(PDO::FETCH_KEY_PAIR) === $settingsBefore46);
$typeReject($relogin, 'subjects name 数组 400', 'subjects', 'POST', ['name' => ['x']]);
$typeReject($relogin, 'subjects description 数组 400', 'subjects', 'POST',
    ['name' => '类型矩阵科目', 'description' => ['x']]);
$typeReject($relogin, 'subjects id 数组 400', 'subjects', 'POST',
    ['id' => [1], 'name' => '类型矩阵科目']);
$typeReject($relogin, 'subjects is_shared 数组 400', 'subjects', 'POST',
    ['name' => '类型矩阵科目', 'is_shared' => [1]]);
$typeReject($relogin, 'chapters name 数组 400', 'chapters', 'POST',
    ['subject_id' => 1, 'name' => ['x']]);
$typeReject($relogin, 'chapters subject_id 数组 400', 'chapters', 'POST',
    ['subject_id' => [1], 'name' => '类型矩阵章节']);
$typeReject($relogin, 'chapters parent_id 数组 400', 'chapters', 'POST',
    ['subject_id' => 1, 'name' => '类型矩阵章节', 'parent_id' => [1]]);
$q46 = ['subject_id' => 1, 'type' => 'single', 'content' => '类型矩阵题干',
    'options' => [['id' => 'A', 'text' => '甲'], ['id' => 'B', 'text' => '乙']],
    'answer' => ['A'], 'explanation' => '', 'difficulty' => 2];
foreach ([
    'type 数组' => ['type' => ['single']],
    'content 数组' => ['content' => ['x']],
    'explanation 数组' => ['explanation' => ['x']],
    'difficulty 数组' => ['difficulty' => [2]],
    'subject_id 数组' => ['subject_id' => [1]],
    'chapter_id 数组' => ['chapter_id' => [1]],
    'options 非列表' => ['options' => ['a' => ['id' => 'A', 'text' => '甲']]],
    'options 元素数字' => ['options' => [123, ['id' => 'B', 'text' => '乙']]],
    'option id 数组' => ['options' => [['id' => ['A'], 'text' => '甲'], ['id' => 'B', 'text' => '乙']]],
    'option text 数组' => ['options' => [['id' => 'A', 'text' => ['甲']], ['id' => 'B', 'text' => '乙']]],
    'answer 嵌套' => ['answer' => [['A']]],
    'answer 数字' => ['answer' => 1],
] as $name46 => $over46)
    $typeReject($relogin, "questions $name46 400", 'questions', 'POST', array_merge($q46, $over46));
$typeReject($relogin, 'questions_batch ids 嵌套 400', 'questions_batch', 'POST',
    ['ids' => [[1]], 'subject_id' => 1, 'op' => 'delete']);
$typeReject($relogin, 'questions_batch op 数组 400', 'questions_batch', 'POST',
    ['ids' => [1], 'subject_id' => 1, 'op' => ['delete']]);
$typeReject($relogin, 'questions_batch chapter_id 数组 400', 'questions_batch', 'POST',
    ['ids' => [1], 'subject_id' => 1, 'op' => 'move', 'chapter_id' => [1]]);
$typeReject($relogin, 'papers name 数组 400', 'papers', 'POST',
    ['name' => ['x'], 'items' => [['question_id' => 1, 'score' => 1]]]);
$typeReject($relogin, 'papers items 非列表 400', 'papers', 'POST',
    ['name' => '类型矩阵试卷', 'items' => ['a' => ['question_id' => 1]]]);
$typeReject($relogin, 'papers items 元素标量 400', 'papers', 'POST',
    ['name' => '类型矩阵试卷', 'items' => ['x']]);
$typeReject($relogin, 'papers question_id 数组 400', 'papers', 'POST',
    ['name' => '类型矩阵试卷', 'items' => [['question_id' => [1], 'score' => 1]]]);
$typeReject($relogin, 'papers score 数组 400', 'papers', 'POST',
    ['name' => '类型矩阵试卷', 'items' => [['question_id' => 1, 'score' => [1]]]]);
$typeReject($relogin, 'papers duration_min 数组 400', 'papers', 'POST',
    ['name' => '类型矩阵试卷', 'duration_min' => [60], 'items' => [['question_id' => 1, 'score' => 1]]]);
$typeReject($relogin, 'papers id 数组 400', 'papers', 'POST',
    ['id' => [1], 'name' => '类型矩阵试卷', 'items' => [['question_id' => 1, 'score' => 1]]]);
$imp46 = array_merge($q46, ['subject_name' => '类型矩阵导入科目', 'chapter_name' => '']);
$typeReject($relogin, 'import_commit subject_id 数组 400', 'import_commit', 'POST',
    ['subject_id' => [1], 'questions' => [$imp46]]);
$typeReject($relogin, 'import_commit questions 非列表 400', 'import_commit', 'POST',
    ['subject_id' => 1, 'questions' => ['a' => $imp46]]);
$typeReject($relogin, 'import_commit questions 元素标量 400', 'import_commit', 'POST',
    ['subject_id' => 1, 'questions' => ['x']]);
$typeReject($relogin, 'import_commit subject_name 数组 400', 'import_commit', 'POST',
    ['subject_id' => 0, 'questions' => [array_merge($imp46, ['subject_name' => ['x']])]]);
$typeReject($relogin, 'import_commit chapter_name 数组 400', 'import_commit', 'POST',
    ['subject_id' => 1, 'questions' => [array_merge($imp46, ['chapter_name' => ['x']])]]);
$typeReject($relogin, 'import_commit content 数组整批 400', 'import_commit', 'POST',
    ['subject_id' => 1, 'questions' => [array_merge($imp46, ['content' => ['x']])]]);
$typeReject($relogin, 'import_commit bank_import 数组 400', 'import_commit', 'POST',
    ['subject_id' => 0, 'bank_import' => [1], 'questions' => [$imp46]]);
$typeReject($relogin, 'import_commit merge_subjects 嵌套 400', 'import_commit', 'POST',
    ['subject_id' => 0, 'bank_import' => true, 'merge_subjects' => [['x']], 'questions' => [$imp46]]);
$typeReject($relogin, 'import_commit duplicate_mode 数组 400', 'import_commit', 'POST',
    ['subject_id' => 1, 'duplicate_mode' => ['skip'], 'questions' => [$imp46]]);
$typeReject($relogin, 'admin_record_delete attempt_id 数组 400', 'admin_record_delete', 'POST',
    ['attempt_id' => [1]]);
check('管理员类型矩阵无 Array 落库（科目/章节/试题/试卷）',
    $cnt46("SELECT COUNT(*) FROM subjects WHERE name='Array'") === 0
    && $cnt46("SELECT COUNT(*) FROM chapters WHERE name='Array'") === 0
    && $cnt46("SELECT COUNT(*) FROM questions WHERE content='Array'") === 0
    && $cnt46("SELECT COUNT(*) FROM papers WHERE name='Array'") === 0);

// 上传结构：多文件 file[] / 普通字段冒充 file（导入与更新三入口共用校验）
$boundary46 = '----ql46' . bin2hex(random_bytes(6));
$multi46 = "--$boundary46\r\nContent-Disposition: form-data; name=\"file[]\"; filename=\"a.xlsx\"\r\n\r\nx\r\n"
    . "--$boundary46\r\nContent-Disposition: form-data; name=\"file[]\"; filename=\"b.xlsx\"\r\n\r\ny\r\n--$boundary46--\r\n";
$field46 = "--$boundary46\r\nContent-Disposition: form-data; name=\"file\"\r\n\r\nnot-a-file\r\n--$boundary46--\r\n";
foreach (['import_file', 'import_bank_preview', 'update_package'] as $act46) {
    $typeRawReject($relogin, "$act46 多文件 file[] 400 纯 JSON", "/api.php?action=$act46", 'POST',
        $multi46, ['Content-Type: multipart/form-data; boundary=' . $boundary46]);
    $typeRawReject($relogin, "$act46 普通字段冒充 file 400 纯 JSON", "/api.php?action=$act46", 'POST',
        $field46, ['Content-Type: multipart/form-data; boundary=' . $boundary46]);
}

// 正向兼容：GET 数字字符串、settings/is_shared 的 '1'/1、papers id:null、
// 判断题答案布尔、type_counts/subject_ids 数字字符串照常通过
[$st, $r] = $user->call('search', 'GET', null, ['keyword' => '类型', 'subject_id' => '1', 'page' => '1']);
check('兼容 GET 数字字符串筛选', $st === 200 && $pureJson($user->lastRaw), "got $st");
[$st] = $relogin->call('settings', 'POST',
    ['registration_open' => '1', 'shuffle_options' => 1, 'multi_fixed_score' => '1']);
check("兼容 settings '1'/1/数字字符串", $st === 200 && $pureJson($relogin->lastRaw), "got $st");
[$st, $r] = $relogin->call('subjects', 'POST', ['name' => '类型兼容科目', 'is_shared' => '1']);
$compatSid46 = (int)($r['id'] ?? 0);
check("兼容 is_shared '1' 建科目", $st === 200 && $compatSid46 > 0, "got $st");
[$st, $r] = $relogin->call('papers', 'POST', ['id' => null, 'name' => '类型兼容试卷',
    'items' => [['question_id' => 1, 'score' => '1.5']]]);
$compatPaper46 = (int)($r['id'] ?? 0);
check('兼容 papers id:null 与分值数字字符串', $st === 200 && $compatPaper46 > 0, "got $st");
if ($compatPaper46) $relogin->call('papers', 'DELETE', null, ['id' => $compatPaper46]);
[$st] = $relogin->call('question_create', 'POST', ['subject_id' => $compatSid46, 'type' => 'boolean',
    'content' => '类型兼容判断题', 'options' => [], 'answer' => true, 'difficulty' => '2']);
check('兼容判断题答案布尔与难度数字字符串', $st === 200, "got $st");
[$st] = $user->call('practice_preview', 'POST',
    ['mode' => 'unified', 'subject_ids' => ['1'], 'type_counts' => ['single' => '1'],
     'sources' => ['all'], 'sort' => 'sequential', 'memorize' => 0]);
check('兼容 subject_ids/type_counts 数字字符串', $st === 200 && $pureJson($user->lastRaw), "got $st");
if ($compatSid46) $relogin->call('subjects', 'DELETE', null, ['id' => $compatSid46]);
$db46 = null;

// ---------- v1.9.66：1718 题背题分块（直插临时库建场） ----------
// 复现用户场景：1718 题背题首块 50 题正常、第 51 题起分块加载；块内混入
// 空快照/缺字段快照/坏 UTF-8 快照，整块仍须 200 下发 50 题不拖垮同块。
echo "== v1.9.66 分块 ==\n";
$db66 = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$db66->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$uid66 = (int)$db66->query("SELECT id FROM users WHERE username='student1'")->fetchColumn();
$db66->prepare("INSERT INTO attempts(user_id,kind,mode,config,status,started_at,total_score,total_count,scope_key)
    VALUES(?,'practice','unified',?,'doing',?,1718,1718,NULL)")
    ->execute([$uid66, json_encode(['unified'=>true,'memorize'=>true,'subject_ids'=>[$sharedId],
        'chapters'=>[],'types'=>[],'sources'=>[],'sort'=>'sequential']), time()]);
$attempt66 = (int)$db66->lastInsertId();
$ins66 = $db66->prepare("INSERT INTO attempt_questions(attempt_id,question_id,sort,snapshot,max_score) VALUES(?,?,?,?,1)");
$db66->beginTransaction();
for ($i = 0; $i < 1718; $i++) {
    if ($i === 55) $snap66 = ''; // 旧版坏 UTF-8 让 snapshot 编码失败落空串
    elseif ($i === 56) $snap66 = '{"type":"single"}'; // 快照缺字段
    elseif ($i === 57) $snap66 = '{"type":"single","content":"坏' . "\xC3\x28" . '题","options":[],"answer":["A"],"explanation":""}';
    else $snap66 = json_encode(['question_id'=>$q1,'type'=>'single','content'=>'分块题' . ($i + 1),
        'options'=>[['id'=>'A','text'=>'甲'],['id'=>'B','text'=>'乙']],'answer'=>['A'],
        'explanation'=>'解析' . ($i + 1)], JSON_UNESCAPED_UNICODE);
    $ins66->execute([$attempt66, $q1, $i, $snap66]);
}
$db66->commit();
[$st, $r] = $user->call('attempt_resume', 'GET', null, ['attempt_id' => $attempt66]);
check('1718题背题开场分块（首块50+状态串1718）', $st === 200
    && !empty($r['attempt']['chunked']) && (int)($r['attempt']['total_count'] ?? 0) === 1718
    && count($r['attempt']['questions'] ?? []) === 50
    && strlen((string)($r['attempt']['states'] ?? '')) === 1718, "got $st");
[$st, $r] = $user->call('attempt_questions', 'GET', null,
    ['attempt_id' => $attempt66, 'offset' => 50, 'limit' => 50]);
check('1718题 offset50 分块50题且覆盖第51题（背题带答案）', $st === 200
    && (int)($r['offset'] ?? -1) === 50 && count($r['questions'] ?? []) === 50
    && ($r['questions'][0]['content'] ?? '') === '分块题51'
    && ($r['questions'][0]['answer'] ?? null) === ['A'], "got $st raw=" . substr($user->lastRaw, 0, 160));
check('分块内空/缺字段/坏UTF-8快照容错占位不拖垮整块', $st === 200
    && ($r['questions'][5]['content'] ?? '') === '（本题内容缺失）'
    && ($r['questions'][6]['content'] ?? '') === '（本题内容缺失）'
    && ($r['questions'][6]['options'] ?? null) === [] && ($r['questions'][6]['answer'] ?? null) === []
    && ($r['questions'][7]['content'] ?? '') === '（本题内容缺失）'
    && ($r['questions'][8]['content'] ?? '') === '分块题59');
[$st, $r] = $user->call('attempt_questions', 'GET', null,
    ['attempt_id' => $attempt66, 'offset' => 1700, 'limit' => 50]);
check('1718题 offset1700 尾块18题到第1718题', $st === 200
    && (int)($r['offset'] ?? -1) === 1700 && count($r['questions'] ?? []) === 18
    && ($r['questions'][0]['content'] ?? '') === '分块题1701'
    && ($r['questions'][17]['content'] ?? '') === '分块题1718', "got $st");
// json_out 坏 UTF-8：科目名混入非法字节，响应须是合法 JSON 且坏字变 U+FFFD，不空响应
$db66->prepare("INSERT INTO subjects(name,is_shared,created_at) VALUES(?,1,?)")
    ->execute(["坏\xC3\x28科目66", time()]);
$badSid66 = (int)$db66->lastInsertId();
[$st, $r] = $user->call('subjects');
check('坏UTF-8科目名响应不空、替代字符下发', $st === 200 && $pureJson($user->lastRaw)
    && str_contains($user->lastRaw, "\xEF\xBF\xBD"), "got $st raw=" . substr($user->lastRaw, 0, 160));
$db66->prepare("DELETE FROM subjects WHERE id=?")->execute([$badSid66]);
$db66 = null;

// ---------- v1.9.67：损坏快照结算与密码边界 ----------
echo "== v1.9.67 回归 ==\n";
[$st] = (new Client($base))->call('register', 'POST', ['username'=>'longpw67','password'=>str_repeat('x',73)]);
check('新密码超过 bcrypt 72 字节被拒', $st === 400, "got $st");
[$st] = (new Client($base))->call('register', 'POST', ['username'=>'widepw67','password'=>str_repeat('汉',25)]);
check('中文新密码超过 72 字节被拒', $st === 400, "got $st");
$pw67 = str_repeat('汉',24);
$a67 = new Client($base); $b67 = new Client($base);
[$st, $r] = $a67->call('register', 'POST', ['username'=>'patch67user','password'=>$pw67]);
check('72 字节中文密码仍可注册', $st === 200, "got $st");
$uid67 = (int)($r['user']['id'] ?? 0);
$b67->call('login','POST',['username'=>'patch67user','password'=>$pw67]);
[$st] = $a67->call('change_password','POST',['old'=>$pw67,'new'=>'patch-pass-67']);
check('72 字节密码可验证改密', $st === 200, "got $st");
[$st, $r] = $b67->call('me');
check('改密后的旧会话 me 返回未登录', $st === 200 && array_key_exists('user',$r) && $r['user'] === null, "got $st");
[$st, $r] = $a67->call('me');
check('改密后的当前会话 me 仍登录', $st === 200 && (int)($r['user']['id'] ?? 0) === $uid67, "got $st");
$db67 = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$db67->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$valid67 = json_encode(['type'=>'single','content'=>'有效试题','options'=>[['id'=>'A','text'=>'甲'],['id'=>'B','text'=>'乙']],'answer'=>['A']], JSON_UNESCAPED_UNICODE);
$emptyAnswer67 = json_encode(['type'=>'single','content'=>'无答案试题','options'=>[['id'=>'A','text'=>'甲'],['id'=>'B','text'=>'乙']],'answer'=>[],'explanation'=>''], JSON_UNESCAPED_UNICODE);
$make67 = function (string $kind, ?int $deadline) use ($db67,$uid67,$q1,$q2,$q4,$valid67,$emptyAnswer67): int {
    $db67->prepare("INSERT INTO attempts(user_id,kind,mode,config,status,started_at,deadline_at,total_score,total_count) VALUES(?,?,'random','{}','doing',?,?,3,3)")->execute([$uid67,$kind,time()-30,$deadline]);
    $aid = (int)$db67->lastInsertId();
    $ins = $db67->prepare("INSERT INTO attempt_questions(attempt_id,question_id,sort,snapshot,selected,max_score) VALUES(?,?,?,?,?,1)");
    $ins->execute([$aid,$q1,0,$valid67,'["A"]']);
    $ins->execute([$aid,$q4,1,'','["A"]']);
    $ins->execute([$aid,$q2,2,$emptyAnswer67,'[]']);
    return $aid;
};
$exam67 = $make67('exam',time()+300);
[$st,$r] = $a67->call('exam_submit','POST',['attempt_id'=>$exam67]);
$x67 = $r['attempt'] ?? [];
check('含损坏快照的考试可交卷且仅有效题计分', $st === 200 && ($x67['status'] ?? '') === 'submitted' && (float)($x67['earned_score'] ?? -1) === 1.0 && (int)($x67['correct_count'] ?? -1) === 1 && !empty($x67['questions'][1]['invalid_snapshot']) && !empty($x67['questions'][2]['invalid_snapshot']) && (float)($x67['questions'][1]['score'] ?? -1) === 0.0 && (float)($x67['questions'][2]['score'] ?? -1) === 0.0, "got $st");
$progress67 = $db67->prepare('SELECT question_id,attempts FROM question_progress WHERE user_id=? ORDER BY question_id');
$progress67->execute([$uid67]); $p67=$progress67->fetchAll(PDO::FETCH_ASSOC);
check('损坏题不改累计练习和错题数据', count($p67) === 1 && (int)($p67[0]['question_id'] ?? 0) === (int)$q1 && (int)($p67[0]['attempts'] ?? 0) === 1);
[$st,$r] = $a67->call('exam_submit','POST',['attempt_id'=>$exam67]);
$progress67->execute([$uid67]); $again67=$progress67->fetchAll(PDO::FETCH_ASSOC);
check('损坏快照考试重复交卷仍幂等', $st===200 && $again67===$p67);
$expired67 = $make67('exam',time()-1);
[$st,$r] = $a67->call('attempt_resume','GET',null,['attempt_id'=>$expired67]);
check('损坏快照考试超时也正常自动交卷', $st===200 && !empty($r['expired']) && empty($r['attempt']), "got $st");
$practice67 = $make67('practice',null);
$aq67 = (int)$db67->query("SELECT id FROM attempt_questions WHERE attempt_id=$practice67 AND sort=1")->fetchColumn();
[$st,$r] = $a67->call('practice_answer','POST',['attempt_question_id'=>$aq67,'selected'=>['A']]);
check('损坏快照练习拒绝判分而非 500/误计分', $st===400, "got $st");
$goodAq67=(int)$db67->query("SELECT id FROM attempt_questions WHERE attempt_id=$practice67 AND sort=0")->fetchColumn();
[$st,$r]=$a67->call('practice_answer','POST',['attempt_question_id'=>$goodAq67,'selected'=>['A']]);
check('缺可选解析的有效快照仍能正常判分',$st===200&&!empty($r['correct'])&&($r['explanation']??null)==='',"got $st");
$db67=null;

// ---------- 写接口边界与响应头 ----------
echo "== 写接口边界与响应头 ==\n";
$edgeAdmin = new Client($base);
[$st, $r] = $edgeAdmin->call('login', 'POST', ['username' => 'admin1', 'password' => 'admin-pass-1']);
check('边界测试管理员仍可登录', $st === 200 && ($r['user']['role'] ?? '') === 'admin', "got $st");
[$st] = $edgeAdmin->call('subjects', 'POST', ['name' => '   ']);
check('创建空名题库返回 400', $st === 400, "got $st");
[, $r] = $edgeAdmin->call('subjects', 'POST', ['name' => '边界测试题库']);
$edgeSid = (int)($r['id'] ?? 0);
[$st] = $edgeAdmin->call('subjects', 'POST', ['id' => $edgeSid, 'name' => '']);
check('修改题库为空名返回 400', $edgeSid > 0 && $st === 400, "got $st");
[$st] = $edgeAdmin->call('subjects', 'POST', ['id' => $edgeSid, 'name' => '边界测试题库']);
check('题库更新同值仍成功', $edgeSid > 0 && $st === 200, "got $st");
[, $r] = $edgeAdmin->call('chapters', 'POST', ['subject_id' => $edgeSid, 'name' => '父章节']);
$edgeParent = (int)($r['id'] ?? 0);
[$st, $r] = $edgeAdmin->call('chapters', 'POST',
    ['subject_id' => $edgeSid, 'parent_id' => $edgeParent, 'name' => '子章节']);
$edgeChild = (int)($r['id'] ?? 0);
check('同题库有效父章节可创建', $st === 200 && $edgeParent > 0 && $edgeChild > 0);
foreach ([
    '父章节不存在' => ['subject_id' => $edgeSid, 'parent_id' => -1],
    '父章节属于其他题库' => ['subject_id' => $sharedId, 'parent_id' => $edgeParent],
    '父章节是自己' => ['id' => $edgeParent, 'parent_id' => $edgeParent],
    '父章节是后代' => ['id' => $edgeParent, 'parent_id' => $edgeChild],
] as $label => $params) {
    [$st] = $edgeAdmin->call('chapters', 'POST', $params + ['name' => '不应写入']);
    check($label . '返回 400', $st === 400, "got $st");
}
[$st] = $edgeAdmin->call('chapters', 'POST', ['id' => $edgeChild, 'name' => '子章节改名']);
[, $r] = $edgeAdmin->call('chapters', 'GET', null, ['subject_id' => $edgeSid]);
$edgeChapters = array_column($r['chapters'] ?? [], null, 'id');
check('改名未传 parent_id 时保留父章节，拒绝的修改不落库',
    $st === 200 && (int)($edgeChapters[$edgeChild]['parent_id'] ?? 0) === $edgeParent
    && ($edgeChapters[$edgeChild]['name'] ?? '') === '子章节改名'
    && ($edgeChapters[$edgeParent]['name'] ?? '') === '父章节');
[$st] = $edgeAdmin->call('chapters', 'POST', ['id' => $edgeChild, 'parent_id' => null, 'name' => '移至根章节']);
[, $r] = $edgeAdmin->call('chapters', 'GET', null, ['subject_id' => $edgeSid]);
$edgeChapters = array_column($r['chapters'] ?? [], null, 'id');
check('显式 parent_id=null 可移至根章节', $st === 200
    && array_key_exists('parent_id', $edgeChapters[$edgeChild] ?? [])
    && $edgeChapters[$edgeChild]['parent_id'] === null);
[, $r] = $edgeAdmin->call('questions', 'POST', ['subject_id' => $edgeSid,
    'type' => 'single', 'content' => '边界测试试题', 'options' => $opts, 'answer' => ['A']]);
$edgeQ = (int)($r['id'] ?? 0);
foreach (['questions' => $edgeQ, 'subjects' => $edgeSid] as $action => $id) {
    [$deleted] = $edgeAdmin->call($action, 'DELETE', null, ['id' => $id]);
    [$missing] = $edgeAdmin->call($action, 'DELETE', null, ['id' => $id]);
    check($action . '删除存在项成功、重复删除返回 404', $id > 0 && $deleted === 200 && $missing === 404,
        "got $deleted/$missing");
}
[$st, $r] = $edgeAdmin->call('subjects', 'POST', ['id' => $edgeSid, 'name' => '不应写入']);
check('更新不存在的题库返回 404', $st === 404 && ($r['error'] ?? '') === '题库不存在', "got $st");
foreach (['logout', 'change_password', 'register'] as $action) {
    [$st] = $edgeAdmin->call($action);
    check($action . ' 拒绝 GET 且声明 Allow: POST', $st === 405
        && in_array('allow: post', array_map('strtolower', $edgeAdmin->lastHeaders), true), "got $st");
}
[, $r] = $edgeAdmin->call('me');
check('拒绝 GET 后保持原登录态', ($r['user']['username'] ?? '') === 'admin1');
$headerValues = ['x-content-type-options: nosniff', 'x-frame-options: sameorigin',
    'referrer-policy: strict-origin-when-cross-origin'];
[$pageStatus] = $edgeAdmin->rawRequest('/');
$pageHeaders = array_map('strtolower', $edgeAdmin->lastHeaders);
[$apiStatus] = $edgeAdmin->call('me');
check('页面和 API 均发送安全响应头', $pageStatus === 200 && $apiStatus === 200
    && !array_diff($headerValues, $pageHeaders)
    && !array_diff($headerValues, array_map('strtolower', $edgeAdmin->lastHeaders)));

// 临时库模拟 v6 原地升级，确认重新建表且原账号保留；用一行配额记录验证限流与过期。
$edgeDb = new PDO('sqlite:' . $tmp . '/data/quizlab.sqlite');
$edgeDb->exec('DROP TABLE IF EXISTS registration_rate_limits; DELETE FROM schema_migrations WHERE version=7');
[, $r] = $edgeAdmin->call('me');
$limitMigrated = (bool)$edgeDb->query("SELECT 1 FROM sqlite_master
    WHERE type='table' AND name='registration_rate_limits'")->fetchColumn();
check('v6 原地升级补齐注册限流表并保留账号', $limitMigrated
    && (bool)$edgeDb->query('SELECT 1 FROM schema_migrations WHERE version=7')->fetchColumn()
    && ($r['user']['username'] ?? '') === 'admin1');
if ($limitMigrated) {
    require_once "$root/app/core/logs.php";
    $windowStart = time() - 30;
    $edgeDb->prepare('INSERT INTO registration_rate_limits(ip, window_start, attempts) VALUES(?,?,?)')
        ->execute(['127.0.0.1', $windowStart, QL_REGISTER_MAX_IP]);
    $edgeVisitor = new Client($base);
    $edgeAccount = ['username' => 'rateguard', 'password' => 'rate-pass-1'];
    [$st, $r] = $edgeVisitor->call('register', 'POST', $edgeAccount);
    $retry = (int)($r['retry_after'] ?? 0);
    check('注册额度用满返回 429 + Retry-After 且不写入账号、不续限流窗口', $st === 429
        && $retry > 0 && $retry <= QL_REGISTER_WINDOW
        && in_array("retry-after: $retry", array_map('strtolower', $edgeVisitor->lastHeaders), true)
        && !(bool)$edgeDb->query("SELECT 1 FROM users WHERE username='rateguard'")->fetchColumn()
        && (int)$edgeDb->query("SELECT window_start FROM registration_rate_limits WHERE ip='127.0.0.1'")->fetchColumn() === $windowStart,
        "got $st");
    [$st] = $edgeVisitor->call('register', 'POST', ['username' => 'admin1', 'password' => 'rate-pass-1']);
    check('注册配额用满时重复用户名同样返回 429', $st === 429, "got $st");
    $edgeDb->exec("UPDATE registration_rate_limits SET window_start=0");
    [$st] = $edgeVisitor->call('register', 'POST', ['username' => 'admin1', 'password' => 'rate-pass-1']);
    check('重复用户名返回 400 且消耗注册配额', $st === 400
        && (int)$edgeDb->query("SELECT attempts FROM registration_rate_limits WHERE ip='127.0.0.1'")->fetchColumn() === 1,
        "got $st");
    [$st, $r] = $edgeVisitor->call('register', 'POST', $edgeAccount);
    check('注册配额过期后正常恢复', $st === 200 && ($r['user']['username'] ?? '') === 'rateguard', "got $st");
}
$edgeDb = null;

// ---------- 汇总 ----------
echo "\n基线版本 v{$baseVersion}：通过 {$pass}，失败 {$fail}\n";
if ($failures) {
    echo "失败项：\n - " . implode("\n - ", $failures) . "\n";
    echo "服务器日志尾部：\n" . implode("\n", array_slice(explode("\n", (string)@file_get_contents("$tmp/server.log")), -20)) . "\n";
}
exit($fail === 0 ? 0 : 1);
