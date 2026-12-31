<?php
declare(strict_types=1);
/** 导入重复标记（原 app/lib.php 拆分；v1.9.29 起文本粘贴解析已去除）。由 app/lib.php 统一加载，勿单独 require 顺序依赖。 */

/** 导入预览重复标记：同科目相同题干为重复，并比较数据是否不同 */
function mark_import_duplicates(PDO $pdo, int $sid, ?int $cid, array &$qs): void {
    $subjectIdByName = [];
    $existingBySubject = [];
    $loadExisting = function (int $subjectId) use ($pdo, &$existingBySubject) {
        if (!isset($existingBySubject[$subjectId])) {
            $map = [];
            if ($subjectId) {
                $st = $pdo->prepare("SELECT q.*, c.name chapter_name FROM questions q LEFT JOIN chapters c ON c.id=q.chapter_id WHERE q.subject_id=?");
                $st->execute([$subjectId]);
                foreach ($st->fetchAll() as $r) $map[$r['content']] = $r;
            }
            $existingBySubject[$subjectId] = $map;
        }
        return $existingBySubject[$subjectId];
    };
    $normOpts = function ($opts) {
        $out = [];
        foreach ((array)$opts as $i => $o) {
            if (is_string($o)) $o = ['id' => chr(65 + $i), 'text' => $o];
            $out[] = trim((string)($o['id'] ?? chr(65 + $i))) . ':' . trim((string)($o['text'] ?? ''));
        }
        sort($out);
        return $out;
    };
    $normAns = function ($ans) {
        $a = array_map(fn($x) => trim((string)$x), (array)$ans);
        sort($a);
        return $a;
    };
    $chapterName = null;
    if ($cid) {
        $st = $pdo->prepare("SELECT name FROM chapters WHERE id=?");
        $st->execute([$cid]);
        $chapterName = $st->fetchColumn() ?: null;
    }
    $seen = [];
    foreach ($qs as &$q) {
        $targetSid = $sid;
        // 批次内判重按科目身份分键：尚未创建的科目 id 都是 0，必须按科目名区分，
        // 否则同题干分属两个新科目会被误判重复；已存在的科目按 id（与默认科目同 id 时同键）
        $subjectKey = 'id:' . $sid;
        $name = trim((string)($q['subject_name'] ?? ''));
        if ($name !== '') {
            if (!array_key_exists($name, $subjectIdByName)) {
                $st = $pdo->prepare("SELECT id FROM subjects WHERE name=?");
                $st->execute([$name]);
                $subjectIdByName[$name] = (int)($st->fetchColumn() ?: 0);
            }
            $targetSid = $subjectIdByName[$name];
            $subjectKey = $targetSid ? 'id:' . $targetSid : 'new:' . $name;
        }
        $existing = $loadExisting($targetSid);
        $old = $existing[$q['content']] ?? null;
        $batchKey = $subjectKey . '|' . $q['content'];
        $batchOld = $seen[$batchKey] ?? null;
        $q['duplicate'] = (bool)($old || $batchOld);
        $q['existing_id'] = $old ? (int)$old['id'] : null;
        $diff = [];
        if ($old || $batchOld) {
            $oldType = $old ? $old['type'] : $batchOld['type'];
            $oldOpts = $old ? json_decode($old['options'], true) : $batchOld['options'];
            $oldAns = $old ? json_decode($old['answer'], true) : $batchOld['answer'];
            $oldExp = $old ? trim((string)$old['explanation']) : trim((string)($batchOld['explanation'] ?? ''));
            $oldDiff = $old ? (int)$old['difficulty'] : (int)($batchOld['difficulty'] ?? 2);
            $oldChapter = $old ? ($old['chapter_name'] ?? null) : ($batchOld['chapter_name'] ?? $chapterName);
            $newChapter = !empty($q['chapter_name']) ? trim((string)$q['chapter_name']) : $chapterName;
            if (($q['type'] ?? '') !== $oldType) $diff[] = '题型';
            if ($normOpts($q['options'] ?? []) !== $normOpts($oldOpts)) $diff[] = '选项';
            if ($normAns($q['answer'] ?? []) !== $normAns($oldAns)) $diff[] = '答案';
            if (trim((string)($q['explanation'] ?? '')) !== $oldExp) $diff[] = '解析';
            if ((int)($q['difficulty'] ?? 2) !== $oldDiff) $diff[] = '难度';
            if (($newChapter ?: null) !== ($oldChapter ?: null)) $diff[] = '章节';
        }
        $q['diff_fields'] = $diff;
        $q['data_diff'] = !empty($diff);
        if (!$batchOld) $seen[$batchKey] = $q;
    }
    unset($q);
}
