<?php
declare(strict_types=1);
/** 站内更新：管理员上传更新包 zip，校验后备份当前代码、覆盖 app/public/VERSION/README，
 *  不动 data/（数据库与备份都在里面）；失败自动回滚。纯 PHP 解析 zip，不依赖 ZipArchive 扩展。
 *  v1.9.3 起包内带 app/manifest.json（版本/必需文件/文件哈希/数据库结构版本/废弃清单，
 *  由 scripts/make-manifest.php 生成），更新器校验哈希、拦截结构版本降级、清理废弃残留；
 *  旧包无 manifest 照常接受，旧版更新器装新包也不受影响（manifest 在 app/ 白名单内）。 */

const QL_UPDATE_MAX_UPLOAD = 20 * 1024 * 1024;   // 上传包上限 20MB
const QL_UPDATE_MAX_ENTRIES = 500;                // 条目数上限
const QL_UPDATE_MAX_FILE = 10 * 1024 * 1024;      // 单文件解压上限 10MB
const QL_UPDATE_MAX_TOTAL = 50 * 1024 * 1024;     // 解压总上限 50MB（防 zip 炸弹）
const QL_UPDATE_KEEP_BACKUPS = 5;                 // 保留最近 5 份代码备份

/** 更新维护标记（v1.9.4）：逐文件覆盖期间阻止新业务请求，避免新旧代码混用。
 *  标记写在 data/maintenance.json（开始时间戳）；api.php/index.php 入口内联检查
 *  （不依赖本文件 helper——旧站更新中途新入口可能先于新 update.php 落盘）。
 *  标记心跳停滞超过 5 分钟视为更新中断，入口触发 ql_update_recover_stale()
 *  按持久化状态补完或回滚并校验通过后才解除，绝不直接删除放行混合代码。 */
const QL_MAINTENANCE_TTL = 300;

/** 原子写小文件（同目录临时文件 + rename + 读回校验），失败返回 false 不抛 */
function ql_update_atomic_write(string $path, string $content): bool {
    $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $content, LOCK_EX) !== strlen($content)) { @unlink($tmp); return false; }
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return @file_get_contents($path) === $content;
}

/** 持久化更新状态（v1.9.35）：data/update-state.json 记录阶段/版本/备份/目标文件
 *  哈希/新建与已覆盖清单，data/maintenance.json 为入口拦截标记（内容同状态）。
 *  两份都原子写并读回校验，任一写失败抛错——调用方必须在动任何代码文件之前
 *  先成功落状态，写不进去就中止更新，绝不无标记裸奔覆盖。 */
function ql_update_state_write(string $dataDir, array $state, bool $touch = true): array {
    if ($touch) $state['updated_at'] = time();
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    if (!ql_update_atomic_write($dataDir . '/update-state.json', $json)
        || !ql_update_atomic_write($dataDir . '/maintenance.json', $json))
        throw new RuntimeException('无法写入更新状态/维护标记（检查 data/ 目录权限），已中止更新');
    return $state;
}

function ql_update_state_read(string $dataDir): ?array {
    foreach (['update-state.json', 'maintenance.json'] as $f) {
        $raw = @file_get_contents($dataDir . '/' . $f);
        if ($raw === false) continue;
        $d = json_decode($raw, true);
        if (is_array($d)) return $d;
    }
    return null;
}

function ql_maintenance_begin(string $dataDir, array $state = []): array {
    $state += ['phase' => 'preparing', 'started_at' => time()];
    return ql_update_state_write($dataDir, $state);
}

function ql_maintenance_end(string $dataDir): void {
    @unlink($dataDir . '/maintenance.json');
}

/** 校验一组相对路径文件哈希是否全部与期望一致 */
function ql_update_files_match(string $root, array $hashes): bool {
    foreach ($hashes as $rel => $hash) {
        if (!is_string($rel) || !is_string($hash)) return false;
        if (@hash_file('sha256', $root . '/' . $rel) !== $hash) return false;
    }
    return true;
}

/** 备份目录内代码文件哈希表（app/、public/、VERSION、README.md） */
function ql_update_tree_hashes(string $base): array {
    $out = [];
    $walk = function (string $dir, string $rel) use (&$walk, &$out): void {
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            if (is_dir("$dir/$f") && !is_link("$dir/$f")) $walk("$dir/$f", "$rel/$f");
            elseif (is_file("$dir/$f")) $out["$rel/$f"] = (string)@hash_file('sha256', "$dir/$f");
        }
    };
    foreach (['app', 'public'] as $d) if (is_dir("$base/$d")) $walk("$base/$d", $d);
    foreach (['VERSION', 'README.md'] as $f)
        if (is_file("$base/$f")) $out[$f] = (string)@hash_file('sha256', "$base/$f");
    return $out;
}

/** 从备份回滚并校验：恢复 app/public/VERSION/README、删新建文件，
 *  逐文件哈希与备份一致才算成功，否则抛错（维护标记不得解除） */
function ql_update_rollback(string $root, string $backupDir, array $created, ?callable $heartbeat = null): void {
    foreach (['app', 'public'] as $d)
        if (is_dir($backupDir . '/' . $d)) ql_update_copy_tree($backupDir . '/' . $d, $root . '/' . $d, $heartbeat);
    foreach (['VERSION', 'README.md'] as $f)
        if (is_file($backupDir . '/' . $f)) ql_update_copy_tree($backupDir . '/' . $f, $root . '/' . $f, $heartbeat);
    foreach ($created as $rel) if (is_string($rel)) @unlink($root . '/' . $rel);
    $hashes = ql_update_tree_hashes($backupDir);
    if (!$hashes || !ql_update_files_match($root, $hashes))
        throw new RuntimeException('回滚后文件校验不通过');
}

/** 更新异常中断恢复（v1.9.35）：维护标记过期（心跳停滞超过 TTL）时由入口调用。
 *  先抢更新锁——抢不到说明更新进程还活着，继续维护；抢到后按持久化状态二选一：
 *  目标文件哈希全对上则补完收尾（清废弃文件）解除维护；否则从备份回滚并校验
 *  通过才解除。两者都做不到时保留维护标记（状态记 failed），绝不自动放行
 *  新旧混合代码。无状态文件的旧版标记（v1.9.34 以前中断）按 manifest 哈希
 *  校验完整性，通过才解除，否则用标记时间之后生成的最新备份回滚。
 *  返回 true 表示已恢复可正常服务，false 表示仍应维护。 */
