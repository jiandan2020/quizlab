<?php
declare(strict_types=1);
/** 练习与考试：开练/答题/恢复/分块/结束/开考/保存/交卷/固定试卷。
 *  原 public/api.php 的 case 分支 verbatim 迁移：action 名、参数、权限、
 *  响应与状态码全部不变。返回 true 表示本模块已处理（正常路径均以 json_out 结束），
 *  false 表示 action 不属于本模块，交下一个模块。 */
function ql_module_practice_exam(PDO $pdo, array $b, string $action): bool {
switch ($action) {

case 'practice_preview': {
    // 数量预览：与开场、查重共用 practice_normalize_config + practice_selection 同一实现
    $u=require_user();
    try{ $cfg=practice_normalize_config($b,$u); }
    catch(InvalidArgumentException $e){ json_out(['error'=>$e->getMessage()],400); }
    $total=practice_count_questions($u,$cfg);
    $practiceCount=practice_practice_count($u,$cfg);
    [$newKey,$oldKeys]=practice_scope_keys($cfg);
    $existing=find_practice_by_keys((int)$u['id'],array_merge([$newKey],$oldKeys));
    $resumable=null;
    if($existing){
        $pay=attempt_payload($existing,practice_attempt_memorize($existing));
        unset($pay['questions'],$pay['states'],$pay['fav_states']);
        $resumable=['attempt'=>$pay,'start_index'=>practice_start_index($existing)];
    }
    json_out(['total_count'=>$total,'practice_count'=>$practiceCount,'resumable'=>$resumable,
        'source_counts'=>practice_source_counts($u,$cfg),
        'chapter_counts'=>(object)practice_chapter_counts($u,$cfg)]);
}

case 'practice_scope_check': {
    // 配置面板查重：同用户、同范围已有进行中练习时，前端主按钮改「继续练习」并显示「重新开始」
    $u=require_user();
    try{ $cfg=practice_normalize_config($b,$u); }
    catch(InvalidArgumentException $e){ json_out(['error'=>$e->getMessage()],400); }
    [$newKey,$oldKeys]=practice_scope_keys($cfg);
    $existing=find_practice_by_keys((int)$u['id'],array_merge([$newKey],$oldKeys));
    if(!$existing)json_out(['resumable'=>false,'attempt'=>null]);
    $pay=attempt_payload($existing,practice_attempt_memorize($existing));
    unset($pay['questions'],$pay['states'],$pay['fav_states']);
    json_out(['resumable'=>true,'attempt'=>$pay,'start_index'=>practice_start_index($existing)]);
}

case 'practice_start': {
    $u=require_user();
    try{ $cfg=practice_normalize_config($b,$u); }
    catch(InvalidArgumentException $e){ json_out(['error'=>$e->getMessage()],400); }
    $forceNew=ql_in_bool($b,'force_new');
    $shuffleIn=isset($b['shuffle_options'])?ql_in_bool($b,'shuffle_options'):null;
    // 查重、筛选、建场同一写事务：并发重复提交串行化，不撞唯一索引抛 500；
    // 随机/智能无范围键，靠 request_id 在事务内查重防重复提交。
    $result=null;
    $pdo->beginTransaction();
    try{
        if(!$forceNew&&$cfg['request_id']!==''){
            $byReq=find_practice_by_request_id((int)$u['id'],$cfg['request_id']);
            if($byReq&&$byReq['status']==='doing')
                $result=['attempt'=>attempt_payload($byReq,practice_attempt_memorize($byReq)),'resumed'=>true,'start_index'=>practice_start_index($byReq)];
        }
        if($result===null&&!$forceNew){
            [$newKey,$oldKeys]=practice_scope_keys($cfg);
            $existing=find_practice_by_keys((int)$u['id'],array_merge([$newKey],$oldKeys));
            if($existing)
                $result=['attempt'=>attempt_payload($existing,practice_attempt_memorize($existing)),'resumed'=>true,'start_index'=>practice_start_index($existing)];
        }
        if($result===null){
            $qs=practice_select_questions($u,$cfg);
            if(!$qs){ $pdo->rollBack(); json_out(['error'=>'未找到符合条件的试题'],400); }
            if($forceNew)finish_resumable_practice((int)$u['id'],$cfg);
            if(!empty($cfg['unified'])){
                $stored=practice_stored_config($cfg);
                if($shuffleIn!==null)$stored['shuffle_options']=$shuffleIn;
                $attempt=create_attempt($u['id'],'practice','unified',$stored,$qs,1.0,null);
            }else{
                $legacy=$b; unset($legacy['resume'],$legacy['force_new']);
                if($shuffleIn!==null)$legacy['shuffle_options']=$shuffleIn;
                $attempt=create_attempt($u['id'],'practice',(string)$cfg['legacy_mode'],$legacy,$qs,1.0,null);
            }
            $result=['attempt'=>attempt_payload($attempt,practice_attempt_memorize($attempt)),'resumed'=>false,'start_index'=>0];
        }
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        // 唯一索引冲突兜底：回查已有场次返回，不把并发重复提交变成 500
        if($e instanceof PDOException){
            [$newKey,$oldKeys]=practice_scope_keys($cfg);
            $existing=find_practice_by_keys((int)$u['id'],array_merge([$newKey],$oldKeys))
                ?: find_practice_by_request_id((int)$u['id'],$cfg['request_id']);
            if($existing&&$existing['status']==='doing')
                json_out(['attempt'=>attempt_payload($existing,practice_attempt_memorize($existing)),'resumed'=>true,'start_index'=>practice_start_index($existing)]);
        }
        throw $e;
    }
    json_out($result);
}

case 'practice_answer': {
    $u=require_user();
    $aq=get_aq(ql_in_int($b,'attempt_question_id'),$u['id']);
    if(!$aq)json_out(['error'=>'试题不存在'],404);
    if($aq['attempt_kind']!=='practice'||$aq['attempt_status']!=='doing')
        json_out(['error'=>'只能在进行中的练习里答题'],400);
    $snap=json_decode($aq['snapshot'],true);
    // 取消共享后普通用户不能再答该题（答题响应会泄露答案解析）；已答记录只回判分不回答案
    $withdrawn=attempt_question_withdrawn((int)$aq['question_id']);
    $invalidSnapshot=!attempt_snapshot_gradable($snap);
    // 首次提交锁定：已判过的题直接返回已有结果，不再改写学习记录
    if($aq['answered_at']!==null||$aq['is_correct']!==null)
        json_out(['correct'=>(bool)$aq['is_correct'],'ratio'=>(float)$aq['score'],
            'selected'=>json_decode($aq['selected']??'[]',true)?:[],
            'answer'=>($withdrawn||$invalidSnapshot)?null:$snap['answer'],
            'explanation'=>($withdrawn||$invalidSnapshot)?null:(is_string($snap['explanation']??null)?$snap['explanation']:''),'already'=>true]);
    if($withdrawn)json_out(['error'=>'该题所属题库已取消共享，不能继续作答'],403);
    if($invalidSnapshot)json_out(['error'=>'本题信息损坏，无法判分，请跳过本题'],400);
    $selected=ql_in_string_list($b,'selected');
    [$correct,$ratio]=grade($snap['answer'],$selected,$snap['type']);
    $pdo->beginTransaction();
    try{
        // 条件更新防并发重复判分：只有未答行能被写入，抢不到说明已被判过
        $upd=$pdo->prepare("UPDATE attempt_questions SET selected=?,is_correct=?,score=?,answered_at=?
            WHERE id=? AND answered_at IS NULL AND is_correct IS NULL
            AND attempt_id IN (SELECT id FROM attempts WHERE user_id=? AND kind='practice' AND status='doing')");
        $upd->execute([json_encode($selected),$correct,$ratio,time(),$aq['id'],$u['id']]);
        if($upd->rowCount()===0){
            $pdo->rollBack();
            $aq2=get_aq((int)$aq['id'],$u['id']);
            if($aq2&&($aq2['answered_at']!==null||$aq2['is_correct']!==null))
                json_out(['correct'=>(bool)$aq2['is_correct'],'ratio'=>(float)$aq2['score'],
                    'selected'=>json_decode($aq2['selected']??'[]',true)?:[],
                    'answer'=>($withdrawn||$invalidSnapshot)?null:$snap['answer'],
                    'explanation'=>($withdrawn||$invalidSnapshot)?null:(is_string($snap['explanation']??null)?$snap['explanation']:''),'already'=>true]);
            json_out(['error'=>'只能在进行中的练习里答题'],400);
        }
        update_progress($u['id'],(int)$aq['question_id'],$correct);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    json_out(['correct'=>(bool)$correct,'ratio'=>$ratio,'selected'=>$selected,'answer'=>$snap['answer'],'explanation'=>is_string($snap['explanation']??null)?$snap['explanation']:'']);
}

case 'attempt_resume': {
    $u=require_user(); $kind=ql_in_string($_GET,'kind','practice');
    $resumeAttemptId=ql_in_int($_GET,'attempt_id');
    $pendingIds=ql_in_csv_ints($_GET,'pending_question_ids');
    $pendingIds=array_values(array_filter($pendingIds));
    if($resumeAttemptId){
        // 路由 /quiz/:attemptId/:index 刷新恢复：按 id 取本人进行中的 attempt
        $st=$pdo->prepare("SELECT * FROM attempts WHERE id=? AND user_id=?");
        $st->execute([$resumeAttemptId,$u['id']]);$a=$st->fetch();
        if(!$a)json_out(['attempt'=>null,'finished'=>true]);
        if($a['status']!=='doing'){
            // 已交卷（含服务端超时自动交卷）后前端才上报本机未保存作答：补记警告，不改成绩
            if($pendingIds&&$a['kind']==='exam'){
                $cfg=json_decode($a['config'],true)?:[];
                if(empty($cfg['submit_save_warning'])){
                    $cfg['submit_save_warning']=true;$cfg['submit_failed_question_ids']=$pendingIds;
                    $pdo->prepare("UPDATE attempts SET config=? WHERE id=?")
                        ->execute([json_encode($cfg,JSON_UNESCAPED_UNICODE),$a['id']]);
                }
            }
            json_out(['attempt'=>null,'finished'=>true,'attempt_id'=>(int)$a['id'],
                'save_warning'=>!empty($pendingIds),'save_failed_question_ids'=>$pendingIds]);
        }
        $kind=$a['kind'];
    }else{
        // 带 subject_id 时只找该科目的未完成记录（题目全部属于该科目才算），不带则最近一次
        $sid=ql_in_int($_GET,'subject_id');
        if($sid){
            $st=$pdo->prepare("SELECT a.* FROM attempts a WHERE a.user_id=? AND a.kind=? AND a.status='doing'
                AND EXISTS(SELECT 1 FROM attempt_questions aq JOIN questions q ON q.id=aq.question_id WHERE aq.attempt_id=a.id AND q.subject_id=?)
                AND NOT EXISTS(SELECT 1 FROM attempt_questions aq JOIN questions q ON q.id=aq.question_id WHERE aq.attempt_id=a.id AND q.subject_id<>?)
                ORDER BY a.id DESC LIMIT 1");
            $st->execute([$u['id'],$kind,$sid,$sid]);
        }else{
            $st=$pdo->prepare("SELECT * FROM attempts WHERE user_id=? AND kind=? AND status='doing' ORDER BY id DESC LIMIT 1");
            $st->execute([$u['id'],$kind]);
        }
        $a=$st->fetch();
        if(!$a)json_out(['attempt'=>null]);
    }
    if($kind==='exam'&&$a['deadline_at']&&time()>$a['deadline_at']){
        // 前端上报本机未保存作答：记进本场配置，报告/历史持续展示警告（不改已截止成绩）
        if($pendingIds&&$a['status']==='doing'){
            $cfg=json_decode($a['config'],true)?:[];
            $cfg['submit_save_warning']=true;$cfg['submit_failed_question_ids']=$pendingIds;
            $pdo->prepare("UPDATE attempts SET config=? WHERE id=? AND status='doing'")
                ->execute([json_encode($cfg,JSON_UNESCAPED_UNICODE),$a['id']]);
        }
        submit_exam($a);json_out(['attempt'=>null,'expired'=>true,'attempt_id'=>(int)$a['id'],
            'save_warning'=>!empty($pendingIds),'save_failed_question_ids'=>$pendingIds]);
    }
    $pay=attempt_payload($a,practice_attempt_memorize($a));
    if(ql_in_bool($_GET,'summary')){unset($pay['questions'],$pay['states'],$pay['fav_states']);} // 首页续做卡片只要科目/进度，不下发题目
    json_out(['attempt'=>$pay]);
}

case 'attempt_questions': {
    // 分块加载题目：大题库练习只下发当前块，避免一次返回上千题卡顿
    $u=require_user();
    $st=$pdo->prepare("SELECT * FROM attempts WHERE id=? AND user_id=?");
    $st->execute([ql_in_int($_GET,'attempt_id'),$u['id']]);$a=$st->fetch();
    if(!$a)json_out(['error'=>'不存在'],404);
    $offset=max(0,ql_in_int($_GET,'offset'));$limit=min(100,max(1,ql_in_int($_GET,'limit',50)));
    // 只取请求范围（走 attempt_id+sort 索引），不再每次翻块重算整卷状态串
    $st=$pdo->prepare("SELECT aq.*,(f.question_id IS NOT NULL) fav FROM attempt_questions aq LEFT JOIN favorites f ON f.question_id=aq.question_id AND f.user_id=? WHERE aq.attempt_id=? ORDER BY aq.sort LIMIT ? OFFSET ?");
    $st->bindValue(1,(int)$u['id'],PDO::PARAM_INT);$st->bindValue(2,(int)$a['id'],PDO::PARAM_INT);$st->bindValue(3,$limit,PDO::PARAM_INT);$st->bindValue(4,$offset,PDO::PARAM_INT);
    $st->execute();$items=[];$rows=$st->fetchAll();
    // 与 attempt_payload 同一收口：背题只认练习、未交卷考试不下发答案、撤回题隐藏内容
    $withdrawn=attempt_withdrawn_ids(array_column($rows,'question_id'));
    foreach($rows as $r){
        $snap=json_decode($r['snapshot'],true);
        $items[]=attempt_item($a,$r,$snap,isset($withdrawn[(int)$r['question_id']]));
    }
    json_out(['questions'=>$items,'offset'=>$offset,'total_count'=>(int)$a['total_count']]);
}

case 'attempt_finish': {
    $u=require_user();
    $st=$pdo->prepare("SELECT * FROM attempts WHERE id=? AND user_id=?");$st->execute([ql_in_int($b,'attempt_id'),$u['id']]);$a=$st->fetch();
    if(!$a)json_out(['error'=>'不存在'],404);
    if($a['kind']!=='practice')json_out(['error'=>'考试请通过交卷提交'],400);
    if($a['status']==='doing')finish_attempt($a);
    $st->execute([$a['id'],$u['id']]);
    json_out(['attempt'=>attempt_payload($st->fetch(),true,0,0,true)]);
}

case 'exam_start': {
    $u=require_user();
    $examShuffle=isset($b['shuffle_options'])?ql_in_bool($b,'shuffle_options'):null;
    $counts=['single'=>ql_in_int($b,'single_count'),'multiple'=>ql_in_int($b,'multiple_count'),'boolean'=>ql_in_int($b,'boolean_count')];
    $examSid=ql_in_int($b,'subject_id');
    // 每题分值必须是非负有限数，负分/非数字/数组直接拒绝，不静默改写
    $scores=[];
    foreach(['single'=>1,'multiple'=>2,'boolean'=>1] as $type=>$def){
        $scores[$type]=ql_in_float($b,$type.'_score',(float)$def);
        if($scores[$type]<0) json_out(['error'=>'每题分值不能为负数'],400);
    }
    $duration=max(1,ql_in_int($b,'duration_min',60));
    $qs=[];$scoreMap=[];
    foreach($counts as $type=>$n){
        if($n<=0)continue;
        $where='q.type=? AND q.status=1';$args=[$type];
        if($u['role']!=='admin')$where.=' AND s.is_shared=1';
        if($examSid){$where.=' AND q.subject_id=?';$args[]=$examSid;}
        $st=$pdo->prepare("SELECT q.* FROM questions q JOIN subjects s ON s.id=q.subject_id WHERE $where ORDER BY RANDOM() LIMIT $n");$st->execute($args);
        $rows=$st->fetchAll();
        if(count($rows)<$n)json_out(['error'=>"$type 题量不足，需要 $n 题，只有 ".count($rows).' 题'],400);
        foreach($rows as $r){$qs[]=$r;$scoreMap[$r['id']]=$scores[$type];}
    }
    if(!$qs)json_out(['error'=>'请至少设置一种题型题量'],400);
    shuffle($qs);
    // 考试配置只允许白名单字段落库（v1.9.36）：memorize/mode 等练习字段混入一律丢弃，
    // 防未交卷考试借背题模式下发答案解析
    $examCfg=['subject_id'=>$examSid,'duration_min'=>$duration,
        'single_count'=>$counts['single'],'multiple_count'=>$counts['multiple'],'boolean_count'=>$counts['boolean'],
        'single_score'=>$scores['single'],'multiple_score'=>$scores['multiple'],'boolean_score'=>$scores['boolean']];
    if($examShuffle!==null)$examCfg['shuffle_options']=$examShuffle;
    $attempt=create_attempt($u['id'],'exam','random',$examCfg,$qs,$scoreMap,time()+$duration*60);
    json_out(['attempt'=>attempt_payload($attempt,false)]);
}

case 'exam_save': {
    $u=require_user();
    $aq=get_aq(ql_in_int($b,'attempt_question_id'),$u['id']);
    if(!$aq)json_out(['error'=>'试题不存在'],404);
    if($aq['attempt_kind']!=='exam'||$aq['attempt_status']!=='doing')
        json_out(['error'=>'考试已交卷，不能再保存作答'],400);
    if($aq['deadline_at']&&time()>$aq['deadline_at'])json_out(['error'=>'考试已超时'],400);
    // 作答版本号：同题只接受更新版本。旧版本/同版本不同内容/无版本覆盖已版本化保存
    // 都不落库，并把服务器实际保存的答案+版本号返回，前端据此进入冲突状态（不误判成功）
    $version=isset($b['save_version'])?ql_in_int($b,'save_version'):null;
    $sel=ql_in_string_list($b,'selected'); $marked=ql_in_bool($b,'marked')?1:0;
    $curSel=json_decode($aq['selected']??'[]',true)?:[]; $curMarked=(int)($aq['marked']??0);
    $sameContent=($sel===$curSel && $marked===$curMarked);
    $conflictOut=function(array $row)use($sel,$marked){
        $savedSel=json_decode($row['selected']??'[]',true)?:[]; $savedMarked=(int)($row['marked']??0);
        json_out(['ok'=>true,'ignored'=>true,'conflict'=>!($sel===$savedSel&&$marked===$savedMarked),
            'selected'=>$savedSel,'marked'=>(bool)$savedMarked,
            'save_version'=>(int)($row['save_version']??0),'server_time'=>time()]);
    };
    if($version!==null&&$version<=(int)($aq['save_version']??0)) $conflictOut($aq);
    if($version===null&&(int)($aq['save_version']??0)>0&&!$sameContent) $conflictOut($aq); // 旧客户端无版本不能覆盖新版已保存答案
    // 条件更新：与交卷并发时封卷后的迟到保存落不了库；截止时间与版本号都写进条件本身
    $now=time();
    if($version!==null){
        $upd=$pdo->prepare("UPDATE attempt_questions SET selected=?,marked=?,save_version=? WHERE id=? AND save_version<?
            AND attempt_id IN (SELECT id FROM attempts WHERE user_id=? AND kind='exam' AND status='doing'
                AND (deadline_at IS NULL OR deadline_at>=?))");
        $upd->execute([json_encode($sel),$marked,$version,$aq['id'],$version,$u['id'],$now]);
    }else{
        // 旧客户端不带版本号且库里尚无版本化保存：保持兼容，仍受交卷/截止/未版本化条件约束
        $upd=$pdo->prepare("UPDATE attempt_questions SET selected=?,marked=? WHERE id=? AND save_version=0
            AND attempt_id IN (SELECT id FROM attempts WHERE user_id=? AND kind='exam' AND status='doing'
                AND (deadline_at IS NULL OR deadline_at>=?))");
        $upd->execute([json_encode($sel),$marked,$aq['id'],$u['id'],$now]);
    }
    if($upd->rowCount()===0){
        $aq2=get_aq((int)$aq['id'],$u['id']);
        if($aq2&&$aq2['attempt_status']==='doing'&&(!$aq2['deadline_at']||time()<=$aq2['deadline_at'])) $conflictOut($aq2);
        json_out(['error'=>'考试已交卷或已超时，不能再保存作答'],400);
    }
    json_out(['ok'=>true,'selected'=>$sel,'marked'=>(bool)$marked,
        'save_version'=>$version??(int)($aq['save_version']??0),'server_time'=>time()]);
}

case 'exam_submit': {
    $u=require_user();
    $submitSaveWarning=ql_in_bool($b,'save_warning');
    $submitFailedIds=array_values(ql_in_int_list($b,'failed_question_ids'));
    $st=$pdo->prepare("SELECT * FROM attempts WHERE id=? AND user_id=? AND kind='exam'");$st->execute([ql_in_int($b,'attempt_id'),$u['id']]);$a=$st->fetch();
    if(!$a)json_out(['error'=>'不存在'],404);
    // 到点自动交卷时若有作答没保存成功，把警告记进本场配置，报告可追溯
    if($submitSaveWarning&&$a['status']==='doing'){
        $cfg=json_decode($a['config'],true)?:[];
        $cfg['submit_save_warning']=true;
        $cfg['submit_failed_question_ids']=$submitFailedIds;
        $pdo->prepare("UPDATE attempts SET config=? WHERE id=? AND status='doing'")
            ->execute([json_encode($cfg,JSON_UNESCAPED_UNICODE),$a['id']]);
    }
    submit_exam($a); // 事务内复查状态：已交卷直接返回，不重复结算
    $st->execute([$a['id'],$u['id']]);
    json_out(['attempt'=>attempt_payload($st->fetch(),true,0,0,true)]);
}

case 'papers': {
    $papersUser=require_user();
    if($_SERVER['REQUEST_METHOD']==='POST'){ require_admin();
        $name=trim(ql_in_string($b,'name','',true)); if($name==='')json_out(['error'=>'请输入试卷名称'],400);
        $items=$b['items']??[];
        if(!is_array($items)||!array_is_list($items))json_out(['error'=>'请求参数类型不正确'],400);
        if(!$items)json_out(['error'=>'请至少选择一道试题'],400);
        $duration=max(1,ql_in_int($b,'duration_min',60));
        $paperIdIn=ql_in_int($b,'id');
        $seen=[];$clean=[];
        foreach($items as $it){
            if(!is_array($it)||array_is_list($it))json_out(['error'=>'请求参数类型不正确'],400);
            $qid=ql_in_int($it,'question_id');
            // 题目分值必须是非负有限数，负分/非数字/数组直接拒绝，不静默钳成 0
            $score=ql_in_float($it,'score',1.0);
            if($score<0) json_out(['error'=>'试题分值不能为负数'],400);
            if(!$qid||isset($seen[$qid]))continue;
            $st=$pdo->prepare("SELECT id FROM questions WHERE id=?");$st->execute([$qid]);
            if(!$st->fetch())json_out(['error'=>"试题 $qid 不存在"],400);
            $seen[$qid]=1;$clean[]=[$qid,$score];
        }
        $sessionOnly=ql_in_bool($b,'session_only');
        if($paperIdIn&&!array_key_exists('session_only',$b)){$st=$pdo->prepare("SELECT config FROM papers WHERE id=?");$st->execute([$paperIdIn]);$oldCfg=json_decode((string)$st->fetchColumn(),true)?:[];$sessionOnly=!empty($oldCfg['session_only']);}
        $config=json_encode(['duration_min'=>$duration,'session_only'=>$sessionOnly],JSON_UNESCAPED_UNICODE);
        $pdo->beginTransaction();
        if($paperIdIn){
            $pid=$paperIdIn;
            $pdo->prepare("UPDATE papers SET name=?,config=? WHERE id=?")->execute([$name,$config,$pid]);
            $pdo->prepare("DELETE FROM paper_questions WHERE paper_id=?")->execute([$pid]);
        } else {
            $pdo->prepare("INSERT INTO papers(name,config,created_at) VALUES(?,?,?)")->execute([$name,$config,time()]);
            $pid=(int)$pdo->lastInsertId();
        }
        $ins=$pdo->prepare("INSERT INTO paper_questions(paper_id,question_id,sort,score) VALUES(?,?,?,?)");
        foreach($clean as $i=>[$qid,$score])$ins->execute([$pid,$qid,$i,$score]);
        $pdo->commit();
        json_out(['ok'=>true,'id'=>$pid,'total_count'=>count($clean),'total_score'=>array_sum(array_column($clean,1))]);
    }
    if($_SERVER['REQUEST_METHOD']==='DELETE'){require_admin();$delPid=ql_in_int($_GET,'id');
        $chk=$pdo->prepare("SELECT COUNT(*) c FROM exam_sessions WHERE paper_id=?");$chk->execute([$delPid]);
        if((int)$chk->fetch()['c'])json_out(['error'=>'试卷已被考试场次引用，不能删除'],400);
        $pdo->prepare("DELETE FROM papers WHERE id=?")->execute([$delPid]);json_out(['ok'=>true]);}
    $paperGetId=ql_in_int($_GET,'id');
    if($paperGetId){
        $pu=require_user();
        $st=$pdo->prepare("SELECT * FROM papers WHERE id=?");$st->execute([$paperGetId]);$paper=$st->fetch();
        if(!$paper)json_out(['error'=>'试卷不存在'],404);
        // 与开考同一套可见性：含未共享题库的试卷，普通用户连题干也看不到
        if($pu['role']!=='admin'){$chk=$pdo->prepare("SELECT COUNT(*) c FROM paper_questions pq JOIN questions q ON q.id=pq.question_id JOIN subjects s ON s.id=q.subject_id WHERE pq.paper_id=? AND s.is_shared=0");$chk->execute([$paper['id']]);if((int)$chk->fetch()['c'])json_out(['error'=>'试卷包含未共享题库'],403);$chk=$pdo->prepare("SELECT COUNT(*) c FROM exam_sessions WHERE paper_id=? AND status IN ('draft','published') AND ends_at>?");$chk->execute([$paper['id'],time()]);if((int)$chk->fetch()['c'])json_out(['error'=>'该试卷为正式考试卷，考试结束前不能练习'],403);}
        $st=$pdo->prepare("SELECT pq.question_id,pq.score,pq.sort,q.type,q.content FROM paper_questions pq JOIN questions q ON q.id=pq.question_id WHERE pq.paper_id=? ORDER BY pq.sort");
        $st->execute([$paper['id']]);
        $paper['config']=json_decode($paper['config'],true);$paper['items']=$st->fetchAll();
        json_out(['paper'=>$paper]);
    }
    // 列表与详情/开考同一套可见性：含未共享题库题目的试卷，普通用户在列表里也看不到
    // 场次内组卷生成的试卷（session_only）不进固定试卷列表，管理员带参数才可见
    $hideSessionOnly=($papersUser['role']==='admin'&&ql_in_bool($_GET,'include_session_only'))?'':"p.config NOT LIKE '%\"session_only\":true%'";
    $paperVis=$papersUser['role']==='admin'?($hideSessionOnly?"WHERE $hideSessionOnly":'')
        :"WHERE $hideSessionOnly AND NOT EXISTS(SELECT 1 FROM paper_questions xq JOIN questions q ON q.id=xq.question_id JOIN subjects s ON s.id=q.subject_id WHERE xq.paper_id=p.id AND s.is_shared=0) AND NOT EXISTS(SELECT 1 FROM exam_sessions es WHERE es.paper_id=p.id AND es.status IN ('draft','published') AND es.ends_at>".time().")";
    $rows=$pdo->query("SELECT p.*, COUNT(pq.id) qcount, COALESCE(SUM(pq.score),0) total_score FROM papers p LEFT JOIN paper_questions pq ON pq.paper_id=p.id $paperVis GROUP BY p.id ORDER BY p.id DESC")->fetchAll();
    foreach($rows as &$r)$r['config']=json_decode($r['config'],true);
    json_out(['papers'=>$rows]);
}

case 'exam_start_paper': {
    $u=require_user();
    $paperShuffle=isset($b['shuffle_options'])?ql_in_bool($b,'shuffle_options'):null;
    $st=$pdo->prepare("SELECT * FROM papers WHERE id=?");$st->execute([ql_in_int($b,'paper_id')]);$paper=$st->fetch();
    if(!$paper)json_out(['error'=>'试卷不存在'],404);
    $cfg=json_decode($paper['config'],true)?:[];
    if(!empty($cfg['session_only']))json_out(['error'=>'该试卷为正式考试卷，不能模拟练习'],403);
    $duration=max(1,array_key_exists('duration_min',$b)&&$b['duration_min']!==null&&$b['duration_min']!==''?ql_in_int($b,'duration_min'):(int)($cfg['duration_min']??60));
    if($u['role']!=='admin'){$chk=$pdo->prepare("SELECT COUNT(*) c FROM paper_questions pq JOIN questions q ON q.id=pq.question_id JOIN subjects s ON s.id=q.subject_id WHERE pq.paper_id=? AND s.is_shared=0");$chk->execute([$paper['id']]);if((int)$chk->fetch()['c'])json_out(['error'=>'试卷包含未共享题库'],403);$chk=$pdo->prepare("SELECT COUNT(*) c FROM exam_sessions WHERE paper_id=? AND status IN ('draft','published') AND ends_at>?");$chk->execute([$paper['id'],time()]);if((int)$chk->fetch()['c'])json_out(['error'=>'该试卷为正式考试卷，考试结束前不能练习'],403);}
    $st=$pdo->prepare("SELECT q.*, pq.score paper_score FROM paper_questions pq JOIN questions q ON q.id=pq.question_id WHERE pq.paper_id=? ORDER BY pq.sort");
    $st->execute([$paper['id']]);$qs=$st->fetchAll();
    if(!$qs)json_out(['error'=>'试卷暂无试题'],400);
    $scoreMap=[];foreach($qs as $q)$scoreMap[$q['id']]=(float)$q['paper_score'];
    $paperCfg=['paper_id'=>(int)$paper['id'],'paper_name'=>$paper['name'],'duration_min'=>$duration];
    if($paperShuffle!==null)$paperCfg['shuffle_options']=$paperShuffle;
    $attempt=create_attempt($u['id'],'exam','paper',$paperCfg,$qs,$scoreMap,time()+$duration*60);
    json_out(['attempt'=>attempt_payload($attempt,false)]);
}

case 'exam_sessions': {
    // 考试场次（v1.9.78）：GET 列表（管理员全部含统计 / 普通用户已发布含本人状态）；
    // POST 管理员 op=create/update/publish/close/delete
    $u=require_user();
    ql_apply_due_session_progress((int)$u['id']);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        require_admin();
        $op=ql_in_string($b,'op');
        if($op==='create'||$op==='update'){
            $name=trim(ql_in_string($b,'name','',true));
            if($name===''||preg_match_all('/./us',$name)>100)json_out(['error'=>'场次名称不能为空且不超过 100 字'],400);
            $paperId=ql_in_int($b,'paper_id');
            $starts=ql_in_int($b,'starts_at'); $ends=ql_in_int($b,'ends_at');
            $duration=ql_in_int($b,'duration_min',60);
            if($ends<=$starts)json_out(['error'=>'结束时间必须晚于开始时间'],400);
            if($duration<1||$duration>600)json_out(['error'=>'考试时长须为 1–600 分钟'],400);
            $resultMode=ql_in_string($b,'result_mode','immediate');
            if(!in_array($resultMode,['immediate','after_end'],true))json_out(['error'=>'成绩公布方式不合法'],400);
            $st=$pdo->prepare("SELECT p.id,(SELECT COUNT(*) FROM paper_questions pq WHERE pq.paper_id=p.id) qc FROM papers p WHERE p.id=?");
            $st->execute([$paperId]);$paper=$st->fetch();
            if(!$paper)json_out(['error'=>'试卷不存在'],404);
            if(!(int)$paper['qc'])json_out(['error'=>'试卷暂无试题，不能建场次'],400);
            $sq=ql_in_bool($b,'shuffle_questions')?1:0;
            $so=ql_in_bool($b,'shuffle_options')?1:0;
            if($op==='create'){
                $pdo->prepare("INSERT INTO exam_sessions(paper_id,name,starts_at,ends_at,duration_min,status,result_mode,shuffle_questions,shuffle_options,created_by,created_at) VALUES(?,?,?,?,?,'draft',?,?,?,?,?)")
                    ->execute([$paperId,$name,$starts,$ends,$duration,$resultMode,$sq,$so,(int)$u['id'],time()]);
                json_out(['ok'=>true,'id'=>(int)$pdo->lastInsertId()]);
            }
            $id=ql_in_int($b,'id');
            $st=$pdo->prepare("SELECT * FROM exam_sessions WHERE id=?");$st->execute([$id]);$sess=$st->fetch();
            if(!$sess)json_out(['error'=>'场次不存在'],404);
            if($sess['status']!=='draft')json_out(['error'=>'已发布场次不能修改试卷与时间，只能关闭'],400);
            $pdo->prepare("UPDATE exam_sessions SET paper_id=?,name=?,starts_at=?,ends_at=?,duration_min=?,result_mode=?,shuffle_questions=?,shuffle_options=? WHERE id=? AND status='draft'")
                ->execute([$paperId,$name,$starts,$ends,$duration,$resultMode,$sq,$so,$id]);
            json_out(['ok'=>true,'id'=>$id]);
        }
        $id=ql_in_int($b,'id');
        $st=$pdo->prepare("SELECT * FROM exam_sessions WHERE id=?");$st->execute([$id]);$sess=$st->fetch();
        if(!$sess)json_out(['error'=>'场次不存在'],404);
        if($op==='publish'){
            if($sess['status']!=='draft')json_out(['error'=>'只有草稿场次可以发布'],400);
            if((int)$sess['ends_at']<=time())json_out(['error'=>'场次已结束，不能发布'],400);
            // 发布即冻结整卷快照：之后改源试卷不影响本场，先后进场同一份卷
            $st=$pdo->prepare("SELECT q.*, pq.score paper_score FROM paper_questions pq JOIN questions q ON q.id=pq.question_id WHERE pq.paper_id=? ORDER BY pq.sort");
            $st->execute([$sess['paper_id']]);$snapQs=$st->fetchAll();
            if(!$snapQs)json_out(['error'=>'试卷暂无试题，不能发布'],400);
            $st=$pdo->prepare("SELECT name FROM papers WHERE id=?");$st->execute([$sess['paper_id']]);
            $snapshot=json_encode(['paper_name'=>(string)$st->fetchColumn(),'questions'=>$snapQs],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            $pdo->prepare("UPDATE exam_sessions SET status='published',paper_snapshot=? WHERE id=? AND status='draft'")->execute([$snapshot,$id]);
            json_out(['ok'=>true,'id'=>$id]);
        }
        if($op==='close'){
            if($sess['status']==='closed')json_out(['ok'=>true,'id'=>$id]);
            $pdo->prepare("UPDATE exam_sessions SET status='closed' WHERE id=?")->execute([$id]);
            // 关闭即结束：进行中作答按已保存答案自动交卷
            $st=$pdo->prepare("SELECT * FROM attempts WHERE session_id=? AND status='doing'");
            $st->execute([$id]);
            foreach($st->fetchAll() as $a)submit_exam($a);
            json_out(['ok'=>true,'id'=>$id]);
        }
        if($op==='delete'){
            $st=$pdo->prepare("SELECT COUNT(*) c FROM attempts WHERE session_id=?");$st->execute([$id]);
            if($sess['status']!=='draft'&&(int)$st->fetch()['c'])json_out(['error'=>'已有参与记录的场次不能删除，可关闭'],400);
            $pdo->prepare("DELETE FROM exam_sessions WHERE id=?")->execute([$id]);
            json_out(['ok'=>true,'id'=>$id]);
        }
        json_out(['error'=>'未知操作'],400);
    }
    ql_settle_expired_session_attempts();
    $now=time();
    if($u['role']==='admin'){
        $rows=$pdo->query("SELECT s.*,p.name paper_name,
            (SELECT COUNT(*) FROM attempts a WHERE a.session_id=s.id) participants,
            (SELECT COUNT(*) FROM attempts a WHERE a.session_id=s.id AND a.status='submitted') submitted_count,
            (SELECT AVG(a.earned_score) FROM attempts a WHERE a.session_id=s.id AND a.status='submitted') avg_score,
            (SELECT COUNT(*) FROM paper_questions pq WHERE pq.paper_id=s.paper_id) qcount
            FROM exam_sessions s JOIN papers p ON p.id=s.paper_id ORDER BY s.starts_at DESC,s.id DESC")->fetchAll();
    }else{
        $st=$pdo->prepare("SELECT s.*,p.name paper_name,
            (SELECT COUNT(*) FROM paper_questions pq WHERE pq.paper_id=s.paper_id) qcount,
            a.id my_attempt_id,a.status my_status,a.earned_score my_score,a.total_score my_total,a.correct_count my_correct,a.total_count my_total_count
            FROM exam_sessions s JOIN papers p ON p.id=s.paper_id
            LEFT JOIN attempts a ON a.session_id=s.id AND a.user_id=?
            WHERE s.status IN ('published','closed') ORDER BY s.starts_at DESC,s.id DESC");
        $st->execute([$u['id']]);$rows=$st->fetchAll();
    }
    foreach($rows as &$r){
        unset($r['paper_snapshot']);
        foreach(['id','paper_id','starts_at','ends_at','duration_min','qcount'] as $k)$r[$k]=(int)$r[$k];
        $r['shuffle_questions']=(bool)$r['shuffle_questions'];$r['shuffle_options']=(bool)$r['shuffle_options'];
        $r['server_time']=$now;
        if($u['role']==='admin'){
            $r['participants']=(int)$r['participants'];$r['submitted_count']=(int)$r['submitted_count'];
            $r['avg_score']=$r['avg_score']===null?null:round((float)$r['avg_score'],2);
            $r['phase']=$r['status']==='draft'?'draft':($r['status']==='closed'||$now>=(int)$r['ends_at']?'ended':($now<(int)$r['starts_at']?'upcoming':'ongoing'));
        }else{
            $hidden=$r['result_mode']==='after_end'&&$r['status']!=='closed'&&$now<(int)$r['ends_at'];
            $r['result_hidden']=$hidden;
            if($hidden){$r['my_score']=null;$r['my_correct']=null;}
            if(!empty($r['my_attempt_id'])&&$r['my_status']==='submitted')$r['phase']='submitted';
            elseif(!empty($r['my_attempt_id']))$r['phase']='doing';
            elseif($r['status']==='closed'||$now>=(int)$r['ends_at'])$r['phase']='ended';
            elseif($now<(int)$r['starts_at'])$r['phase']='upcoming';
            else $r['phase']='open';
            unset($r['created_by']);
        }
    }
    json_out(['sessions'=>$rows,'server_time'=>$now]);
}

case 'exam_session_start': {
    $u=require_user();
    $sid=ql_in_int($b,'session_id');
    $st=$pdo->prepare("SELECT * FROM exam_sessions WHERE id=?");$st->execute([$sid]);$sess=$st->fetch();
    if(!$sess)json_out(['error'=>'场次不存在'],404);
    // 已有作答：进行中恢复（超时自动交卷后拒绝），已交卷拒绝再进
    $st=$pdo->prepare("SELECT * FROM attempts WHERE session_id=? AND user_id=?");$st->execute([$sid,$u['id']]);$mine=$st->fetch();
    if($mine){
        if($mine['status']==='doing'&&$mine['deadline_at']&&time()>(int)$mine['deadline_at']){
            submit_exam($mine);json_out(['error'=>'考试已超时并自动交卷，不能再次进入'],400);
        }
        if($mine['status']==='doing')json_out(['attempt'=>attempt_payload($mine,false),'resumed'=>true]);
        json_out(['error'=>'本场考试已交卷，不能再次进入'],400);
    }
    if($sess['status']!=='published')json_out(['error'=>'场次未发布或已关闭'],400);
    $now=time();
    if($now<(int)$sess['starts_at'])json_out(['error'=>'考试尚未开始'],400);
    if($now>=(int)$sess['ends_at'])json_out(['error'=>'考试已结束'],400);
    $st=$pdo->prepare("SELECT * FROM papers WHERE id=?");$st->execute([$sess['paper_id']]);$paper=$st->fetch();
    if(!$paper)json_out(['error'=>'试卷不存在'],404);
    $snap=json_decode((string)($sess['paper_snapshot']??''),true);
    if(!empty($snap['questions'])&&is_array($snap['questions'])){
        $qs=$snap['questions']; if(!empty($snap['paper_name']))$paper['name']=$snap['paper_name'];
    }else{
        $st=$pdo->prepare("SELECT q.*, pq.score paper_score FROM paper_questions pq JOIN questions q ON q.id=pq.question_id WHERE pq.paper_id=? ORDER BY pq.sort");
        $st->execute([$sess['paper_id']]);$qs=$st->fetchAll();
    }
    if(!$qs)json_out(['error'=>'试卷暂无试题'],400);
    if(!empty($sess['shuffle_questions']))shuffle($qs);
    $scoreMap=[];foreach($qs as $q)$scoreMap[$q['id']]=(float)$q['paper_score'];
    $cfg=['paper_id'=>(int)$paper['id'],'paper_name'=>$paper['name'],'duration_min'=>(int)$sess['duration_min'],
        'session_id'=>$sid,'session_name'=>$sess['name'],'result_mode'=>$sess['result_mode'],
        'shuffle_options'=>(bool)$sess['shuffle_options']];
    $deadline=min($now+(int)$sess['duration_min']*60,(int)$sess['ends_at']);
    try{
        $attempt=create_attempt((int)$u['id'],'exam','session',$cfg,$qs,$scoreMap,$deadline,$sid);
    }catch(PDOException $e){
        // 并发重复进入撞唯一索引：回查已有作答恢复
        $st=$pdo->prepare("SELECT * FROM attempts WHERE session_id=? AND user_id=?");$st->execute([$sid,$u['id']]);$mine=$st->fetch();
        if($mine&&$mine['status']==='doing')json_out(['attempt'=>attempt_payload($mine,false),'resumed'=>true]);
        if($mine)json_out(['error'=>'本场考试已交卷，不能再次进入'],400);
        throw $e;
    }
    json_out(['attempt'=>attempt_payload($attempt,false),'resumed'=>false]);
}

case 'exam_session_results': {
    require_admin();
    ql_settle_expired_session_attempts(ql_in_int($_GET,'id')?:null);
    $sid=ql_in_int($_GET,'id');
    $st=$pdo->prepare("SELECT s.*,p.name paper_name FROM exam_sessions s JOIN papers p ON p.id=s.paper_id WHERE s.id=?");
    $st->execute([$sid]);$sess=$st->fetch();
    if(!$sess)json_out(['error'=>'场次不存在'],404);
    unset($sess['paper_snapshot']);
    $st=$pdo->prepare("SELECT a.id attempt_id,a.status,a.started_at,a.submitted_at,a.earned_score,a.total_score,a.correct_count,a.total_count,
        u.username,u.nickname FROM attempts a JOIN users u ON u.id=a.user_id
        WHERE a.session_id=? ORDER BY a.status='submitted' DESC,a.earned_score DESC,a.submitted_at ASC");
    $st->execute([$sid]);$rows=$st->fetchAll();
    $submitted=array_filter($rows,fn($r)=>$r['status']==='submitted');
    $scores=array_map(fn($r)=>(float)$r['earned_score'],$submitted);
    json_out(['session'=>$sess,'results'=>$rows,'stats'=>[
        'participants'=>count($rows),'submitted_count'=>count($submitted),
        'avg_score'=>$scores?round(array_sum($scores)/count($scores),2):null,
        'max_score'=>$scores?max($scores):null,'min_score'=>$scores?min($scores):null]]);
}

default: return false;
}
}
