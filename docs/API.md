# QuizLab API 说明

入口：`public/api.php?action=<action>`。请求体 JSON（文件导入/更新包为
multipart 上传），响应 JSON；错误统一 `{"error": "说明"}` 并带对应 HTTP
状态码（未登录 401 且带 `unauthenticated: true` 标记、前端据此回登录页，
与登录失败的 401 区分；无权限 403、未知 action 404）。登录态走 PHP Session
cookie（HttpOnly + SameSite=Lax，HTTPS 下 Secure，严格会话模式）。
改密/管理员重置密码后其他设备会话失效，当前会话重生 Session ID 继续有效
（v1.9.37）；密码长度按字符计 6–128。CSV 导出对公式注入单元格加单引号
防护，导入自动剥除、完整往返。关键词搜索 % _ 按字面匹配。
登录限流（v1.9.36）：同账号+IP 10 分钟失败 5 次、同 IP 全账号失败 20 次后，
登录返回 429 带 `Retry-After` 头与 `retry_after` 秒数；成功登录清零计数。
开放注册时，同一可信客户端 IP 在首次有效尝试起 10 分钟内最多尝试 10 次；
限流也返回 429 与 `Retry-After`，被拒绝的请求不延长窗口。
取消共享的题库对普通用户在续做/分块/历史报告中隐藏题干与答案解析
（`withdrawn: true`），成绩与记录保留。背题只对练习场次有效，未交卷
考试不下发答案解析。
CSRF（v1.9.35）：状态变更请求（POST/PUT/PATCH/DELETE，含登录/注册/安装/
登出/文件导入/站内更新）必须带 `X-CSRF-Token` 头（multipart 也可 `_csrf`
字段），Token 经页面注入与 `me`/登录/注册/安装/改密码响应 `csrf_token`
下发、身份变更后轮换；缺失/错误或跨站来源（Origin/Referer host 不符、
`Sec-Fetch-Site: cross-site`）返回 403 带 `csrf: true`。500 只回通用文案，
异常详情记服务端 `data/error.log`。action 名是对外契约，改名等于破坏
兼容，不要随意改。

## action 一览（按实现模块）

### app/modules/auth.php — 安装与账号
| action | 说明 |
| --- | --- |
| `me` | 当前用户与站点设置（未登录也返回站点名/公告/注册开关等公开项） |
| `install` | 首次安装：创建管理员与站点名（已安装则拒绝） |
| `register` / `login` / `logout` | 注册（仅 POST，受站点开关与 IP 配额控制）/ 登录 / 退出（仅 POST） |
| `change_password` | 修改自己密码（仅 POST） |

### app/modules/bank.php — 题库
| action | 说明 |
| --- | --- |
| `subjects` | 科目列表/新建/改名/删除/共享开关（名称不能为空；仅管理员可写，普通用户只见共享科目） |
| `chapters` | 章节列表/新建/改名/删除（写操作仅管理员；父章节须存在、属于同题库且不能形成循环，显式 `parent_id: null` 可移到根） |
| `questions` | 题目分页查询（筛选：科目/章节/题型/难度/关键词）与增删改（写仅管理员） |
| `question_create` | 新增单题（仅 POST、仅管理员，忽略 id；校验与编辑共用，答案字母/判断正确错误均可） |
| `questions_batch` | 批量改章节/批量删除/导出选中（仅管理员，单次上限 1000） |
| `search` | 跨科目关键词搜题（普通用户只搜共享题库） |

删除不存在的科目、章节或试题返回 404。
| `papers` | 固定试卷列表/组卷/编辑/删除（写仅管理员；含未共享题的试卷对普通用户隐藏） |