function ql_update_recover_stale(string $root): bool {
    $dataDir = $root . '/data';
    $marker = $dataDir . '/maintenance.json';
    clearstatcache(true, $marker);
    if (!is_file($marker)) return true;
    $state = ql_update_state_read($dataDir);
    $phase = is_array($state) ? (string)($state['phase'] ?? '') : '';
    if (in_array($phase, ['completed', 'rolled_back'], true)) { @unlink($marker); return true; }
    $updated = is_array($state)
        ? (int)($state['updated_at'] ?? $state['started_at'] ?? 0) : 0;
    if ($updated <= 0) $updated = (int)@filemtime($marker);
    if (time() - $updated < QL_MAINTENANCE_TTL) return false; // 心跳新鲜，更新进行中
    if (!is_dir($dataDir)) return false;
    $lockFh = @fopen($dataDir . '/update.lock', 'c');
    if (!$lockFh || !flock($lockFh, LOCK_EX | LOCK_NB)) {
        if ($lockFh) fclose($lockFh);
        return false; // 更新进程还活着（只是慢），继续维护
    }
    try {
        // 锁内复读状态，防与刚完成的更新竞态
        $state = ql_update_state_read($dataDir);
        $phase = is_array($state) ? (string)($state['phase'] ?? '') : '';
        if (!is_file($marker) || in_array($phase, ['completed', 'rolled_back'], true)) {
            @unlink($marker);
            return true;
        }
        $heartbeat = function () use ($dataDir, &$state): void {
            static $last = 0;
            if (time() - $last < 10 || !is_array($state)) return;
            $last = time();
            try { $state = ql_update_state_write($dataDir, $state); } catch (Throwable $ignored) {}
        };
        $hasState = is_array($state) && isset($state['phase']);
        if ($hasState) {
            $toVersion = (string)($state['to_version'] ?? '');
            $fromVersion = (string)($state['from_version'] ?? '');
            $hashes = (array)($state['files'] ?? []);
            $created = (array)($state['created'] ?? []);
            $backupDir = $dataDir . '/backups/' . basename((string)($state['backup'] ?? ''));
            // 1) 已全部覆盖且校验通过：补完废弃清理后解除维护
            if ($hashes && ql_current_version() === $toVersion && ql_update_files_match($root, $hashes)) {
                foreach ((array)($state['obsolete'] ?? []) as $rel) {
                    if (!is_string($rel) || isset($hashes[$rel])) continue;
                    if (preg_match('#^(app|public)/[A-Za-z0-9._\-]+(/[A-Za-z0-9._\-]+)*$#', $rel)
                        && is_file($root . '/' . $rel) && !is_link($root . '/' . $rel))
                        @unlink($root . '/' . $rel);
                }
                $state['phase'] = 'completed';
                ql_update_state_write($dataDir, $state);
                @unlink($marker);
                return true;
            }
            // 2) 尚未覆盖任何文件（准备/备份阶段中断）：现行代码未动，核对版本后解除
            if (empty($state['applied']) && in_array($phase, ['preparing', 'backing_up'], true)) {
                if ($fromVersion === '' || ql_current_version() === $fromVersion) {
                    $state['phase'] = 'rolled_back';
                    ql_update_state_write($dataDir, $state);
                    @unlink($marker);
                    return true;
                }
            }
            // 3) 数据库已随新代码迁移、代码却无法补完：回滚会造成代码/结构不一致，
            //    保留维护等人工处理（schema 相同版本间不会触发）
            $dbSchema = ql_update_db_schema_version($root);
            $dbBefore = $state['db_schema_before'] ?? null;
            if ($dbSchema !== null && is_int($dbBefore) && $dbSchema > $dbBefore) {
                $state['phase'] = 'failed';
                $state['error'] = '数据库结构已升级至 v' . $dbSchema . '，代码更新未完成，需人工处理';
                ql_update_state_write($dataDir, $state);
                return false;
            }
            // 4) 从备份回滚，校验通过才解除
            if (is_dir($backupDir . '/app') && is_dir($backupDir . '/public')) {
                $state['phase'] = 'rolling_back';
                $state = ql_update_state_write($dataDir, $state);
                ql_update_rollback($root, $backupDir, $created, $heartbeat);
                if ($fromVersion !== '' && ql_current_version() !== $fromVersion)
                    throw new RuntimeException('回滚后版本号校验不通过');
                $state['phase'] = 'rolled_back';
                ql_update_state_write($dataDir, $state);
                @unlink($marker);
                return true;
            }
            throw new RuntimeException('更新备份不存在，无法自动回滚');
        }
        // 旧版标记无持久化状态：先按 manifest 校验现行代码完整性
        $manifestRaw = @file_get_contents($root . '/app/manifest.json');
        $manifest = $manifestRaw !== false ? json_decode($manifestRaw, true) : null;
        if (is_array($manifest) && ($manifest['version'] ?? null) === ql_current_version()
            && !empty($manifest['files']) && ql_update_files_match($root, (array)$manifest['files'])) {
            @unlink($marker);
            return true;
        }
        // 否则用标记生成之后的新备份回滚（更早的备份可能是上次成功更新的，不动）
        $started = (int)($state['started_at'] ?? $updated);
        $candidates = glob($dataDir . '/backups/update-*', GLOB_ONLYDIR) ?: [];
        usort($candidates, fn($a, $b) => (int)@filemtime($b) <=> (int)@filemtime($a));
        foreach ($candidates as $backupDir) {
            if ((int)@filemtime($backupDir) < $started - 5) continue;
            if (!is_dir($backupDir . '/app') || !is_dir($backupDir . '/public')) continue;
            ql_update_rollback($root, $backupDir, [], $heartbeat);
            @unlink($marker);
            return true;
        }
        return false;
    } catch (Throwable $e) {
        // 恢复失败：保留维护标记并记状态，下个 TTL 后再试；不放行混合代码
        try {
            $failState = is_array($state) ? $state : ['started_at' => $updated];
            $failState['phase'] = 'failed';
            $failState['error'] = $e->getMessage();
            ql_update_state_write($dataDir, $failState);
        } catch (Throwable $ignored) {}
        return false;
    } finally {
        flock($lockFh, LOCK_UN);
        fclose($lockFh);
    }
}

