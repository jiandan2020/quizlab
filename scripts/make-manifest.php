<?php
declare(strict_types=1);
/** 生成 app/manifest.json（发包前最后一步跑：所有文件定稿后执行，再打包）。
 *  manifest 声明版本、数据库结构版本、必需文件、全部随包文件的 sha256 哈希
 *  与废弃文件清单（scripts/obsolete-files.txt），站内更新器据此校验包完整性、
 *  拦截结构版本降级并清理历史残留。manifest 本身不计哈希（自引用无解）。
 *  放在 app/ 内是因为旧版更新器白名单只放行 app/、public/、VERSION、README.md，
 *  顶层 manifest.json 会让旧站整包拒绝。本脚本在 scripts/，不随站内更新同步。 */

$root = dirname(__DIR__);
$check = $argc === 2 && $argv[1] === '--check';
if ($argc !== 1 && !$check) {
    fwrite(STDERR, "用法：php scripts/make-manifest.php [--check]\n"); exit(1);
}
require_once $root . '/app/update.php';
$version = trim((string)file_get_contents($root . '/VERSION'));
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) { fwrite(STDERR, "VERSION 不合法：$version\n"); exit(1); }

// 结构版本与 app/core/database.php 的 QL_SCHEMA_VERSION 保持一致（解析源码核对，防忘改）
$dbSrc = (string)file_get_contents($root . '/app/core/database.php');
if (!preg_match('/const QL_SCHEMA_VERSION = (\d+);/', $dbSrc, $mm)) {
    fwrite(STDERR, "database.php 里找不到 QL_SCHEMA_VERSION\n"); exit(1);
}
$schemaVersion = (int)$mm[1];

// 只读 Git 索引中已跟踪的普通文件。新增文件先 git add，未跟踪的本地文件不发包。
$entries = [];
exec('git -C ' . escapeshellarg($root) . ' ls-files --stage -- app public VERSION README.md', $entries, $status);
if ($status !== 0) { fwrite(STDERR, "无法读取 Git 文件清单\n"); exit(1); }
$hashes = [];
foreach ($entries as $entry) {
    if (!preg_match('#^100(?:644|755) [0-9a-f]+ 0\t([A-Za-z0-9._/-]+)$#D', $entry, $mm)) {
        fwrite(STDERR, "发布路径存在非普通文件、非法路径或未解决的合并冲突\n"); exit(1);
    }
    $rel = $mm[1];
    if ($rel === 'app/manifest.json') continue; // 自身不计哈希
    try {
        if (ql_update_safe_path($rel, '') !== $rel || is_link($root . '/' . $rel)
            || !is_file($root . '/' . $rel)) {
            throw new RuntimeException('不是发布所允许的普通文件');
        }
        $hashes[$rel] = hash_file('sha256', $root . '/' . $rel);
        if ($hashes[$rel] === false) throw new RuntimeException('无法计算哈希');
    } catch (Throwable $err) {
        fwrite(STDERR, "无法纳入发布清单：$rel（{$err->getMessage()}）\n"); exit(1);
    }
}
ksort($hashes, SORT_STRING);
$files = array_keys($hashes);

// 必需文件：更新器硬编码清单 + 模块化布局清单（与 app/update.php 保持一致）
$required = ['VERSION', 'README.md', 'app/lib.php', 'app/xlsx.php', 'app/update.php',
    'app/manifest.json', 'public/index.php', 'public/api.php',
    'public/assets/app.js'];
foreach ($files as $rel)
    if (str_starts_with($rel, 'app/core/') || str_starts_with($rel, 'app/modules/')
        || str_starts_with($rel, 'public/assets/js/')
        || str_starts_with($rel, 'public/assets/css/'))
        $required[] = $rel;
sort($required);
foreach ($required as $r)
    if ($r !== 'app/manifest.json' && !isset($hashes[$r])) {
        fwrite(STDERR, "必需文件不存在：$r\n"); exit(1);
    }

// 废弃清单：只允许 app/、public/ 路径，且不能与随包文件重名
$obsolete = [];
$obsoleteLines = file($root . '/scripts/obsolete-files.txt');
if ($obsoleteLines === false) { fwrite(STDERR, "无法读取废弃文件清单\n"); exit(1); }
foreach ($obsoleteLines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) continue;
    if (!preg_match('#^(app|public)/[A-Za-z0-9._\-]+(/[A-Za-z0-9._\-]+)*$#', $line)
        || str_contains($line, '..') || isset($hashes[$line]) || $line === 'app/manifest.json'
        || isset($obsolete[$line])) {
        fwrite(STDERR, "废弃清单非法或与现文件重名：$line\n"); exit(1);
    }
    $obsolete[$line] = true;
}
$obsolete = array_keys($obsolete);
sort($obsolete, SORT_STRING);

$manifest = [
    'name' => 'quizlab',
    'version' => $version,
    'schema_version' => $schemaVersion,
    'required_files' => $required,
    'files' => $hashes,
    'obsolete_files' => $obsolete,
];
$json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
$manifestPath = $root . '/app/manifest.json';
if ($check) {
    if (!is_file($manifestPath) || is_link($manifestPath) || file_get_contents($manifestPath) !== $json) {
        fwrite(STDERR, "app/manifest.json 与重新生成的清单不一致，请运行 php scripts/make-manifest.php 并提交结果\n");
        exit(1);
    }
} elseif (is_link($manifestPath) || file_put_contents($manifestPath, $json) !== strlen($json)) {
    fwrite(STDERR, "无法写入 app/manifest.json\n"); exit(1);
}
$action = $check ? '校验通过' : '已生成';
echo "app/manifest.json {$action}：v{$version}，结构版本 v{$schemaVersion}，"
    . count($hashes) . " 个文件哈希，" . count($required) . " 个必需文件，"
    . count($obsolete) . " 个废弃文件\n";
