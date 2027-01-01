<?php
declare(strict_types=1);
/** 登录校验、权限、站点设置读取（原 app/lib.php 拆分）。由 app/lib.php 统一加载，勿单独 require 顺序依赖。 */

/** 用户对外资料：昵称优先显示由前端处理；头像只下发接口地址，不暴露文件名路径 */
function ql_user_payload(array $u): array {
    $avatar = (string)($u['avatar'] ?? '');
    return ['id'=>(int)$u['id'],'username'=>$u['username'],'nickname'=>(string)($u['nickname'] ?? ''),
        'avatar_url'=>$avatar !== '' ? 'api.php?action=avatar&id='.(int)$u['id'].'&v='.rawurlencode(pathinfo($avatar, PATHINFO_FILENAME)) : '',
        'role'=>$u['role']];
}
function ql_avatar_dir(): string { return __DIR__ . '/../../data/avatars'; }
function ql_avatar_path(string $name): ?string {
    if (!preg_match('/^[A-Za-z0-9_-]+\.(?:png|jpg|webp|gif)$/', $name)) return null;
    return ql_avatar_dir() . '/' . $name;
}

/** 头像上传共用校验与落盘（个人设置与后台编辑共用，v1.9.76 抽取）：
 *  校验 $_FILES['file'] 为真实图片（PNG/JPG/WebP/GIF、≤2MB、≤4096px），
 *  随机文件名存入头像目录，返回文件名；校验失败直接 json_out 报错。 */
function ql_avatar_store_upload(int $uid): string {
    $f = $_FILES['file'] ?? null;
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($f['tmp_name'] ?? '')))
        json_out(['error' => '请选择头像图片'], 400);
    if ((int)($f['size'] ?? 0) <= 0 || (int)$f['size'] > 2 * 1024 * 1024)
        json_out(['error' => '头像图片不超过 2MB'], 400);
    $info = @getimagesize((string)$f['tmp_name']);
    $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($types[$info[2]]) || $info[0] > 4096 || $info[1] > 4096)
        json_out(['error' => '只支持 PNG、JPG、WebP、GIF 图片'], 400);
    $dir = ql_avatar_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir))
        json_out(['error' => '头像保存失败，请稍后重试'], 500);
    if (function_exists('ql_ensure_data_protection')) ql_ensure_data_protection(dirname($dir));
    $name = $uid . '_' . bin2hex(random_bytes(8)) . '.' . $types[$info[2]];
    if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $name))
        json_out(['error' => '头像保存失败，请稍后重试'], 500);
    return $name;
}

/** 删除旧头像文件（文件名先经 ql_avatar_path 白名单校验） */
function ql_avatar_delete_file(string $old): void {
    if ($old !== '' && ($path = ql_avatar_path($old))) @unlink($path);
}

function require_user(): array {
    if (empty($_SESSION['user'])) json_unauthenticated();
    // 每次校验账号仍存在、未被禁用，角色以数据库为准
    $st = db()->prepare("SELECT id,username,nickname,avatar,role,status FROM users WHERE id=?");
    $st->execute([$_SESSION['user']['id']]); $u = $st->fetch();
    if (!$u || !(int)$u['status']) { $_SESSION = []; json_unauthenticated('账号不存在或已被禁用'); }
    // 改密失效其他会话（v1.9.37）：密码版本标记存 settings，改密/重置时轮换；
    // 旧会话标记对不上即失效，当前会话在改密时同步新标记不受影响
    if (!ql_session_password_current((int)$u['id'])) {
        $_SESSION = []; json_unauthenticated('密码已修改，请重新登录');
    }
    $_SESSION['user'] = ql_user_payload($u);
    return $_SESSION['user'];
}

/** me 与受保护接口共用同一密码版本校验 */
function ql_session_password_current(int $uid): bool {
    $token = setting('pw_token_' . $uid);
    return $token === '' || hash_equals($token, (string)($_SESSION['pw_token'] ?? ''));
}

/** 登录/注册/安装成功后绑定当前密码版本标记到会话 */
function ql_session_bind_password(int $uid): void {
    $_SESSION['pw_token'] = setting('pw_token_' . $uid);
}
/** 改密/管理员重置后轮换密码版本标记：其他设备旧会话下次请求即失效；
 *  返回新标记，当前会话同步后继续有效。明确策略：不保留其他会话。 */
function ql_password_rotated(int $uid): string {
    $token = bin2hex(random_bytes(16));
    db()->prepare("INSERT INTO settings(key,value) VALUES(?,?)
        ON CONFLICT(key) DO UPDATE SET value=excluded.value")
        ->execute(['pw_token_' . $uid, $token]);
    return $token;
}

/** 密码长度按字符计（v1.9.37 统一函数）：mbstring→iconv→正则兜底，
 *  中文/emoji 按 1 字符；只约束新建/改密，已有密码登录不受影响 */
function ql_password_length(string $pw): int {
    if (function_exists('mb_strlen')) return mb_strlen($pw, 'UTF-8');
    if (function_exists('iconv_strlen')) {
        $n = @iconv_strlen($pw, 'UTF-8');
        if ($n !== false) return $n;
    }
    return preg_match_all('/./us', $pw) ?: strlen($pw);
}
function ql_password_ok(string $pw): bool {
    $n = ql_password_length($pw);
    // 新密码不得超过 bcrypt 72 字节；既有哈希与 password_verify 登录不变
    return $n >= 6 && strlen($pw) <= 72 && !str_contains($pw, "\0");
}

/** LIKE 字面匹配转义（v1.9.37 统一函数）：% _ \ 按字面查，
 *  配合 ESCAPE '\\' 使用，参数仍走绑定不拼 SQL */
function ql_like_escape(string $kw): string {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $kw);
}
function ql_like_pattern(string $kw): string {
    return '%' . ql_like_escape($kw) . '%';
}

function require_admin(): array {
    $u = require_user();
    if ($u['role'] !== 'admin') json_out(['error'=>'需要管理员权限'], 403);
    return $u;
}

function is_installed(): bool {
    return (int)db()->query("SELECT COUNT(*) c FROM users")->fetch()['c'] > 0;
}

function valid_username(string $n): bool {
    return (bool)preg_match('/^[A-Za-z0-9_\-\x{4e00}-\x{9fff}]{2,32}$/u', $n);
}

function setting(string $k, string $def=''): string {
    $st = db()->prepare("SELECT value FROM settings WHERE key=?"); $st->execute([$k]);
    $r = $st->fetch(); return $r ? $r['value'] : $def;
}
