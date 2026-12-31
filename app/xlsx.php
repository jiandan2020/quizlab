<?php
declare(strict_types=1);
/** 纯 PHP xlsx / csv 读写：不依赖 ZipArchive、SimpleXML（仅 zlib）。 */

/* ---------- zip 基础 ---------- */
/** xlsx 解压安全上限（v1.9.35，参考更新器 QL_UPDATE_* 三档）：
 *  条目数/单条目解压/累计解压/压缩包本体四重限制，中央目录元数据先行
 *  校验、gzinflate 带 max_length 实际限流，异常压缩包（zip 炸弹/截断/
 *  边界伪造/CRC 不符）明确抛错；正常题库 xlsx（数千题）远低于上限。 */
const QL_XLSX_MAX_ENTRIES = 500;                 // 条目数上限
const QL_XLSX_MAX_ENTRY = 32 * 1024 * 1024;      // 单条目解压上限 32MB
const QL_XLSX_MAX_TOTAL = 64 * 1024 * 1024;      // 累计解压上限 64MB
const QL_XLSX_MAX_ARCHIVE = 32 * 1024 * 1024;    // 压缩包本体上限 32MB
const QL_XLSX_MAX_ROWS = 100000;                 // 工作表行数上限
const QL_XLSX_MAX_COL = 1024;                    // 单行列数上限（选项最多 Z 列，远够）

function zip_entries(string $data): array {
    $len = strlen($data);
    if ($len > QL_XLSX_MAX_ARCHIVE) throw new RuntimeException('xlsx 文件过大（上限 32MB）');
    // 找 End of Central Directory
    $eocd = -1;
    for ($i = $len - 22; $i >= max(0, $len - 65557); $i--) {
        if (substr($data, $i, 4) === "PK\x05\x06") { $eocd = $i; break; }
    }
    if ($eocd < 0) throw new RuntimeException('不是有效的 xlsx/zip 文件');
    $count = unpack('v', substr($data, $eocd + 10, 2))[1];
    $cdSize = unpack('V', substr($data, $eocd + 12, 4))[1];
    $cdOff = unpack('V', substr($data, $eocd + 16, 4))[1];
    if ($count === 0xFFFF || $cdSize === 0xFFFFFFFF || $cdOff === 0xFFFFFFFF)
        throw new RuntimeException('不支持 ZIP64 格式的 xlsx 文件');
    if ($count > QL_XLSX_MAX_ENTRIES)
        throw new RuntimeException('xlsx 内文件过多（上限 ' . QL_XLSX_MAX_ENTRIES . ' 个），已拒绝');
    if ($cdOff + $cdSize > $len || $cdOff > $eocd)
        throw new RuntimeException('xlsx 文件已损坏（目录越界）');
    $out = []; $p = $cdOff; $total = 0;
    for ($n = 0; $n < $count; $n++) {
        if ($p + 46 > $len || substr($data, $p, 4) !== "PK\x01\x02")
            throw new RuntimeException('xlsx 文件已损坏（目录条目异常）');
        $flags  = unpack('v', substr($data, $p + 8, 2))[1];
        $method = unpack('v', substr($data, $p + 10, 2))[1];
        $crc    = unpack('V', substr($data, $p + 16, 4))[1];
        $csize  = unpack('V', substr($data, $p + 20, 4))[1];
        $usize  = unpack('V', substr($data, $p + 24, 4))[1];
        $nlen   = unpack('v', substr($data, $p + 28, 2))[1];
        $elen   = unpack('v', substr($data, $p + 30, 2))[1];
        $clen   = unpack('v', substr($data, $p + 32, 2))[1];
        $lho    = unpack('V', substr($data, $p + 42, 4))[1];
        if ($p + 46 + $nlen + $elen + $clen > $len)
            throw new RuntimeException('xlsx 文件已损坏（目录条目越界）');
        $name   = substr($data, $p + 46, $nlen);
        $p += 46 + $nlen + $elen + $clen;
        if ($flags & 0x1) throw new RuntimeException('xlsx 文件不能加密');
        if (!in_array($method, [0, 8], true)) throw new RuntimeException('xlsx 压缩方式不受支持：' . $name);
        if ($csize === 0xFFFFFFFF || $usize === 0xFFFFFFFF || $lho === 0xFFFFFFFF)
            throw new RuntimeException('不支持 ZIP64 格式的 xlsx 文件');
        if (str_ends_with($name, '/')) continue; // 目录条目
        if ($usize > QL_XLSX_MAX_ENTRY)
            throw new RuntimeException('xlsx 内单个文件解压后过大（上限 32MB）：' . $name);
        $total += $usize;
        if ($total > QL_XLSX_MAX_TOTAL)
            throw new RuntimeException('xlsx 解压后过大（上限 64MB），已拒绝');
        // 本地头必须与中央目录一致，数据范围不越界
        if ($lho + 30 > $len || substr($data, $lho, 4) !== "PK\x03\x04")
            throw new RuntimeException('xlsx 文件已损坏（本地头异常）：' . $name);
        $lnlen = unpack('v', substr($data, $lho + 26, 2))[1];
        $lelen = unpack('v', substr($data, $lho + 28, 2))[1];
        if ($lho + 30 + $lnlen + $lelen > $len || substr($data, $lho + 30, $lnlen) !== $name)
            throw new RuntimeException('xlsx 文件已损坏（文件名不一致）：' . $name);
        $start = $lho + 30 + $lnlen + $lelen;
        if ($start + $csize > $len)
            throw new RuntimeException('xlsx 文件已损坏（数据越界）：' . $name);
        $raw = substr($data, $start, $csize);
        if ($method === 8) {
            // max_length 实际限流：声明大小撒谎也撑不过上限 +1 字节
            $raw = @gzinflate($raw, QL_XLSX_MAX_ENTRY + 1);
            if ($raw === false) throw new RuntimeException('xlsx 解压失败：' . $name);
            if (strlen($raw) > QL_XLSX_MAX_ENTRY)
                throw new RuntimeException('xlsx 内单个文件解压后过大（上限 32MB）：' . $name);
        }
        if (strlen($raw) !== $usize || (crc32($raw) & 0xFFFFFFFF) !== $crc)
            throw new RuntimeException('xlsx 文件校验失败（已损坏）：' . $name);
        $out[$name] = $raw;
    }
    return $out;
}

