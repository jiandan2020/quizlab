<?php
declare(strict_types=1);
/** 生成 app/manifest.json（发包前最后一步跑：所有文件定稿后执行，再打包）。
 *  manifest 声明版本、数据库结构版本、必需文件、全部随包文件的 sha256 哈希
 *  与废弃文件清单（scripts/obsolete-files.txt），站内更新器据此校验包完整性、
 *  拦截结构版本降级并清理历史残留。manifest 本身不计哈希（自引用无解）。
 *  放在 app/ 内是因为旧版更新器白名单只放行 app/、public/、VERSION、README.md，
 *  顶层 manifest.json 会让旧站整包拒绝。本脚本在 scripts/，不随站内更新同步。 */

$root = dirname(__DIR__);
$version = trim((string)file_get_contents($root . '/VERSION'));
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) { fwrite(STDERR, "VERSION 不合法：$version\n"); exit(1); }

// 结构版本与 app/core/database.php 的 QL_SCHEMA_VERSION 保持一致（解析源码核对，防忘改）
$dbSrc = (string)file_get_contents($root . '/app/core/database.php');
if (!preg_match('/const QL_SCHEMA_VERSION = (\d+);/', $dbSrc, $mm)) {
    fwrite(STDERR, "database.php 里找不到 QL_SCHEMA_VERSION\n"); exit(1);
}
$schemaVersion = (int)$mm[1];

// 收集随包文件：app/、public/ 全部文件 + VERSION + README.md（与更新包内容一致，
// 不含 data/、scripts/ 与 manifest 自身）
$files = [];
$walk = function (string $dir, string $rel) use (&$walk, &$files): void {
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        if (is_dir("$dir/$f")) $walk("$dir/$f", "$rel/$f");
        else $files[] = "$rel/$f";
    }
};
$walk($root . '/app', 'app');
$walk($root . '/public', 'public');
$files[] = 'VERSION';
$files[] = 'README.md';
$files = array_values(array_diff($files, ['app/manifest.json']));
sort($files);
$hashes = [];
foreach ($files as $rel) $hashes[$rel] = hash_file('sha256', $root . '/' . $rel);

// 必需文件：更新器硬编码清单 + 模块化布局清单（与 app/update.php 保持一致）
$required = ['VERSION', 'README.md', 'app/lib.php', 'app/xlsx.php', 'app/update.php',
    'app/manifest.json', 'public/index.php', 'public/api.php',
    'public/assets/app.js', 'public/assets/style.css'];
foreach ($files as $rel)
    if (str_starts_with($rel, 'app/core/') || str_starts_with($rel, 'app/modules/')
        || str_starts_with($rel, 'public/assets/js/'))
        $required[] = $rel;
sort($required);
foreach ($required as $r)
    if ($r !== 'app/manifest.json' && !isset($hashes[$r])) {
        fwrite(STDERR, "必需文件不存在：$r\n"); exit(1);
    }

// 废弃清单：只允许 app/、public/ 路径，且不能与随包文件重名
$obsolete = [];
foreach (file($root . '/scripts/obsolete-files.txt') ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) continue;
    if (!preg_match('#^(app|public)/[A-Za-z0-9._\-]+(/[A-Za-z0-9._\-]+)*$#', $line)
        || isset($hashes[$line])) {
        fwrite(STDERR, "废弃清单非法或与现文件重名：$line\n"); exit(1);
    }
    $obsolete[] = $line;
}
sort($obsolete);

$manifest = [
    'name' => 'quizlab',
    'version' => $version,
    'schema_version' => $schemaVersion,
    'required_files' => $required,
    'files' => $hashes,
    'obsolete_files' => $obsolete,
];
$json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
file_put_contents($root . '/app/manifest.json', $json);
echo "app/manifest.json 已生成：v{$version}，结构版本 v{$schemaVersion}，"
    . count($hashes) . " 个文件哈希，" . count($required) . " 个必需文件，"
    . count($obsolete) . " 个废弃文件\n";
