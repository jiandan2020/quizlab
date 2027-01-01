<?php
declare(strict_types=1);
/** 练习/考试场次服务：续练查重、建卷快照、场次下发、结束与交卷结算。
 *  原 public/api.php 尾部辅助函数 verbatim 迁移，函数名与行为不变；由 app/lib.php 加载。 */

// 固定范围续练查重（scope_key 由 app/core/grading.php 的 practice_scope_key 计算，
// attempts 表有进行中唯一索引兜底并发）：随机/智能/未做题返回 null 每次新建。
function find_resumable_practice(int $uid,string $mode,array $b,?array $u=null): ?array {
    // $b 可为已规范化配置（含 resumable 标记）或原始请求参数
    $cfg = isset($b['resumable']) && array_key_exists('subject_ids', $b)
        ? $b : practice_normalize_config(array_merge($b, ['mode' => $mode]), $u ?? ['id' => $uid, 'role' => 'user']);
    [$new, $old] = practice_scope_keys($cfg);
    return find_practice_by_keys($uid, array_merge([$new], $old));
}
function practice_start_index(array $a): int {
    // 续练定位到第一道未答题；全部已答则停在最后一题
    $st=db()->prepare("SELECT selected,is_correct FROM attempt_questions WHERE attempt_id=? ORDER BY sort");
    $st->execute([$a['id']]); $i=0;
    foreach($st->fetchAll() as $r){
        $sel=json_decode($r['selected']??'[]',true);
        if(empty($sel)&&$r['is_correct']===null)return $i;
        $i++;
    }
    return max(0,(int)$a['total_count']-1);
}
function create_attempt(int $uid,string $kind,string $mode,array $config,array $qs,$scoreMap,?int $deadline,?int $sessionId=null): array {
    $pdo=db();$now=time();
    // 开考时快照多选评分策略，考试中途改系统设置不影响本场成绩
    if($kind==='exam'){
        $config['multi_strategy']=setting('multi_strategy','strict');
        $config['multi_fixed_score']=(float)setting('multi_fixed_score','1');
    }
    $total=0;foreach($qs as $q)$total+=is_array($scoreMap)?($scoreMap[$q['id']]??1):$scoreMap;
    // 选项乱序：用户个人偏好（config.shuffle_options）优先，未传则跟站点设置；开考时快照进 config
    $shuffle=isset($config['shuffle_options'])?!empty($config['shuffle_options']):setting('shuffle_options','1')==='1';
    $config['shuffle_options']=$shuffle;
    // 快照带科目/章节名，答题页分类徽标用（旧记录无此字段则不显示）
    $subNames=[];$chapNames=[];
    $sids=array_values(array_unique(array_filter(array_map(fn($q)=>(int)($q['subject_id']??0),$qs))));
    if($sids)foreach($pdo->query("SELECT id,name FROM subjects WHERE id IN (".implode(',',$sids).")")->fetchAll() as $r)$subNames[(int)$r['id']]=$r['name'];
    $cids=array_values(array_unique(array_filter(array_map(fn($q)=>(int)($q['chapter_id']??0),$qs))));
    if($cids)foreach($pdo->query("SELECT id,name FROM chapters WHERE id IN (".implode(',',$cids).")")->fetchAll() as $r)$chapNames[(int)$r['id']]=$r['name'];
    $ownTx=!$pdo->inTransaction();
    if($ownTx)$pdo->beginTransaction();
    try{
        $scopeKey=$kind==='practice'?practice_scope_key($mode,$config):null;
        $pdo->prepare("INSERT INTO attempts(user_id,kind,mode,config,started_at,deadline_at,total_score,total_count,scope_key,session_id) VALUES(?,?,?,?,?,?,?,?,?,?)")
            ->execute([$uid,$kind,$mode,json_encode($config,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),$now,$deadline,$total,count($qs),$scopeKey,$sessionId]);
        $aid=(int)$pdo->lastInsertId();
        // 批量插入（每批 100 行一条 SQL + 事务），1154/1718 题建卷不再逐行往返
        $rows=[];
        foreach($qs as $i=>$q){
            $opts=json_decode($q['options'],true);
            if($shuffle&&$q['type']!=='boolean')shuffle($opts);
            $snap=['question_id'=>(int)$q['id'],'type'=>$q['type'],'content'=>$q['content'],'options'=>$opts,
                'subject_name'=>$subNames[(int)($q['subject_id']??0)]??null,'chapter_name'=>$chapNames[(int)($q['chapter_id']??0)]??null,
                'answer'=>json_decode($q['answer'],true),'explanation'=>$q['explanation']];
            // 快照编码带坏 UTF-8 替代（v1.9.66）：此前坏字节让 json_encode 返回 false、
            // snapshot 落空串，之后整块分块加载都因快照解不出而失败
            $rows[]=[$aid,(int)$q['id'],$i,json_encode($snap,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),is_array($scoreMap)?($scoreMap[$q['id']]??1):$scoreMap];
            if(count($rows)>=100){
                $ph=implode(',',array_fill(0,count($rows),'(?,?,?,?,?)'));
                $args=[];foreach($rows as $r)$args=array_merge($args,$r);
                $pdo->prepare("INSERT INTO attempt_questions(attempt_id,question_id,sort,snapshot,max_score) VALUES $ph")->execute($args);
                $rows=[];
            }
        }
        if($rows){
            $ph=implode(',',array_fill(0,count($rows),'(?,?,?,?,?)'));
            $args=[];foreach($rows as $r)$args=array_merge($args,$r);
            $pdo->prepare("INSERT INTO attempt_questions(attempt_id,question_id,sort,snapshot,max_score) VALUES $ph")->execute($args);
        }
        if($ownTx)$pdo->commit();
    }catch(Throwable $e){if($ownTx&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    $st=$pdo->prepare("SELECT * FROM attempts WHERE id=?");$st->execute([$aid]);return $st->fetch();
}
/** 题目当前是否对查看者可见（v1.9.36）：管理员全可见；普通用户仅共享题库。
 *  题目已删除时无从判断共享状态，保留历史快照展示（成绩记录不删）；
 *  批量查一组 question_id 返回已撤回（取消共享）集合，避免逐题查询。 */
function attempt_withdrawn_ids(array $questionIds): array {
    if (($_SESSION['user']['role'] ?? '') === 'admin' || !$questionIds) return [];
    $ids = array_values(array_unique(array_map('intval', $questionIds)));
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT q.id FROM questions q JOIN subjects s ON s.id=q.subject_id
        WHERE q.id IN ($ph) AND s.is_shared=0");
    $st->execute($ids);
    return array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
}
/** 单题是否已撤回（答题接口用） */
function attempt_question_withdrawn(int $questionId): bool {
    return isset(attempt_withdrawn_ids([$questionId])[$questionId]);
}
/** 场次题目下发统一收口（v1.9.36）：取消共享的题对普通用户隐藏题干/选项/
 *  答案/解析与科目章节名，只保留作答/判分/得分（历史成绩不删、快照不删，
 *  重新共享后自动恢复可见）；答案解析仅在已交卷、练习背题、或该题已判分
 *  时下发，未交卷考试无论配置写什么都不下发。 */
/** 判分所需的历史快照必须包含有效题型、题干、选项与答案。绝不把缺失答案当 [] 判对。 */
function attempt_snapshot_gradable(mixed $snap): bool {
    if (!is_array($snap) || !in_array($snap['type'] ?? null, ['single','multiple','boolean'], true)
        || !is_string($snap['content'] ?? null) || trim($snap['content']) === ''
        || !is_array($snap['options'] ?? null) || !array_is_list($snap['options']) || count($snap['options']) < 2
        || !is_array($snap['answer'] ?? null) || !array_is_list($snap['answer']) || !$snap['answer']) return false;
    $ids = [];
    foreach ($snap['options'] as $o) {
        if (!is_array($o) || !is_string($o['id'] ?? null) || $o['id'] === ''
            || !is_string($o['text'] ?? null) || trim($o['text']) === '' || in_array($o['id'], $ids, true)) return false;
        $ids[] = $o['id'];
    }
    foreach ($snap['answer'] as $answer)
        if (!is_string($answer) || !in_array($answer, $ids, true)) return false;
    if (count(array_unique($snap['answer'])) !== count($snap['answer'])) return false;
    return $snap['type'] === 'multiple' ? count($snap['answer']) >= 2 : count($snap['answer']) === 1;
}

/** 考试场次成绩是否对当前查看者隐藏（v1.9.78）：after_end 场次在结束（到 ends_at
 *  或管理员关闭）前，普通用户看不到分数/对错/答案解析；管理员不受限。 */
function attempt_session_row(array $a): ?array {
    $sid = (int)($a['session_id'] ?? 0);
    if (!$sid) return null;
    static $cache = [];
    if (!array_key_exists($sid, $cache)) {
        $st = db()->prepare("SELECT * FROM exam_sessions WHERE id=?");
        $st->execute([$sid]);
        $cache[$sid] = $st->fetch() ?: null;
    }
    return $cache[$sid];
}
function attempt_result_hidden(array $a): bool {
    if (($_SESSION['user']['role'] ?? '') === 'admin') return false;
    $s = attempt_session_row($a);
    if (!$s || ($s['result_mode'] ?? '') !== 'after_end') return false;
    return ($s['status'] ?? '') !== 'closed' && time() < (int)$s['ends_at'];
}
/** after_end 场次交卷时延迟写入学习进度（错题本/掌握度不提前泄露对错），
 *  场次结束后再由本函数补记；config.progress_pending 标记保证只补一次。 */
function ql_apply_due_session_progress(int $uid): void {
    $pdo = db();
    $st = $pdo->prepare("SELECT a.* FROM attempts a JOIN exam_sessions s ON s.id=a.session_id
        WHERE a.user_id=? AND a.status='submitted' AND a.config LIKE '%progress_pending%'
          AND (s.status='closed' OR s.ends_at<=?)");
    $st->execute([$uid, time()]);
    foreach ($st->fetchAll() as $a) {
        $cfg = json_decode((string)$a['config'], true) ?: [];
        if (empty($cfg['progress_pending'])) continue;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st2 = $pdo->prepare("SELECT config FROM attempts WHERE id=?");
            $st2->execute([$a['id']]);
            $cfg2 = json_decode((string)$st2->fetchColumn(), true) ?: [];
            if (!empty($cfg2['progress_pending'])) {
                $st3 = $pdo->prepare("SELECT question_id,is_correct,selected,snapshot FROM attempt_questions WHERE attempt_id=?");
                $st3->execute([$a['id']]);
                foreach ($st3->fetchAll() as $r) {
                    $sel = json_decode((string)($r['selected'] ?? '[]'), true) ?: [];
                    if ($sel && attempt_snapshot_gradable(json_decode((string)$r['snapshot'], true)))
                        update_progress($uid, (int)$r['question_id'], (int)$r['is_correct']);
                }
                unset($cfg2['progress_pending']);
                $pdo->prepare("UPDATE attempts SET config=? WHERE id=?")
                    ->execute([json_encode($cfg2, JSON_UNESCAPED_UNICODE), $a['id']]);
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (Throwable $ignored) {}
            throw $e;
        }
    }
}
/** 结算超时未交卷的场次作答（离线考生到点自动交卷）：读名单/列表前调用。 */
function ql_settle_expired_session_attempts(?int $sessionId = null): void {
    $pdo = db(); $now = time();
    $sql = "SELECT a.* FROM attempts a JOIN exam_sessions s ON s.id=a.session_id
        WHERE a.status='doing' AND (s.status='closed' OR s.ends_at<=? OR (a.deadline_at IS NOT NULL AND a.deadline_at<?))";
    $args = [$now, $now];
    if ($sessionId) { $sql .= " AND a.session_id=?"; $args[] = $sessionId; }
    $st = $pdo->prepare($sql); $st->execute($args);
    foreach ($st->fetchAll() as $a) submit_exam($a);
}
function attempt_item(array $a, array $r, mixed $snap, bool $withdrawn): array {
    // 快照缺字段/坏 JSON 容错（v1.9.66）：旧场次快照可能缺 type/content/options/
    // answer/explanation 甚至整体解不出（空串），此前直接取字段触发 Warning、
    // 传 null 触发 TypeError 变 500，整块 50 题全加载失败；现逐字段给安全
    // 默认值，坏题只占一位显示占位，不拖垮同块其余题。
    if (!is_array($snap)) $snap = [];
    $type = in_array($snap['type'] ?? '', ['single','multiple','boolean'], true) ? $snap['type'] : 'single';
    $options = [];
    foreach ((array)($snap['options'] ?? []) as $o)
        if (is_array($o) && is_string($o['id'] ?? null) && is_string($o['text'] ?? null)) $options[] = ['id'=>$o['id'],'text'=>$o['text']];
    $selected = json_decode((string)($r['selected'] ?? '[]'), true);
    $item=['id'=>(int)($r['id'] ?? 0),'question_id'=>(int)($r['question_id'] ?? 0),'type'=>$type,
        'content'=>is_string($snap['content'] ?? null) && $snap['content'] !== '' ? $snap['content'] : '（本题内容缺失）',
        'options'=>$options,
        'selected'=>is_array($selected) ? array_values($selected) : [],'marked'=>(bool)($r['marked'] ?? false),
        'subject_name'=>$snap['subject_name']??null,'chapter_name'=>$snap['chapter_name']??null,
        'is_correct'=>($r['is_correct'] ?? null)===null?null:(bool)$r['is_correct'],
        'score'=>(float)($r['score'] ?? 0),'max_score'=>(float)($r['max_score'] ?? 1),
        'save_version'=>(int)($r['save_version']??0),'fav'=>(bool)($r['fav']??false)];
    $hidden = attempt_result_hidden($a);
    if ($hidden) { $item['is_correct']=null; $item['score']=0.0; }
    if ($withdrawn) {
        $item['content']='该题所属题库已取消共享，内容已隐藏';
        $item['options']=[]; $item['subject_name']=null; $item['chapter_name']=null;
        $item['withdrawn']=true;
        return $item;
    }
    $reveal = !$hidden && (($a['status'] ?? '') === 'submitted'
        || practice_attempt_memorize($a)
        || ($r['is_correct'] ?? null) !== null);
    if (!attempt_snapshot_gradable($snap)) {
        $item['invalid_snapshot'] = true;
        $item['options'] = [];
        if ($item['content'] !== '（本题内容缺失）') $item['content'] = '（本题信息损坏，无法作答）';
        if ($reveal) { $item['answer'] = []; $item['explanation'] = '本题快照损坏，无法正常显示；已结算成绩以历史记录为准。'; }
        return $item;
    }
    if ($reveal) { $item['answer']=is_array($snap['answer'] ?? null) ? array_values($snap['answer']) : [];
        $item['explanation']=is_string($snap['explanation'] ?? null) ? $snap['explanation'] : ''; }
    return $item;
}
/** 一批场次的科目归属批量查询（v1.9.37 去 N+1）：返回 attempt_id => 科目名列表，
 *  学习记录列表（前台/后台）共用，显示口径不变（单科显该科、跨科全部科目） */
function attempt_subject_names(array $attemptIds): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $attemptIds))));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT aq.attempt_id, s.name FROM attempt_questions aq
        JOIN questions q ON q.id=aq.question_id JOIN subjects s ON s.id=q.subject_id
        WHERE aq.attempt_id IN ($ph) GROUP BY aq.attempt_id, q.subject_id");
    $st->execute($ids);
    $map = [];
    foreach ($st->fetchAll() as $r) $map[(int)$r['attempt_id']][] = $r['name'];
    return $map;
}
function attempt_payload(array $a,bool $reveal,int $offset=0,int $limit=50,bool $full=false): array {
    $pdo=db();
    $total=(int)$a['total_count'];
    $chunked=!$full&&$total>100;
    // 紧凑状态串：每题 1 字符（.未答 a已答 m存疑 b已答+存疑），答题卡/计数不用下发全部题目
    $states='';$favStates='';$correctNow=0;$answeredNow=0;
    $st=$pdo->prepare("SELECT aq.selected,aq.marked,aq.is_correct,(f.question_id IS NOT NULL) fav FROM attempt_questions aq LEFT JOIN favorites f ON f.question_id=aq.question_id AND f.user_id=? WHERE aq.attempt_id=? ORDER BY aq.sort");
    $st->execute([(int)$a['user_id'],$a['id']]);
    foreach($st->fetchAll() as $r){
        $sel=json_decode($r['selected'],true);
        $done=!empty($sel);$marked=(bool)$r['marked'];if($done)$answeredNow++;
        $states.=$done&&$marked?'b':($done?'a':($marked?'m':'.'));
        $favStates.=!empty($r['fav'])?'f':'.';
        if($r['is_correct'])$correctNow++;
    }
    if($chunked){
        $st=$pdo->prepare("SELECT aq.*,(f.question_id IS NOT NULL) fav FROM attempt_questions aq LEFT JOIN favorites f ON f.question_id=aq.question_id AND f.user_id=? WHERE aq.attempt_id=? ORDER BY aq.sort LIMIT ? OFFSET ?");
        $st->bindValue(1,(int)$a['user_id'],PDO::PARAM_INT);$st->bindValue(2,(int)$a['id'],PDO::PARAM_INT);$st->bindValue(3,$limit,PDO::PARAM_INT);$st->bindValue(4,$offset,PDO::PARAM_INT);
        $st->execute();$rows=$st->fetchAll();
    }else{
        $st=$pdo->prepare("SELECT aq.*,(f.question_id IS NOT NULL) fav FROM attempt_questions aq LEFT JOIN favorites f ON f.question_id=aq.question_id AND f.user_id=? WHERE aq.attempt_id=? ORDER BY aq.sort");
        $st->execute([(int)$a['user_id'],$a['id']]);$rows=$st->fetchAll();$offset=0;
    }
    // $reveal 入参保留兼容旧调用，实际下发由 attempt_item 按场次类型/状态统一判定
    $withdrawn=attempt_withdrawn_ids(array_column($rows,'question_id'));
    $items=[];
    foreach($rows as $r){
        $snap=json_decode($r['snapshot'],true);
        $items[]=attempt_item($a,$r,$snap,isset($withdrawn[(int)$r['question_id']]));
    }
    // 科目归属：题目全属一科则为该科（错题/收藏单科组卷也算），跨科则全部科目
    $st=$pdo->prepare("SELECT q.subject_id,s.name FROM attempt_questions aq JOIN questions q ON q.id=aq.question_id LEFT JOIN subjects s ON s.id=q.subject_id WHERE aq.attempt_id=? GROUP BY q.subject_id");
    $st->execute([$a['id']]);$subs=$st->fetchAll();
    $subjectId=count($subs)===1?(int)$subs[0]['subject_id']:null;
    $subjectName=count($subs)===1?($subs[0]['name']??'全部科目'):'全部科目';
    $attemptCfg=json_decode($a['config'],true)?:[];
    $hidden=attempt_result_hidden($a);
    return ['id'=>(int)$a['id'],'kind'=>$a['kind'],'mode'=>$a['mode'],'status'=>$a['status'],
        'session_id'=>!empty($a['session_id'])?(int)$a['session_id']:null,
        'session_name'=>$attemptCfg['session_name']??null,'result_hidden'=>$hidden,
        'memorize'=>practice_attempt_memorize($a),'title'=>practice_config_title($attemptCfg,(string)$a['mode']),
        'subject_id'=>$subjectId,'subject_name'=>$subjectName,'answered_count'=>$answeredNow,
        'started_at'=>(int)$a['started_at'],'submitted_at'=>!empty($a['submitted_at'])?(int)$a['submitted_at']:null,'deadline_at'=>$a['deadline_at']?(int)$a['deadline_at']:null,
        'server_time'=>time(),'total_score'=>(float)$a['total_score'],'earned_score'=>$hidden?0.0:(float)$a['earned_score'],
        'correct_count'=>$hidden?0:(int)$a['correct_count'],'correct_now'=>$hidden?0:$correctNow,'total_count'=>$total,
        'chunked'=>$chunked,'offset'=>$offset,'states'=>$states,'fav_states'=>$favStates,
        'paper_name'=>(json_decode($a['config'],true)['paper_name']??null),
        'save_warning'=>!empty(json_decode($a['config'],true)['submit_save_warning']),
        'save_failed_question_ids'=>array_values(array_map('intval',(array)(json_decode($a['config'],true)['submit_failed_question_ids']??[]))),'questions'=>$items];
}
function get_aq(int $id,int $uid): ?array {
    $st=db()->prepare("SELECT aq.*, a.deadline_at, a.status attempt_status, a.kind attempt_kind FROM attempt_questions aq JOIN attempts a ON a.id=aq.attempt_id WHERE aq.id=? AND a.user_id=?");
    $st->execute([$id,$uid]);$r=$st->fetch();return $r?:null;
}
function finish_attempt(array $a): void {
    $pdo=db();
    // 状态复查 + 总分汇总 + 状态更新同一写事务，与练习答题串行化：
    // 不会出现报告 0 分、题目记录却已判对的交叉结果
    $ownTx=!$pdo->inTransaction();
    if($ownTx)$pdo->exec('BEGIN IMMEDIATE');
    try{
        $st=$pdo->prepare("SELECT status FROM attempts WHERE id=?");$st->execute([$a['id']]);$cur=$st->fetch();
        if(!$cur||$cur['status']!=='doing'){if($ownTx)$pdo->exec('COMMIT');return;}
        $st=$pdo->prepare("SELECT COUNT(*) total, COALESCE(SUM(is_correct),0) correct, COALESCE(SUM(score),0) earned FROM attempt_questions WHERE attempt_id=?");
        $st->execute([$a['id']]);$r=$st->fetch();
        $pdo->prepare("UPDATE attempts SET status='submitted',submitted_at=?,correct_count=?,earned_score=? WHERE id=? AND status='doing'")
            ->execute([time(),(int)$r['correct'],(float)$r['earned'],$a['id']]);
        if($ownTx)$pdo->exec('COMMIT');
    }catch(Throwable $e){if($ownTx){try{$pdo->exec('ROLLBACK');}catch(Throwable $ignored){}}throw $e;}
}
function submit_exam(array $a): void {
    $pdo=db();
    // 整卷判分 + 学习记录 + 交卷状态同一事务；事务内复查状态保证只结算一次
    $pdo->beginTransaction();
    try{
        $st=$pdo->prepare("SELECT * FROM attempts WHERE id=?");$st->execute([$a['id']]);$cur=$st->fetch();
        if(!$cur||$cur['kind']!=='exam'){$pdo->rollBack();return;}
        if($cur['status']==='submitted'){$pdo->commit();return;} // 幂等：重试不重复累计
        $a=$cur;
        // 按开考时快照的评分策略判分；旧考试无快照则回退当前设置
        $cfg=json_decode($a['config'],true)?:[];
        $strategy=$cfg['multi_strategy']??setting('multi_strategy','strict');
        $fixedScore=isset($cfg['multi_fixed_score'])?(float)$cfg['multi_fixed_score']:(float)setting('multi_fixed_score','1');
        $sess=attempt_session_row($a);
        $deferProgress=$sess&&($sess['result_mode']??'')==='after_end'
            &&($sess['status']??'')!=='closed'&&time()<(int)$sess['ends_at'];
        $st=$pdo->prepare("SELECT * FROM attempt_questions WHERE attempt_id=?");$st->execute([$a['id']]);
        foreach($st->fetchAll() as $r){
            $snap=json_decode($r['snapshot'],true);
            // 损坏题只影响本题：原快照和选择保留，按零分结算且不写作答时间/累计进度。
            // 已交卷场次在事务入口提前返回，不重算历史成绩（v1.9.67）。
            if (!attempt_snapshot_gradable($snap)) {
                $pdo->prepare("UPDATE attempt_questions SET is_correct=0,score=0,answered_at=NULL WHERE id=?")->execute([$r['id']]);
                continue;
            }
            $selected=json_decode($r['selected'],true)?:[];
            [$correct,$ratio]=grade($snap['answer'],$selected,$snap['type'],$strategy,$fixedScore);
            $score=$ratio*(float)$r['max_score'];
            // 固定得分策略：少选无错选给固定分（不超过满分）
            if($snap['type']==='multiple'&&!$correct&&$selected&&!array_diff($selected,$snap['answer'])
                &&$strategy==='fixed')
                $score=max(0.0,min((float)$r['max_score'],$fixedScore));
            // 未答题按零分结算但不写 answered_at，每日统计只计实际作答
            $pdo->prepare("UPDATE attempt_questions SET is_correct=?,score=?,answered_at=? WHERE id=?")
                ->execute([$correct,$score,$selected?time():null,$r['id']]);
            if($selected&&!$deferProgress)update_progress((int)$a['user_id'],(int)$r['question_id'],$correct);
        }
        if($deferProgress){
            $cfg['progress_pending']=true;
            $pdo->prepare("UPDATE attempts SET config=? WHERE id=?")
                ->execute([json_encode($cfg,JSON_UNESCAPED_UNICODE),$a['id']]);
        }
        finish_attempt($a);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** 统一练习配置（v1.9.13）：规范化、筛选、预览/开场/查重共用同一实现。
 *  同维度并集、跨维度交集；全部题目与其他来源互斥；结果按题去重。
 *  章节按科目限定：某科目未选章节 = 该科目全部章节。
 *  旧 mode 请求翻译成同一规范化结构，旧范围键算法保持不变（迁移回填兼容）。 */
function practice_attempt_memorize(array $a): bool {
    // 背题边界（v1.9.36）：只认练习场次，考试配置里混入 memorize/mode 一律无效
    if (($a['kind'] ?? '') !== 'practice') return false;
    $cfg = json_decode((string)($a['config'] ?? ''), true) ?: [];
    return ($a['mode'] ?? '') === 'memorize' || !empty($cfg['memorize']);
}
function practice_config_title(array $cfg, string $mode): ?string {
    if ($mode !== 'unified' && empty($cfg['unified'])) return null;
    $parts = [];
    $srcNames = ['wrong' => '错题', 'favorites' => '收藏', 'unseen' => '未做题'];
    $src = [];
    foreach ((array)($cfg['sources'] ?? []) as $s) if (isset($srcNames[$s])) $src[] = $srcNames[$s];
    if ($src) $parts[] = implode('、', $src);
    $sortNames = ['sequential' => '顺序练习', 'random' => '随机练习', 'smart' => '智能练习'];
    $parts[] = $sortNames[$cfg['sort'] ?? 'sequential'] ?? '顺序练习';
    if (!empty($cfg['memorize'])) $parts[] = '背题模式';
    return implode(' · ', $parts);
}
function practice_normalize_config(array $b, array $u): array {
    // 类型校验（v1.9.46）：已知字段 present 时类型不对抛 InvalidArgumentException，
    // 调用方统一回 400；未知字段忽略（shuffle_options/force_new 由调用方另行校验）
    $mode = ql_val_string($b['mode'] ?? 'sequential', 'sequential', true);
    $isUnified = $mode === 'unified'
        || isset($b['subject_ids']) || isset($b['chapters']) || isset($b['chapters_by_subject'])
        || isset($b['types']) || isset($b['type_counts']) || isset($b['sources']) || isset($b['sort']) || isset($b['memorize']);
    $rawLimit = ql_val_int($b['limit'] ?? null);
    $limit = $rawLimit <= 0 || $rawLimit >= 10000 ? 0 : $rawLimit;
    $qidsInput = array_values(array_unique(array_filter(ql_val_int_list($b['question_ids'] ?? null))));
    $qids = $qidsInput; sort($qids); $qids = array_slice($qids, 0, 10000);
    $requestId = preg_replace('/[^A-Za-z0-9_-]/', '', ql_val_string($b['request_id'] ?? '', '', true));
    $requestId = substr((string)$requestId, 0, 64);
    $cfg = ['unified' => $isUnified, 'legacy_mode' => $isUnified ? null : $mode,
        'subject_ids' => [], 'chapters' => [], 'types' => [], 'type_counts' => ['single'=>0,'multiple'=>0,'boolean'=>0], 'sources' => [],
        'sort' => 'sequential', 'memorize' => false, 'limit' => $limit,
        'question_ids' => $qids, 'question_ids_input' => array_slice($qidsInput, 0, 10000),
        'request_id' => $requestId, 'legacy_order' => false];
    if (!$isUnified) {
        $sid = ql_val_int($b['subject_id'] ?? null); $cid = ql_val_int($b['chapter_id'] ?? null);
        if ($sid) $cfg['subject_ids'] = [$sid];
        if ($cid) {
            // 旧请求只给章节时按章节所属科目限定，与旧的 chapter_id 等值筛选等价
            $owner = $sid;
            if (!$owner) {
                $st = db()->prepare("SELECT subject_id FROM chapters WHERE id=?");
                $st->execute([$cid]); $owner = (int)($st->fetchColumn() ?: 0);
            }
            if ($owner) { $cfg['chapters'] = [$owner => [$cid]]; if (!$sid) $cfg['subject_ids'] = [$owner]; }
        }
        $legacyType = ql_val_string($b['type'] ?? '', '', true);
        if ($mode === 'type' && in_array($legacyType, ['single','multiple','boolean'], true))
            $cfg['types'] = [$legacyType];
        if (in_array($mode, ['wrong','favorites','unseen'], true)) $cfg['sources'] = [$mode];
        if ($mode === 'random' || $mode === 'memorize') $cfg['sort'] = 'random';
        if ($mode === 'smart') $cfg['sort'] = 'smart';
        if ($mode === 'wrong') $cfg['sort'] = 'mastery';
        if ($mode === 'memorize') $cfg['memorize'] = true;
        $cfg['legacy_order'] = in_array($mode, ['sequential','chapter'], true);
        $cfg['resumable'] = in_array($mode, ['sequential','chapter','type','memorize','wrong','favorites'], true);
        $cfg['legacy_config'] = $b;
        return $cfg;
    }
    $subjects = array_values(array_unique(array_filter(ql_val_int_list($b['subject_ids'] ?? null))));
    sort($subjects);
    if (!$subjects && !$qids) throw new InvalidArgumentException('请选择科目');
    $cfg['subject_ids'] = $subjects;
    // 章节：chapters_by_subject / chapters 为 {科目id:[章节id]}，也接受扁平 chapter_ids
    $chapterMap = [];
    $rawMap = ql_val_int_list_map($b['chapters_by_subject'] ?? $b['chapters'] ?? null);
    foreach ($rawMap as $sid => $cids) {
        $cids = array_values(array_unique(array_filter($cids)));
        sort($cids);
        if ($cids) $chapterMap[$sid] = $cids;
    }
    $flat = array_values(array_unique(array_filter(ql_val_int_list($b['chapter_ids'] ?? null))));
    if ($flat) {
        $st = db()->prepare("SELECT id,subject_id FROM chapters WHERE id IN (" . implode(',', $flat) . ")");
        $st->execute(); $found = [];
        foreach ($st->fetchAll() as $r) { $found[(int)$r['id']] = (int)$r['subject_id']; }
        foreach ($flat as $cid) {
            if (!isset($found[$cid])) throw new InvalidArgumentException('章节不存在');
            $chapterMap[$found[$cid]][] = $cid;
        }
        foreach ($chapterMap as $sid => $cids) { $cids = array_values(array_unique($cids)); sort($cids); $chapterMap[$sid] = $cids; }
    }
    if ($chapterMap) {
        foreach ($chapterMap as $sid => $cids)
            if (!in_array($sid, $subjects, true)) throw new InvalidArgumentException('章节不属于所选科目');
        $allCids = array_merge(...array_values($chapterMap));
        $st = db()->prepare("SELECT id,subject_id FROM chapters WHERE id IN (" . implode(',', $allCids) . ")");
        $st->execute(); $owner = [];
        foreach ($st->fetchAll() as $r) $owner[(int)$r['id']] = (int)$r['subject_id'];
        foreach ($chapterMap as $sid => $cids) foreach ($cids as $cid)
            if (($owner[$cid] ?? 0) !== $sid) throw new InvalidArgumentException('章节不属于所选科目');
        ksort($chapterMap);
    }
    $cfg['chapters'] = $chapterMap;
    $types = ql_val_string_list($b['types'] ?? null);
    foreach ($types as $t) if (!in_array($t, ['single','multiple','boolean'], true))
        throw new InvalidArgumentException('题型不正确');
    $cfg['types'] = array_values(array_intersect(['single','multiple','boolean'], $types));
    if (count($cfg['types']) === 3) $cfg['types'] = [];
    // 按题型数量（v1.9.15）：0/空 = 该题型全部；未选题型的数量忽略归零，保证规范化唯一
    $rawCounts = ql_val_int_map($b['type_counts'] ?? null);
    foreach (array_keys($rawCounts) as $t) if (!in_array($t, ['single','multiple','boolean'], true))
        throw new InvalidArgumentException('题型不正确');
    $effectiveTypes = $cfg['types'] ?: ['single','multiple','boolean'];
    foreach (['single','multiple','boolean'] as $t) {
        $n = $rawCounts[$t] ?? 0;
        $cfg['type_counts'][$t] = in_array($t, $effectiveTypes, true) && $n > 0 ? min($n, 10000) : 0;
    }
    $sources = ql_val_string_list($b['sources'] ?? null);
    foreach ($sources as $s) if (!in_array($s, ['all','wrong','favorites','unseen'], true))
        throw new InvalidArgumentException('题目来源不正确');
    // 全部题目与其他来源互斥：含 all 或为空都归一为全部
    $cfg['sources'] = (!$sources || in_array('all', $sources, true)) ? []
        : array_values(array_intersect(['wrong','favorites','unseen'], $sources));
    $sort = ql_val_string($b['sort'] ?? 'sequential', 'sequential', true);
    if (!in_array($sort, ['sequential','random','smart'], true)) throw new InvalidArgumentException('排序方式不正确');
    $cfg['sort'] = $sort;
    $cfg['memorize'] = ql_val_bool($b['memorize'] ?? null);
    // 随机/智能每次新建；其余（含未做题+顺序）固定范围续做
    $cfg['resumable'] = !in_array($sort, ['random','smart'], true);
    return $cfg;
}
function practice_selection(array $u, array $cfg): array {
    // 预览计数、正式开场、查重共用的唯一筛选实现：权限过滤只在这里写一遍
    $where = ['q.status=1']; $args = [];
    if (($u['role'] ?? '') !== 'admin') $where[] = 's.is_shared=1';
    $subjects = $cfg['subject_ids'] ?? [];
    if ($subjects) {
        $groups = [];
        foreach ($subjects as $sid) {
            $cids = $cfg['chapters'][$sid] ?? [];
            if ($cids) {
                $groups[] = '(q.subject_id=? AND q.chapter_id IN (' . implode(',', array_fill(0, count($cids), '?')) . '))';
                $args[] = $sid; foreach ($cids as $cid) $args[] = $cid;
            } else { $groups[] = 'q.subject_id=?'; $args[] = $sid; }
        }
        $where[] = '(' . implode(' OR ', $groups) . ')';
    }
    if (!empty($cfg['types'])) {
        $where[] = 'q.type IN (' . implode(',', array_fill(0, count($cfg['types']), '?')) . ')';
        foreach ($cfg['types'] as $t) $args[] = $t;
    }
    if (!empty($cfg['sources'])) {
        $src = [];
        foreach ($cfg['sources'] as $s) {
            if ($s === 'wrong') $src[] = '(p.wrong_count>0 AND p.streak<3)';
            elseif ($s === 'unseen') $src[] = 'p.question_id IS NULL';
            elseif ($s === 'favorites') $src[] = 'EXISTS(SELECT 1 FROM favorites f WHERE f.question_id=q.id AND f.user_id=' . (int)$u['id'] . ')';
        }
        $where[] = '(' . implode(' OR ', $src) . ')';
    }
    if (!empty($cfg['question_ids']))
        $where[] = 'q.id IN (' . implode(',', array_map('intval', $cfg['question_ids'])) . ')';
    $join = 'LEFT JOIN question_progress p ON p.question_id=q.id AND p.user_id=' . (int)$u['id'];
    $order = match ($cfg['sort'] ?? 'sequential') {
        'random' => 'RANDOM()',
        'smart' => 'COALESCE(p.mastery,50) ASC, COALESCE(p.wrong_count,0) DESC, q.id ASC',
        'mastery' => 'p.mastery ASC, q.id ASC',
        default => !empty($cfg['question_ids']) ? 'q.id ASC'
            : (!empty($cfg['legacy_order']) && ($cfg['legacy_mode'] ?? '') === 'sequential'
                ? '(p.question_id IS NOT NULL) ASC, q.id ASC'
                : 'q.subject_id ASC, COALESCE(q.chapter_id,0) ASC, q.id ASC'),
    };
    $limit = ($cfg['limit'] ?? 0) > 0 ? (int)$cfg['limit'] : 10000;
    if (!empty($cfg['question_ids'])) $limit = max($limit, count($cfg['question_ids']));
    $from = "FROM questions q JOIN subjects s ON s.id=q.subject_id $join WHERE " . implode(' AND ', $where);
    return [$from, $args, $order, $limit];
}
function practice_count_questions(array $u, array $cfg): int {
    [$from, $args] = practice_selection($u, $cfg);
    $st = db()->prepare("SELECT COUNT(DISTINCT q.id) $from");
    $st->execute($args);
    return (int)$st->fetchColumn();
}
function practice_source_counts(array $u, array $cfg): array {
    // 各来源数量（v1.9.14 配置面板标注用）：其余维度（科目/章节/题型/权限）保持当前配置，
    // 只把来源维度换成单项，仍走 practice_selection 唯一筛选实现，不另写一套条件
    $counts = [];
    foreach (['all' => [], 'wrong' => ['wrong'], 'favorites' => ['favorites'], 'unseen' => ['unseen']] as $key => $src) {
        $one = $cfg; $one['sources'] = $src;
        $counts[$key] = practice_count_questions($u, $one);
    }
    return $counts;
}
function practice_chapter_counts(array $u, array $cfg): array {
    // 各章节题数（v1.9.18 配置面板标注用）：科目/来源/题型/权限保持当前配置，
    // 只去掉章节选择本身（勾选章节后数字不跳变），仍走 practice_selection 唯一筛选实现；
    // 无题章节不出现在结果里，前端按 0 显示并置灰
    $one = $cfg; $one['chapters'] = [];
    [$from, $args] = practice_selection($u, $one);
    $st = db()->prepare("SELECT q.chapter_id AS cid, COUNT(DISTINCT q.id) AS n $from AND q.chapter_id IS NOT NULL GROUP BY q.chapter_id");
    $st->execute($args);
    $counts = [];
    foreach ($st->fetchAll() as $r) $counts[(int)$r['cid']] = (int)$r['n'];
    return $counts;
}
function practice_has_type_counts(array $cfg): bool {
    foreach ((array)($cfg['type_counts'] ?? []) as $n) if ((int)$n > 0) return true;
    return false;
}
function practice_practice_count(array $u, array $cfg): int {
    // 本次实际题数：与开场同一筛选实现；按题型限量时逐题型取 min(设定, 可用)
    if (!empty($cfg['question_ids'])) return practice_count_questions($u, $cfg);
    if (!practice_has_type_counts($cfg)) {
        $total = practice_count_questions($u, $cfg);
        return ($cfg['limit'] ?? 0) > 0 ? min((int)$cfg['limit'], $total) : min(10000, $total);
    }
    $sum = 0;
    foreach ($cfg['types'] ?: ['single','multiple','boolean'] as $t) {
        $one = $cfg; $one['types'] = [$t];
        $avail = practice_count_questions($u, $one);
        $want = (int)($cfg['type_counts'][$t] ?? 0);
        $sum += $want > 0 ? min($want, $avail) : $avail;
    }
    return min(10000, $sum);
}
function practice_select_questions(array $u, array $cfg): array {
    if (!practice_has_type_counts($cfg) || !empty($cfg['question_ids'])) {
        [$from, $args, $order, $limit] = practice_selection($u, $cfg);
        $st = db()->prepare("SELECT DISTINCT q.* $from ORDER BY $order LIMIT $limit");
        $st->execute($args);
        return $st->fetchAll();
    }
    // 按题型分别取题再合并：每题型走同一 practice_selection，只换题型维度与限量
    $rows = [];
    foreach ($cfg['types'] ?: ['single','multiple','boolean'] as $t) {
        $one = $cfg; $one['types'] = [$t];
        $want = (int)($cfg['type_counts'][$t] ?? 0);
        $one['limit'] = $want > 0 ? $want : 0;
        [$from, $args, $order, $limit] = practice_selection($u, $one);
        $st = db()->prepare("SELECT DISTINCT q.*, COALESCE(p.mastery,50) AS _mastery, COALESCE(p.wrong_count,0) AS _wrong $from ORDER BY $order LIMIT $limit");
        $st->execute($args);
        $rows = array_merge($rows, $st->fetchAll());
    }
    // 合并后整体排序：顺序按科目/章节分组，随机整体打乱，智能按掌握度
    $sort = $cfg['sort'] ?? 'sequential';
    if ($sort === 'random') shuffle($rows);
    elseif ($sort === 'smart' || $sort === 'mastery')
        usort($rows, fn($a, $b) => [(float)$a['_mastery'], -(int)$a['_wrong'], (int)$a['id']]
            <=> [(float)$b['_mastery'], -(int)$b['_wrong'], (int)$b['id']]);
    else usort($rows, fn($a, $b) => [(int)$a['subject_id'], (int)($a['chapter_id'] ?? 0), (int)$a['id']]
        <=> [(int)$b['subject_id'], (int)($b['chapter_id'] ?? 0), (int)$b['id']]);
    $rows = array_slice($rows, 0, 10000);
    foreach ($rows as &$r) unset($r['_mastery'], $r['_wrong']);
    return $rows;
}
function practice_scope_keys(array $cfg): array {
    // 返回 [新键, 旧键候选[]]：新配置先查新键，再按等价旧配置推导旧键兼容旧场次
    if (empty($cfg['resumable'])) return [null, []];
    if (!empty($cfg['question_ids'])) {
        $new = 'ids:' . hash('sha256', implode(',', $cfg['question_ids']));
        $old = [];
        $input = $cfg['question_ids_input'] ?? $cfg['question_ids'];
        if ($input !== $cfg['question_ids']) $old[] = 'ids:' . hash('sha256', implode(',', $input));
        return [$new, $old];
    }
    $stored = practice_stored_config($cfg);
    $new = practice_scope_key('unified', $stored);
    $old = [];
    $subjects = $cfg['subject_ids'] ?? [];
    $sub = count($subjects) === 1 ? $subjects[0] : (count($subjects) === 0 ? 0 : null);
    if ($sub !== null && !practice_has_type_counts($cfg)) {
        $chapIds = [];
        foreach (($cfg['chapters'] ?? []) as $cids) $chapIds = array_merge($chapIds, $cids);
        $chap = count($chapIds) === 1 ? $chapIds[0] : (count($chapIds) === 0 ? 0 : null);
        $types = $cfg['types'] ?? []; $sources = $cfg['sources'] ?? [];
        $limit = (int)($cfg['limit'] ?? 0);
        if ($chap !== null && !$types && !$sources && empty($cfg['memorize']) && ($cfg['sort'] ?? '') === 'sequential') {
            $old[] = implode(':', ['sequential', $sub, $chap, '', $limit]);
            $old[] = implode(':', ['chapter', $sub, $chap, '', $limit]);
        }
        if ($chap !== null && count($types) === 1 && !$sources && empty($cfg['memorize']))
            $old[] = implode(':', ['type', $sub, $chap, $types[0], $limit]);
        if ($chap !== null && !$types && count($sources) === 1 && in_array($sources[0], ['wrong','favorites'], true) && empty($cfg['memorize']))
            $old[] = implode(':', [$sources[0], $sub, $chap, '', $limit]);
        if ($chap !== null && !$types && !$sources && !empty($cfg['memorize']) && ($cfg['sort'] ?? '') === 'random')
            $old[] = implode(':', ['memorize', $sub, $chap, '', $limit]);
    }
    if (!empty($cfg['legacy_mode']) && isset($cfg['legacy_config'])) {
        $legacyKey = practice_scope_key($cfg['legacy_mode'], $cfg['legacy_config']);
        if ($legacyKey) array_unshift($old, $legacyKey);
        // 旧请求也可能命中统一配置建的场次：新键已在首位
        if (($cfg['sort'] ?? '') === 'mastery') $new = null; // 旧错题排序与统一顺序语义不同，不跨查
    }
    return [$new, array_values(array_unique(array_filter($old)))];
}
function practice_stored_config(array $cfg): array {
    // 落库 config：只存规范化统一配置（+ request_id 防重复提交），不存内部字段
    return ['unified' => true, 'subject_ids' => $cfg['subject_ids'] ?? [],
        'chapters' => $cfg['chapters'] ?? [], 'types' => $cfg['types'] ?? [],
        'type_counts' => $cfg['type_counts'] ?? ['single'=>0,'multiple'=>0,'boolean'=>0],
        'sources' => $cfg['sources'] ?? [], 'sort' => $cfg['sort'] ?? 'sequential',
        'memorize' => !empty($cfg['memorize']), 'limit' => (int)($cfg['limit'] ?? 0),
        'question_ids' => $cfg['question_ids'] ?? [], 'request_id' => $cfg['request_id'] ?? ''];
}
function find_practice_by_keys(int $uid, array $keys): ?array {
    foreach ($keys as $key) {
        if (!$key) continue;
        $st = db()->prepare("SELECT * FROM attempts WHERE user_id=? AND kind='practice' AND status='doing' AND scope_key=? ORDER BY id DESC LIMIT 1");
        $st->execute([$uid, $key]); $a = $st->fetch();
        if ($a) return $a;
    }
    return null;
}
function find_practice_by_request_id(int $uid, string $requestId): ?array {
    if ($requestId === '') return null;
    $st = db()->prepare("SELECT * FROM attempts WHERE user_id=? AND kind='practice' AND json_extract(config,'\$.request_id')=? ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, $requestId]); $a = $st->fetch();
    return $a ?: null;
}
function finish_resumable_practice(int $uid, array $cfg): void {
    [$new, $old] = practice_scope_keys($cfg);
    foreach (array_merge([$new], $old) as $key) {
        if (!$key) continue;
        $st = db()->prepare("SELECT * FROM attempts WHERE user_id=? AND kind='practice' AND status='doing' AND scope_key=?");
        $st->execute([$uid, $key]);
        foreach ($st->fetchAll() as $a) finish_attempt($a);
    }
}
