<?php
declare(strict_types=1);
/** 题目校验与科目/章节归属校验（原 app/lib.php 拆分）。由 app/lib.php 统一加载，勿单独 require 顺序依赖。 */

/** 校验并规范化一道题，返回 [规范化数组|null, 错误信息] */
function validate_question(array $q): array {
    // 嵌套类型校验（v1.9.46）：字段类型不对返回错误信息（导入逐题收集、
    // 直接保存回 400），不强转数组成 "Array" 落库、不抛 TypeError 变 500。
    // 判断题答案布尔为既有兼容保留；其余文本只认 string、编号只认整数形态
    try {
        $type = ql_val_string($q['type'] ?? '', '', true);
        $content = trim(ql_val_string($q['content'] ?? '', '', true));
        $explanation = trim(ql_val_string($q['explanation'] ?? null));
        $diff = max(1, min(5, ql_val_int($q['difficulty'] ?? null, 2)));
        $subjectId = ql_val_int($q['subject_id'] ?? null);
        $chapterId = ql_val_int($q['chapter_id'] ?? null) ?: null;
    } catch (InvalidArgumentException $e) { return [null, '请求参数类型不正确']; }
    if (!in_array($type, ['single','multiple','boolean'], true)) return [null,'题型必须是 single/multiple/boolean'];
    if ($content==='') return [null,'题干不能为空'];
    $options = $q['options'] ?? [];
    if (!is_array($options) || !array_is_list($options)) return [null,'请求参数类型不正确'];
    // 选项 id 只认单个字母 A-Z（小写归一为大写）：导出按 A-Z 分列，
    // AA/1/中文等编号导出时会静默丢失，故保存/导入时直接拒绝（判断题 true/false 除外，下面统一重写）
    // 保留已有选项 id（非连续如 A、C、D 时答案指向不变）；纯文本/缺 id 的选项分配未占用字母
    $usedIds = [];
    foreach ($options as $o) {
        if (is_string($o)) continue;
        if (!is_array($o)) return [null,'请求参数类型不正确'];
        try { $oid = trim(ql_val_string($o['id'] ?? null)); }
        catch (InvalidArgumentException $e) { return [null,'请求参数类型不正确']; }
        if ($oid !== '') $usedIds[strtoupper($oid)] = 1;
    }
    $nextId = function () use (&$usedIds) {
        for ($c = 65; $c <= 90; $c++) if (!isset($usedIds[chr($c)])) { $usedIds[chr($c)] = 1; return chr($c); }
        return null;
    };
    $norm = [];
    foreach ($options as $o) {
        if (is_string($o)) $o = ['text'=>$o];
        try {
            $id = trim(ql_val_string($o['id'] ?? null));
            $text = trim(ql_val_string($o['text'] ?? '', '', true));
        } catch (InvalidArgumentException $e) { return [null,'请求参数类型不正确']; }
        if ($id === '') {
            $id = $nextId();
            if ($id === null) return [null,'选项过多：选项编号只能是 A-Z，最多 26 个选项'];
        } elseif ($type !== 'boolean') {
            $id = strtoupper($id);
            if (!preg_match('/^[A-Z]$/', $id))
                return [null,"选项编号「{$id}」无效：选项编号只能是单个字母 A-Z（最多 26 个选项），请改用 A-Z 编号后再保存/导入"];
        }
        if ($text==='') return [null,'选项 id 和文本不能为空'];
        $norm[] = ['id'=>$id,'text'=>$text];
    }
    if ($type==='boolean') {
        $norm = [['id'=>'true','text'=>'正确'],['id'=>'false','text'=>'错误']];
    } elseif (count($norm) < 2) return [null,'至少需要 2 个选项'];
    $ids = array_column($norm,'id');
    if (count($ids)!==count(array_unique($ids))) return [null,'选项 id 重复'];
    $answer = $q['answer'] ?? [];
    if (is_bool($answer)) $answer = [$answer?'true':'false'];
    elseif (is_string($answer)) $answer = preg_split('/[\s,，]+/', trim($answer), -1, PREG_SPLIT_NO_EMPTY);
    elseif (is_array($answer) && array_is_list($answer)) {
        try { $answer = ql_val_string_list($answer); }
        catch (InvalidArgumentException $e) { return [null,'请求参数类型不正确']; }
    } else return [null,'请求参数类型不正确'];
    $answer = array_values(array_unique(array_map('trim', $answer)));
    // 判断题答案别名；单选/多选答案字母与选项 id 一样归一为大写
    if ($type==='boolean') $answer = array_map(fn($a)=>in_array($a,['正确','对','T','t','1'],true)?'true':(in_array($a,['错误','错','F','f','0'],true)?'false':$a), $answer);
    else $answer = array_values(array_unique(array_map('strtoupper', $answer)));
    if (!$answer) return [null,'答案不能为空'];
    foreach ($answer as $a) if (!in_array($a,$ids,true)) return [null,"答案 $a 不在选项中"];
    if ($type==='single' && count($answer)!==1) return [null,'单选题只能有 1 个答案'];
    if ($type==='boolean' && count($answer)!==1) return [null,'判断题只能有 1 个答案'];
    if ($type==='multiple' && count($answer)<2) return [null,'多选题至少 2 个正确选项'];
    return [[
        'type'=>$type,'content'=>$content,'options'=>$norm,'answer'=>$answer,
        'explanation'=>$explanation,'difficulty'=>$diff,
        'subject_id'=>$subjectId,'chapter_id'=>$chapterId,
    ], null];
}

/** 科目/章节归属校验（题目编辑、批量导入共用）：科目须存在，章节须存在且属于该科目。返回错误信息或 null */
function validate_subject_chapter(PDO $pdo, int $subjectId, ?int $chapterId): ?string {
    if (!$subjectId) return '请选择科目';
    $st = $pdo->prepare("SELECT id FROM subjects WHERE id=?");
    $st->execute([$subjectId]);
    if (!$st->fetch()) return '科目不存在';
    if ($chapterId !== null) {
        $st = $pdo->prepare("SELECT subject_id FROM chapters WHERE id=?");
        $st->execute([$chapterId]);
        $ch = $st->fetch();
        if (!$ch) return '章节不存在';
        if ((int)$ch['subject_id'] !== $subjectId) return '章节不属于所选科目';
    }
    return null;
}
