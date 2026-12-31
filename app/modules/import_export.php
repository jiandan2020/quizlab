<?php
declare(strict_types=1);
/** 导入导出：题库导入预览/模板下载/提交/文件导入/导出（v1.9.29 起文本粘贴导入已去除，
 *  只保留题库内增加试题与 Excel 导入）。
 *  返回 true 表示本模块已处理（正常路径均以 json_out 结束），
 *  false 表示 action 不属于本模块，交下一个模块。 */
function ql_module_import_export(PDO $pdo, array $b, string $action): bool {
switch ($action) {

case 'import_bank_preview': {
    // 题库列表页「导入题库」：上传 .xlsx，按科目列汇总将新建/合并的题库，先预览不落库
    require_admin();
    $upFile=ql_uploaded_file('file');
    if ($upFile===null || $upFile['error']!==UPLOAD_ERR_OK)
        json_out(['error'=>$upFile!==null && in_array($upFile['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)
            ? '文件超过服务器上传上限（php.ini upload_max_filesize），请调大后再传' : '请选择要上传的 .xlsx 文件'],400);
    if ($upFile['size'] > 20*1024*1024) json_out(['error'=>'文件超过 20MB 上限，请分批导入'],400);
    $ext=strtolower(pathinfo($upFile['name'],PATHINFO_EXTENSION));
    if ($ext!=='xlsx') json_out(['error'=>'导入题库只支持 .xlsx 文件'],400);
    try { $rows=xlsx_rows((string)file_get_contents($upFile['tmp_name'])); }
    catch (Throwable $e) { json_out(['error'=>$e->getMessage()],400); }
    [$qs,$errors]=rows_to_questions($rows);
    if($qs){
        $missing=count(array_filter($qs,fn($q)=>trim((string)($q['subject_name']??''))===''));
        if($missing) json_out(['error'=>"导入题库时每题都必须填科目列，有 $missing 题没填科目"],400);
    }
    mark_import_duplicates($pdo,0,null,$qs);
    // 按科目汇总：题数/章节数/重复数/同名题库是否已存在（已存在时前端须确认合并）
    $banks=[]; $existStmt=$pdo->prepare("SELECT s.id,(SELECT COUNT(*) FROM questions q WHERE q.subject_id=s.id) qcount FROM subjects s WHERE s.name=?");
    foreach($qs as $q){
        $name=trim((string)$q['subject_name']);
        if(!isset($banks[$name])){
            $existStmt->execute([$name]); $ex=$existStmt->fetch();
            $banks[$name]=['subject_name'=>$name,'count'=>0,'chapters'=>[],'duplicates'=>0,
                'exists'=>(bool)$ex,'existing_id'=>$ex?(int)$ex['id']:null,
                'existing_qcount'=>$ex?(int)$ex['qcount']:0];
        }
        $banks[$name]['count']++;
        $ch=trim((string)($q['chapter_name']??''));
        if($ch!=='')$banks[$name]['chapters'][$ch]=true;
        if(!empty($q['duplicate']))$banks[$name]['duplicates']++;
    }
    $bankList=[];
    foreach($banks as $bk){ $bk['chapter_count']=count($bk['chapters']); unset($bk['chapters']); $bankList[]=$bk; }
    json_out(['questions'=>$qs,'errors'=>$errors,'total'=>count($qs),'banks'=>$bankList,
        'targets'=>import_targets($pdo,0,null,$qs),
        'duplicates'=>count(array_filter($qs,fn($q)=>$q['duplicate'])),
        'diff_duplicates'=>count(array_filter($qs,fn($q)=>!empty($q['data_diff'])))]);
}

case 'import_template': {
    // 题库模板下载：「题库」表只留表头（示例不在此表，避免原样上传误导入示例题），
    // 逐字段说明与正确/错误示例放在第二张「填写说明」表，导入解析只读第一张表、自动忽略说明表
    require_admin();
    $guide=[
        ['填写说明（本表不会被导入，导入只读第一个「题库」表）'],
        ['用法：在「题库」表从第 2 行起一行一题填写，表头行不要改名、不要删除。填好后在题库列表页「新建题库」下拉里选「导入题库」上传；也可以进某个题库用「导入试题」。空行会被忽略。'],
        [''],
        ['字段','是否必填','填写说明','正确示例','错误示例（后果）'],
        ['科目','导入题库时必填','题库名称。「导入题库」时每题都必须填：同名科目归入同一个题库；与已有题库同名时预览会标明「合并到已有题库」，须确认合并才会导入，不会静默并入；一个文件里填多个不同科目名，会分别新建多个题库。名称前后空格会被忽略，同一科目请保持写法完全一致（多一个空格或全半角不同会被当成两个题库）。在题库内「导入试题」且已选目标题库时可留空（归入所选的题库）；填了科目名则按科目名归入对应题库。','马克思主义基本原理','留空（导入题库时整批被拒，提示有几题没填科目）；同一科目一会儿写「马原」一会儿写「马克思主义基本原理」（拆成两个题库）'],
        ['章节','可空','章节名称，留空表示无章节。填了不存在的章节名会自动在该科目下新建章节；同科目下同名章节归为同一章节，不同科目下同名章节互不影响。想按教材顺序排章节，名称里带序号即可，如「第一章 …」「1.1 …」，列表会按序号自然排序。','第一章 世界的物质性','把章节名写进题干、章节列留空（试题无章节，之后无法按章节筛选练习）'],
        ['题型','必填（建议）','只能填：单选、多选、判断（也认单选题/多选题/判断题）。留空时系统会按答案猜题型（答案是对/错类且选项少于 2 个猜判断，答案多个字母猜多选，其余猜单选），容易猜错，请每题都填。','单选','填「选择题」「填空」「简答」（不认，会按答案猜题型，可能猜错）；判断题填「单选」（答案「正确」不在选项字母里，该行报错跳过）'],
        ['题干','必填','试题正文，一行一题，不要在题干里另起一行写选项。同一科目下题干完全相同的题会被判为重复题，预览时可选择跳过/更新已有/仍然导入。','下列哪一项是唯物主义的观点？','留空（该行报错跳过）；两道不同的题题干写得一模一样（第二道被判重复）'],
        ['选项A～选项D','单选/多选必填','单选、多选每题至少填 2 个选项，从选项A起连续填，不要跳空（选项B空着、选项C有内容时，C 仍是 C，答案要按 C 填，容易填错）。选项里只写选项内容，不要带「A.」「A、」前缀。判断题选项列全部留空，系统自动生成「正确/错误」两个选项，填了也会被忽略。选项超过 4 个时，在「答案」列左边插入新列，表头依次写选项E、选项F…最多到选项Z（26 个选项）。','选项A填「物质决定意识」，选项B填「意识决定物质」；5 个选项时新增一列「选项E」','只填 1 个选项（该行报错跳过）；选项写成「A. 物质决定意识」（刷题时显示成 A. A. …）；判断题在选项A填「正确」、选项B填「错误」（被忽略，答案仍须填「正确/错误」，填 A/B 会报错）'],
        ['答案','必填','单选：填 1 个选项字母，如 A。多选：正确选项字母连写，如 ACD（至少 2 个，顺序不限）。判断：填 正确 / 错误（也认 对 / 错 / true / false / T / F）。字母大小写不限。答案字母必须对应已填的选项。','单选填 B；多选填 ACD；判断填 正确','单选填 AC（报错：单选题只能有 1 个答案）；多选只填 A（报错：多选题至少 2 个正确选项）；只有选项A～D却填 E（报错：答案 E 不在选项中）；判断填 A（报错）；答案填选项内容原文而不是字母'],
        ['解析','可空','答案解析，刷题答错/查看解析时显示。留空不影响导入。','意识是物质世界长期发展的产物，故物质决定意识。','把解析写进题干（试题正文变长、判重复时对不上）'],
        ['难度','可空','填 1～5 的整数，1 最简单、5 最难。留空默认 2。超出 1～5 会被自动截到边界（填 9 按 5，填 0 按 1），不要填文字或小数。','3','填「中等」「难」（不是数字，按 1 处理）；填 3.5（按 3 处理）'],
        [''],
        ['完整示例（照此格式填到「题库」表，本表示例不会被导入）'],
        ['科目','章节','题型','题干','选项A','选项B','选项C','选项D','选项E','答案','解析','难度'],
        ['马克思主义基本原理','第一章 世界的物质性','单选','下列哪一项是唯物主义的观点？','物质决定意识','意识决定物质','世界不可知','上帝创造世界','','A','唯物主义认为物质第一性、意识第二性。','2'],
        ['马克思主义基本原理','第一章 世界的物质性','多选','下列属于物质范畴的有？','桌子','意识','电磁场','规律','梦境','ACD','意识和梦境是精神现象，不属于物质。','3'],
        ['马克思主义基本原理','','判断','实践是检验真理的唯一标准。','','','','','','正确','这是马克思主义认识论的基本观点。','1'],
        ['毛泽东思想和中国特色社会主义理论体系概论','第一章 毛泽东思想','单选','毛泽东思想活的灵魂不包括下列哪一项？','实事求是','群众路线','独立自主','阶级斗争','','D','活的灵魂是实事求是、群众路线、独立自主。','2'],
        [''],
        ['常见错误对照'],
        ['错误写法','后果'],
        ['表头改名或删列（如把「题干」改成「题目内容」）','找不到题干/答案列，整批导入失败'],
        ['示例行原样留在「题库」表里一起上传','示例题会被当成正式题导入（本模板示例只在本说明表，不会误导入）'],
        ['多选题答案用顿号分隔写「A、C、D」','能识别，但建议连写 ACD，避免看错'],
        ['同一科目下两道题题干完全相同','第二道被判重复，按预览里选的重复处理方式跳过/更新/仍然导入'],
        ['科目名带前后空格或同名写法不一致','空格会被忽略；写法不一致会被拆成多个题库'],
    ];
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="quizlab-bank-template.xlsx"');
    echo xlsx_build([export_header(4)],
        [['name'=>'填写说明','rows'=>$guide,'widths'=>[22,16,72,44,52],'wrap'=>true]]);
    exit;
}

case 'import_commit': {
    require_admin();
    $sid=ql_in_int($b,'subject_id'); $cid=ql_in_int($b,'chapter_id') ?: null;
    $items=$b['questions']??[];
    if(!is_array($items)||!array_is_list($items)) json_out(['error'=>'请求参数类型不正确'],400);
    // 嵌套结构先全校验再落库（v1.9.46）：每题须对象，科目/章节名只认 string
    foreach($items as $it){
        if(!is_array($it)||array_is_list($it)) json_out(['error'=>'请求参数类型不正确'],400);
        ql_in_string($it,'subject_name','',true); ql_in_string($it,'chapter_name','',true);
        // 题内嵌套字段类型错误整批 400 且不落库；语义错误（答案越界等）仍逐题收集
        [, $typeErr]=validate_question($it+['subject_id'=>1,'chapter_id'=>null]);
        if($typeErr==='请求参数类型不正确') json_out(['error'=>'请求参数类型不正确'],400);
    }
    // 跨科目导入：选全部科目（subject_id=0）时表格每题自带科目名即可；目标科目/章节归属先全校验再落库
    if($sid){ if($ownErr=validate_subject_chapter($pdo,$sid,$cid)) json_out(['error'=>$ownErr],400); }
    elseif($cid) json_out(['error'=>'选全部科目时不能指定章节，章节请写在表格章节列'],400);
    if(!$items) json_out(['error'=>'暂无可导入试题'],400);
    if(!$sid){
        $missing=0; foreach($items as $it) if(trim(ql_in_string($it,'subject_name'))==='') $missing++;
        if($missing) json_out(['error'=>"选全部科目导入时每题都必须填科目列，有 $missing 题没填科目；或先选一个目标科目"],400);
    }
    // 题库导入（bank_import）：同名题库已存在时必须在 merge_subjects 里显式确认合并，
    // 不静默并入已有题库（题库内导入试题走原路径，不受此限）
    if(ql_in_bool($b,'bank_import')){
        $mergeNames=array_map('trim',ql_in_string_list($b,'merge_subjects'));
        $names=[]; foreach($items as $it){ $n=trim(ql_in_string($it,'subject_name')); if($n!=='')$names[$n]=true; }
        $unconfirmed=[];
        $chk=$pdo->prepare("SELECT id FROM subjects WHERE name=?");
        foreach(array_keys($names) as $n){ $chk->execute([$n]); if($chk->fetch() && !in_array($n,$mergeNames,true)) $unconfirmed[]=$n; }
        if($unconfirmed) json_out(['error'=>'以下题库已存在，确认合并导入后再提交：'.implode('、',$unconfirmed),'merge_required'=>$unconfirmed],409);
    }
    // 重复处理：skip 跳过 / update 更新已有 / force 仍然导入为新题（兼容旧 skip_duplicates）
    $dupModeIn=ql_in_string($b,'duplicate_mode','',true);
    $skipDupIn=array_key_exists('skip_duplicates',$b)&&$b['skip_duplicates']!==null
        ? ql_in_bool($b,'skip_duplicates') : null;
    $mode=in_array($dupModeIn, ['skip','update','force'], true) ? $dupModeIn
        : (($skipDupIn!==null && !$skipDupIn) ? 'force' : 'skip');
    $existingBySubject=[];
    $loadExisting=function($subjectId)use($pdo,&$existingBySubject){
        if(!isset($existingBySubject[$subjectId])){
            $map=[];$st=$pdo->prepare("SELECT id,content FROM questions WHERE subject_id=?");$st->execute([$subjectId]);
            foreach($st->fetchAll() as $r)$map[$r['content']]=(int)$r['id'];
            $existingBySubject[$subjectId]=$map;
        }
        return $existingBySubject[$subjectId];
    };
    $now=time();$added=0;$updated=0;$skipped=0;$errors=[];
    $ins=$pdo->prepare("INSERT INTO questions(subject_id,chapter_id,type,content,options,answer,explanation,difficulty,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)");
    $findSubject=function($name)use($pdo,$now){
        $st=$pdo->prepare("SELECT id FROM subjects WHERE name=?");$st->execute([$name]);$r=$st->fetch();
        if($r)return (int)$r['id'];
        $pdo->prepare("INSERT INTO subjects(name,created_at) VALUES(?,?)")->execute([$name,$now]);
        return (int)$pdo->lastInsertId();
    };
    $findChapter=function($sid2,$name)use($pdo,$now){
        $st=$pdo->prepare("SELECT id FROM chapters WHERE subject_id=? AND name=?");$st->execute([$sid2,$name]);$r=$st->fetch();
        if($r)return (int)$r['id'];
        $pdo->prepare("INSERT INTO chapters(subject_id,name,created_at) VALUES(?,?,?)")->execute([$sid2,$name,$now]);
        return (int)$pdo->lastInsertId();
    };
    $pdo->beginTransaction();
    foreach ($items as $i=>$item){
        $itemSubject=trim(ql_in_string($item,'subject_name'));
        $itemChapter=trim(ql_in_string($item,'chapter_name'));
        $qSid=$itemSubject!==''?$findSubject($itemSubject):$sid;
        $qCid=$itemChapter!==''?$findChapter($qSid,$itemChapter):($qSid===$sid?$cid:null);
        // 批量导入与题目编辑同一套归属校验：解析出的科目/章节必须真实对应
        if($ownErr=validate_subject_chapter($pdo,$qSid,$qCid)){$errors[]='第 '.($i+1).' 题：'.$ownErr;continue;}
        [$q,$err]=validate_question($item+['subject_id'=>$qSid,'chapter_id'=>$qCid]);
        if($err){$errors[]='第 '.($i+1).' 题：'.$err;continue;}
        $existing=$loadExisting($qSid);
        $existingId=$existing[$q['content']]??null;
        if($existingId && $mode==='skip'){$skipped++;continue;}
        if($existingId && $mode==='update'){
            $pdo->prepare("UPDATE questions SET chapter_id=?,type=?,options=?,answer=?,explanation=?,difficulty=?,updated_at=? WHERE id=?")
                ->execute([$qCid,$q['type'],json_encode($q['options'],JSON_UNESCAPED_UNICODE),json_encode($q['answer']),$q['explanation'],$q['difficulty'],$now,$existingId]);
            $updated++;continue;
        }
        $ins->execute([$qSid,$qCid,$q['type'],$q['content'],json_encode($q['options'],JSON_UNESCAPED_UNICODE),json_encode($q['answer']),$q['explanation'],$q['difficulty'],$now,$now]);
        $existingBySubject[$qSid][$q['content']]=(int)$pdo->lastInsertId();$added++;
    }
    $pdo->commit();
    json_out(['added'=>$added,'updated'=>$updated,'skipped'=>$skipped,'errors'=>$errors,'duplicate_mode'=>$mode]);
}

case 'import_file': {
    require_admin();
    $upFile=ql_uploaded_file('file');
    if ($upFile===null || $upFile['error']!==UPLOAD_ERR_OK)
        json_out(['error'=>$upFile!==null && in_array($upFile['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)
            ? '文件超过服务器上传上限（php.ini upload_max_filesize），请调大后再传' : '请选择要上传的 .xlsx 或 .csv 文件'],400);
    if ($upFile['size'] > 20*1024*1024) json_out(['error'=>'文件超过 20MB 上限，请分批导入'],400);
    $name=$upFile['name']; $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
    $data=file_get_contents($upFile['tmp_name']);
    try {
        if ($ext==='xlsx') $rows=xlsx_rows($data);
        elseif ($ext==='csv') $rows=csv_rows($data);
        else json_out(['error'=>'只支持 .xlsx 和 .csv'],400);
    } catch (Throwable $e) { json_out(['error'=>$e->getMessage()],400); }
    [$qs,$errors]=rows_to_questions($rows);
    $sid=ql_in_int($_POST,'subject_id'); $cid=ql_in_int($_POST,'chapter_id') ?: null;
    if($sid){ if($ownErr=validate_subject_chapter($pdo,$sid,$cid)) json_out(['error'=>$ownErr],400); }
    elseif($cid) json_out(['error'=>'选全部科目时不能指定章节，章节请写在表格章节列'],400);
    elseif($qs && array_filter($qs,fn($q)=>trim((string)($q['subject_name']??''))===''))
        json_out(['error'=>'选全部科目导入时，每题都必须填科目列；或先选一个目标科目'],400);
    mark_import_duplicates($pdo,$sid,$cid,$qs);
    json_out(['questions'=>$qs,'errors'=>$errors,'total'=>count($qs),'targets'=>import_targets($pdo,$sid,$cid,$qs),
        'duplicates'=>count(array_filter($qs,fn($q)=>$q['duplicate'])),
        'diff_duplicates'=>count(array_filter($qs,fn($q)=>!empty($q['data_diff'])))]);
}

case 'export': {
    require_admin();
    $format=ql_in_string($_GET,'format','xlsx');
    $where=[];$args=[];
    $expSid=ql_in_int($_GET,'subject_id');
    if($expSid){$where[]='q.subject_id=?';$args[]=$expSid;}
    $expIds=ql_in_csv_ints($_GET,'ids');
    if($expIds){
        $ids=array_values(array_unique(array_filter($expIds)));
        if(!$ids)json_out(['error'=>'暂无可导出试题'],400);
        if(count($ids)>1000)json_out(['error'=>'一次最多导出选中 1000 题'],400);
        $where[]='q.id IN ('.implode(',',array_fill(0,count($ids),'?')).')'; $args=array_merge($args,$ids);
    }
    $sql="SELECT q.*, s.name subject_name, c.name chapter_name FROM questions q JOIN subjects s ON s.id=q.subject_id LEFT JOIN chapters c ON c.id=q.chapter_id "
        .($where?'WHERE '.implode(' AND ',$where):'')." ORDER BY q.subject_id,q.chapter_id,q.id";
    $st=$pdo->prepare($sql);$st->execute($args);
    $all=$st->fetchAll();$maxOpt=4;
    // 旧数据选项超过 26 个无法用 A-Z 分列：明确报错并列出题目，不静默丢选项
    $tooMany=[];
    foreach($all as $r){$o=json_decode($r['options'],true);if(is_array($o)&&count($o)>26)$tooMany[]=(int)$r['id'];}
    if($tooMany)json_out(['error'=>'以下试题选项超过 26 个，无法导出为 A-Z 分列，请先删减选项：试题 ID '.implode('、',array_slice($tooMany,0,20))],400);
    // 旧数据选项 ID 大小写冲突/答案对不上：明确报错，不静默导出可能改答案的文件
    $conflicts=[];
    foreach($all as $r){$qq=$r;$qq['options']=json_decode($r['options'],true);$qq['answer']=json_decode($r['answer'],true);
        if(export_option_conflict($qq))$conflicts[]=(int)$r['id'];}
    if($conflicts)json_out(['error'=>'以下试题选项编号存在大小写冲突或答案对不上选项，无法安全导出，请先修正：试题 ID '.implode('、',array_slice($conflicts,0,20))],400);
    foreach($all as &$r){$r['options']=json_decode($r['options'],true);$r['answer']=json_decode($r['answer'],true);$maxOpt=max($maxOpt,question_opt_cols($r));}
    unset($r);
    $rows=[export_header($maxOpt)];
    foreach($all as $r)$rows[]=question_to_row($r,$maxOpt);
    $fname='quizlab-questions-'.date('Ymd-His');
    if($format==='csv'){
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$fname.'.csv"');
        echo csv_build($rows);
    } else {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$fname.'.xlsx"');
        echo xlsx_build($rows);
    }
    exit;
}

default: return false;
}
}

/** 导入预览实际目标汇总：按提交时同一套解析（表格科目列优先，缺省用所选科目/章节），
 *  并给每题标注 target_subject_name/target_chapter_name，前端确认弹窗以此为准 */
function import_targets(PDO $pdo,int $sid,?int $cid,array &$qs): array {
    $nameOf=function(string $tbl,int $id)use($pdo){
        if(!$id)return ''; $st=$pdo->prepare("SELECT name FROM $tbl WHERE id=?");$st->execute([$id]);
        return (string)($st->fetchColumn()?:'');
    };
    $defaultSubject=$nameOf('subjects',$sid); $defaultChapter=$cid?$nameOf('chapters',$cid):'';
    $idByName=[]; $targets=[];
    foreach($qs as &$q){
        $subjectName=trim((string)($q['subject_name']??''));
        $resolvedId=$sid;
        if($subjectName!==''){
            if(!array_key_exists($subjectName,$idByName)){
                $st=$pdo->prepare("SELECT id FROM subjects WHERE name=?");$st->execute([$subjectName]);
                $idByName[$subjectName]=(int)($st->fetchColumn()?:0);
            }
            $resolvedId=$idByName[$subjectName];
        } else $subjectName=$defaultSubject;
        $chapterName=trim((string)($q['chapter_name']??''));
        if($chapterName===''&&$resolvedId===$sid&&$sid)$chapterName=$defaultChapter;
        $q['target_subject_name']=$subjectName; $q['target_chapter_name']=$chapterName;
        $key=$subjectName.'|'.$chapterName;
        if(!isset($targets[$key]))$targets[$key]=['subject_name'=>$subjectName,'chapter_name'=>$chapterName,'count'=>0];
        $targets[$key]['count']++;
    }
    unset($q);
    return array_values($targets);
}
