<?php
declare(strict_types=1);
/** 站点管理：用户管理/站点设置/站内更新。
 *  原 public/api.php 的 case 分支 verbatim 迁移：action 名、参数、权限、
 *  响应与状态码全部不变。返回 true 表示本模块已处理（正常路径均以 json_out 结束），
 *  false 表示 action 不属于本模块，交下一个模块。 */
function ql_module_admin(PDO $pdo, array $b, string $action): bool {
switch ($action) {

case 'users': {
    $me=require_admin();
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        // 管理员新建用户
        $name=trim(ql_in_string($b,'username','',true)); $pw=ql_in_string($b,'password','',true);
        $roleIn=ql_in_string($b,'role','',true);
        $role=in_array($roleIn,['admin','user'],true)?$roleIn:'user';
        if (!valid_username($name)) json_out(['error'=>'用户名 2-32 位，限字母数字下划线中文'],400);
        if (!ql_password_ok($pw)) json_out(['error'=>'密码至少 6 个字符且不超过 72 字节'],400);
        $st=$pdo->prepare("SELECT id FROM users WHERE username=?"); $st->execute([$name]);
        if ($st->fetch()) json_out(['error'=>'用户名已被占用'],400);
        $pdo->prepare("INSERT INTO users(username,password_hash,role,status,created_at) VALUES(?,?,?,?,?)")
            ->execute([$name,password_hash($pw,PASSWORD_DEFAULT),$role,1,time()]);
        json_out(['ok'=>true,'id'=>(int)$pdo->lastInsertId()]);
    }
    if ($_SERVER['REQUEST_METHOD']==='PUT' || ($_SERVER['REQUEST_METHOD']==='POST' && ql_in_int($b,'id'))) {
        json_out(['error'=>'未知操作'],400);
    }
    if ($_SERVER['REQUEST_METHOD']==='DELETE') {
        $id=ql_in_int($_GET,'id');
        if ($id===$me['id']) json_out(['error'=>'不能删除自己'],400);
        // 最后一个管理员的检查与删除同一写事务：并发删/降级两个管理员时串行复查，不会删到无人管理
        $pdo->exec('BEGIN IMMEDIATE');
        try{
            $st=$pdo->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$id]); $t=$st->fetch();
            if (!$t){$pdo->exec('ROLLBACK');json_out(['error'=>'用户不存在'],404);}
            if ($t['role']==='admin' && (int)$pdo->query("SELECT COUNT(*) c FROM users WHERE role='admin' AND status=1")->fetch()['c']<=1){
                $pdo->exec('ROLLBACK');json_out(['error'=>'不能删除最后一个管理员'],400);
            }
            foreach (['attempt_questions','attempts','question_progress','favorites'] as $tbl) {
                if ($tbl==='attempt_questions')
                    $pdo->prepare("DELETE FROM attempt_questions WHERE attempt_id IN (SELECT id FROM attempts WHERE user_id=?)")->execute([$id]);
                else $pdo->prepare("DELETE FROM $tbl WHERE user_id=?")->execute([$id]);
            }
            $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
            $pdo->exec('COMMIT');
            if (($t['avatar'] ?? '')!=='' && ($avatarPath=ql_avatar_path((string)$t['avatar']))) @unlink($avatarPath);
        }catch(Throwable $e){
            try{$pdo->exec('ROLLBACK');}catch(Throwable $ignored){}
            throw $e;
        }
        json_out(['ok'=>true]);
    }
    $rows=$pdo->query("SELECT u.id,u.username,u.nickname,u.avatar,u.role,u.status,u.created_at,
        (SELECT COUNT(*) FROM attempts a WHERE a.user_id=u.id AND a.status='submitted') attempt_count,
        (SELECT COALESCE(SUM(attempts),0) FROM question_progress p WHERE p.user_id=u.id) answered
        FROM users u ORDER BY u.id")->fetchAll();
    foreach ($rows as &$row) $row['avatar_url']=ql_user_payload($row)['avatar_url'];
    unset($row);
    json_out(['users'=>$rows]);
}

