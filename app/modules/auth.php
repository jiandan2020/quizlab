<?php
declare(strict_types=1);
function ql_auth_require_post(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') return;
    header('Allow: POST');
    json_out(['error'=>'仅支持 POST'],405);
}

/** 认证：安装/注册/登录/登出/当前用户/改密码。
 *  原 public/api.php 的 case 分支 verbatim 迁移：action 名、参数、权限、
 *  响应与状态码全部不变。返回 true 表示本模块已处理（正常路径均以 json_out 结束），
 *  false 表示 action 不属于本模块，交下一个模块。 */
function ql_module_auth(PDO $pdo, array $b, string $action): bool {
switch ($action) {

case 'install': {
    if (is_installed()) json_out(['error'=>'已安装，不能重复初始化'],400);
    // 凭据只认 string（v1.9.46）：数组/对象/数字/布尔一律 400，不强转成 "Array" 建号
    $name=trim(ql_in_string($b,'username','',true)); $pw=ql_in_string($b,'password','',true);
    $siteName=trim(ql_in_string($b,'site_name','',true))?:'QuizLab';
    $regOpen=ql_in_bool($b,'registration_open');
    if (!valid_username($name)) json_out(['error'=>'用户名 2-32 位，限字母数字下划线中文'],400);
    if (!ql_password_ok($pw)) json_out(['error'=>'密码至少 6 个字符且不超过 72 字节'],400);
    $hash=password_hash($pw,PASSWORD_DEFAULT); // 哈希在取锁前算，不占写锁
    // 原子初始化：BEGIN IMMEDIATE 串行化并发安装，锁内复查已安装，
    // 管理员账号与站点设置同一事务落库，失败不留半成品
    $pdo->exec('BEGIN IMMEDIATE');
    try{
        if ((int)$pdo->query("SELECT COUNT(*) c FROM users")->fetch()['c']>0){
            $pdo->exec('ROLLBACK');
            json_out(['error'=>'已安装，不能重复初始化'],400);
        }
        $pdo->prepare("INSERT INTO users(username,password_hash,role,status,created_at) VALUES(?,?,'admin',1,?)")
            ->execute([$name,$hash,time()]);
        $uid=(int)$pdo->lastInsertId();
        foreach (['site_name'=>$siteName,
                  'registration_open'=>$regOpen?'1':'0'] as $k=>$val)
            $pdo->prepare("INSERT INTO settings VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value")->execute([$k,$val]);
        $pdo->exec('COMMIT');
    }catch(Throwable $e){
        try{$pdo->exec('ROLLBACK');}catch(Throwable $ignored){}
        throw $e;
    }
    session_regenerate_id(true);
    $_SESSION['user']=['id'=>$uid,'username'=>$name,'nickname'=>'','avatar_url'=>'','role'=>'admin']; ql_session_bind_password($uid);
    json_out(['user'=>$_SESSION['user'],'installed'=>true,'csrf_token'=>ql_csrf_rotate()]);
}

case 'register': {
    ql_auth_require_post();
    if (!is_installed()) json_out(['error'=>'系统尚未安装'],400);
    if (setting('registration_open','1')!=='1') json_out(['error'=>'注册已关闭，请联系管理员'],403);
    $name=trim(ql_in_string($b,'username','',true)); $pw=ql_in_string($b,'password','',true);
    if (!valid_username($name)) json_out(['error'=>'用户名 2-32 位，限字母数字下划线中文'],400);
    if (!ql_password_ok($pw)) json_out(['error'=>'密码至少 6 个字符且不超过 72 字节'],400);
    // 先原子占用配额，再算密码哈希；并发请求也不能超额。
    $retryAfter=ql_register_retry_after($pdo);
    if ($retryAfter>0) {
        header('Retry-After: '.$retryAfter);
        json_out(['error'=>'注册尝试过于频繁，请 '.ceil($retryAfter/60).' 分钟后再试',
            'retry_after'=>$retryAfter],429);
    }
    $st=$pdo->prepare("SELECT id FROM users WHERE username=?"); $st->execute([$name]);
    if ($st->fetch()) json_out(['error'=>'用户名已被占用'],400);
    try {
        $pdo->prepare("INSERT INTO users(username,password_hash,role,status,created_at) VALUES(?,?,'user',1,?)")
            ->execute([$name,password_hash($pw,PASSWORD_DEFAULT),time()]);
    } catch (PDOException $e) {
        // 并发注册同名：唯一约束冲突是业务错误（用户名已被占用），
        // 其他数据库异常不误判、照常抛出走 500 收口
        if ((string)$e->getCode()==='23000' && str_contains($e->getMessage(),'users.username'))
            json_out(['error'=>'用户名已被占用'],400);
        throw $e;
    }
    session_regenerate_id(true);
    $_SESSION['user']=['id'=>(int)$pdo->lastInsertId(),'username'=>$name,'nickname'=>'','avatar_url'=>'','role'=>'user']; ql_session_bind_password((int)$_SESSION['user']['id']);
    json_out(['user'=>$_SESSION['user'],'csrf_token'=>ql_csrf_rotate()]);
}

case 'login': {
    if (!is_installed()) json_out(['error'=>'系统尚未安装，请先完成安装向导','installed'=>false],400);
    // 登录限流（v1.9.36）：账号+IP / IP 双维度，超阈值 429 带 Retry-After，
    // 限流尝试不写失败日志（窗口不续期），最长等 10 分钟不长期锁定
    // 类型校验在限流与登录日志之前（v1.9.46）：类型错误 400，不记 Array 日志、不占限流计数
    $loginName=trim(ql_in_string($b,'username','',true));
    $loginPw=ql_in_string($b,'password','',true);
    $retryAfter=ql_login_retry_after($pdo,$loginName,ql_client_ip());
    if ($retryAfter>0) {
        header('Retry-After: '.$retryAfter);
        json_out(['error'=>'登录尝试过于频繁，请 '.ceil($retryAfter/60).' 分钟后再试','retry_after'=>$retryAfter],429);
    }
    $st=$pdo->prepare("SELECT * FROM users WHERE username=?"); $st->execute([$loginName]);
    $u=$st->fetch();
    if (!$u || !password_verify($loginPw, $u['password_hash'])) {
        ql_log_login($loginName, false, $u ? (int)$u['id'] : null);
        json_out(['error'=>'用户名或密码错误'],401);
    }
    if (!(int)($u['status']??1)) {
        ql_log_login($u['username'], false, (int)$u['id']);
        json_out(['error'=>'账号已被禁用，请联系管理员'],403);
    }
    ql_log_login($u['username'], true, (int)$u['id']);
    session_regenerate_id(true);
    $_SESSION['user']=ql_user_payload($u); ql_session_bind_password((int)$u['id']);
    json_out(['user'=>$_SESSION['user'],'csrf_token'=>ql_csrf_rotate()]);
}

case 'logout': {
    ql_auth_require_post();
    $_SESSION=[];
    if (ini_get('session.use_cookies')) {
        $cp=session_get_cookie_params();
        setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain']??'',(bool)($cp['secure']??false),(bool)($cp['httponly']??true));
    }
    session_destroy(); json_out(['ok'=>true]);
}

case 'me': {
    $user=null;
    if (!empty($_SESSION['user'])) {
        $st=$pdo->prepare("SELECT id,username,nickname,avatar,role,status FROM users WHERE id=?");
        $st->execute([$_SESSION['user']['id']]); $r=$st->fetch();
        if ($r && (int)$r['status'] && ql_session_password_current((int)$r['id'])) $user=ql_user_payload($r);
        else $_SESSION=[];
        if ($user) $_SESSION['user']=$user;
    }
    json_out(['user'=>$user,'installed'=>is_installed(),
        'registration_open'=>setting('registration_open','1')==='1',
        'site_name'=>setting('site_name','QuizLab'),'shuffle_options'=>setting('shuffle_options','1')==='1',
        'footer_copyright'=>setting('footer_copyright','© {year} {site} 版权所有'),
        'footer_icp'=>setting('footer_icp',''),
        'announcement_enabled'=>setting('announcement_enabled','0')==='1','announcement_text'=>setting('announcement_text',''),'brand_title'=>setting('brand_title','QuizLab')?:'QuizLab',
        'csrf_token'=>ql_csrf_token(),
        // 安装预检（v1.9.35）：data/ 落在 Web 根内时警告（数据库可能被直接下载），
        // 仅未安装时下发给安装向导展示；保护文件已由 db() 运行时补齐作兜底
        'data_warning'=>!is_installed() && ql_data_dir_web_exposed(__DIR__.'/../../data')]);
}

case 'profile_update': {
    ql_auth_require_post();
    $u=require_user();
    $nickname=trim(ql_in_string($b,'nickname','',true));
    if (ql_password_length($nickname)>32 || preg_match('/[\x00-\x1F\x7F]/u',$nickname))
        json_out(['error'=>'昵称不超过 32 个字符'],400);
    $pdo->prepare("UPDATE users SET nickname=? WHERE id=?")->execute([$nickname,$u['id']]);
    $st=$pdo->prepare("SELECT id,username,nickname,avatar,role FROM users WHERE id=?");
    $st->execute([$u['id']]); $_SESSION['user']=ql_user_payload($st->fetch());
    json_out(['ok'=>true,'user'=>$_SESSION['user']]);
}

case 'avatar_upload': {
    ql_auth_require_post();
    $u=require_user();
    $f=$_FILES['file'] ?? null;
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file((string)($f['tmp_name'] ?? '')))
        json_out(['error'=>'请选择头像图片'],400);
    if ((int)($f['size'] ?? 0)<=0 || (int)$f['size']>2*1024*1024)
        json_out(['error'=>'头像图片不超过 2MB'],400);
    $info=@getimagesize((string)$f['tmp_name']);
    $types=[IMAGETYPE_PNG=>['png','image/png'],IMAGETYPE_JPEG=>['jpg','image/jpeg'],
        IMAGETYPE_WEBP=>['webp','image/webp'],IMAGETYPE_GIF=>['gif','image/gif']];
    if (!$info || !isset($types[$info[2]]) || $info[0]>4096 || $info[1]>4096)
        json_out(['error'=>'只支持 PNG、JPG、WebP、GIF 图片'],400);
    $dir=ql_avatar_dir();
    if (!is_dir($dir) && !mkdir($dir,0775,true) && !is_dir($dir))
        json_out(['error'=>'头像保存失败，请稍后重试'],500);
    if (function_exists('ql_ensure_data_protection')) ql_ensure_data_protection(dirname($dir));
    $name=(int)$u['id'].'_'.bin2hex(random_bytes(8)).'.'.$types[$info[2]][0];
    if (!move_uploaded_file((string)$f['tmp_name'],$dir.'/'.$name))
        json_out(['error'=>'头像保存失败，请稍后重试'],500);
    $st=$pdo->prepare("SELECT avatar FROM users WHERE id=?"); $st->execute([$u['id']]);
    $old=(string)($st->fetch()['avatar'] ?? '');
    $pdo->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$name,$u['id']]);
    if ($old!=='' && ($oldPath=ql_avatar_path($old))) @unlink($oldPath);
    $st=$pdo->prepare("SELECT id,username,nickname,avatar,role FROM users WHERE id=?");
    $st->execute([$u['id']]); $_SESSION['user']=ql_user_payload($st->fetch());
    json_out(['ok'=>true,'user'=>$_SESSION['user']]);
}