### app/modules/practice_exam.php — 练习与考试
| action | 说明 |
| --- | --- |
| `practice_preview` | 统一配置数量预览（与开场同一筛选实现，含续做查重、各来源计数 source_counts、各章节题数 chapter_counts（不含章节选择本身）与按题型数量 type_counts，0 为该题型全部） |
| `practice_scope_check` | 查同范围进行中练习（配置面板显示继续/重新开始） |
| `practice_start` | 开练习（统一配置多选与按题型数量 type_counts；同范围默认续做，`force_new` 才新建；随机/智能每次新建，旧 mode 参数兼容） |
| `practice_answer` | 练习作答判分（判后锁定） |
| `exam_start` / `exam_start_paper` | 随机组卷开考 / 固定试卷开考（多选评分策略开考时快照） |
| `exam_save` | 考试作答保存（带 `save_version`，旧版本不覆盖新答案） |
| `exam_submit` | 交卷判分（幂等，重复交卷返回同一结果） |
| `attempt_resume` / `attempt_questions` | 断点续做恢复 / 分块拉取场次题目 |
| `attempt_detail` / `attempt_finish` | 场次报告详情 / 结束练习 |

### app/modules/import_export.php — 导入导出
| action | 说明 |
| --- | --- |
| `import_bank_preview` | 题库列表页导入题库：上传 .xlsx 按科目列汇总预览（题数/章节数/重复数/同名题库是否已存在），不落库 |
| `import_template` | 下载题库模板 .xlsx（标准表头 + 示例行，仅管理员） |
| `import_file` | 上传 .xlsx 文件解析（只读第一个工作表，.xls 不支持） |
| `import_commit` | 确认导入（重复处理：skip 默认 / update 更新已有 / force 仍导入；题库导入带 `bank_import` 时同名题库须在 `merge_subjects` 显式确认合并，否则 409） |
| `export` | 导出 Excel（可按科目或题目 id 列表；格式可直接再导入，仅管理员） |

导入格式见 README「题库导入格式」。

### app/modules/records.php — 学习记录
| action | 说明 |
| --- | --- |
| `wrong_list` | 错题本（筛选分页，连续答对 3 次移出） |
| `favorite` / `favorite_list` | 收藏/取消收藏、收藏列表 |
| `practice_records` / `practice_record_delete` | 学习记录列表（练习+考试合并，进行中优先，含 kind/得分/试卷名）/ 删除记录（练习与考试均可） |
| `history` | 历史场次列表与详情 |
| `stats` | 学习统计（总览/题型/科目/章节/近 14 天/考试趋势） |

### app/modules/admin.php — 站点管理
| action | 说明 |
| --- | --- |
| `settings` | 读取/保存站点设置（保存仅管理员；含站点名、注册开关、页脚、公告、品牌标题、多选评分策略等） |
| `users` / `users_update` | 用户列表 / 新建、改角色、启用禁用、重置密码、删除（仅管理员；最后一个管理员不可删/降级/禁用） |
| `admin_dashboard` | 后台首页全站数据分析（用户/题库/题目/今日场次与答题量/平均正确率/近 7 天活跃/科目题量分布/近 24 小时登录失败，仅管理员） |
| `admin_records` / `admin_record_detail` / `admin_record_delete` | 学习记录管理：全站列表（用户名/类型/状态/科目筛选）/ 详情 / 删除（仅管理员） |
| `operation_logs` / `login_logs` | 操作记录 / 登录日志列表（关键词筛选，登录可按成功失败筛，保留 180 天，仅管理员） |
| `update_package` | 上传 zip 更新包站内更新（仅管理员，见 ARCHITECTURE.md 更新兼容规则） |

## 权限模型

- 管理员：全部功能。普通用户：练习/考试/错题/收藏/统计/记录按用户隔离；
  共享题库可只读查看（含答案解析），未共享题库完全不可见（科目、章节、
  题目、搜索、练习、考试、固定试卷、错题、收藏、统计全链路拦截）。
- 题库增删改、导入导出、组卷、站点设置、用户管理、站内更新仅管理员，
  普通用户调用返回 403；禁用用户立即失效其会话。
