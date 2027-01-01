<?php
declare(strict_types=1);
/** 数据库连接、建表/迁移、种子数据（原 app/lib.php 拆分，函数名与行为不变）。由 app/lib.php 统一加载，勿单独 require 顺序依赖。
 *
 * 数据库结构版本（schema_migrations 记录，与 app/manifest.json 的 schema_version 对应）：
 *   v1 初始建表 + 种子数据（示例科目 10 题、默认设置）
 *   v2 多用户：users.status、subjects.is_shared、注册/站点名设置、角色兜底
 *   v3 考试作答保存版本号：attempt_questions.save_version
 *   v4 固定范围练习续做：attempts.scope_key 回填/同范围进行中场次收敛 + 唯一索引
 *   v5 后台日志：operation_logs 操作记录 + login_logs 登录日志（保留 180 天）
 *   v6 性能索引（v1.9.37 万级实测后加）：题库科目/状态、学习记录排序（表达式
 *      索引）、登录限流账号+IP/IP 查询；只加索引不动数据
 *   v7 注册限流：独立 IP 配额表及过期索引，不修改既有业务数据
 *   v8 用户资料：users.nickname 昵称 + users.avatar 头像文件名（文件在 data/avatars/）
 *   v9 考试场次：exam_sessions 场次表 + attempts.session_id（一人一场唯一索引）
 * v1.9.3 前只记录 v1/v2 两行，v3/v4 靠列/索引存在性判断；现在四行都记，
 * 老库升级时自动补记缺失行（结构已就绪则只补记、不动数据）。 */