function ql_current_version(): string {
    $v = trim((string)@file_get_contents(__DIR__ . '/../VERSION'));
    return $v !== '' ? $v : '未知';
}

/** 解析 zip 中央目录并逐条校验（不解压先看元数据，防 zip 炸弹/路径穿越/符号链接） */
function ql_update_parse_zip(string $data): array {
    $len = strlen($data); $eocd = -1;
    for ($i = $len - 22; $i >= max(0, $len - 65557); $i--) {
        if (substr($data, $i, 4) === "PK\x05\x06") { $eocd = $i; break; }
    }
    if ($eocd < 0) throw new RuntimeException('不是有效的 zip 更新包');
    $count = unpack('v', substr($data, $eocd + 10, 2))[1];
    $cdSize = unpack('V', substr($data, $eocd + 12, 4))[1];
    $cdOff = unpack('V', substr($data, $eocd + 16, 4))[1];
    if ($count === 0xFFFF || $cdSize === 0xFFFFFFFF || $cdOff === 0xFFFFFFFF)
        throw new RuntimeException('不支持 ZIP64 格式的更新包');
    if ($count === 0) throw new RuntimeException('更新包是空的');
    if ($count > QL_UPDATE_MAX_ENTRIES) throw new RuntimeException('更新包文件过多（上限 ' . QL_UPDATE_MAX_ENTRIES . ' 个）');
    if ($cdOff + $cdSize > $len) throw new RuntimeException('更新包已损坏（目录越界）');

    $entries = []; $total = 0; $p = $cdOff;
    for ($n = 0; $n < $count; $n++) {
        if ($p + 46 > $len || substr($data, $p, 4) !== "PK\x01\x02")
            throw new RuntimeException('更新包已损坏（目录条目异常）');
        $flags  = unpack('v', substr($data, $p + 8, 2))[1];
        $method = unpack('v', substr($data, $p + 10, 2))[1];
        $crc    = unpack('V', substr($data, $p + 16, 4))[1];
        $csize  = unpack('V', substr($data, $p + 20, 4))[1];
        $usize  = unpack('V', substr($data, $p + 24, 4))[1];
        $nlen   = unpack('v', substr($data, $p + 28, 2))[1];
        $elen   = unpack('v', substr($data, $p + 30, 2))[1];
        $clen   = unpack('v', substr($data, $p + 32, 2))[1];
        $extAttr = unpack('V', substr($data, $p + 38, 4))[1];
        $lho    = unpack('V', substr($data, $p + 42, 4))[1];
        $name   = substr($data, $p + 46, $nlen);
        $p += 46 + $nlen + $elen + $clen;

        if ($flags & 0x1) throw new RuntimeException('更新包不能加密');
        if (!in_array($method, [0, 8], true)) throw new RuntimeException('更新包压缩方式不受支持：' . $name);
        if ($csize === 0xFFFFFFFF || $usize === 0xFFFFFFFF || $lho === 0xFFFFFFFF)
            throw new RuntimeException('不支持 ZIP64 格式的更新包');
        // Unix 文件类型：符号链接/设备等一律拒绝，只接受普通文件与目录
        $mode = ($extAttr >> 16) & 0xFFFF;
        if ($mode !== 0) {
            $type = $mode & 0xF000;
            if ($type !== 0 && $type !== 0x8000 && $type !== 0x4000)
                throw new RuntimeException('更新包包含链接或特殊文件，已拒绝：' . $name);
        }
        if (str_ends_with($name, '/')) continue; // 目录条目
        if ($usize > QL_UPDATE_MAX_FILE) throw new RuntimeException('更新包内单个文件过大：' . $name);
        $total += $usize;
        if ($total > QL_UPDATE_MAX_TOTAL) throw new RuntimeException('更新包解压后过大，已拒绝');

        // 本地头必须与中央目录一致，数据范围不越界
        if ($lho + 30 > $len || substr($data, $lho, 4) !== "PK\x03\x04")
            throw new RuntimeException('更新包已损坏（本地头异常）：' . $name);
        $lnlen = unpack('v', substr($data, $lho + 26, 2))[1];
        $lelen = unpack('v', substr($data, $lho + 28, 2))[1];
        if (substr($data, $lho + 30, $lnlen) !== $name)
            throw new RuntimeException('更新包已损坏（文件名不一致）：' . $name);
        $start = $lho + 30 + $lnlen + $lelen;
        if ($start + $csize > $len) throw new RuntimeException('更新包已损坏（数据越界）：' . $name);

        $entries[] = ['name' => $name, 'method' => $method, 'crc' => $crc,
                      'csize' => $csize, 'usize' => $usize, 'offset' => $start];
    }
    if (!$entries) throw new RuntimeException('更新包里没有文件');
    return $entries;
}

/** 规范化包内路径并套白名单：只允许 app/、public/、VERSION、README.md；
 *  data/、scripts/、__MACOSX 等忽略；其余一律拒绝。返回相对路径或 null（忽略） */
function ql_update_safe_path(string $name, string $prefix): ?string {
    if (str_contains($name, "\0") || str_contains($name, '\\'))
        throw new RuntimeException('更新包包含非法路径：' . $name);
    $path = $name;
    if ($prefix !== '') {
        if (!str_starts_with($path, $prefix)) return null; // 包外杂文件忽略
        $path = substr($path, strlen($prefix));
    }
    if ($path === '' || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path))
        throw new RuntimeException('更新包包含非法路径：' . $name);
    $segs = explode('/', $path);
    foreach ($segs as $seg) {
        if ($seg === '' || $seg === '.' || $seg === '..')
            throw new RuntimeException('更新包包含非法路径：' . $name);
        if (!preg_match('/^[A-Za-z0-9._\-]+$/', $seg))
            throw new RuntimeException('更新包包含非法文件名：' . $name);
    }
    $top = $segs[0];
    if (in_array($top, ['data', 'scripts', '__MACOSX'], true) || $path === '.DS_Store')
        return null; // 数据库目录永不覆盖
    if ($path === 'VERSION' || $path === 'README.md') return $path;
    if ($top !== 'app' && $top !== 'public')
        throw new RuntimeException('更新包结构不对（多余的顶层文件）：' . $name);
    if (count($segs) < 2) throw new RuntimeException('更新包结构不对：' . $name);
    // 扩展名白名单：挡数据库/环境文件/脚本等混入
    $base = end($segs);
    if ($base === '.htaccess') return $path;
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    $ok = ['php','js','css','svg','html','htm','json','md','txt','png','jpg','jpeg','gif','webp','ico','woff','woff2','ttf','map','xml'];
    if (!in_array($ext, $ok, true))
        throw new RuntimeException('更新包包含不允许的文件类型：' . $name);
    return $path;
}