case 'users_update': {
    $me=require_admin();
    $id=ql_in_int($b,'id');
    // 先校验全部字段再写：密码太短时角色/状态也不能先行生效；哈希在取锁前算
    $newPw=ql_in_string($b,'new_password','',true);
    $roleIn=ql_in_string($b,'role','',true);
    $statusIn=array_key_exists('status',$b)&&$b['status']!==null?(ql_in_bool($b,'status')?1:0):null;
    $nicknameIn=array_key_exists('nickname',$b)&&$b['nickname']!==null?trim(ql_in_string($b,'nickname','',true)):null;
    if ($nicknameIn!==null && (ql_password_length($nicknameIn)>32 || preg_match('/[\x00-\x1F\x7F]/u',$nicknameIn))) json_out(['error'=>'昵称不超过 32 个字符'],400);
    if ($newPw!=='' && !ql_password_ok($newPw)) json_out(['error'=>'新密码至少 6 个字符且不超过 72 字节'],400);
    $newHash=$newPw!==''?password_hash($newPw,PASSWORD_DEFAULT):null;
    // 目标现状与最后一个管理员的检查都在写事务内复查：并发降级/禁用串行化，不会降到无人管理
    $pdo->exec('BEGIN IMMEDIATE');
    try{
        $st=$pdo->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$id]); $t=$st->fetch();
        if (!$t){$pdo->exec('ROLLBACK');json_out(['error'=>'用户不存在'],404);}
        $role=in_array($roleIn,['admin','user'],true)?$roleIn:$t['role'];
        $status=$statusIn ?? (int)$t['status'];
        $lastAdmin = $t['role']==='admin' && (int)$pdo->query("SELECT COUNT(*) c FROM users WHERE role='admin' AND status=1")->fetch()['c']<=1;
        if ($lastAdmin && ($role!=='admin' || !$status)){$pdo->exec('ROLLBACK');json_out(['error'=>'不能降级或禁用最后一个管理员'],400);}
        if ($id===$me['id'] && !$status){$pdo->exec('ROLLBACK');json_out(['error'=>'不能禁用自己'],400);}
        $pdo->prepare("UPDATE users SET role=?,status=?,nickname=? WHERE id=?")->execute([$role,$status,$nicknameIn ?? (string)($t['nickname'] ?? ''),$id]);
        if ($newHash!==null)
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$newHash,$id]);
        $pdo->exec('COMMIT');
    }catch(Throwable $e){
        try{$pdo->exec('ROLLBACK');}catch(Throwable $ignored){}
        throw $e;
    }
    // 管理员重置密码同样轮换密码版本：目标用户其他会话失效；若重置的是自己，
    // 当前会话同步新标记、重生 Session ID 并轮换 CSRF Token（与自助改密同一
    // 策略，v1.9.41 补齐此前漏掉的 CSRF 轮换）；重置他人或只改角色/状态时
    // 自己的 Token 不变
    $selfPwReset=false;
    if ($newHash!==null) {
        $token=ql_password_rotated($id);
        if ($id===(int)$me['id']) { $_SESSION['pw_token']=$token; session_regenerate_id(true); $selfPwReset=true; }
    }
    json_out(['ok'=>true,'csrf_token'=>$selfPwReset?ql_csrf_rotate():ql_csrf_token()]);
}

case 'admin_avatar_upload': {
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => '请用 POST 上传头像'], 405);
    $id = ql_in_int($_POST, 'id');
    $st = $pdo->prepare("SELECT id,avatar FROM users WHERE id=?"); $st->execute([$id]); $t = $st->fetch();
    if (!$t) json_out(['error' => '用户不存在'], 404);
    $name = ql_avatar_store_upload($id);
    $pdo->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$name, $id]);
    ql_avatar_delete_file((string)($t['avatar'] ?? ''));
    json_out(['ok' => true]);
}

case 'admin_avatar_delete': {
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => '仅支持 POST'], 405);
    $id = ql_in_int($b, 'id');
    $st = $pdo->prepare("SELECT avatar FROM users WHERE id=?"); $st->execute([$id]); $t = $st->fetch();
    if (!$t) json_out(['error' => '用户不存在'], 404);
    $pdo->prepare("UPDATE users SET avatar='' WHERE id=?")->execute([$id]);
    ql_avatar_delete_file((string)($t['avatar'] ?? ''));
    json_out(['ok' => true]);
}

