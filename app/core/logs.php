<?php
declare(strict_types=1);
/** 操作记录与登录日志（v1.9.34，schema v5）：写入时顺带清理 180 天前日志。
 *  只记账号、动作、简要对象与 IP，不记密码、题干等敏感/大文本。
 *  v1.9.36：客户端 IP 反代兼容、UTF-8 安全截断不依赖 iconv、登录限流。 */

/** UTF-8 按字符截断（v1.9.36）：优先 mbstring，其次 iconv，都没有时用
 *  正则按 Unicode 字符切分兜底，不引入新扩展依赖；非法字节序列不报错。 */
function ql_utf8_substr(string $s, int $start, int $length): string {
    if (function_exists('mb_substr')) return mb_substr($s, $start, $length, 'UTF-8');
    if (function_exists('iconv_substr')) {
        $r = @iconv_substr($s, $start, $length, 'UTF-8');
        if ($r !== false) return $r;
    }
    if (preg_match_all('/./us', $s, $m)) return implode('', array_slice($m[0], $start, $length));
    return substr($s, $start, $length);
}

/** 客户端 IP：直连取 REMOTE_ADDR；反向代理在同机/内网（REMOTE_ADDR 为
 *  私有或回环地址）时才采信 X-Forwarded-For 首个公网/合法 IP，公网直连
 *  伪造 XFF 不采信，防限流与日志被绕过/污染。 */
