<?php
declare(strict_types=1);
/**
 * 业务库入口（v1.9.1 起拆分）：实现已按职责拆到 app/core/ 下，
 * 本文件只负责按固定顺序加载，函数名与行为与拆分前完全一致。
 * 保留本文件是为了兼容旧版站内更新器的必需文件清单与 public/index.php 的引用：
 * 旧更新器覆盖新包时 app/core/、app/modules/ 新文件随 app/ 白名单一并落盘；
 * 新更新器装旧包时旧 api.php/lib.php 自包含，残留的新模块文件不被加载、无影响。
 */
require_once __DIR__ . '/core/database.php';       // db / migrate / seed
require_once __DIR__ . '/core/http.php';           // json_out / body / Session·CSRF·500收口·data保护（v1.9.35）
require_once __DIR__ . '/core/auth.php';           // require_user / require_admin / setting 等
require_once __DIR__ . '/core/questions.php';      // validate_question / validate_subject_chapter
require_once __DIR__ . '/core/grading.php';        // grade / update_progress / practice_scope_key
require_once __DIR__ . '/core/import_support.php'; // mark_import_duplicates
require_once __DIR__ . '/core/chapter_sort.php';   // 章节自然排序
require_once __DIR__ . '/core/logs.php';           // 操作记录/登录日志（v1.9.34）
require_once __DIR__ . '/core/attempts.php';       // 场次服务（原 api.php 尾部辅助函数）
