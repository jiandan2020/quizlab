<?php
declare(strict_types=1);

/** Read back the artifact using the same parser, rules and manifest as the in-app updater. */
$root = dirname(__DIR__);
require_once $root . '/app/update.php';

try {
    if ($argc !== 2 || !is_file($argv[1])) {
        throw new RuntimeException('用法：php scripts/verify-release-package.php <zip>');
    }
    $size = filesize($argv[1]);
    if ($size === false || $size === 0 || $size > QL_UPDATE_MAX_UPLOAD) {
        throw new RuntimeException('更新包为空或超过站内上传大小限制');
    }
    $zip = file_get_contents($argv[1]);
    if ($zip === false) throw new RuntimeException('无法读取更新包');
    $contents = [];
    foreach (ql_update_parse_zip($zip) as $entry) {
        $rel = ql_update_safe_path($entry['name'], 'quizlab/');
        if ($rel === null || array_key_exists($rel, $contents)) {
            throw new RuntimeException('更新包含多余或重复文件：' . $entry['name']);
        }
        $content = ql_update_extract($zip, $entry);
        if ($content === '' && $rel !== 'README.md') {
            throw new RuntimeException('更新包包含空文件：' . $rel);
        }
        $contents[$rel] = $content;
    }

    $version = trim(file_get_contents($root . '/VERSION'));
    if (trim($contents['VERSION'] ?? '') !== $version) {
        throw new RuntimeException('更新包 VERSION 与仓库版本不一致');
    }
    if (!isset($contents['app/manifest.json'])
        || $contents['app/manifest.json'] !== file_get_contents($root . '/app/manifest.json')) {
        throw new RuntimeException('更新包 manifest 与已校验的仓库清单不一致');
    }
    ql_update_validate_manifest($contents, $version);
    echo '更新包校验通过：' . count($contents) . " 个文件，v$version\n";
} catch (Throwable $err) {
    fwrite(STDERR, $err->getMessage() . "\n");
    exit(1);
}