function ql_update_extract(string $data, array $entry): string {
    $raw = substr($data, $entry['offset'], $entry['csize']);
    if ($entry['method'] === 8) {
        $raw = @gzinflate($raw);
        if ($raw === false) throw new RuntimeException('更新包解压失败：' . $entry['name']);
    }
    if (strlen($raw) !== $entry['usize'] || (crc32($raw) & 0xFFFFFFFF) !== $entry['crc'])
        throw new RuntimeException('更新包文件校验失败（已损坏）：' . $entry['name']);
    return $raw;
}

function ql_update_copy_tree(string $src, string $dst, ?callable $heartbeat = null): void {
    if (is_dir($src)) {
        if (!is_dir($dst) && !@mkdir($dst, 0775, true) && !is_dir($dst))
            throw new RuntimeException('无法创建目录：' . $dst);
        foreach (scandir($src) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            ql_update_copy_tree($src . '/' . $f, $dst . '/' . $f, $heartbeat);
        }
        return;
    }
    if (!@copy($src, $dst)) throw new RuntimeException('备份/恢复复制失败：' . $src);
    if ($heartbeat) $heartbeat();
}

function ql_update_rm_tree(string $dir): void {
    if (!file_exists($dir)) return;
    if (!is_dir($dir) || is_link($dir)) { @unlink($dir); return; }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        ql_update_rm_tree($dir . '/' . $f);
    }
    @rmdir($dir);
}

/** 原子写：同目录临时文件 + rename，避免写一半被访问到 */
function ql_update_write(string $target, string $content): void {
    $dir = dirname($target);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir))
        throw new RuntimeException('无法创建目录：' . $dir);
    $tmp = $dir . '/.ql-update-' . bin2hex(random_bytes(6)) . '.tmp';
    if (@file_put_contents($tmp, $content) !== strlen($content)) {
        @unlink($tmp);
        throw new RuntimeException('写入失败（检查目录权限）：' . $target);
    }
    if (!@rename($tmp, $target)) {
        // Windows/跨设备兜底
        if (!@copy($tmp, $target)) { @unlink($tmp); throw new RuntimeException('覆盖失败：' . $target); }
        @unlink($tmp);
    }
}

/** 当前数据库结构版本（schema_migrations 最大值）；无库/读不到返回 null（不拦截） */
function ql_update_db_schema_version(string $root): ?int {
    $dbFile = $root . '/data/quizlab.sqlite';
    if (!is_file($dbFile) || !extension_loaded('pdo_sqlite')) return null;
    try {
        $pdo = new PDO('sqlite:' . $dbFile);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $v = $pdo->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn();
        return $v === false || $v === null ? null : (int)$v;
    } catch (Throwable $e) { return null; }
}

/** 校验 app/manifest.json（v1.9.3 起随包提供；旧包没有则跳过、照常接受）。
 *  manifest 放在 app/ 内是因为旧版更新器路径白名单只放行 app/、public/、VERSION、
 *  README.md，顶层 manifest.json 会让旧站整包拒绝、断掉升级路径。
 *  校验：版本与 VERSION 一致、必需文件齐全、files 哈希逐个对上且包内文件无多无少
 *  （manifest 自身不计哈希）、废弃清单只含 app/ 或 public/ 下的已知文件路径。
 *  返回解析后的 manifest 数组；无 manifest 返回 null。 */
function ql_update_validate_manifest(array $contents, string $toVersion): ?array {
    if (!isset($contents['app/manifest.json'])) return null;
    $m = json_decode($contents['app/manifest.json'], true);
    if (!is_array($m)) throw new RuntimeException('更新包 manifest.json 不是合法 JSON，已拒绝');
    if (($m['version'] ?? null) !== $toVersion)
        throw new RuntimeException('更新包 manifest 版本与 VERSION 不一致，已拒绝');
    if (!is_int($m['schema_version'] ?? null) || $m['schema_version'] < 1)
        throw new RuntimeException('更新包 manifest 缺少合法的 schema_version，已拒绝');
    foreach ((array)($m['required_files'] ?? []) as $r)
        if (!is_string($r) || !isset($contents[$r]))
            throw new RuntimeException('更新包缺少 manifest 声明的必需文件：' . (is_string($r) ? $r : '?'));
    $listed = (array)($m['files'] ?? []);
    foreach ($listed as $rel => $hash) {
        if (!isset($contents[$rel]))
            throw new RuntimeException('更新包缺少 manifest 声明的文件：' . $rel);
        if (!is_string($hash) || !hash_equals(strtolower($hash), hash('sha256', $contents[$rel])))
            throw new RuntimeException('更新包文件哈希校验失败（包已损坏或被篡改）：' . $rel);
    }
    foreach (array_keys($contents) as $rel)
        if ($rel !== 'app/manifest.json' && !isset($listed[$rel]))
            throw new RuntimeException('更新包包含 manifest 未声明的文件：' . $rel);
    foreach ((array)($m['obsolete_files'] ?? []) as $rel) {
        // 废弃清理只允许 app/、public/ 下的普通文件路径，永不碰 data/ 与核心文件
        if (!is_string($rel) || isset($contents[$rel])
            || !preg_match('#^(app|public)/[A-Za-z0-9._\-]+(/[A-Za-z0-9._\-]+)*$#', $rel)
            || str_contains($rel, '..'))
            throw new RuntimeException('更新包 manifest 废弃清单包含非法路径：' . (is_string($rel) ? $rel : '?'));
    }
    return $m;
}

