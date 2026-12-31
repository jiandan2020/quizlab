<?php
declare(strict_types=1);
/** 判分、学习进度、固定范围练习续做键（原 app/lib.php 拆分）。由 app/lib.php 统一加载，勿单独 require 顺序依赖。 */

/** 判分：返回 [is_correct(0/1), 得分比例0-1] */
function grade(array $answer, array $selected, string $type, ?string $strategy=null, ?float $fixedScore=null): array {
    $a = array_values(array_unique($answer)); $s = array_values(array_unique($selected));
    sort($a); sort($s);
    if ($a === $s) return [1, 1.0];
    if ($type !== 'multiple' || !$s) return [0, 0.0];
    $wrong = array_diff($s,$a);
    if ($wrong) return [0, 0.0];
    $strategy = $strategy ?? setting('multi_strategy','strict');
    if ($strategy==='partial') return [0, count($s)/count($a)];
    if ($strategy==='fixed') {
        // 固定得分在考试里按分值处理，这里返回比例标记由调用方换算；练习按比例近似
        return [0, max(0.0, min(1.0, ($fixedScore ?? (float)setting('multi_fixed_score','1')) / max(1,count($a))))];
    }
    return [0, 0.0];
}

function update_progress(int $uid, int $qid, int $correct): void {
    $pdo = db(); $now = time();
    $st = $pdo->prepare("SELECT * FROM question_progress WHERE user_id=? AND question_id=?");
    $st->execute([$uid,$qid]); $p = $st->fetch();
    if (!$p) {
        $mastery = $correct ? 60 : 10;
        $pdo->prepare("INSERT INTO question_progress(user_id,question_id,attempts,correct_count,wrong_count,streak,mastery,last_result,first_at,last_at,next_review_at) VALUES(?,?,1,?,?,?,?,?,?,?,?)")
            ->execute([$uid,$qid,$correct?1:0,$correct?0:1,$correct?1:0,$mastery,$correct,$now,$now,$now+86400]);
    } else {
        $streak = $correct ? $p['streak']+1 : 0;
        $mastery = $correct ? min(100, $p['mastery']+20) : max(0, $p['mastery']-30);
        $gap = $correct ? min(30, pow(2,$streak)) * 86400 : 86400;
        $pdo->prepare("UPDATE question_progress SET attempts=attempts+1, correct_count=correct_count+?, wrong_count=wrong_count+?, streak=?, mastery=?, last_result=?, last_at=?, next_review_at=? WHERE user_id=? AND question_id=?")
            ->execute([$correct?1:0,$correct?0:1,$streak,$mastery,$correct,$now,$now+(int)$gap,$uid,$qid]);
    }
}

/**
 * 固定范围练习的续做键：同用户 + 同模式 + 同科目/章节/(题型)/题量只保留一场进行中。
 * 顺序/章节/题型/背题/错题/收藏是固定范围；随机/智能/未做题每次新建（返回 null）。
 * 显式题单（练这些题/练收藏等）按题单本身精确匹配，题单变了就是新范围。
 */
function practice_scope_key(string $mode, array $config): ?string {
    if ($mode === 'unified') {
        // 统一配置（v1.9.13）：config 已由 practice_normalize_config 规范化；
        // 这里再防御性排序，保证语义相同的配置生成相同范围键。随机/智能不续做。
        if (in_array($config['sort'] ?? 'sequential', ['random','smart'], true)) return null;
        $qids = array_values(array_unique(array_filter(array_map('intval', (array)($config['question_ids'] ?? [])))));
        sort($qids);
        if ($qids) return 'ids:' . hash('sha256', implode(',', array_slice($qids, 0, 10000)));
        $subjects = array_values(array_unique(array_filter(array_map('intval', (array)($config['subject_ids'] ?? [])))));
        sort($subjects);
        $chapters = [];
        foreach ((array)($config['chapters'] ?? []) as $sid => $cids) {
            $cids = array_values(array_unique(array_filter(array_map('intval', (array)$cids))));
            sort($cids);
            if ($cids) $chapters[(int)$sid] = $cids;
        }
        ksort($chapters);
        $types = array_values(array_intersect(['single','multiple','boolean'], (array)($config['types'] ?? [])));
        if (count($types) === 3) $types = [];
        $sources = array_values(array_intersect(['wrong','favorites','unseen'], (array)($config['sources'] ?? [])));
        $rawLimit = (int)($config['limit'] ?? 0);
        $limit = $rawLimit <= 0 || $rawLimit >= 10000 ? 0 : $rawLimit;
        $canonical = ['subject_ids' => $subjects, 'chapters' => $chapters, 'types' => $types,
            'sources' => $sources, 'sort' => (string)($config['sort'] ?? 'sequential'),
            'memorize' => !empty($config['memorize']), 'limit' => $limit];
        // 按题型数量（v1.9.15）：全零不进规范化，旧统一场次范围键不变；非零区分场次
        $typeCounts = [];
        $effectiveTypes = $types ?: ['single','multiple','boolean'];
        foreach (['single','multiple','boolean'] as $t) {
            $n = (int)(((array)($config['type_counts'] ?? []))[$t] ?? 0);
            $typeCounts[$t] = in_array($t, $effectiveTypes, true) && $n > 0 ? min($n, 10000) : 0;
        }
        if (array_sum($typeCounts) > 0) $canonical['type_counts'] = $typeCounts;
        return 'u:' . hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE));
    }
    if (!in_array($mode, ['sequential','chapter','type','memorize','wrong','favorites'], true)) return null;
    $qids = array_values(array_unique(array_filter(array_map('intval', (array)($config['question_ids'] ?? [])))));
    if ($qids) return 'ids:' . hash('sha256', implode(',', array_slice($qids, 0, 10000)));
    $rawLimit = (int)($config['limit'] ?? 0);
    $limit = $rawLimit <= 0 || $rawLimit >= 10000 ? 0 : $rawLimit;
    $type = $mode === 'type' && in_array($config['type'] ?? '', ['single','multiple','boolean'], true)
        ? $config['type'] : '';
    return implode(':', [$mode, (int)($config['subject_id'] ?? 0), (int)($config['chapter_id'] ?? 0), $type, $limit]);
}