case 'settings': {
    require_user();
    if($_SERVER['REQUEST_METHOD']==='POST'){ require_admin();
        // 先全部校验再落库（v1.9.46 类型校验）：策略白名单、固定得分 0-100、
        // 开关只认布尔/0/1/'0'/'1'、文本只认 string，非法值不连带改掉其他设置
        $setVals=[];
        if(isset($b['multi_strategy'])){
            $v=ql_in_string($b,'multi_strategy','',true);
            if(!in_array($v,['strict','partial','fixed'],true))
                json_out(['error'=>'多选题评分策略不合法'],400);
            $setVals['multi_strategy']=$v;
        }
        if(isset($b['multi_fixed_score'])){
            $v=ql_in_float($b,'multi_fixed_score');
            if($v<0||$v>100) json_out(['error'=>'固定得分分值须在 0 到 100 之间'],400);
            $setVals['multi_fixed_score']=(string)$v;
        }
        foreach(['shuffle_options','registration_open','announcement_enabled'] as $k)
            if(isset($b[$k])) $setVals[$k]=ql_in_bool($b,$k)?'1':'0';
        foreach(['site_name','footer_copyright','footer_icp','announcement_text','brand_title'] as $k)
            if(isset($b[$k])) $setVals[$k]=ql_in_string($b,$k,'',true);
        if(isset($setVals['brand_title'])&&preg_match_all('/./us',trim($setVals['brand_title']))>60)
            json_out(['error'=>'登录页顶部标题不能超过 60 字'],400);
        foreach(['footer_copyright','footer_icp'] as $k)
            if(isset($setVals[$k])&&preg_match_all('/./us',trim($setVals[$k]))>200)
                json_out(['error'=>'页脚文本不能超过 200 字'],400);
        if(isset($setVals['announcement_text'])&&preg_match_all('/./us',trim($setVals['announcement_text']))>500)
            json_out(['error'=>'公告文本不能超过 500 字'],400);
        foreach($setVals as $k=>$v)
            $pdo->prepare("INSERT INTO settings VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value")
                ->execute([$k,in_array($k,['footer_copyright','footer_icp','announcement_text','brand_title'],true)
                    ?(trim($v)?:($k==='brand_title'?'QuizLab':'')):$v]);
        json_out(['ok'=>true]);
    }
    json_out(['multi_strategy'=>setting('multi_strategy','strict'),'multi_fixed_score'=>setting('multi_fixed_score','1'),'shuffle_options'=>setting('shuffle_options','1'),
        'registration_open'=>setting('registration_open','1'),'site_name'=>setting('site_name','QuizLab'),
        'footer_copyright'=>setting('footer_copyright','© {year} {site} 版权所有'),'footer_icp'=>setting('footer_icp',''),
        'announcement_enabled'=>setting('announcement_enabled','0'),'announcement_text'=>setting('announcement_text',''),'brand_title'=>setting('brand_title','QuizLab')?:'QuizLab',
        'version'=>ql_current_version(),'update_max_mb'=>QL_UPDATE_MAX_UPLOAD/1048576,
        'update_check_enabled'=>setting('update_check_enabled','1')]);
}

