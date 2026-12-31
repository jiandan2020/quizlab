<?php
declare(strict_types=1);
/** 检查整条父链，拦截跨题库、断链、自引用及间接成环。调用方持有写锁。 */
function ql_chapter_parent_error(PDO $pdo, int $subjectId, ?int $parentId, int $chapterId): ?string {
    if ($parentId === null) return null;
    $walk = $pdo->prepare("SELECT subject_id,parent_id FROM chapters WHERE id=?");
    $seen = [];
    while ($parentId !== null) {
        if ($parentId === $chapterId || isset($seen[$parentId])) return '父章节关系不能形成循环';
        $seen[$parentId] = true;
        $walk->execute([$parentId]);
        $row = $walk->fetch();
        if (!$row) return '父章节不存在';
        if ((int)$row['subject_id'] !== $subjectId) return '父章节不属于该科目';
        $parentId = $row['parent_id'] === null ? null : (int)$row['parent_id'];
    }
    return null;
}

/** 题库：科目/章节/题目/批量/搜索。
 *  原 public/api.php 的 case 分支 verbatim 迁移：action 名、参数、权限、
 *  响应与状态码全部不变。返回 true 表示本模块已处理（正常路径均以 json_out 结束），
 *  false 表示 action 不属于本模块，交下一个模块。 */