case 'avatar_delete': {
    ql_auth_require_post();
    $u=require_user();
    $st=$pdo->prepare("SELECT avatar FROM users WHERE id=?"); $st->execute([$u['id']]);
    $old=(string)($st->fetch()['avatar'] ?? '');
    $pdo->prepare("UPDATE users SET avatar='' WHERE id=?")->execute([$u['id']]);
    if ($old!=='' && ($oldPath=ql_avatar_path($old))) @unlink($oldPath);
    $st=$pdo->prepare("SELECT id,username,nickname,avatar,role FROM users WHERE id=?");
    $st->execute([$u['id']]); $_SESSION['user']=ql_user_payload($st->fetch());
    json_out(['ok'=>true,'user'=>$_SESSION['user']]);
}

case 'avatar': {
    require_user();
    $id=ql_in_int($_GET,'id');
    $st=$pdo->prepare("SELECT avatar FROM users WHERE id=?"); $st->execute([$id]);
    $row=$st->fetch(); $path=$row ? ql_avatar_path((string)$row['avatar']) : null;
    if (!$path || !is_file($path)) json_out(['error'=>'头像不存在'],404);
    $mime=['png'=>'image/png','jpg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif']
        [strtolower(pathinfo($path,PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    header('Content-Type: '.$mime);
    header('Content-Length: '.filesize($path));
    header('Cache-Control: private, max-age=86400');
    readfile($path); exit;
}

case 'change_password': {
    ql_auth_require_post();
    $u=require_user();
    $st=$pdo->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$u['id']]); $row=$st->fetch();
    $oldPw=ql_in_string($b,'old','',true); $newPw=ql_in_string($b,'new','',true);
    if (!password_verify($oldPw,$row['password_hash'])) json_out(['error'=>'原密码错误'],400);
    if (!ql_password_ok($newPw)) json_out(['error'=>'新密码至少 6 个字符且不超过 72 字节'],400);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($newPw,PASSWORD_DEFAULT),$u['id']]);
    // 改密后重生 Session ID 并同步 CSRF（v1.9.37）；密码版本轮换使其他会话失效，
    // 当前会话同步新标记继续有效（明确策略：不保留其他设备登录态）
    $_SESSION['pw_token']=ql_password_rotated((int)$u['id']);
    session_regenerate_id(true);
    json_out(['ok'=>true,'csrf_token'=>ql_csrf_rotate()]);
}

default: return false;
}
}