case 'update_package': {
    // 站内更新：仅管理员上传 zip 更新包，校验/备份/覆盖/回滚见 app/update.php
    require_admin();
    if ($_SERVER['REQUEST_METHOD']!=='POST') json_out(['error'=>'请用 POST 上传更新包'],405);
    $f=ql_uploaded_file('file');
    if ($f===null) json_out(['error'=>'请选择更新包 zip 文件'],400);
    if ($f['error']!==UPLOAD_ERR_OK) {
        $msg = in_array($f['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)
            ? '更新包超过服务器上传上限（php.ini upload_max_filesize），请调大后再传'
            : '上传失败（错误码 '.$f['error'].'），请重试';
        json_out(['error'=>$msg],400);
    }
    if (!preg_match('/\.zip$/i',$f['name'])) json_out(['error'=>'只支持 .zip 更新包'],400);
    if ($f['size']<=0) json_out(['error'=>'更新包是空文件'],400);
    if ($f['size']>QL_UPDATE_MAX_UPLOAD) json_out(['error'=>'更新包超过 '.(QL_UPDATE_MAX_UPLOAD/1048576).'MB 上限'],400);
    $zipData=@file_get_contents($f['tmp_name']);
    if ($zipData===false||$zipData==='') json_out(['error'=>'读取上传文件失败，请重试'],400);
    // 更新审计（v1.9.37）：记录包哈希与版本变化，事后可核对装的是哪个包；
    // 包内文件哈希由更新器在覆盖前/后各校验一遍（manifest 二次验证）
    $pkgSha=hash('sha256',$zipData);
    try {
        $result=ql_apply_update($zipData);
        $result['package_sha256']=$pkgSha;
        ql_log_operation('系统更新', 'v'.($result['from_version']??'?').'→v'.($result['to_version']??'?')
            .' 包SHA256:'.substr($pkgSha,0,16).' 文件:'.($result['files']??0));
        json_out($result);
    } catch (Throwable $e) {
        ql_log_operation('系统更新失败', '包SHA256:'.substr($pkgSha,0,16).' '.$e->getMessage());
        json_out(['error'=>$e->getMessage()],400);
    }
}

case 'update_check': {
    // GitHub 版本检测（v1.9.77）：仅管理员；force 跳过 6 小时缓存
    require_admin();
    if ($_SERVER['REQUEST_METHOD']!=='POST') json_out(['error'=>'仅支持 POST'],405);
    json_out(['ok'=>true] + ql_update_check(!empty($b['force'])));
}

case 'update_check_settings': {
    require_admin();
    if ($_SERVER['REQUEST_METHOD']!=='POST') json_out(['error'=>'仅支持 POST'],405);
    if (array_key_exists('enabled',$b))
        ql_update_setting_set('update_check_enabled', !empty($b['enabled']) ? '1' : '0');
    if (array_key_exists('dismissed_version',$b)) {
        $v=trim(ql_in_string($b,'dismissed_version','',true));
        if ($v!=='' && !preg_match('/^\d+\.\d+\.\d+$/',$v)) json_out(['error'=>'版本号不合法'],400);
        ql_update_setting_set('update_dismissed_version',$v);
    }
    json_out(['ok'=>true,'enabled'=>setting('update_check_enabled','1')==='1',
        'dismissed_version'=>setting('update_dismissed_version','')]);
}

case 'update_from_github': {
    // 一键更新（v1.9.77）：下载 GitHub Release 资产，digest 校验后走原更新流程
    require_admin();
    if ($_SERVER['REQUEST_METHOD']!=='POST') json_out(['error'=>'仅支持 POST'],405);
    try {
        $expectVersion=trim(ql_in_string($b,'version','',true));
        $expectDigest=trim(ql_in_string($b,'digest','',true));
        $result=ql_update_from_github($expectVersion,$expectDigest);
        ql_log_operation('系统更新（GitHub一键）', 'v'.($result['from_version']??'?').'→v'.($result['to_version']??'?')
            .' 包SHA256:'.substr((string)($result['package_sha256']??''),0,16).' 文件:'.($result['files']??0));
        json_out($result);
    } catch (Throwable $e) {
        ql_log_operation('系统更新失败（GitHub一键）', $e->getMessage());
        json_out(['error'=>$e->getMessage()],400);
    }
}

case 'admin_dashboard': {
    require_admin();
    $one=function($sql,$args=[])use($pdo){$st=$pdo->prepare($sql);$st->execute($args);return $st->fetch();};
    $today=strtotime('today');
    // 正确率按实际已作答统计（v1.9.36）：交卷未答题 is_correct=0 但 answered_at 为空，
    // 不进分母（考试成绩仍全卷计分，submit_exam 不变）
    $acc=$one("SELECT COUNT(*) answered, COALESCE(SUM(is_correct),0) correct FROM attempt_questions
        WHERE is_correct IS NOT NULL AND (answered_at IS NOT NULL OR (selected IS NOT NULL AND selected NOT IN ('','[]')))");
    $trend=[];
    for($i=6;$i>=0;$i--){
        $from=$today-$i*86400; $to=$from+86400;
        $trend[]=['day'=>date('m-d',$from),
            'attempts'=>(int)$one("SELECT COUNT(*) c FROM attempts WHERE started_at>=? AND started_at<?",[$from,$to])['c'],
            'answered'=>(int)$one("SELECT COUNT(*) c FROM attempt_questions WHERE answered_at>=? AND answered_at<?",[$from,$to])['c']];
    }
    $fail24=(int)$one("SELECT COUNT(*) c FROM login_logs WHERE success=0 AND created_at>=?",[time()-86400])['c'];
    $failTop=$pdo->prepare("SELECT username,ip,COUNT(*) c FROM login_logs WHERE success=0 AND created_at>=? GROUP BY username,ip ORDER BY c DESC LIMIT 5");
    $failTop->execute([time()-86400]);
    json_out([
        'user_count'=>(int)$one("SELECT COUNT(*) c FROM users")['c'],
        'subject_count'=>(int)$one("SELECT COUNT(*) c FROM subjects")['c'],
        'question_count'=>(int)$one("SELECT COUNT(*) c FROM questions WHERE status=1")['c'],
        'today_practice'=>(int)$one("SELECT COUNT(*) c FROM attempts WHERE kind='practice' AND started_at>=?",[$today])['c'],
        'today_exam'=>(int)$one("SELECT COUNT(*) c FROM attempts WHERE kind='exam' AND started_at>=?",[$today])['c'],
        'today_answered'=>(int)$one("SELECT COUNT(*) c FROM attempt_questions WHERE answered_at>=?",[$today])['c'],
        'answered'=>(int)$acc['answered'],'correct'=>(int)$acc['correct'],
        'accuracy'=>$acc['answered']?round($acc['correct']/$acc['answered']*100,1):0,
        'trend'=>$trend,
        'subjects'=>$pdo->query("SELECT s.id,s.name,(SELECT COUNT(*) FROM questions q WHERE q.subject_id=s.id AND q.status=1) qcount FROM subjects s ORDER BY qcount DESC,s.id")->fetchAll(),
        'login_fail_24h'=>$fail24,'login_fail_top'=>$failTop->fetchAll(),
    ]);
}

case 'admin_records': {
    require_admin();
    $where=[];$args=[];
    $aKw=ql_in_string($_GET,'keyword'); $aKind=ql_in_string($_GET,'kind');
    $aStatus=ql_in_string($_GET,'status'); $aSid=ql_in_int($_GET,'subject_id');
    if($aKw!==''){$where[]="u.username LIKE ? ESCAPE '\\'";$args[]=ql_like_pattern($aKw);}
    if(in_array($aKind,['practice','exam'],true)){$where[]='a.kind=?';$args[]=$aKind;}
    if(in_array($aStatus,['doing','submitted'],true)){$where[]='a.status=?';$args[]=$aStatus;}
    if($aSid){
        $where[]='EXISTS(SELECT 1 FROM attempt_questions aq JOIN questions q ON q.id=aq.question_id WHERE aq.attempt_id=a.id AND q.subject_id=?)';
        $args[]=$aSid;
    }
    $whereSql=$where?'WHERE '.implode(' AND ',$where):'';
    $cst=$pdo->prepare("SELECT COUNT(*) FROM attempts a JOIN users u ON u.id=a.user_id $whereSql");
    $cst->execute($args);$total=(int)$cst->fetchColumn();
    $page=max(1,ql_in_int($_GET,'page',1));$pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $st=$pdo->prepare("SELECT a.id,a.user_id,u.username,a.kind,a.mode,a.status,a.config,a.started_at,a.submitted_at,a.total_count,a.correct_count,a.earned_score,a.total_score,
        (SELECT COUNT(*) FROM attempt_questions aq WHERE aq.attempt_id=a.id AND aq.selected IS NOT NULL AND aq.selected NOT IN ('','[]')) answered_count,
        (SELECT COALESCE(SUM(CASE WHEN aq.selected IS NOT NULL AND aq.selected NOT IN ('','[]') THEN aq.is_correct ELSE 0 END),0) FROM attempt_questions aq WHERE aq.attempt_id=a.id) correct_now
        FROM attempts a JOIN users u ON u.id=a.user_id $whereSql
        ORDER BY (a.status='doing') DESC, COALESCE(a.submitted_at,a.started_at) DESC, a.id DESC
        LIMIT $pageSize OFFSET ".(($page-1)*$pageSize));
    $st->execute($args);$rows=$st->fetchAll();
    $subsByAttempt=attempt_subject_names(array_column($rows,'id')); // 批量查科目，去 N+1
    foreach($rows as &$r){
        $c=json_decode($r['config'],true)?:[];
        $subs=$subsByAttempt[(int)$r['id']]??[];
        $r['subject_name']=count($subs)===1?$subs[0]:'全部科目';
        $r['title']=practice_config_title($c,(string)$r['mode']);
        $r['paper_name']=$c['paper_name']??null;
        $r['id']=(int)$r['id'];$r['total_count']=(int)$r['total_count'];$r['answered_count']=(int)$r['answered_count'];
        $r['correct_count']=$r['status']==='submitted'?(int)$r['correct_count']:(int)$r['correct_now'];
        $r['accuracy']=$r['answered_count']?round($r['correct_count']/$r['answered_count']*100,1):0;
        $r['earned_score']=(float)$r['earned_score'];$r['total_score']=(float)$r['total_score'];
        $r['started_at']=(int)$r['started_at'];$r['submitted_at']=$r['submitted_at']?(int)$r['submitted_at']:null;
        unset($r['config'],$r['correct_now']);
    }
    json_out(['items'=>$rows,'total'=>$total,'page'=>$page,'page_size'=>$pageSize]);
}

case 'admin_record_detail': {
    require_admin();
    $st=$pdo->prepare("SELECT a.*,u.username FROM attempts a JOIN users u ON u.id=a.user_id WHERE a.id=?");
    $st->execute([ql_in_int($_GET,'id')]);$a=$st->fetch();
    if(!$a)json_out(['error'=>'记录不存在'],404);
    $payload=attempt_payload($a,true,0,0,true);
    $payload['username']=$a['username'];
    json_out(['attempt'=>$payload]);
}

case 'admin_record_delete': {
    require_admin();
    if($_SERVER['REQUEST_METHOD']!=='POST')json_out(['error'=>'仅支持 POST'],405);
    $id=ql_in_int($b,'attempt_id');
    $st=$pdo->prepare("SELECT id FROM attempts WHERE id=?");$st->execute([$id]);
    if(!$st->fetch())json_out(['error'=>'记录不存在'],404);
    $pdo->beginTransaction();
    try{
        $pdo->prepare("DELETE FROM attempt_questions WHERE attempt_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM attempts WHERE id=?")->execute([$id]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    json_out(['ok'=>true]);
}

case 'operation_logs': {
    require_admin();
    $where=[];$args=[];
    $oKw=ql_in_string($_GET,'keyword');
    if($oKw!==''){$where[]="(username LIKE ? ESCAPE '\\' OR action LIKE ? ESCAPE '\\' OR detail LIKE ? ESCAPE '\\')";
        $kw=ql_like_pattern($oKw);$args=[$kw,$kw,$kw];}
    $whereSql=$where?'WHERE '.implode(' AND ',$where):'';
    $cst=$pdo->prepare("SELECT COUNT(*) FROM operation_logs $whereSql");$cst->execute($args);
    $total=(int)$cst->fetchColumn();
    $page=max(1,ql_in_int($_GET,'page',1));$pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $st=$pdo->prepare("SELECT id,username,action,detail,ip,created_at FROM operation_logs $whereSql ORDER BY id DESC LIMIT $pageSize OFFSET ".(($page-1)*$pageSize));
    $st->execute($args);
    json_out(['items'=>$st->fetchAll(),'total'=>$total,'page'=>$page,'page_size'=>$pageSize]);
}

case 'login_logs': {
    require_admin();
    $where=[];$args=[];
    $lKw=ql_in_string($_GET,'keyword'); $lSuccess=ql_in_string($_GET,'success');
    if($lKw!==''){$where[]="(username LIKE ? ESCAPE '\\' OR ip LIKE ? ESCAPE '\\')";
        $kw=ql_like_pattern($lKw);$args=[$kw,$kw];}
    if(in_array($lSuccess,['0','1'],true)){$where[]='success=?';$args[]=(int)$lSuccess;}
    $whereSql=$where?'WHERE '.implode(' AND ',$where):'';
    $cst=$pdo->prepare("SELECT COUNT(*) FROM login_logs $whereSql");$cst->execute($args);
    $total=(int)$cst->fetchColumn();
    $page=max(1,ql_in_int($_GET,'page',1));$pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $st=$pdo->prepare("SELECT id,username,success,ip,created_at FROM login_logs $whereSql ORDER BY id DESC LIMIT $pageSize OFFSET ".(($page-1)*$pageSize));
    $st->execute($args);$rows=$st->fetchAll();
    foreach($rows as &$r)$r['success']=(int)$r['success'];
    json_out(['items'=>$rows,'total'=>$total,'page'=>$page,'page_size'=>$pageSize,
        'fail_24h'=>(int)$pdo->query("SELECT COUNT(*) FROM login_logs WHERE success=0 AND created_at>=".(time()-86400))->fetchColumn()]);
}

default: return false;
}
}