/** 执行更新。$zipData 为上传包内容。成功返回结果数组，失败抛 RuntimeException（已回滚） */
function ql_apply_update(string $zipData): array {
    $root = dirname(__DIR__);
    $fromVersion = ql_current_version();

    // 1) 解析 + 路径白名单 + 重复检测
    $entries = ql_update_parse_zip($zipData);
    $names = array_column($entries, 'name');
    $prefix = '';
    if (!in_array('VERSION', $names, true) && in_array('quizlab/VERSION', $names, true))
        $prefix = 'quizlab/';
    $files = []; $ignored = 0;
    foreach ($entries as $e) {
        $rel = ql_update_safe_path($e['name'], $prefix);
        if ($rel === null) { $ignored++; continue; }
        if (isset($files[$rel])) throw new RuntimeException('更新包包含重复文件：' . $rel);
        $files[$rel] = $e;
    }

    // 2) 结构与版本校验
    // style.css 已拆到 public/assets/css/（v1.9.72），新版更新器不再要求它；
    // 旧包带 style.css 照常接受，css 完整性见 3.7。
    $required = ['VERSION','README.md','app/lib.php','app/xlsx.php','app/update.php',
                 'public/index.php','public/api.php','public/assets/app.js'];
    foreach ($required as $r)
        if (!isset($files[$r])) throw new RuntimeException('更新包缺少必需文件：' . $r . '（请上传完整的 QuizLab 更新包）');
    $toVersion = trim(ql_update_extract($zipData, $files['VERSION']));
    if (!preg_match('/^\d+\.\d+\.\d+([\-+][A-Za-z0-9.\-]+)?$/', $toVersion))
        throw new RuntimeException('更新包版本号不合法：' . $toVersion);

    // 3) 全部解压到内存并校验 PHP 语法（写盘前发现坏包，零风险）
    $contents = [];
    foreach ($files as $rel => $e) {
        $c = ql_update_extract($zipData, $e);
        if ($c === '' && $rel !== 'README.md') throw new RuntimeException('更新包文件为空：' . $rel);
        if (str_ends_with($rel, '.php')) {
            try { token_get_all($c, TOKEN_PARSE); }
            catch (ParseError $err) { throw new RuntimeException('更新包 PHP 语法错误：' . $rel . '（' . $err->getMessage() . '）'); }
        }
        $contents[$rel] = $c;
    }

    // 3.5) 模块化布局完整性（v1.9.1 起 app/core/ + app/modules/）：
    // 旧布局包（api.php/lib.php 自包含、无 core/modules）照常接受，装上后残留的
    // 新模块文件不被旧代码加载、无影响；但只要包是新布局——带任一 core/modules
    // 文件，或 api.php/lib.php 已引用它们——就必须带齐全部模块文件，
    // 防半套新代码落盘后 require 找不到文件。旧版更新器装新包不受影响：
    // 新文件都在 app/ 白名单内、旧必需清单文件一个不少。
    $modular = str_contains($contents['public/api.php'], 'app/modules/')
        || str_contains($contents['app/lib.php'], 'core/');
    if (!$modular)
        foreach (array_keys($files) as $rel)
            if (str_starts_with($rel, 'app/core/') || str_starts_with($rel, 'app/modules/'))
                { $modular = true; break; }
    if ($modular) {
        $moduleFiles = ['app/core/database.php','app/core/http.php','app/core/auth.php',
            'app/core/questions.php','app/core/grading.php','app/core/import_support.php',
            'app/core/chapter_sort.php','app/core/logs.php','app/core/attempts.php',
            'app/modules/auth.php','app/modules/bank.php','app/modules/practice_exam.php',
            'app/modules/import_export.php','app/modules/records.php','app/modules/admin.php'];
        foreach ($moduleFiles as $r)
            if (!isset($files[$r]))
                throw new RuntimeException('更新包缺少必需文件：' . $r . '（模块化版本须带齐 app/core 与 app/modules，请上传完整的 QuizLab 更新包）');
    }

    // 3.6) 前端模块化布局完整性（v1.9.2 起 public/assets/js/）：同 3.5 理由，
    // 旧布局包（app.js 自包含、index.php 不引用 assets/js/）照常接受，装上后残留的
    // js 模块文件不被旧 index.php 加载、无影响；新布局包必须带齐全部前端模块，
    // 防半套落盘后页面 script 404 白屏。旧版更新器装新包不受影响：新文件都在
    // public/ 白名单内（.js 扩展名放行）、旧必需清单含的 app.js 外壳保留。
    $feModular = str_contains($contents['public/index.php'], 'js/core.js');
    if (!$feModular)
        foreach (array_keys($files) as $rel)
            if (str_starts_with($rel, 'public/assets/js/'))
                { $feModular = true; break; }
    if ($feModular) {
        $feFiles = ['public/assets/js/core.js','public/assets/js/icons.js','public/assets/js/components.js',
            'public/assets/js/state.js','public/assets/js/methods-core.js','public/assets/js/methods-home.js',
            'public/assets/js/methods-practice.js','public/assets/js/methods-exam.js',
            'public/assets/js/methods-bank.js','public/assets/js/methods-records.js',
            'public/assets/js/methods-admin.js','public/assets/js/pages-auth.js',
            'public/assets/js/pages-layout.js','public/assets/js/pages-quiz.js',
            'public/assets/js/pages-home.js','public/assets/js/pages-exam.js',
            'public/assets/js/pages-bank.js','public/assets/js/pages-records.js',
            'public/assets/js/pages-admin.js','public/assets/js/pages-config.js'];
        foreach ($feFiles as $r)
            if (!isset($files[$r]))
                throw new RuntimeException('更新包缺少必需文件：' . $r . '（前端模块化版本须带齐 public/assets/js，请上传完整的 QuizLab 更新包）');
    }

    // 3.7) 样式拆分布局完整性（v1.9.72 起 public/assets/css/）：同 3.6 理由，
    // 旧布局包（index.php 引用 style.css、无 assets/css/）照常接受；新布局包
    // 必须带齐八个样式文件，防半套落盘后页面无样式。旧版更新器装新包不受
    // 影响：新文件都在 public/ 白名单内（.css 扩展名放行），且包内仍保留
    // style.css 兼容文件满足旧必需清单。
    $cssModular = str_contains($contents['public/index.php'], 'css/tokens.css');
    if (!$cssModular)
        foreach (array_keys($files) as $rel)
            if (str_starts_with($rel, 'public/assets/css/'))
                { $cssModular = true; break; }
    if ($cssModular) {
        $cssFiles = ['public/assets/css/tokens.css','public/assets/css/base.css',
            'public/assets/css/layout.css','public/assets/css/components.css',
            'public/assets/css/auth.css','public/assets/css/practice.css',
            'public/assets/css/admin.css','public/assets/css/responsive.css'];
        foreach ($cssFiles as $r)
            if (!isset($files[$r]))
                throw new RuntimeException('更新包缺少必需文件：' . $r . '（样式拆分版本须带齐 public/assets/css，请上传完整的 QuizLab 更新包）');
    }

    // 3.8) manifest 校验（v1.9.3 起）：哈希/必需文件/废弃清单；旧包无 manifest 跳过。
    // 数据库版本降级拦截：包声明的 schema_version 低于当前数据库结构版本时，
    // 旧代码可能读不懂新结构，明确拒绝而不是装上再坏（无 manifest 的旧包无法判断，
    // 维持原有行为照常接受，降级前请自行备份）。
    $manifest = ql_update_validate_manifest($contents, $toVersion);
    if ($manifest !== null) {
        $dbSchema = ql_update_db_schema_version($root);
        if ($dbSchema !== null && $manifest['schema_version'] < $dbSchema)
            throw new RuntimeException('更新包数据库结构版本 v' . $manifest['schema_version']
                . ' 低于当前数据库 v' . $dbSchema . '，降级可能不兼容，已拒绝（请上传不低于当前结构版本的更新包）');
    }

    // 4) 可写性预检 + 更新锁（防并发更新）
    foreach (['app', 'public', 'public/assets'] as $d)
        if (!is_writable($root . '/' . $d))
            throw new RuntimeException('目录不可写，无法更新：' . $d . '（请在宝塔把站点目录权限给 PHP 运行用户）');
    $dataDir = $root . '/data';
    if (!is_dir($dataDir)) @mkdir($dataDir, 0775, true);
    if (!is_dir($dataDir) || !is_writable($dataDir))
        throw new RuntimeException('data/ 目录不可写，无法写入更新状态，已中止更新');
    $lockFh = @fopen($dataDir . '/update.lock', 'c');
    if (!$lockFh || !flock($lockFh, LOCK_EX | LOCK_NB))
        throw new RuntimeException('已有更新正在进行，请稍后再试');

    // 持久化更新状态（v1.9.35）：动任何代码文件之前先把阶段/版本/备份名/
    // 目标哈希/新建清单落盘并读回校验，写失败直接中止（不裸奔覆盖）；
    // 此后全部请求在入口 503（含更新接口，防新代码在维护中连库迁移），
    // 只有完成校验或回滚校验通过才解除维护，进程被杀则靠状态自动恢复。
    $backupName = 'update-' . date('Ymd-His') . '-v' . preg_replace('/[^A-Za-z0-9.\-]/', '_', $fromVersion);
    $backupDir = $dataDir . '/backups/' . $backupName;
    if (file_exists($backupDir)) { $backupDir .= '-' . bin2hex(random_bytes(3)); $backupName = basename($backupDir); }
    $created = [];
    foreach (array_keys($contents) as $rel) if (!file_exists($root . '/' . $rel)) $created[] = $rel;
    $state = [
        'phase' => 'backing_up', 'from_version' => $fromVersion, 'to_version' => $toVersion,
        'backup' => $backupName, 'started_at' => time(), 'updated_at' => time(),
        'files' => array_map(fn($c) => hash('sha256', $c), $contents),
        'created' => $created, 'applied' => [],
        'obsolete' => array_values((array)($manifest['obsolete_files'] ?? [])),
        'db_schema_before' => ql_update_db_schema_version($root),
        'target_schema' => $manifest['schema_version'] ?? null,
    ];
    try {
        $state = ql_update_state_write($dataDir, $state);
    } catch (Throwable $e) {
        flock($lockFh, LOCK_UN); fclose($lockFh);
        throw $e;
    }
    $applied = []; $removed = []; $finished = false;
    $heartbeat = function () use ($dataDir, &$state): void {
        static $last = 0;
        if (time() - $last < 10) return;
        $last = time();
        try { $state = ql_update_state_write($dataDir, $state); } catch (Throwable $ignored) {}
    };
    // 进程异常终止（fatal/OOM 等 catch 接不住的）时把状态标为中断且心跳过期，
    // 下一个请求立即触发自动恢复，而不是等满 TTL；正常完成/回滚后 $finished 置真不触发
    register_shutdown_function(function () use ($dataDir, &$state, &$finished): void {
        if ($finished) return;
        try {
            $state['phase'] = 'interrupted';
            $state['updated_at'] = time() - QL_MAINTENANCE_TTL - 1;
            ql_update_state_write($dataDir, $state, false);
        } catch (Throwable $ignored) {}
    });
    try {
        // 5) 备份当前代码（app/public/VERSION/README，不含 data）；备份目录同样做访问保护
        foreach (['app', 'public'] as $d) ql_update_copy_tree($root . '/' . $d, $backupDir . '/' . $d, $heartbeat);
        foreach (['VERSION', 'README.md'] as $f)
            if (is_file($root . '/' . $f)) ql_update_copy_tree($root . '/' . $f, $backupDir . '/' . $f, $heartbeat);
        if (function_exists('ql_ensure_data_protection')) ql_ensure_data_protection($dataDir);

        // 6) 覆盖（VERSION 最后写：中途失败时版本号仍是旧的）；每覆盖一个文件
        //    就持久化 applied 清单，中断恢复据此判断进度
        $state['phase'] = 'applying';
        $state = ql_update_state_write($dataDir, $state);
        $order = array_keys($contents);
        usort($order, fn($a, $b) => ($a === 'VERSION') <=> ($b === 'VERSION'));
        foreach ($order as $rel) {
            ql_update_write($root . '/' . $rel, $contents[$rel]);
            $applied[] = $rel;
            $state['applied'] = $applied;
            $state = ql_update_state_write($dataDir, $state);
        }

        // 7) 验证：版本号对上、每个文件哈希一致
        $state['phase'] = 'verifying';
        $state = ql_update_state_write($dataDir, $state);
        if (ql_current_version() !== $toVersion)
            throw new RuntimeException('更新后版本号校验失败');
        if (!ql_update_files_match($root, $state['files']))
            throw new RuntimeException('更新后文件校验失败');

        // 7.5) 清理 manifest 声明的废弃文件（历史版本残留，如旧 logo.svg、已移除的
        // 内嵌字体分片）：只删清单内 app/、public/ 下的普通文件，备份里留有副本；
        // 单个删不掉不算更新失败，留着无影响。空目录顺手收掉（rmdir 只删空的）。
        foreach ((array)($manifest['obsolete_files'] ?? []) as $rel) {
            $target = $root . '/' . $rel;
            if (is_file($target) && !is_link($target) && @unlink($target)) {
                $removed[] = $rel;
                $dir = dirname($target);
                while ($dir !== $root && str_starts_with($dir, $root . '/') && @rmdir($dir))
                    $dir = dirname($dir);
            }
        }
        // 完成：先持久化 completed 再解除维护（两步之间被杀，入口见 completed 直接放行）
        $state['phase'] = 'completed';
        $state = ql_update_state_write($dataDir, $state);
        ql_maintenance_end($dataDir);
        $finished = true;
    } catch (Throwable $err) {
        // 8) 回滚：恢复备份、删除新建文件、逐文件校验；校验通过才解除维护，
        //    回滚也失败则保留维护标记（状态 failed），不放行新旧混合代码
        $rollbackErr = '';
        try {
            $state['phase'] = 'rolling_back';
            try { $state = ql_update_state_write($dataDir, $state); } catch (Throwable $ignored) {}
            if ($applied === [] && ql_current_version() === $fromVersion) {
                // 尚未覆盖任何文件就失败（备份阶段等）：现行代码未动，核对版本即算回滚完成
            } elseif (is_dir($backupDir . '/app') && is_dir($backupDir . '/public')) {
                ql_update_rollback($root, $backupDir, $created, $heartbeat);
                if (ql_current_version() !== $fromVersion)
                    throw new RuntimeException('回滚后版本号校验不通过');
            } else {
                throw new RuntimeException('更新备份不存在，无法回滚');
            }
            $state['phase'] = 'rolled_back';
            try { $state = ql_update_state_write($dataDir, $state); } catch (Throwable $ignored) {}
            ql_maintenance_end($dataDir);
            $finished = true;
        } catch (Throwable $re) {
            $rollbackErr = '；回滚也失败（' . $re->getMessage() . '），站点保持维护状态，备份在 data/backups/' . basename($backupDir);
            try {
                $state['phase'] = 'failed';
                $state['error'] = $err->getMessage() . $rollbackErr;
                ql_update_state_write($dataDir, $state);
            } catch (Throwable $ignored) {}
            $finished = true; // 状态已记 failed，不让 shutdown 再改成 interrupted
        }
        flock($lockFh, LOCK_UN); fclose($lockFh);
        throw new RuntimeException('更新失败' . ($rollbackErr === '' ? '，已回滚到 v' . $fromVersion : '') . '：' . $err->getMessage() . $rollbackErr);
    }
    flock($lockFh, LOCK_UN); fclose($lockFh);

    // 9) 只保留最近几份备份
    $backups = glob($dataDir . '/backups/update-*', GLOB_ONLYDIR) ?: [];
    sort($backups);
    while (count($backups) > QL_UPDATE_KEEP_BACKUPS) ql_update_rm_tree(array_shift($backups));

    return ['ok' => true, 'from_version' => $fromVersion, 'to_version' => $toVersion,
            'files' => count($applied), 'ignored' => $ignored,
            'removed_obsolete' => count($removed),
            'schema_version' => $manifest['schema_version'] ?? null,
            'backup' => 'data/backups/' . basename($backupDir)];
}