function zip_build(array $files): string {
    // $files: name => content，store 方式（不压缩，兼容所有解压端）
    $out = ''; $cd = ''; $now = time();
    $dosTime = ((int)date('H', $now) << 11) | ((int)date('i', $now) << 5) | intdiv((int)date('s', $now), 2);
    $dosDate = (((int)date('Y', $now) - 1980) << 9) | ((int)date('n', $now) << 5) | (int)date('j', $now);
    foreach ($files as $name => $content) {
        $crc = crc32($content); $size = strlen($content); $offset = strlen($out);
        $out .= "PK\x03\x04" . pack('vvvvvVVVvv', 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size, strlen($name), 0)
              . $name . $content;
        $cd .= "PK\x01\x02" . pack('vvvvvvVVVvvvvvVV', 20, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size,
                strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
    }
    $cdOff = strlen($out);
    return $out . $cd . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($cd), $cdOff, 0);
}

/* ---------- xlsx 读 ---------- */
function xml_texts(string $xml, string $tag): array {
    // 提取每个 <$tag ...>...</$tag> 内所有 <t> 文本拼接
    $out = [];
    if (preg_match_all('/<' . $tag . '(?:\s[^>]*)?>(.*?)<\/' . $tag . '>/s', $xml, $m)) {
        foreach ($m[1] as $inner) {
            $txt = '';
            if (preg_match_all('/<t(?:\s[^>]*)?>(.*?)<\/t>/s', $inner, $tm))
                foreach ($tm[1] as $t) $txt .= html_entity_decode($t, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $out[] = $txt;
        }
    }
    return $out;
}

/** 把 rels 的 Target 规范化成 zip 内路径（相对 xl/、绝对 /xl/…、./ ../ 均可） */
function xlsx_target_path(string $target): string {
    $target = str_replace('\\', '/', trim($target));
    $target = explode('#', $target)[0];
    if ($target === '') return '';
    $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
    $parts = [];
    foreach (explode('/', $path) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') { array_pop($parts); continue; }
        $parts[] = $seg;
    }
    return implode('/', $parts);
}

/**
 * 按 xl/workbook.xml 里第一个 <sheet> 的 r:id，经 xl/_rels/workbook.xml.rels
 * 定位第一个工作表的 zip 内路径。sheet 文件名不一定是 sheet1.xml
 * （如删表/调序后首表可能是 sheet2.xml），不能写死。
 * workbook/rels 缺失或对不上时返回 null，由调用方回退 sheet1.xml。
 */
function xlsx_first_sheet_path(array $files): ?string {
    $wb = $files['xl/workbook.xml'] ?? null;
    $rels = $files['xl/_rels/workbook.xml.rels'] ?? null;
    if ($wb === null || $rels === null) return null;
    // 第一个 <sheet ...>（\b 排除 <sheets>/<sheetPr>/<sheetViews>），取其 r:id
    if (!preg_match('/<(?:[A-Za-z_][\w.-]*:)?sheet\b[^>]*>/s', $wb, $sm)) return null;
    if (!preg_match('/\br:id\s*=\s*(["\'])([^"\']+)\1/', $sm[0], $im)
        && !preg_match('/\bid\s*=\s*(["\'])([^"\']+)\1/', $sm[0], $im)) return null;
    $rid = html_entity_decode($im[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
    // rels 里 Id -> Target（属性顺序不定，逐个 Relationship 标签解析）
    if (!preg_match_all('/<(?:[A-Za-z_][\w.-]*:)?Relationship\b[^>]*>/s', $rels, $rm)) return null;
    foreach ($rm[0] as $tag) {
        if (!preg_match('/\bId\s*=\s*(["\'])([^"\']+)\1/', $tag, $am)) continue;
        if (html_entity_decode($am[2], ENT_QUOTES | ENT_XML1, 'UTF-8') !== $rid) continue;
        if (preg_match('/\bTargetMode\s*=\s*(["\'])External\1/i', $tag)) return null;
        if (!preg_match('/\bTarget\s*=\s*(["\'])([^"\']+)\1/', $tag, $tm)) return null;
        $path = xlsx_target_path(html_entity_decode($tm[2], ENT_QUOTES | ENT_XML1, 'UTF-8'));
        if ($path === '') return null;
        // Target 可能百分号编码，zip 内条目名是解码后的
        foreach ([$path, rawurldecode($path)] as $cand) if (isset($files[$cand])) return $cand;
        return null;
    }
    return null;
}

function xlsx_rows(string $data): array {
    $files = zip_entries($data);
    $shared = isset($files['xl/sharedStrings.xml']) ? xml_texts($files['xl/sharedStrings.xml'], 'si') : [];
    // 首表以 workbook.xml + rels 为准；解析不到再回退 sheet1.xml，最后任一工作表
    $sheet = null;
    $first = xlsx_first_sheet_path($files);
    if ($first !== null) $sheet = $files[$first];
    if ($sheet === null && isset($files['xl/worksheets/sheet1.xml'])) $sheet = $files['xl/worksheets/sheet1.xml'];
    if ($sheet === null) foreach ($files as $name => $content)
        if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) { $sheet = $content; break; }
    if ($sheet === null) throw new RuntimeException('xlsx 里找不到工作表');
    $rows = [];
    if (!preg_match_all('/<row(?:\s[^>]*)?>(.*?)<\/row>/s', $sheet, $rm)) return [];
    if (count($rm[1]) > QL_XLSX_MAX_ROWS)
        throw new RuntimeException('xlsx 行数过多（上限 ' . QL_XLSX_MAX_ROWS . ' 行），请分批导入');
    foreach ($rm[1] as $rowXml) {
        $cells = [];
        if (preg_match_all('/<c\s+([^>]*?)(?:\/>|>(.*?)<\/c>)/s', $rowXml, $cm, PREG_SET_ORDER)) {
            foreach ($cm as $c) {
                $attrs = $c[1]; $inner = $c[2] ?? '';
                if (!preg_match('/\br="([A-Z]+)\d+"/', $attrs, $am)) continue;
                $col = 0;
                foreach (str_split($am[1]) as $ch) $col = $col * 26 + (ord($ch) - 64);
                $col--;
                if ($col >= QL_XLSX_MAX_COL) continue; // 异常列号不撑爆行数组
                $type = preg_match('/\bt="([^"]+)"/', $attrs, $tm) ? $tm[1] : '';
                $val = '';
                if ($type === 'inlineStr') {
                    $t = xml_texts('<x>' . $inner . '</x>', 'x');
                    $val = $t[0] ?? '';
                } elseif (preg_match('/<v>(.*?)<\/v>/s', $inner, $vm)) {
                    $val = html_entity_decode($vm[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                    if ($type === 's') $val = $shared[(int)$val] ?? '';
                    elseif ($type === 'b') $val = $val === '1' ? 'true' : 'false';
                }
                $cells[$col] = trim($val);
            }
        }
        if ($cells) {
            $max = max(array_keys($cells)); $row = [];
            for ($i = 0; $i <= $max; $i++) $row[] = $cells[$i] ?? '';
            if (implode('', $row) !== '') $rows[] = $row;
        }
    }
    return $rows;
}

/* ---------- xlsx 写 ---------- */
/** 生成 xlsx：第一张表恒为「题库」（导入解析只读第一张表），$extraSheets 为附加表
 *  （如模板的「填写说明」，导入时自动忽略）。附加表可带 widths（列宽）与 wrap（自动换行）。 */
function xlsx_build(array $rows, array $extraSheets = []): string {
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $colName = function (int $i): string {
        $s = ''; $i++;
        while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); }
        return $s;
    };
    $sheets = array_merge([['name' => '题库', 'rows' => $rows]], $extraSheets);
    $needStyles = false;
    foreach ($sheets as $sh) if (!empty($sh['wrap'])) $needStyles = true;
    $parts = [];
    $contentTypes = '';
    $workbookSheets = '';
    $workbookRels = '';
    foreach ($sheets as $si => $sh) {
        $n = $si + 1;
        $widths = (array)($sh['widths'] ?? []);
        $cols = '';
        foreach ($widths as $ci => $w)
            $cols .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . (float)$w . '" customWidth="1"/>';
        if ($cols !== '') $cols = '<cols>' . $cols . '</cols>';
        $sheetRows = '';
        foreach ((array)$sh['rows'] as $ri => $row) {
            $row = array_values((array)$row);
            // 换行表按最长单元格估算行高，避免长说明被裁住（中文按双宽估算）
            $htAttr = '';
            if (!empty($sh['wrap'])) {
                $lines = 1;
                foreach ($row as $ci => $val) {
                    $w = (float)($widths[$ci] ?? 12);
                    $len = function_exists('mb_strlen') ? mb_strlen((string)$val, 'UTF-8')
                        : (int)ceil(strlen((string)$val) / 2); // 无 mbstring 时按中文 3 字节粗估
                    $lines = max($lines, (int)ceil($len * 2 / max(4.0, $w)));
                }
                if ($lines > 1) $htAttr = ' ht="' . min(120, $lines * 15) . '" customHeight="1"';
            }
            $sheetRows .= '<row r="' . ($ri + 1) . '"' . $htAttr . '>';
            foreach ($row as $ci => $val) {
                if ((string)$val === '') continue;
                $sheetRows .= '<c r="' . $colName($ci) . ($ri + 1) . '"'
                            . (!empty($sh['wrap']) ? ' s="1"' : '')
                            . ' t="inlineStr"><is><t xml:space="preserve">'
                            . $esc($val) . '</t></is></c>';
            }
            $sheetRows .= '</row>';
        }
        $parts["xl/worksheets/sheet$n.xml"] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $cols . '<sheetData>' . $sheetRows . '</sheetData></worksheet>';
        $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $workbookSheets .= '<sheet name="' . $esc($sh['name'] ?? ('Sheet' . $n)) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $workbookRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    if ($needStyles) {
        // 仅一个换行+顶对齐样式（s="1"），供填写说明表长文本显示
        $parts['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1">'
            . '<alignment wrapText="1" vertical="top"/></xf></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        $contentTypes .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $workbookRels .= '<Relationship Id="rId' . (count($sheets) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    }
    return zip_build(array_merge([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $contentTypes . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $workbookSheets . '</sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $workbookRels . '</Relationships>',
    ], $parts));
}

/* ---------- csv ---------- */
/* CSV 公式注入防护（v1.9.37）：以 = + - @ 制表 回车开头（或前导空白后接
 * 这些字符）的单元格导出时加单引号前缀，Excel/WPS 按文本显示不执行公式；
 * 数学/代码题内容本身不改。导入时只剥掉这一层防护引号（引号后紧跟触发
 * 字符才剥），导出→重导入完整往返：原文 =x 导出 '=x 导回 =x；
 * 原文 '=x 导出 ''=x 导回 '=x，不丢字。 */
function csv_escape_cell($v) {
    if (!is_string($v) || $v === '') return $v;
    // 原文已是 '=x 形式也要再加一层，否则导入剥防护引号时会误剥原文的引号
    return (preg_match('/^\s*[=+\-@\t\r]/', $v)
        || preg_match("/^'+(?=\s*[=+\-@\t\r])/", $v)) ? "'" . $v : $v;
}
function csv_unescape_cell(string $v): string {
    return preg_match("/^'(?='*\s*[=+\-@\t\r])/", $v) ? substr($v, 1) : $v;
}
function csv_rows(string $data): array {
    $data = preg_replace('/^\xEF\xBB\xBF/', '', $data);
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $data); rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, escape: '\\')) !== false) {
        $r = array_map(fn($v) => csv_unescape_cell(trim((string)$v)), $r);
        if (implode('', $r) !== '') $rows[] = $r;
    }
    fclose($fh);
    return $rows;
}
function csv_build(array $rows): string {
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, "\xEF\xBB\xBF"); // BOM，Excel 打开中文不乱码
    foreach ($rows as $r) fputcsv($fh, array_map('csv_escape_cell', $r), escape: '\\');
    rewind($fh); $out = stream_get_contents($fh); fclose($fh);
    return $out;
}