const QL_SCHEMA_VERSION = 9;

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = __DIR__ . '/../../data';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    // data/ 访问保护兜底（v1.9.35）：补齐 .htaccess/web.config/index.html，
    // 防网站根目录误指项目根时数据库/备份/日志被直接下载（只补缺失、不覆盖）
    if (function_exists('ql_ensure_data_protection')) ql_ensure_data_protection($dir);
    $pdo = new PDO('sqlite:' . $dir . '/quizlab.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void {
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS schema_migrations(version INTEGER PRIMARY KEY, applied_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'admin', created_at INTEGER NOT NULL, nickname TEXT NOT NULL DEFAULT '', avatar TEXT NOT NULL DEFAULT '');
CREATE TABLE IF NOT EXISTS subjects(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, description TEXT DEFAULT '', sort INTEGER DEFAULT 0, is_shared INTEGER NOT NULL DEFAULT 1, created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS chapters(id INTEGER PRIMARY KEY AUTOINCREMENT, subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE, parent_id INTEGER REFERENCES chapters(id) ON DELETE CASCADE, name TEXT NOT NULL, sort INTEGER DEFAULT 0, created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS questions(id INTEGER PRIMARY KEY AUTOINCREMENT, subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE, chapter_id INTEGER REFERENCES chapters(id) ON DELETE SET NULL, type TEXT NOT NULL CHECK(type IN ('single','multiple','boolean')), content TEXT NOT NULL, options TEXT NOT NULL DEFAULT '[]', answer TEXT NOT NULL, explanation TEXT DEFAULT '', difficulty INTEGER DEFAULT 2 CHECK(difficulty BETWEEN 1 AND 5), status INTEGER DEFAULT 1, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS papers(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, config TEXT NOT NULL DEFAULT '{}', created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS paper_questions(id INTEGER PRIMARY KEY AUTOINCREMENT, paper_id INTEGER NOT NULL REFERENCES papers(id) ON DELETE CASCADE, question_id INTEGER NOT NULL REFERENCES questions(id) ON DELETE CASCADE, sort INTEGER DEFAULT 0, score REAL DEFAULT 1);
CREATE TABLE IF NOT EXISTS attempts(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id), kind TEXT NOT NULL CHECK(kind IN ('practice','exam')), mode TEXT DEFAULT '', config TEXT NOT NULL DEFAULT '{}', status TEXT NOT NULL DEFAULT 'doing', started_at INTEGER NOT NULL, deadline_at INTEGER, submitted_at INTEGER, total_score REAL DEFAULT 0, earned_score REAL DEFAULT 0, correct_count INTEGER DEFAULT 0, total_count INTEGER DEFAULT 0, scope_key TEXT);
CREATE TABLE IF NOT EXISTS attempt_questions(id INTEGER PRIMARY KEY AUTOINCREMENT, attempt_id INTEGER NOT NULL REFERENCES attempts(id) ON DELETE CASCADE, question_id INTEGER NOT NULL, sort INTEGER DEFAULT 0, snapshot TEXT NOT NULL, selected TEXT DEFAULT '[]', marked INTEGER DEFAULT 0, is_correct INTEGER, score REAL DEFAULT 0, max_score REAL DEFAULT 1, answered_at INTEGER, save_version INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS question_progress(user_id INTEGER NOT NULL, question_id INTEGER NOT NULL, attempts INTEGER DEFAULT 0, correct_count INTEGER DEFAULT 0, wrong_count INTEGER DEFAULT 0, streak INTEGER DEFAULT 0, mastery INTEGER DEFAULT 0, last_result INTEGER, first_at INTEGER, last_at INTEGER, next_review_at INTEGER, PRIMARY KEY(user_id, question_id));
CREATE TABLE IF NOT EXISTS favorites(user_id INTEGER NOT NULL, question_id INTEGER NOT NULL, created_at INTEGER NOT NULL, PRIMARY KEY(user_id, question_id));
CREATE TABLE IF NOT EXISTS settings(key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS idx_attempt_questions_attempt_sort ON attempt_questions(attempt_id, sort);
CREATE TABLE IF NOT EXISTS operation_logs(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, username TEXT NOT NULL DEFAULT '', action TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '', ip TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS login_logs(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, username TEXT NOT NULL DEFAULT '', success INTEGER NOT NULL DEFAULT 0, ip TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS exam_sessions(id INTEGER PRIMARY KEY AUTOINCREMENT, paper_id INTEGER NOT NULL REFERENCES papers(id), name TEXT NOT NULL, starts_at INTEGER NOT NULL, ends_at INTEGER NOT NULL, duration_min INTEGER NOT NULL DEFAULT 60, status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','published','closed')), result_mode TEXT NOT NULL DEFAULT 'immediate' CHECK(result_mode IN ('immediate','after_end')), shuffle_questions INTEGER NOT NULL DEFAULT 0, shuffle_options INTEGER NOT NULL DEFAULT 0, paper_snapshot TEXT, created_by INTEGER, created_at INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS idx_operation_logs_created ON operation_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_login_logs_created ON login_logs(created_at);
SQL);
    // 待迁移状态：版本行缺失或后加列缺失都算未完成（老库可能只完成了一半）
    $pending = function () use ($pdo): array {
        $versions = array_map('intval', array_column(
            $pdo->query("SELECT version FROM schema_migrations")->fetchAll(), 'version'));
        $hasCol = fn(string $tbl, string $col): bool => in_array($col,
            array_column($pdo->query("PRAGMA table_info($tbl)")->fetchAll(), 'name'), true);
        return [
            'v1' => !in_array(1, $versions, true),
            'v2' => !in_array(2, $versions, true),
            'v3' => !in_array(3, $versions, true),
            'v4' => !in_array(4, $versions, true),
            'v5' => !in_array(5, $versions, true),
            'v6' => !in_array(6, $versions, true),
            'v8' => !in_array(8, $versions, true) || !$hasCol('users', 'nickname') || !$hasCol('users', 'avatar'),
            'v9' => !in_array(9, $versions, true) || !$hasCol('attempts', 'session_id') || !$hasCol('exam_sessions', 'paper_snapshot')
                || !(bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='exam_sessions'")->fetchColumn()
                || !(bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type='index' AND name='idx_attempts_user_session'")->fetchColumn(),
            'v7' => !in_array(7, $versions, true) || (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master
                WHERE (type='table' AND name='registration_rate_limits')
                   OR (type='index' AND name='idx_registration_rate_limits_window')")->fetchColumn() < 2,
            // v6 索引缺失也算待迁移（防只记了版本行、索引没建成的半成品状态）
            'v6_indexes' => (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='index'
                AND name IN ('idx_questions_subject_status','idx_attempts_user_recent',
                    'idx_attempts_recent','idx_login_logs_pair','idx_login_logs_ip')")->fetchColumn() < 5,
            // v2 多用户：users.status（启用/禁用）；subjects.is_shared（题库共享）
            'status' => !$hasCol('users', 'status'),
            'is_shared' => !$hasCol('subjects', 'is_shared'),
            // v3 考试作答保存版本号：同题多次保存只接受更新版本，乱序旧请求不覆盖新答案
            'save_version' => !$hasCol('attempt_questions', 'save_version'),
            // v4 固定范围练习续做：attempts.scope_key + 进行中唯一索引，同范围只留一场
            'scope_key' => !$hasCol('attempts', 'scope_key'),
            'scope_index' => !(bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type='index' AND name='idx_attempts_doing_scope'")->fetchColumn(),
        ];
    };
    if (!array_filter($pending())) return; // 已全部迁移：不取写锁，普通请求零开销
    // 全部迁移同一写事务：中途失败整体回滚、版本行不落库，下次请求重试；
    // BEGIN IMMEDIATE 串行化并发首访，锁内复查避免重复加列/重复种子
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $p = $pending();
        $hasCol = fn(string $tbl, string $col): bool => in_array($col,
            array_column($pdo->query("PRAGMA table_info($tbl)")->fetchAll(), 'name'), true);
        if (array_filter($p)) {
            if ($p['v1']) seed($pdo);
            if ($p['status'])
                $pdo->exec("ALTER TABLE users ADD COLUMN status INTEGER NOT NULL DEFAULT 1");
            if (!$hasCol('users', 'nickname'))
                $pdo->exec("ALTER TABLE users ADD COLUMN nickname TEXT NOT NULL DEFAULT ''");
            if (!$hasCol('users', 'avatar'))
                $pdo->exec("ALTER TABLE users ADD COLUMN avatar TEXT NOT NULL DEFAULT ''");
            if ($p['is_shared'])
                $pdo->exec("ALTER TABLE subjects ADD COLUMN is_shared INTEGER NOT NULL DEFAULT 1");
            if ($p['save_version'])
                $pdo->exec("ALTER TABLE attempt_questions ADD COLUMN save_version INTEGER NOT NULL DEFAULT 0");
            if ($p['scope_key'])
                $pdo->exec("ALTER TABLE attempts ADD COLUMN scope_key TEXT");
            if ($p['scope_key'] || $p['scope_index']) {
                // 回填固定范围键；历史同范围多场进行中只保留最近活动的一场，
                // 其余按已结束保存（成绩汇总），再建唯一索引防并发重复创建
                $rows = $pdo->query("SELECT a.*, (SELECT MAX(aq.answered_at) FROM attempt_questions aq WHERE aq.attempt_id=a.id) last_answered_at
                    FROM attempts a WHERE a.kind='practice' ORDER BY a.id ASC")->fetchAll();
                $updKey = $pdo->prepare("UPDATE attempts SET scope_key=? WHERE id=?");
                $groups = [];
                foreach ($rows as $r) {
                    $cfg = json_decode($r['config'], true) ?: [];
                    $key = practice_scope_key((string)$r['mode'], $cfg);
                    if (($r['scope_key'] ?? null) !== $key) $updKey->execute([$key, $r['id']]);
                    if ($key !== null && $r['status'] === 'doing')
                        $groups[$r['user_id'] . '|' . $key][] = $r;
                }
                foreach ($groups as $group) {
                    if (count($group) < 2) continue;
                    usort($group, fn($a, $b) =>
                        [max((int)($b['last_answered_at'] ?? 0), (int)$b['started_at']), (int)$b['id']]
                        <=> [max((int)($a['last_answered_at'] ?? 0), (int)$a['started_at']), (int)$a['id']]);
                    foreach (array_slice($group, 1) as $old) {
                        $st = $pdo->prepare("SELECT COALESCE(SUM(is_correct),0) correct, COALESCE(SUM(score),0) earned FROM attempt_questions WHERE attempt_id=?");
                        $st->execute([$old['id']]); $sum = $st->fetch();
                        $pdo->prepare("UPDATE attempts SET status='submitted', submitted_at=?, correct_count=?, earned_score=? WHERE id=? AND status='doing'")
                            ->execute([time(), (int)$sum['correct'], (float)$sum['earned'], $old['id']]);
                    }
                }
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_attempts_doing_scope
                    ON attempts(user_id, scope_key)
                    WHERE kind='practice' AND status='doing' AND scope_key IS NOT NULL");
            }
            if ($p['v2']) {
                foreach (['registration_open'=>'1','site_name'=>'QuizLab'] as $k=>$val)
                    $pdo->prepare("INSERT OR IGNORE INTO settings VALUES(?,?)")->execute([$k,$val]);
                // 老库若角色为空/异常，兜底为 admin，避免升级后没人能管理
                $pdo->exec("UPDATE users SET role='admin' WHERE role IS NULL OR role=''");
            }
            // 版本行最后才记：记上即代表上面全部迁移已在同一事务内完成；
            // 老库结构已就绪但缺 v3/v4 记录行时，这里只补记、不动数据
            if ($p['v6'] || $p['v6_indexes']) {
                // v6 索引（IF NOT EXISTS 防重复建）：万级数据 EXPLAIN 实测——
                // 学习记录排序 7.7ms→0.08ms、个人记录 2.0ms→0.28ms、
                // 登录限流查询走覆盖索引、题库按科目查不再全表扫
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_questions_subject_status
                    ON questions(subject_id, status, id)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_attempts_user_recent
                    ON attempts(user_id, (status='doing') DESC,
                        (COALESCE(submitted_at, started_at)) DESC, id DESC)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_attempts_recent
                    ON attempts((status='doing') DESC,
                        (COALESCE(submitted_at, started_at)) DESC, id DESC)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_logs_pair
                    ON login_logs(username, ip, success, created_at)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_logs_ip
                    ON login_logs(ip, success, created_at)");
            }
            if ($p['v7']) {
                $pdo->exec("CREATE TABLE IF NOT EXISTS registration_rate_limits(
                    ip TEXT PRIMARY KEY, window_start INTEGER NOT NULL, attempts INTEGER NOT NULL)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_registration_rate_limits_window
                    ON registration_rate_limits(window_start)");
            }
            if ($p['v9']) {
                $pdo->exec("CREATE TABLE IF NOT EXISTS exam_sessions(id INTEGER PRIMARY KEY AUTOINCREMENT, paper_id INTEGER NOT NULL REFERENCES papers(id), name TEXT NOT NULL, starts_at INTEGER NOT NULL, ends_at INTEGER NOT NULL, duration_min INTEGER NOT NULL DEFAULT 60, status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','published','closed')), result_mode TEXT NOT NULL DEFAULT 'immediate' CHECK(result_mode IN ('immediate','after_end')), shuffle_questions INTEGER NOT NULL DEFAULT 0, shuffle_options INTEGER NOT NULL DEFAULT 0, paper_snapshot TEXT, created_by INTEGER, created_at INTEGER NOT NULL)");
                if (!$hasCol('attempts', 'session_id'))
                    $pdo->exec("ALTER TABLE attempts ADD COLUMN session_id INTEGER REFERENCES exam_sessions(id)");
                if (!$hasCol('exam_sessions', 'paper_snapshot'))
                    $pdo->exec("ALTER TABLE exam_sessions ADD COLUMN paper_snapshot TEXT");
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_attempts_user_session
                    ON attempts(user_id, session_id) WHERE session_id IS NOT NULL");
            }
            foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $ver)
                if ($p['v'.$ver])
                    $pdo->prepare("INSERT OR IGNORE INTO schema_migrations VALUES(?,?)")->execute([$ver, time()]);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable $ignored) {}
        throw $e;
    }
}

function seed(PDO $pdo): void {
    $now = time();
    // 不再创建默认管理员账号：首次访问走安装向导自设管理员
    foreach (['multi_strategy'=>'strict','multi_fixed_score'=>'1','shuffle_options'=>'1','registration_open'=>'1','site_name'=>'QuizLab','footer_copyright'=>'© {year} {site} 版权所有','footer_icp'=>'','announcement_enabled'=>'0','announcement_text'=>'','brand_title'=>'QuizLab'] as $k=>$val)
        $pdo->prepare("INSERT OR IGNORE INTO settings VALUES(?,?)")->execute([$k,$val]);
    if ($pdo->query("SELECT COUNT(*) c FROM subjects")->fetch()['c']) return;
    $pdo->prepare("INSERT INTO subjects(name,description,created_at) VALUES('中国古代文学','示例科目，可删除',?)")->execute([$now]);
    $sid = (int)$pdo->lastInsertId();
    $ch = [];
    foreach (['先秦文学','唐诗','宋词'] as $name) {
        $pdo->prepare("INSERT INTO chapters(subject_id,name,created_at) VALUES(?,?,?)")->execute([$sid,$name,$now]);
        $ch[$name] = (int)$pdo->lastInsertId();
    }
    $qs = [
        ['single',$ch['先秦文学'],'《诗经》的三种艺术表现手法是？',['风、雅、颂','赋、比、兴','诗、词、曲','起、承、转、合'],['B'],'赋、比、兴是《诗经》的艺术表现手法；风、雅、颂是内容分类。'],
        ['multiple',$ch['唐诗'],'下列属于李白的作品有？',['将进酒','春望','蜀道难','行路难'],['A','C','D'],'《春望》是杜甫的作品。'],
        ['boolean',$ch['唐诗'],'杜甫被称为“诗圣”。',['正确','错误'],['true'],'杜甫被后人称为诗圣。'],
        ['single',$ch['先秦文学'],'《离骚》的作者是？',['屈原','宋玉','司马迁','班固'],['A'],'《离骚》是屈原的代表作。'],
        ['single',$ch['唐诗'],'“床前明月光”的作者是？',['杜甫','李白','王维','白居易'],['B'],'出自李白《静夜思》。'],
        ['multiple',$ch['宋词'],'下列词人中属于豪放派的有？',['苏轼','柳永','辛弃疾','李清照'],['A','C'],'柳永、李清照以婉约见长。'],
        ['boolean',$ch['宋词'],'李清照是宋代女词人。',['正确','错误'],['true'],'李清照号易安居士。'],
        ['single',$ch['唐诗'],'被称为“诗佛”的是？',['王维','孟浩然','杜甫','韩愈'],['A'],'王维被称为诗佛。'],
        ['multiple',$ch['先秦文学'],'下列属于先秦诸子百家的有？',['儒家','道家','法家','理学'],['A','B','C'],'理学兴起于宋明。'],
        ['boolean',$ch['先秦文学'],'《论语》是孔子亲手写成的著作。',['正确','错误'],['false'],'《论语》由孔子弟子及再传弟子编纂。'],
    ];
    $st = $pdo->prepare("INSERT INTO questions(subject_id,chapter_id,type,content,options,answer,explanation,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)");
    foreach ($qs as [$type,$cid,$content,$opts,$ans,$exp]) {
        $options = [];
        foreach ($opts as $i=>$t) {
            $id = $type==='boolean' ? ($i===0?'true':'false') : chr(65+$i);
            $options[] = ['id'=>$id,'text'=>$t];
        }
        $st->execute([$sid,$cid,$type,$content,json_encode($options,JSON_UNESCAPED_UNICODE),json_encode($ans),$exp,$now,$now]);
    }
}