function ql_client_ip(): string {
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $isPrivate = $remote === '' || filter_var($remote, FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    if ($isPrivate) {
        foreach (explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')) as $cand) {
            $cand = trim($cand);
            if (filter_var($cand, FILTER_VALIDATE_IP)) return substr($cand, 0, 64);
        }
        $real = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        if (filter_var($real, FILTER_VALIDATE_IP)) return substr($real, 0, 64);
    }
    return substr($remote, 0, 64);
}

function ql_prune_logs(PDO $pdo): void {
    // 低频清理（v1.9.37）：不依赖 Cron，借日志写入触发，但每小时最多真删一次
    // （data/log-prune.stamp 记上次清理时间），保留规则仍是 180 天；
    // 并发下重复清理无害，标记写失败则下次写入重试
    $stamp = __DIR__ . '/../../data/log-prune.stamp';
    $last = is_file($stamp) ? (int)@filemtime($stamp) : 0;
    if ($last > 0 && time() - $last < 3600) return;
    $cut = time() - 180 * 86400;
    $pdo->prepare("DELETE FROM operation_logs WHERE created_at<?")->execute([$cut]);
    $pdo->prepare("DELETE FROM login_logs WHERE created_at<?")->execute([$cut]);
    @touch($stamp);
}

function ql_log_operation(string $action, string $detail = ''): void {
    try {
        $pdo = db();
        $u = $_SESSION['user'] ?? null;
        $pdo->prepare("INSERT INTO operation_logs(user_id,username,action,detail,ip,created_at) VALUES(?,?,?,?,?,?)")
            ->execute([$u['id'] ?? null, $u['username'] ?? '', $action,
                ql_utf8_substr($detail, 0, 200), ql_client_ip(), time()]);
        ql_prune_logs($pdo);
    } catch (Throwable $ignored) { /* 日志失败不影响业务 */ }
}

function ql_log_login(string $username, bool $success, ?int $userId = null): void {
    try {
        $pdo = db();
        $pdo->prepare("INSERT INTO login_logs(user_id,username,success,ip,created_at) VALUES(?,?,?,?,?)")
            ->execute([$userId, ql_utf8_substr($username, 0, 64), $success ? 1 : 0, ql_client_ip(), time()]);
        ql_prune_logs($pdo);
    } catch (Throwable $ignored) { /* 日志失败不影响登录 */ }
}

/** 登录限流（v1.9.36）：按「账号+IP」与「IP 全账号」双维度统计窗口内
 *  失败次数（账号维度只计该 IP 的失败，异地攻击锁不住本人正常 IP；
 *  成功登录后该账号+IP 的计数清零）。超阈值返回需等待秒数（>0），
 *  调用方回 429 + Retry-After；限流期间的尝试不写失败日志，窗口不会
 *  被持续尝试无限续期，最长等待一个窗口（10 分钟），不长期锁定。 */
const QL_LOGIN_FAIL_WINDOW = 600;        // 统计窗口 10 分钟
const QL_LOGIN_FAIL_MAX_PAIR = 5;        // 同账号+同 IP 上限
const QL_LOGIN_FAIL_MAX_IP = 20;         // 同 IP 全账号上限（防撞库）
function ql_login_retry_after(PDO $pdo, string $username, string $ip): int {
    $since = time() - QL_LOGIN_FAIL_WINDOW;
    $retry = 0;
    // 账号+IP：只计最近一次成功之后的失败
    // 按日志 id 判定先后（created_at 只有秒级，同秒成功/失败不能靠时间戳分）
    $st = $pdo->prepare("SELECT created_at FROM login_logs
        WHERE username=? AND ip=? AND success=0 AND created_at>=?
          AND id > COALESCE((SELECT MAX(id) FROM login_logs
              WHERE username=? AND ip=? AND success=1), 0)
        ORDER BY created_at ASC");
    $st->execute([$username, $ip, $since, $username, $ip]);
    $fails = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if (count($fails) >= QL_LOGIN_FAIL_MAX_PAIR)
        $retry = max($retry, $fails[count($fails) - QL_LOGIN_FAIL_MAX_PAIR] + QL_LOGIN_FAIL_WINDOW - time());
    // IP 全账号
    $st = $pdo->prepare("SELECT created_at FROM login_logs
        WHERE ip=? AND success=0 AND created_at>=? ORDER BY created_at ASC");
    $st->execute([$ip, $since]);
    $fails = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if (count($fails) >= QL_LOGIN_FAIL_MAX_IP)
        $retry = max($retry, $fails[count($fails) - QL_LOGIN_FAIL_MAX_IP] + QL_LOGIN_FAIL_WINDOW - time());
    return max(0, $retry);
}

/** 注册限流：每个 IP 在首次有效注册尝试起 10 分钟内最多 10 次。
 *  只信 Web 服务器确认的 REMOTE_ADDR；反代由服务器配置可信来源后改写该值。 */
const QL_REGISTER_WINDOW = 600;
const QL_REGISTER_MAX_IP = 10;
function ql_register_retry_after(PDO $pdo): int {
    $remote=(string)($_SERVER['REMOTE_ADDR'] ?? '');
    $packed=filter_var($remote,FILTER_VALIDATE_IP) ? inet_pton($remote) : false;
    if ($packed !== false && strlen($packed) === 16
        && substr($packed,0,12) === str_repeat("\0",10)."\xff\xff")
        $packed=substr($packed,12); // IPv4 映射地址与 IPv4 共用配额
    $ip=$packed === false ? '' : inet_ntop($packed);
    $now=time();
    $cutoff=$now-QL_REGISTER_WINDOW;
    // 单条 SQLite 写入原子地重置过期窗口或增加计数；上限后不写入、不延长窗口。
    $st=$pdo->prepare("INSERT INTO registration_rate_limits(ip,window_start,attempts) VALUES(?,?,1)
        ON CONFLICT(ip) DO UPDATE SET
            window_start=CASE WHEN window_start<=? THEN excluded.window_start ELSE window_start END,
            attempts=CASE WHEN window_start<=? THEN 1 ELSE attempts+1 END
        WHERE window_start<=? OR attempts<?");
    $st->execute([$ip,$now,$cutoff,$cutoff,$cutoff,QL_REGISTER_MAX_IP]);
    if ($st->rowCount() > 0) {
        // 只在接受尝试时清除过期配额，不累积长期 IP 记录。
        $pdo->prepare('DELETE FROM registration_rate_limits WHERE window_start<=?')->execute([$cutoff]);
        return 0;
    }
    $st=$pdo->prepare('SELECT window_start FROM registration_rate_limits WHERE ip=?');
    $st->execute([$ip]);
    return max(1,min(QL_REGISTER_WINDOW,(int)$st->fetchColumn()+QL_REGISTER_WINDOW-$now));
}