/* ---------- 表格行 <-> 题目 ---------- */
const EXPORT_HEADER = ['科目', '章节', '题型', '题干', '选项', '答案', '解析', '难度'];

/** 导出表头：选项按 ID 分列（选项A/选项B…），列数按最大选项字母扩展，选项文本含竖线也能无损往返 */
function export_header(int $maxOptCols): array {
    $head = ['科目', '章节', '题型', '题干'];
    for ($i = 0; $i < $maxOptCols; $i++) $head[] = '选项' . chr(65 + $i);
    return array_merge($head, ['答案', '解析', '难度']);
}
/** 选项 ID 是否全部是单个 A-Z 且不重复（判断题 true/false 除外） */
function options_az_ok(array $q): bool {
    if (($q['type'] ?? '') === 'boolean') return true;
    $seen = [];
    foreach ((array)($q['options'] ?? []) as $o) {
        $id = strtoupper(trim((string)($o['id'] ?? '')));
        if (!preg_match('/^[A-Z]$/', $id) || isset($seen[$id])) return false;
        $seen[$id] = 1;
    }
    return true;
}
/** 一道题需要的选项列数：A-Z 编号按 ID 字母定位（A、C、D 需要 4 列，B 列留空保 ID）；
 *  旧数据非 A-Z 编号（如 AA、1）按选项个数顺序重排，需要 count 列 */
