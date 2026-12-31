<?php
declare(strict_types=1);
/**
 * QuizLab 数据库一致性备份（仅命令行，无 Web 界面）。
 *
 * 数据库是 WAL 模式：已提交的数据可能还在 data/quizlab.sqlite-wal 里，
 * 直接复制主文件 data/quizlab.sqlite 会漏掉这部分、甚至拿到不一致的快照。
 * 本脚本用 VACUUM INTO 生成一个自包含的一致性备份文件（不依赖 -wal/-shm），
 * 运行中执行也安全。
 *
 * 用法：
 *   php scripts/backup.php              # 备份到 data/backups/quizlab-YYYYMMDD-HHMMSS.sqlite
 *   php scripts/backup.php <目录>       # 备份到指定目录（不存在会自动创建）
 *
 * 恢复：停掉 Web/PHP 服务后，用备份文件替换 data/quizlab.sqlite，
 * 并删掉旧的 data/quizlab.sqlite-wal / -shm，再启动服务（详见 README「备份与恢复」）。
 * 备份文件含用户密码哈希等敏感数据，权限设为 0600，请勿放到 public/ 或公开分享。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("backup.php 只能在命令行运行\n");
}

$root = dirname(__DIR__);
$dbFile = $root . '/data/quizlab.sqlite';
$outDir = $argv[1] ?? ($root . '/data/backups');

if (!is_file($dbFile)) {
    fwrite(STDERR, "找不到数据库文件：{$dbFile}（站点还没首次访问建库？）\n");
    exit(1);
}
if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "无法创建备份目录：{$outDir}\n");
    exit(1);
}
$outDir = realpath($outDir) ?: $outDir;

// 并发安全：每进程用唯一临时文件（时间戳+pid+随机）VACUUM INTO，完整性检查通过后
// 才原子发布为正式备份；异常只清理本进程的临时文件，绝不删别人已成功的备份。
// umask 0077 让临时文件从创建起就是 0600（含密码哈希，不给同机其他用户读）。
umask(0077);
$stamp = date('Ymd-His');
$uniq = getmypid() . '-' . bin2hex(random_bytes(4));
$target = $outDir . "/quizlab-{$stamp}-{$uniq}.sqlite";
$tmp = $outDir . "/.quizlab-backup-{$stamp}-{$uniq}.tmp.sqlite";

try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA busy_timeout=5000;');
    // VACUUM INTO 不支持绑定参数，路径经 PDO::quote 转义为字符串字面量；目标为唯一临时文件，不会与并发进程撞名
    $pdo->exec('VACUUM INTO ' . $pdo->quote($tmp));
    $pdo = null;
    chmod($tmp, 0600);
    // 自检：临时文件能打开且完整性检查通过，才发布为正式备份
    $check = new PDO('sqlite:' . $tmp);
    $check->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $result = $check->query('PRAGMA integrity_check')->fetchColumn();
    $check = null;
    if ($result !== 'ok') throw new RuntimeException("integrity_check 结果：{$result}");
    // 发布：同目录 rename 原子完成；目标名带唯一后缀，不覆盖任何已有备份
    if (!rename($tmp, $target)) throw new RuntimeException('发布备份文件失败');
    chmod($target, 0600);
} catch (Throwable $e) {
    if (is_file($tmp)) unlink($tmp); // 只清理本进程的临时文件
    fwrite(STDERR, '备份失败：' . $e->getMessage() . "\n");
    exit(1);
}

printf("备份完成：%s（%s 字节，integrity_check ok）\n", $target, number_format((int)filesize($target)));
