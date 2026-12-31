# QuizLab 数据库说明

SQLite 3 + PDO，文件 `data/quizlab.sqlite`（WAL 模式，`data/` 需可写、
禁止 Web 访问）。连接时开外键约束、WAL、5000ms busy_timeout，自动迁移。

## 表结构

| 表 | 用途 |
| --- | --- |
| `users` | 用户（username 唯一、password_hash、role admin/user、status 启用/禁用） |
| `subjects` | 科目（name、description、sort、is_shared 是否共享） |
| `chapters` | 章节（subject_id、parent_id 父章节、name、sort） |
| `questions` | 题目（subject/chapter、type single/multiple/boolean、content、options JSON `[{id,text}]`、answer JSON 选项 id 数组、explanation、difficulty 1-5、status） |
| `papers` / `paper_questions` | 固定试卷与试卷题目（每题分值 score） |
| `attempts` | 练习/考试场次（kind、mode、config JSON、status doing/submitted、deadline_at、成绩汇总、scope_key 续做范围键） |
| `attempt_questions` | 场次题目（snapshot 作答时题目快照、selected、is_correct、score/max_score、save_version 保存版本号） |
| `question_progress` | 每用户每题进度（次数/对错/连对 streak/掌握度 mastery） |
| `favorites` | 收藏（user_id + question_id 主键） |
| `settings` | 站点设置键值（站点名、注册开关、页脚、公告、多选评分策略等） |
| `operation_logs` | 管理员操作记录（username、action、detail 对象摘要、ip、created_at；保留 180 天） |
| `login_logs` | 登录日志（username、success 成功/失败、ip、created_at；保留 180 天） |
| `registration_rate_limits` | 注册 IP 配额（ip 主键、window_start、attempts；接受尝试时清理过期记录） |
| `schema_migrations` | 迁移记录（version 主键、applied_at） |

索引：`idx_attempt_questions_attempt_sort`（场次题目排序）、
`idx_attempts_doing_scope`（进行中固定范围练习唯一，防同范围重复场次）。
选项编号为单个字母 A-Z（判断题 true/false），乱序按内部选项 id 判分，
显示字母与显示位置对应。

## 迁移机制（结构版本）

当前结构版本 **v7**，代码常量 `QL_SCHEMA_VERSION`（`app/core/database.php`），
与 `app/manifest.json` 的 `schema_version` 对应；更新器用它拦截结构降级。

| 版本 | 内容 |
| --- | --- |
| v1 | 初始建表 + 种子数据（示例科目「中国古代文学」10 题、默认设置；不建默认管理员，走安装向导） |
| v2 | 多用户：`users.status`、`subjects.is_shared`、注册/站点名设置、空角色兜底 admin |
| v3 | `attempt_questions.save_version`（考试保存防乱序覆盖） |
| v4 | `attempts.scope_key` 回填 + 同范围进行中场次收敛（只留最近活动一场，其余按已结束保存）+ 唯一索引 |
| v5 | 新增 `operation_logs` 操作记录与 `login_logs` 登录日志两表及时间索引（老库原地升级不丢数据） |
| v6 | 新增题库科目/状态、学习记录排序与登录限流查询索引 |
| v7 | 新增注册限流表和窗口索引，不修改已有业务数据 |

执行方式：`db()` 每次连接调用 `migrate()`，先只读检查待迁移项（版本行
缺失或后加列/索引缺失都算未完成），全部就绪则直接返回、不取写锁；
有待迁移时在单个 `BEGIN IMMEDIATE` 写事务内完成并最后记版本行，失败
整体回滚、下次请求重试，并发首访由写锁串行化。老库原地升级不丢数据：
账号、题库、答题记录保留；结构已就绪但缺记录行的老库只补记版本行。

新增结构变更的规矩：加编号 v6、v7…，在 `migrate()` 里按「列/索引存在性
+ 版本行」双重判断保证幂等，同步改 `QL_SCHEMA_VERSION` 并重新生成
manifest；绝不改已有迁移的语义，绝不要求重建库。

## 备份与恢复

WAL 模式下最近数据可能只在 `quizlab.sqlite-wal` 里，**不要运行中只复制
主文件当备份**。用一致性备份：

```bash
php scripts/backup.php            # VACUUM INTO + 完整性自检，默认写 data/backups/
php scripts/backup.php /path/dir  # 指定目录
```

备份是单文件自包含（含密码哈希，权限 0600，存私有位置）。恢复：停服务，
旧库另存，备份替换 `data/quizlab.sqlite`，删掉旧 `-wal`/`-shm`，再启动
登录检查。备份只提供命令行脚本，无 Web 备份/恢复界面。