/** GitHub 版本检测与一键更新（v1.9.77）：仓库写死，不接受传入 URL（防 SSRF）；
 *  检测结果缓存 6 小时存 settings，管理员进后台时由前端异步触发（懒检测，
 *  无常驻进程）；下载包先对 GitHub 资产 SHA-256 digest，再走 ql_apply_update
 *  原有 manifest 哈希/备份/回滚流程。开关 update_check_enabled=0 时完全不外联。 */
const QL_GITHUB_REPO = 'jiandan2020/quizlab';
const QL_UPDATE_CHECK_TTL = 21600;   // 检测缓存 6 小时

/** 解析 GitHub latest release 响应（纯函数，回归可测）：结构/命名/地址不合规返回 null */
function ql_update_parse_release(array $d, string $current): ?array {
    if (!empty($d['draft']) || !empty($d['prerelease'])) return null;
    $tag = (string)($d['tag_name'] ?? '');
    if (!preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $m)) return null;
    $version = $m[1];
    $assetName = 'quizlab-v' . $version . '.zip';
    $expectUrl = 'https://github.com/' . QL_GITHUB_REPO . '/releases/download/' . $tag . '/' . $assetName;
    $asset = null;
    foreach ((array)($d['assets'] ?? []) as $a) {
        if (is_array($a) && ($a['name'] ?? '') === $assetName) { $asset = $a; break; }
    }
    if (!$asset || ($asset['browser_download_url'] ?? '') !== $expectUrl) return null;
    $size = (int)($asset['size'] ?? 0);
    if ($size <= 0 || $size > QL_UPDATE_MAX_UPLOAD) return null;
    $digest = (string)($asset['digest'] ?? '');
    if ($digest !== '' && !preg_match('/^sha256:[0-9a-f]{64}$/', $digest)) return null;
    $notes = trim((string)($d['body'] ?? ''));
    if (function_exists('mb_substr')) $notes = mb_substr($notes, 0, 2000, 'UTF-8');
    else $notes = substr($notes, 0, 6000);
    return [
        'version' => $version,
        'has_update' => version_compare($version, $current, '>'),
        'asset_name' => $assetName,
        'asset_size' => $size,
        'asset_digest' => $digest,
        'download_url' => $expectUrl,
        'release_url' => 'https://github.com/' . QL_GITHUB_REPO . '/releases/tag/' . $tag,
        'published_at' => (string)($d['published_at'] ?? ''),
        'notes' => $notes,
    ];
}