function question_opt_cols(array $q): int {
    if (!options_az_ok($q)) return max(2, count((array)($q['options'] ?? [])));
    $n = 2;
    foreach ((array)($q['options'] ?? []) as $o) {
        $id = strtoupper(trim((string)($o['id'] ?? '')));
        if (preg_match('/^[A-Z]$/', $id)) $n = max($n, ord($id) - 64);
    }
    return min(26, $n);
}
/** 旧数据导出安全检查：选项 ID 精确重复、答案对不上任何选项、或答案只能靠大小写
 *  模糊匹配且存在歧义时返回 true，导出端明确报错而不是静默改答案 */
function export_option_conflict(array $q): bool {
    if (($q['type'] ?? '') === 'boolean') return false;
    $ids = [];
    foreach ((array)($q['options'] ?? []) as $o) {
        $id = trim((string)($o['id'] ?? ''));
        if ($id === '' || isset($ids[$id])) return true;
        $ids[$id] = 1;
    }
    foreach ((array)($q['answer'] ?? []) as $a) {
        $a = trim((string)$a);
        if (isset($ids[$a])) continue;
        $ci = array_filter(array_keys($ids), fn($id) => strtoupper($id) === strtoupper($a));
        if (count($ci) !== 1) return true;
        // 唯一大小写匹配但原 ID 不是 A-Z 合法编号时，转换仍可能改变指向，按冲突处理
        if (!preg_match('/^[A-Z]$/', array_values($ci)[0])) return true;
    }
    return false;
}
function question_to_row(array $q, int $maxOptCols = 4): array {
    $typeName = ['single' => '单选', 'multiple' => '多选', 'boolean' => '判断'][$q['type']] ?? $q['type'];
    $cols = array_fill(0, $maxOptCols, '');
    $answer = (array)($q['answer'] ?? []);
    if ($q['type'] !== 'boolean' && !options_az_ok($q)) {
        // 旧数据非 A-Z 编号：无损转换——选项按原顺序重排为 A、B、C…，答案同步换算，
        // 选项文本与正确答案指向都不变，导回后即为合法 A-Z 编号，不静默丢选项
        // 精确 ID 匹配：A 与 a 是两个不同选项，不能用大写映射互相覆盖
        $remap = [];
        foreach (array_values((array)$q['options']) as $i => $o) {
            $letter = chr(65 + $i);
            $remap[trim((string)($o['id'] ?? ''))] = $letter;
            if ($i < $maxOptCols) $cols[$i] = $o['text'];
        }
        $answer = array_map(fn($a) => $remap[trim((string)$a)] ?? $a, $answer);
    } elseif ($q['type'] !== 'boolean') foreach ((array)$q['options'] as $o) {
        $id = strtoupper(trim((string)($o['id'] ?? '')));
        if (preg_match('/^[A-Z]$/', $id) && ord($id) - 65 < $maxOptCols) $cols[ord($id) - 65] = $o['text'];
    }
    $ans = $q['type'] === 'boolean'
        ? (($q['answer'][0] ?? '') === 'true' ? '正确' : '错误')
        : implode('', $answer);
    return array_merge([$q['subject_name'] ?? '', $q['chapter_name'] ?? '', $typeName, $q['content']],
            $cols, [$ans, $q['explanation'] ?? '', $q['difficulty'] ?? 2]);
}