function ql_module_bank(PDO $pdo, array $b, string $action): bool {
switch ($action) {

case 'subjects': {
    $u=require_user();
    if ($_SERVER['REQUEST_METHOD']==='POST') { require_admin();
        // 类型校验（v1.9.46）：name/description 只认 string，id 整数，is_shared 布尔/0/1
        $shared=ql_in_bool($b,'is_shared',true)?1:0;
        $subId=ql_in_int($b,'id'); $subName=trim(ql_in_string($b,'name','',true));
        if ($subName === '') json_out(['error'=>'请输入题库名称'],400);
        $subDesc=ql_in_string($b,'description');
        if ($subId) {
            $upd=$pdo->prepare("UPDATE subjects SET name=?,description=?,is_shared=? WHERE id=?");
            $upd->execute([$subName,$subDesc,$shared,$subId]);
            if (!$upd->rowCount()) json_out(['error'=>'题库不存在'],404);
        } else $pdo->prepare("INSERT INTO subjects(name,description,is_shared,created_at) VALUES(?,?,?,?)")->execute([$subName,$subDesc,$shared,time()]);
        json_out(['ok'=>true,'id'=>$subId ?: (int)$pdo->lastInsertId()]);
    }
    if ($_SERVER['REQUEST_METHOD']==='DELETE') { require_admin();
        $del=$pdo->prepare("DELETE FROM subjects WHERE id=?");
        $del->execute([ql_in_int($_GET,'id')]);
        if (!$del->rowCount()) json_out(['error'=>'题库不存在'],404);
        json_out(['ok'=>true]);
    }
    $st=$pdo->prepare("SELECT s.*,
        (SELECT COUNT(*) FROM questions q WHERE q.subject_id=s.id AND q.status=1) qcount,
        (SELECT COUNT(*) FROM question_progress p JOIN questions q ON q.id=p.question_id WHERE p.user_id=? AND q.subject_id=s.id AND p.attempts>0) done_count,
        (SELECT COUNT(*) FROM question_progress p JOIN questions q ON q.id=p.question_id WHERE p.user_id=? AND q.subject_id=s.id AND p.wrong_count>0 AND p.streak<3) wrong_count,
        (SELECT COUNT(*) FROM favorites f JOIN questions q ON q.id=f.question_id WHERE f.user_id=? AND q.subject_id=s.id) fav_count,
        (SELECT COUNT(*) FROM chapters c WHERE c.subject_id=s.id) chapter_count
        FROM subjects s ".($u['role']==='admin'?'':'WHERE s.is_shared=1')." ORDER BY s.sort,s.id");
    $st->execute([$u['id'],$u['id'],$u['id']]);
    $rows=array_map(fn($r)=>array_merge($r,['qcount'=>(int)$r['qcount'],'done_count'=>(int)$r['done_count'],'wrong_count'=>(int)$r['wrong_count'],'fav_count'=>(int)$r['fav_count'],'chapter_count'=>(int)$r['chapter_count'],'is_shared'=>(int)($r['is_shared']??1),'created_at'=>(int)$r['created_at']]),$st->fetchAll());
    json_out(['subjects'=>$rows]);
}

case 'chapters': {
    require_user();
    if ($_SERVER['REQUEST_METHOD']==='POST') { require_admin();
        $name=trim(ql_in_string($b,'name','',true)); if($name==='')json_out(['error'=>'请输入章节名称'],400);
        $chapId=ql_in_int($b,'id'); $chapSid=ql_in_int($b,'subject_id');
        $hasParent=array_key_exists('parent_id',$b);
        $parent=$hasParent ? (ql_in_int($b,'parent_id') ?: null) : null;
        // 校验与写入串行化，防止两次并发改动各自合法但合起来成环。
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $error=null; $status=400;
            if ($chapId) {
                $st=$pdo->prepare("SELECT subject_id,parent_id FROM chapters WHERE id=?");
                $st->execute([$chapId]); $ch=$st->fetch();
                if (!$ch) { $error='章节不存在'; $status=404; }
                elseif ($chapSid && $chapSid!==(int)$ch['subject_id']) $error='章节不属于该科目，不能修改';
                else {
                    $chapSid=(int)$ch['subject_id'];
                    // 未提供 parent_id 仅改名，不改动既有层级。
                    if (!$hasParent) $parent=$ch['parent_id']===null ? null : (int)$ch['parent_id'];
                }
            } else {
                $error=validate_subject_chapter($pdo,$chapSid,null);
            }
            if (!$error && (!$chapId || $hasParent))
                $error=ql_chapter_parent_error($pdo,$chapSid,$parent,$chapId);
            if ($error) {
                $pdo->exec('ROLLBACK');
                json_out(['error'=>$error],$status);
            }
            if ($chapId) {
                $pdo->prepare("UPDATE chapters SET name=?,parent_id=? WHERE id=?")->execute([$name,$parent,$chapId]);
            } else {
                $pdo->prepare("INSERT INTO chapters(subject_id,parent_id,name,created_at) VALUES(?,?,?,?)")
                    ->execute([$chapSid,$parent,$name,time()]);
            }
            $id=$chapId ?: (int)$pdo->lastInsertId();
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (Throwable $ignored) {}
            throw $e;
        }
        json_out(['ok'=>true,'id'=>$id]);
    }
    if ($_SERVER['REQUEST_METHOD']==='DELETE') { require_admin();
        $cid=ql_in_int($_GET,'id');
        $st=$pdo->prepare("SELECT subject_id FROM chapters WHERE id=?"); $st->execute([$cid]); $ch=$st->fetch();
        if (!$ch) json_out(['error'=>'章节不存在'],404);
        // 删除必须带 subject_id 且与章节实际所属科目一致，防止快速切题库时跨科目误删
        $sidParam=array_key_exists('subject_id',$_GET)?ql_in_int($_GET,'subject_id')
            :(array_key_exists('subject_id',$b)?ql_in_int($b,'subject_id'):null);
        if (!$sidParam)
            json_out(['error'=>'删除章节必须指定所属科目'],400);
        if ($sidParam!==(int)$ch['subject_id'])
            json_out(['error'=>'章节不属于该科目，不能删除'],400);
        // 删除条件带上所属科目，校验与删除之间章节被挪科目时不会误删
        $del=$pdo->prepare("DELETE FROM chapters WHERE id=? AND subject_id=?");
        $del->execute([$cid,(int)$ch['subject_id']]);
        if (!$del->rowCount()) json_out(['error'=>'章节不存在'],404);
        json_out(['ok'=>true]);
    }
    $cu=require_user();
    $chapListSid=ql_in_int($_GET,'subject_id');
    if(!$chapListSid){
        // 全部章节（筛选下拉用）：普通用户只看共享题库的章节
        $vis=$cu['role']==='admin'?'':'WHERE s.is_shared=1';
        $rows=$pdo->query("SELECT c.*, s.name subject_name, (SELECT COUNT(*) FROM questions q WHERE q.chapter_id=c.id) qcount FROM chapters c JOIN subjects s ON s.id=c.subject_id $vis")->fetchAll();
        sort_chapter_rows($rows,'subject_id');
        json_out(['chapters'=>$rows]);
    }
    if($cu['role']!=='admin'){$chk=$pdo->prepare("SELECT is_shared FROM subjects WHERE id=?");$chk->execute([$chapListSid]);$sr=$chk->fetch();if(!$sr||!(int)$sr['is_shared'])json_out(['chapters'=>[]]);}
    $st=$pdo->prepare("SELECT c.*, (SELECT COUNT(*) FROM questions q WHERE q.chapter_id=c.id) qcount FROM chapters c WHERE c.subject_id=?");
    $st->execute([$chapListSid]);
    $rows=$st->fetchAll(); sort_chapter_rows($rows);
    json_out(['chapters'=>$rows]);
}

case 'question_create': // 新增单题（独立界面）：仅 POST、忽略 id 防误改已有题，校验与编辑共用
case 'questions': {
    if ($action==='question_create') {
        if ($_SERVER['REQUEST_METHOD']!=='POST') json_out(['error'=>'仅支持 POST'],405);
        unset($b['id']);
    }
    $u=require_user();
    if ($_SERVER['REQUEST_METHOD']==='POST') { require_admin();
        $qId=ql_in_int($b,'id');
        [$q,$err]=validate_question($b); if($err) json_out(['error'=>$err],400);
        // 科目/章节一致性：与批量导入同一套校验（科目存在、章节属于所选科目）
        if($ownErr=validate_subject_chapter($pdo,$q['subject_id'],$q['chapter_id'])) json_out(['error'=>$ownErr],400);
        $now=time();
        if ($qId) {
            $pdo->prepare("UPDATE questions SET subject_id=?,chapter_id=?,type=?,content=?,options=?,answer=?,explanation=?,difficulty=?,updated_at=? WHERE id=?")
                ->execute([$q['subject_id'],$q['chapter_id'],$q['type'],$q['content'],json_encode($q['options'],JSON_UNESCAPED_UNICODE),json_encode($q['answer']),$q['explanation'],$q['difficulty'],$now,$qId]);
            json_out(['ok'=>true,'id'=>$qId]);
        }
        $pdo->prepare("INSERT INTO questions(subject_id,chapter_id,type,content,options,answer,explanation,difficulty,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)")
            ->execute([$q['subject_id'],$q['chapter_id'],$q['type'],$q['content'],json_encode($q['options'],JSON_UNESCAPED_UNICODE),json_encode($q['answer']),$q['explanation'],$q['difficulty'],$now,$now]);
        json_out(['ok'=>true,'id'=>(int)$pdo->lastInsertId()]);
    }
    if ($_SERVER['REQUEST_METHOD']==='DELETE') { require_admin();
        $del=$pdo->prepare("DELETE FROM questions WHERE id=?");
        $del->execute([ql_in_int($_GET,'id')]);
        if (!$del->rowCount()) json_out(['error'=>'试题不存在'],404);
        json_out(['ok'=>true]);
    }
    $where=[];$args=[];
    if($u['role']!=='admin')$where[]='s.is_shared=1';
    $fSid=ql_in_int($_GET,'subject_id'); $fCid=ql_in_int($_GET,'chapter_id');
    $fType=ql_in_string($_GET,'type'); $fDiff=ql_in_int($_GET,'difficulty');
    $fKw=ql_in_string($_GET,'keyword');
    if ($fSid){$where[]='q.subject_id=?';$args[]=$fSid;}
    if ($fCid){$where[]='q.chapter_id=?';$args[]=$fCid;}
    if ($fType!==''&&in_array($fType,['single','multiple','boolean'],true)){$where[]='q.type=?';$args[]=$fType;}
    if ($fDiff&&in_array($fDiff,[1,2,3,4,5],true)){$where[]='q.difficulty=?';$args[]=$fDiff;}
    if ($fKw!==''){$where[]="q.content LIKE ? ESCAPE '\\'";$args[]=ql_like_pattern($fKw);}
    $whereSql=$where?'WHERE '.implode(' AND ',$where):'';
    $cst=$pdo->prepare("SELECT COUNT(*) FROM questions q JOIN subjects s ON s.id=q.subject_id $whereSql"); $cst->execute($args);
    $total=(int)$cst->fetchColumn();
    $page=max(1,ql_in_int($_GET,'page',1)); $pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $limitSql=isset($_GET['page'])?"LIMIT $pageSize OFFSET ".(($page-1)*$pageSize):"LIMIT 500";
    $sql="SELECT q.*, s.name subject_name, c.name chapter_name, (f.question_id IS NOT NULL) fav FROM questions q JOIN subjects s ON s.id=q.subject_id LEFT JOIN chapters c ON c.id=q.chapter_id LEFT JOIN favorites f ON f.question_id=q.id AND f.user_id=? "
        .$whereSql." ORDER BY q.id DESC $limitSql";
    $st=$pdo->prepare($sql); $st->execute(array_merge([$u['id']],$args));
    $isAdmin=$u['role']==='admin';
    $rows=array_map(function($r)use($isAdmin){$r['options']=json_decode($r['options'],true);
        $r['answer']=json_decode($r['answer'],true);
        $r['fav']=(bool)$r['fav'];$r['difficulty']=(int)$r['difficulty'];return $r;},$st->fetchAll());
    json_out(['questions'=>$rows,'total'=>$total,'page'=>$page,'page_size'=>$pageSize]);
}

case 'questions_batch': {
    require_admin();
    if($_SERVER['REQUEST_METHOD']!=='POST')json_out(['error'=>'仅支持 POST'],405);
    $ids=array_values(array_unique(array_filter(ql_in_int_list($b,'ids'))));
    if(!$ids)json_out(['error'=>'请选择试题'],400);
    if(count($ids)>1000)json_out(['error'=>'一次最多批量处理 1000 题'],400);
    $sid=ql_in_int($b,'subject_id'); if(!$sid)json_out(['error'=>'缺少所属题库'],400);
    $op=ql_in_string($b,'op','',true);
    if(!in_array($op,['move','delete'],true))json_out(['error'=>'未知批量操作'],400);
    $cid=ql_in_int($b,'chapter_id') ?: null;
    if($op==='move'&&($ownErr=validate_subject_chapter($pdo,$sid,$cid)))json_out(['error'=>$ownErr],400);
    $ph=implode(',',array_fill(0,count($ids),'?'));
    $chk=$pdo->prepare("SELECT COUNT(*) FROM questions WHERE subject_id=? AND id IN ($ph)");
    $chk->execute(array_merge([$sid],$ids));
    if((int)$chk->fetchColumn()!==count($ids))json_out(['error'=>'勾选试题不属于当前题库，请刷新后重试'],400);
    $pdo->beginTransaction();
    try{
        if($op==='move'){
            $st=$pdo->prepare("UPDATE questions SET chapter_id=?,updated_at=? WHERE subject_id=? AND id IN ($ph)");
            $st->execute(array_merge([$cid,time(),$sid],$ids));
        }else{
            $st=$pdo->prepare("DELETE FROM questions WHERE subject_id=? AND id IN ($ph)");
            $st->execute(array_merge([$sid],$ids));
        }
        $affected=$st->rowCount(); $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    json_out(['ok'=>true,'affected'=>$affected]);
}

case 'search': {
    $u=require_user();
    $kw=trim(ql_in_string($_GET,'keyword'));
    if($kw==='')json_out(['error'=>'请输入关键词'],400);
    $where=['q.status=1',"q.content LIKE ? ESCAPE '\\'"];$args=[ql_like_pattern($kw)];
    if($u['role']!=='admin')$where[]='s.is_shared=1';
    $sSid=ql_in_int($_GET,'subject_id'); $sCid=ql_in_int($_GET,'chapter_id'); $sType=ql_in_string($_GET,'type');
    if($sSid){$where[]='q.subject_id=?';$args[]=$sSid;}
    if($sCid){$where[]='q.chapter_id=?';$args[]=$sCid;}
    if($sType!==''&&in_array($sType,['single','multiple','boolean'],true)){$where[]='q.type=?';$args[]=$sType;}
    $whereSql=implode(' AND ',$where);
    $cst=$pdo->prepare("SELECT COUNT(*) FROM questions q JOIN subjects s ON s.id=q.subject_id WHERE $whereSql");$cst->execute($args);
    $total=(int)$cst->fetchColumn();
    $ist=$pdo->prepare("SELECT q.id FROM questions q JOIN subjects s ON s.id=q.subject_id WHERE $whereSql ORDER BY q.id ASC LIMIT 10000");$ist->execute($args);
    $ids=array_map('intval',array_column($ist->fetchAll(),'id'));
    $page=max(1,ql_in_int($_GET,'page',1)); $pageSize=min(100,max(1,ql_in_int($_GET,'page_size',20)));
    $sql="SELECT q.id,q.subject_id,q.chapter_id,q.type,q.content,q.options,q.answer,q.explanation,q.difficulty,
        s.name subject_name, c.name chapter_name, (f.question_id IS NOT NULL) fav
        FROM questions q JOIN subjects s ON s.id=q.subject_id
        LEFT JOIN chapters c ON c.id=q.chapter_id
        LEFT JOIN favorites f ON f.question_id=q.id AND f.user_id=?
        WHERE $whereSql ORDER BY q.id ASC LIMIT $pageSize OFFSET ".(($page-1)*$pageSize);
    $st=$pdo->prepare($sql);$st->execute(array_merge([$u['id']],$args));
    $isAdmin=$u['role']==='admin';
    $rows=array_map(function($r)use($isAdmin){$r['options']=json_decode($r['options'],true);
        $r['answer']=json_decode($r['answer'],true);
        $r['fav']=(bool)$r['fav'];$r['difficulty']=(int)$r['difficulty'];return $r;},$st->fetchAll());
    json_out(['questions'=>$rows,'total'=>$total,'ids'=>$ids,'page'=>$page,'page_size'=>$pageSize]);
}

default: return false;
}
}