/** 受限 HTTPS GET：手动跟随重定向（≤3 跳），每跳校验主机白名单；超限/失败抛错 */
function ql_update_http_get(string $url, int $timeout, int $maxBytes, array $headers = []): string {
    $hosts = ['api.github.com', 'github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'];
    for ($hop = 0; $hop <= 3; $hop++) {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || !in_array($parts['host'] ?? '', $hosts, true))
            throw new RuntimeException('更新地址不合法，已拒绝');
        $ctx = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => $timeout, 'follow_location' => 0,
                       'ignore_errors' => true,
                       'header' => implode("\r\n", array_merge(
                           ['User-Agent: QuizLab-Updater', 'Accept: application/vnd.github+json'], $headers))],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $fh = @fopen($url, 'rb', false, $ctx);
        if ($fh === false) throw new RuntimeException('无法连接 GitHub（网络不通或超时）');
        $meta = stream_get_meta_data($fh);
        $status = 0; $location = '';
        foreach ((array)($meta['wrapper_data'] ?? []) as $h) {
            if (preg_match('#^HTTP/\S+ (\d+)#', (string)$h, $m)) $status = (int)$m[1];
            if (stripos((string)$h, 'Location:') === 0) $location = trim(substr((string)$h, 9));
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
            fclose($fh);
            $url = $location;
            continue;
        }
        if ($status !== 200) { fclose($fh); throw new RuntimeException('GitHub 返回 HTTP ' . $status); }
        $data = stream_get_contents($fh, $maxBytes + 1);
        fclose($fh);
        if ($data === false || strlen($data) > $maxBytes)
            throw new RuntimeException('GitHub 响应过大，已拒绝');
        return $data;
    }
    throw new RuntimeException('GitHub 重定向次数过多，已拒绝');
}