/** 带表头的行数组 -> [题目, 错误]，支持中英文表头、选项列或选项A-H 分列 */
function rows_to_questions(array $rows): array {
    if (count($rows) < 2) return [[], ['表格为空或只有表头']];
    $alias = [
        '科目' => 'subject', 'subject' => 'subject', '章节' => 'chapter', 'chapter' => 'chapter',
        '题型' => 'type', 'type' => 'type', '题干' => 'content', '题目' => 'content', 'content' => 'content',
        '选项' => 'options', 'options' => 'options', '答案' => 'answer', 'answer' => 'answer',
        '解析' => 'explanation', 'explanation' => 'explanation', '难度' => 'difficulty', 'difficulty' => 'difficulty',
    ];
    $head = []; $optCols = [];
    foreach ($rows[0] as $i => $h) {
        $h = trim((string)$h);
        if (isset($alias[$h])) $head[$alias[$h]] = $i;
        elseif (preg_match('/^选项\s*([A-Za-z])$/u', $h, $m)) $optCols[strtoupper($m[1])] = $i;
        elseif (preg_match('/^option_?([A-Za-z])$/i', $h, $m)) $optCols[strtoupper($m[1])] = $i;
    }
    if (!isset($head['content']) || !isset($head['answer']))
        return [[], ['表头必须包含「题干」和「答案」列，支持：科目、章节、题型、题干、选项A/选项B…分列（或旧版选项一栏竖线分隔）、答案、解析、难度']];
    $get = fn($row, $key) => isset($head[$key]) ? trim((string)($row[$head[$key]] ?? '')) : '';
    $typeAlias = ['单选' => 'single', '单选题' => 'single', 'single' => 'single',
                  '多选' => 'multiple', '多选题' => 'multiple', 'multiple' => 'multiple',
                  '判断' => 'boolean', '判断题' => 'boolean', 'boolean' => 'boolean'];
    $qs = []; $errors = [];
    foreach (array_slice($rows, 1) as $idx => $row) {
        $n = $idx + 2; // 表格行号（含表头）
        $options = [];
        if ($optCols) {
            ksort($optCols);
            foreach ($optCols as $letter => $ci) {
                $t = trim((string)($row[$ci] ?? ''));
                if ($t !== '') $options[] = ['id' => $letter, 'text' => $t];
            }
        } elseif ($get($row, 'options') !== '') {
            foreach (preg_split('/[|｜]/u', $get($row, 'options')) as $i => $part) {
                $part = trim($part);
                if ($part === '') continue;
                if (preg_match('/^([A-Za-z])\s*[.、．)）:：]\s*(.+)$/su', $part, $m))
                    $options[] = ['id' => strtoupper($m[1]), 'text' => trim($m[2])];
                else $options[] = ['id' => chr(65 + $i), 'text' => $part];
            }
        }
        $ansRaw = $get($row, 'answer');
        $typeRaw = $get($row, 'type');
        $type = $typeAlias[$typeRaw] ?? null;
        if ($type === null) {
            if (in_array($ansRaw, ['正确', '错误', '对', '错', 'true', 'false', 'T', 'F'], true) && count($options) < 2) $type = 'boolean';
            else {
                $letters = preg_replace('/[^A-Za-z]/', '', $ansRaw);
                $type = strlen($letters) > 1 ? 'multiple' : 'single';
            }
        }
        if ($type === 'boolean') $answer = [$ansRaw];
        else $answer = array_map('strtoupper', preg_split('//u', preg_replace('/[^A-Za-z]/', '', $ansRaw), -1, PREG_SPLIT_NO_EMPTY));
        $q = ['type' => $type, 'content' => $get($row, 'content'), 'options' => $options,
              'answer' => $answer, 'explanation' => $get($row, 'explanation'),
              'difficulty' => (int)($get($row, 'difficulty') ?: 2)];
        [$norm, $err] = validate_question($q + ['subject_id' => 1]);
        if ($err) { $errors[] = "第 $n 行：$err"; continue; }
        unset($norm['subject_id'], $norm['chapter_id']);
        $norm['subject_name'] = $get($row, 'subject');
        $norm['chapter_name'] = $get($row, 'chapter');
        $qs[] = $norm;
    }
    return [$qs, $errors];
}
