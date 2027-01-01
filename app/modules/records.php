<?php
declare(strict_types=1);
/** 学习记录：收藏/错题/历史/练习记录/报告/统计。
 *  原 public/api.php 的 case 分支 verbatim 迁移：action 名、参数、权限、
 *  响应与状态码全部不变。返回 true 表示本模块已处理（正常路径均以 json_out 结束），
 *  false 表示 action 不属于本模块，交下一个模块。 */
function ql_module_records(PDO $pdo, array $b, string $action): bool {
switch ($action) {

case 'favorite': {
    $u=require_user();$qid=ql_in_int($b,'question_id');
    if($u['role']!=='admin'){$chk=$pdo->prepare("SELECT s.is_shared FROM questions q JOIN subjects s ON s.id=q.subject_id WHERE q.id=?");$chk->execute([$qid]);$sr=$chk->fetch();if(!$sr||!(int)$sr['is_shared'])json_out(['error'=>'题库未共享'],403);}
    $st=$pdo->prepare("SELECT 1 FROM favorites WHERE user_id=? AND question_id=?");$st->execute([$u['id'],$qid]);
    if($st->fetch()){$pdo->prepare("DELETE FROM favorites WHERE user_id=? AND question_id=?")->execute([$u['id'],$qid]);json_out(['fav'=>false]);}
    $pdo->prepare("INSERT INTO favorites VALUES(?,?,?)")->execute([$u['id'],$qid,time()]);json_out(['fav'=>true]);
}

case 'favorite_list': {
    $u=require_user(); $isAdmin=$u['role']==='admin';
    $where=['f.user_id=?'];$args=[$u['id']];
    if(!$isAdmin)$where[]='s.is_shared=1';
    $rSid=ql_in_int($_GET,'subject_id'); $rCid=ql_in_int($_GET,'chapter_id');
    $rType=ql_in_string($_GET,'type'); $rKw=ql_in_string($_GET,'keyword');
    if($rSid){$where[]='q.subject_id=?';$args[]=$rSid;}
    if($rCid){$where[]='q.chapter_id=?';$args[]=$rCid;}
    if($rType!==''&&in_array($rType,['single','multiple','boolean'],true)){$where[]='q.type=?';$args[]=$rType;}
    if($rKw!==''){$where[]="q.content LIKE ? ESCAPE '\\'";$args[]=ql_like_pattern($rKw);}
    $whereSql=implode(' AND ',$where);
    $cst=$pdo->prepare("SELECT COUNT(*) FROM favorites f JOIN questions q ON q.id=f.question_id JOIN subjects s ON s.id=q.subject_id WHERE $whereSql");$cst->execute($args);
    $total=(int)$cst->fetchColumn();
    $ist=$pdo->prepare("SELECT q.id FROM favorites f JOIN questions q ON q.id=f.question_id JOIN subjects s ON s.id=q.subject_id WHERE $whereSql ORDER BY f.created_at DESC LIMIT 10000");$ist->execute($args);
    $ids=array_map('intval',array_column($ist->fetchAll(),'id'));
    $page=max(1,ql_in_int($_GET,'page',1)); $pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $st=$pdo->prepare("SELECT q.id,q.subject_id,q.chapter_id,q.type,q.content,q.options,q.answer,q.explanation,q.difficulty,s.name subject_name,c.name chapter_name,1 fav FROM favorites f JOIN questions q ON q.id=f.question_id JOIN subjects s ON s.id=q.subject_id LEFT JOIN chapters c ON c.id=q.chapter_id WHERE $whereSql ORDER BY f.created_at DESC LIMIT $pageSize OFFSET ".(($page-1)*$pageSize));
    $st->execute($args);$items=$st->fetchAll();
    foreach($items as &$it){$it['options']=json_decode($it['options'],true)?:[];
        $it['answer']=json_decode($it['answer'],true)?:[]; $it['fav']=true; $it['difficulty']=(int)$it['difficulty'];}
    json_out(['items'=>$items,'total'=>$total,'ids'=>$ids,'page'=>$page,'page_size'=>$pageSize]);
}

case 'wrong_list': {
    $u=require_user(); $isAdmin=$u['role']==='admin';
    $where=['p.user_id=?','p.wrong_count>0','p.streak<3'];$args=[$u['id']];
    if(!$isAdmin)$where[]='s.is_shared=1';
    $rSid=ql_in_int($_GET,'subject_id'); $rCid=ql_in_int($_GET,'chapter_id');
    $rType=ql_in_string($_GET,'type'); $rKw=ql_in_string($_GET,'keyword');
    if($rSid){$where[]='q.subject_id=?';$args[]=$rSid;}
    if($rCid){$where[]='q.chapter_id=?';$args[]=$rCid;}
    if($rType!==''&&in_array($rType,['single','multiple','boolean'],true)){$where[]='q.type=?';$args[]=$rType;}
    if($rKw!==''){$where[]="q.content LIKE ? ESCAPE '\\'";$args[]=ql_like_pattern($rKw);}
    $whereSql=implode(' AND ',$where);
    $cst=$pdo->prepare("SELECT COUNT(*) FROM question_progress p JOIN questions q ON q.id=p.question_id JOIN subjects s ON s.id=q.subject_id WHERE $whereSql");$cst->execute($args);
    $total=(int)$cst->fetchColumn();
    $ist=$pdo->prepare("SELECT q.id FROM question_progress p JOIN questions q ON q.id=p.question_id JOIN subjects s ON s.id=q.subject_id WHERE $whereSql ORDER BY p.mastery ASC LIMIT 10000");$ist->execute($args);
    $ids=array_map('intval',array_column($ist->fetchAll(),'id'));
    $page=max(1,ql_in_int($_GET,'page',1)); $pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $st=$pdo->prepare("SELECT q.id,q.subject_id,q.chapter_id,q.type,q.content,q.options,q.answer,q.explanation,q.difficulty,s.name subject_name,c.name chapter_name,(f.question_id IS NOT NULL) fav,p.mastery,p.wrong_count,p.correct_count,p.streak,p.next_review_at FROM question_progress p JOIN questions q ON q.id=p.question_id JOIN subjects s ON s.id=q.subject_id LEFT JOIN chapters c ON c.id=q.chapter_id LEFT JOIN favorites f ON f.question_id=q.id AND f.user_id=p.user_id WHERE $whereSql ORDER BY p.mastery ASC LIMIT $pageSize OFFSET ".(($page-1)*$pageSize));
    $st->execute($args);$items=$st->fetchAll();
    foreach($items as &$it){$it['options']=json_decode($it['options'],true)?:[];
        $it['answer']=json_decode($it['answer'],true)?:[]; $it['fav']=(bool)$it['fav']; $it['difficulty']=(int)$it['difficulty'];}
    json_out(['items'=>$items,'total'=>$total,'ids'=>$ids,'page'=>$page,'page_size'=>$pageSize]);
}

case 'history': {
    $u=require_user();
    $kind=ql_in_string($_GET,'kind');
    $where="user_id=? AND status='submitted'";$args=[$u['id']];
    if(in_array($kind,['exam','practice'],true)){$where.=' AND kind=?';$args[]=$kind;}
    $st=$pdo->prepare("SELECT id,kind,mode,config,started_at,submitted_at,earned_score,total_score,correct_count,total_count,session_id FROM attempts WHERE $where ORDER BY submitted_at DESC LIMIT 50");
    $st->execute($args);$rows=$st->fetchAll();
    foreach($rows as &$r){$c=json_decode($r['config'],true)?:[];$r['paper_name']=$c['paper_name']??null;$r['session_name']=$c['session_name']??null;$r['save_warning']=!empty($c['submit_save_warning']);$r['save_failed_count']=count((array)($c['submit_failed_question_ids']??[]));$r['result_hidden']=attempt_result_hidden($r);if($r['result_hidden']){$r['earned_score']=0;$r['correct_count']=0;}unset($r['config']);}
    json_out(['items'=>$rows]);
}

case 'practice_records': {
    // 学习记录（v1.9.12 合并练习+考试）：本人全部场次，进行中优先、按最近活动排序；action 名保留兼容
    $u=require_user();
    $st=$pdo->prepare("SELECT a.id,a.kind,a.mode,a.status,a.config,a.started_at,a.submitted_at,a.total_count,a.correct_count,a.earned_score,a.total_score,a.session_id,
        (SELECT COUNT(*) FROM attempt_questions aq WHERE aq.attempt_id=a.id AND aq.selected IS NOT NULL AND aq.selected NOT IN ('','[]')) answered_count,
        (SELECT COALESCE(SUM(aq.is_correct),0) FROM attempt_questions aq WHERE aq.attempt_id=a.id) correct_now,
        (SELECT MAX(aq.answered_at) FROM attempt_questions aq WHERE aq.attempt_id=a.id) last_answered_at
        FROM attempts a WHERE a.user_id=?
        ORDER BY (a.status='doing') DESC, COALESCE(a.submitted_at,a.started_at) DESC, a.id DESC LIMIT 100");
    $st->execute([$u['id']]);$rows=$st->fetchAll();
    // 科目归属批量查（v1.9.37 去 N+1）：全属一科显示该科，跨科全部科目；
    // 题目已删时退回配置科目（科目名同样批量查）
    $subsByAttempt=attempt_subject_names(array_column($rows,'id'));
    $cfgSubjectIds=[];
    foreach($rows as $r){$c=json_decode($r['config'],true)?:[];if(!empty($c['subject_id']))$cfgSubjectIds[]=(int)$c['subject_id'];}
    $subjectNameById=[];
    if($cfgSubjectIds){
        $ph=implode(',',array_fill(0,count(array_unique($cfgSubjectIds)),'?'));
        $st3=$pdo->prepare("SELECT id,name FROM subjects WHERE id IN ($ph)");
        $st3->execute(array_values(array_unique($cfgSubjectIds)));
        foreach($st3->fetchAll() as $sr)$subjectNameById[(int)$sr['id']]=$sr['name'];
    }
    foreach($rows as &$r){
        $c=json_decode($r['config'],true)?:[];
        $subs=$subsByAttempt[(int)$r['id']]??[];
        if(count($subs)===1)$r['subject_name']=$subs[0];
        elseif(count($subs)>1)$r['subject_name']='全部科目';
        elseif(!empty($c['subject_id']))$r['subject_name']=$subjectNameById[(int)$c['subject_id']]??'全部科目';
        else $r['subject_name']='全部科目';
        $r['id']=(int)$r['id'];$r['total_count']=(int)$r['total_count'];
        $r['answered_count']=(int)$r['answered_count'];
        $r['correct_count']=$r['status']==='submitted'?(int)$r['correct_count']:(int)$r['correct_now'];
        $r['accuracy']=$r['answered_count']?round($r['correct_count']/$r['answered_count']*100,1):0;
        $r['paper_name']=$c['paper_name']??null;
        $r['title']=practice_config_title($c,(string)$r['mode']);
        $r['save_warning']=!empty($c['submit_save_warning']);
        $r['result_hidden']=attempt_result_hidden($r);
        if($r['result_hidden']){$r['correct_count']=0;$r['accuracy']=0;}
        $r['session_name']=$c['session_name']??null;
        $r['earned_score']=$r['result_hidden']?0.0:(float)$r['earned_score'];$r['total_score']=(float)$r['total_score'];
        $r['started_at']=(int)$r['started_at'];
        $r['submitted_at']=$r['submitted_at']?(int)$r['submitted_at']:null;
        $r['last_answered_at']=$r['last_answered_at']?(int)$r['last_answered_at']:null;
        unset($r['config'],$r['correct_now']);
    }
    json_out(['items'=>$rows]);
}

case 'practice_record_delete': {
    $u=require_user();
    $id=ql_in_int($b,'attempt_id');
    $st=$pdo->prepare("SELECT id,session_id FROM attempts WHERE id=? AND user_id=?");
    $st->execute([$id,$u['id']]);$rec=$st->fetch();
    if(!$rec)json_out(['error'=>'记录不存在'],404);
    if(!empty($rec['session_id']))json_out(['error'=>'正式考试场次记录不能删除'],403);
    $pdo->beginTransaction();
    try{
        $pdo->prepare("DELETE FROM attempt_questions WHERE attempt_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM attempts WHERE id=? AND user_id=?")->execute([$id,$u['id']]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    json_out(['ok'=>true]);
}

case 'attempt_detail': {
    $u=require_user();
    $st=$pdo->prepare("SELECT * FROM attempts WHERE id=? AND user_id=?");$st->execute([ql_in_int($_GET,'id'),$u['id']]);$a=$st->fetch();
    if(!$a)json_out(['error'=>'记录不存在'],404);
    // 历史报告只对已交卷/已结束记录开放，进行中的考试不能提前看整卷答案
    if($a['status']!=='submitted')json_out(['error'=>'尚未交卷，不能查看报告'],400);
    json_out(['attempt'=>attempt_payload($a,true,0,0,true)]);
}

case 'stats': {
    $u=require_user(); ql_apply_due_session_progress((int)$u['id']);
    $one=function($sql,$args=[])use($pdo){$st=$pdo->prepare($sql);$st->execute($args);return $st->fetch();};
    $tot=$one("SELECT COALESCE(SUM(attempts),0) answered, COALESCE(SUM(correct_count),0) correct FROM question_progress WHERE user_id=?",[$u['id']]);
    // 收藏/错题/已做只计仍存在且当前用户可见的题目，删题库后的残留记录不计（历史成绩仍用快照）
    $visQ=$u['role']==='admin'?'':' AND s.is_shared=1';
    $wrong=$one("SELECT COUNT(*) c FROM question_progress p JOIN questions q ON q.id=p.question_id JOIN subjects s ON s.id=q.subject_id WHERE p.user_id=? AND p.wrong_count>0 AND p.streak<3$visQ",[$u['id']])['c'];
    $exams=$one("SELECT COUNT(*) c FROM attempts WHERE user_id=? AND kind='exam' AND status='submitted'",[$u['id']])['c'];
    $byType=$pdo->prepare("SELECT q.type, SUM(p.attempts) answered, SUM(p.correct_count) correct FROM question_progress p JOIN questions q ON q.id=p.question_id JOIN subjects s ON s.id=q.subject_id WHERE p.user_id=?$visQ GROUP BY q.type");
    $byType->execute([$u['id']]);
    $recent=$pdo->prepare("SELECT id,submitted_at,earned_score,total_score,correct_count,total_count,session_id FROM attempts WHERE user_id=? AND kind='exam' AND status='submitted' ORDER BY submitted_at DESC LIMIT 10");
    $recent->execute([$u['id']]);
    $visS=$u['role']==='admin'?'':' AND s.is_shared=1';
    $qcount=$one("SELECT COUNT(*) c FROM questions q JOIN subjects s ON s.id=q.subject_id WHERE q.status=1$visS")['c'];
    $bySubject=$pdo->prepare("SELECT s.id,s.name,COALESCE(SUM(p.attempts),0) answered,COALESCE(SUM(p.correct_count),0) correct,COALESCE(ROUND(AVG(p.mastery)),0) mastery FROM subjects s LEFT JOIN questions q ON q.subject_id=s.id LEFT JOIN question_progress p ON p.question_id=q.id AND p.user_id=? ".($u['role']==='admin'?'':'WHERE s.is_shared=1')." GROUP BY s.id ORDER BY s.id");
    $bySubject->execute([$u['id']]);
    $byChapter=$pdo->prepare("SELECT c.id,c.name,c.subject_id,s.name subject_name,COALESCE(SUM(p.attempts),0) answered,COALESCE(SUM(p.correct_count),0) correct,COALESCE(ROUND(AVG(p.mastery)),0) mastery FROM chapters c JOIN subjects s ON s.id=c.subject_id LEFT JOIN questions q ON q.chapter_id=c.id LEFT JOIN question_progress p ON p.question_id=q.id AND p.user_id=? ".($u['role']==='admin'?'':'WHERE s.is_shared=1')." GROUP BY c.id ORDER BY s.id,c.id");
    $byChapter->execute([$u['id']]);
    $trend=$pdo->prepare("SELECT id,submitted_at,earned_score,total_score,correct_count,total_count,session_id FROM attempts WHERE user_id=? AND kind='exam' AND status='submitted' ORDER BY submitted_at DESC LIMIT 20");
    $trend->execute([$u['id']]);$trendRows=array_reverse($trend->fetchAll());
    $daily=$pdo->prepare("SELECT date(aq.answered_at,'unixepoch','localtime') day, COUNT(*) answered, COALESCE(SUM(aq.is_correct),0) correct FROM attempt_questions aq JOIN attempts a ON a.id=aq.attempt_id LEFT JOIN exam_sessions es ON es.id=a.session_id WHERE a.user_id=? AND aq.answered_at IS NOT NULL AND aq.answered_at>=? AND (es.id IS NULL OR NOT (es.result_mode='after_end' AND es.status<>'closed' AND es.ends_at>?)) GROUP BY day ORDER BY day");
    $daily->execute([$u['id'],time()-14*86400,time()]);
    $maskRows=function(array $rows): array { foreach($rows as &$r){ $r['result_hidden']=attempt_result_hidden($r); if($r['result_hidden']){$r['earned_score']=0;$r['correct_count']=0;} } return $rows; };
    $fav=$one("SELECT COUNT(*) c FROM favorites f JOIN questions q ON q.id=f.question_id JOIN subjects s ON s.id=q.subject_id WHERE f.user_id=?$visQ",[$u['id']])['c'];
    $done=$one("SELECT COUNT(*) c FROM question_progress p JOIN questions q ON q.id=p.question_id JOIN subjects s ON s.id=q.subject_id WHERE p.user_id=? AND p.attempts>0$visQ",[$u['id']])['c'];
    json_out(['answered'=>(int)$tot['answered'],'correct'=>(int)$tot['correct'],
        'accuracy'=>$tot['answered']?round($tot['correct']/$tot['answered']*100,1):0,
        'wrong_pending'=>(int)$wrong,'exam_count'=>(int)$exams,'question_count'=>(int)$qcount,
        'fav_count'=>(int)$fav,'done_count'=>(int)$done,
        'by_type'=>$byType->fetchAll(),'recent_exams'=>$maskRows($recent->fetchAll()),
        'by_subject'=>$bySubject->fetchAll(),'by_chapter'=>(function()use($byChapter){$r=$byChapter->fetchAll();sort_chapter_rows($r,'subject_id');return $r;})(),'trend'=>$maskRows($trendRows),'daily'=>$daily->fetchAll()]);
}

default: return false;
}
}