function ql_update_setting_set(string $k, string $v): void {
    db()->prepare("INSERT INTO settings VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value")
        ->execute([$k, $v]);
}

/** 检测最新版：缓存未过期直接返回；$force 跳过缓存。失败时有缓存回缓存+error，无缓存只回 error */
function ql_update_check(bool $force = false): array {
    $current = ql_current_version();
    $enabled = setting('update_check_enabled', '1') === '1';
    $dismissed = setting('update_dismissed_version', '');
    $base = ['enabled' => $enabled, 'current_version' => $current, 'dismissed_version' => $dismissed];
    if (!$enabled) return $base + ['has_update' => false];
    $cached = json_decode(setting('update_check_cache', ''), true);
    $checkedAt = (int)setting('update_check_at', '0');
    if (!$force && is_array($cached) && time() - $checkedAt < QL_UPDATE_CHECK_TTL)
        return $base + $cached + ['checked_at' => $checkedAt, 'cached' => true];
    try {
        $raw = ql_update_http_get('https://api.github.com/repos/' . QL_GITHUB_REPO . '/releases/latest', 5, 262144);
        $d = json_decode($raw, true);
        $info = is_array($d) ? ql_update_parse_release($d, $current) : null;
        if ($info === null) throw new RuntimeException('GitHub 最新 Release 结构异常，已忽略');
        ql_update_setting_set('update_check_cache', (string)json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        ql_update_setting_set('update_check_at', (string)time());
        return $base + $info + ['checked_at' => time(), 'cached' => false];
    } catch (Throwable $e) {
        if (is_array($cached))
            return $base + $cached + ['checked_at' => $checkedAt, 'cached' => true, 'check_error' => $e->getMessage()];
        return $base + ['has_update' => false, 'check_error' => $e->getMessage()];
    }
}

/** 一键安装前置校验（纯函数，回归可测）：最新检测必须成功（缓存仅供展示，
 *  刷新失败禁止安装）、必须有 SHA-256 digest、且与用户确认的版本/摘要一致 */
function ql_update_assert_installable(array $info, string $expectVersion, string $expectDigest): void {
    if (empty($info['enabled'])) throw new RuntimeException('自动检测更新已关闭');
    if (!empty($info['check_error']))
        throw new RuntimeException('最新检测失败，已禁止一键安装（可手动上传更新包）：' . $info['check_error']);
    if (empty($info['has_update']))
        throw new RuntimeException('当前已是最新版 v' . ($info['current_version'] ?? ''));
    if (($info['asset_digest'] ?? '') === '')
        throw new RuntimeException('GitHub 未提供更新包 SHA-256 摘要，已禁止一键安装（可手动上传更新包）');
    if ($expectVersion === '' || $expectDigest === ''
        || !hash_equals((string)$info['version'], $expectVersion)
        || !hash_equals((string)$info['asset_digest'], $expectDigest))
        throw new RuntimeException('最新版本已变化（当前 v' . ($info['version'] ?? '?') . '），请重新确认后再更新');
}

/** 一键更新：强制刷新检测 → 与确认版本/摘要比对 → 下载 → 对 digest → ql_apply_update */
function ql_update_from_github(string $expectVersion, string $expectDigest): array {
    $info = ql_update_check(true);
    ql_update_assert_installable($info, $expectVersion, $expectDigest);
    $zip = ql_update_http_get((string)$info['download_url'], 60, QL_UPDATE_MAX_UPLOAD);
    if (strlen($zip) !== (int)$info['asset_size'])
        throw new RuntimeException('更新包大小与 GitHub 记录不一致，已拒绝');
    $digest = (string)$info['asset_digest'];
    if (!hash_equals(substr($digest, 7), hash('sha256', $zip)))
        throw new RuntimeException('更新包 SHA-256 与 GitHub 记录不一致，已拒绝');
    $result = ql_apply_update($zip);
    $result['package_sha256'] = hash('sha256', $zip);
    $result['source'] = 'github';
    ql_update_setting_set('update_check_cache', '');
    ql_update_setting_set('update_check_at', '0');
    ql_update_setting_set('update_dismissed_version', '');
    return $result;
}
