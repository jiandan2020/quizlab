# QuizLab — 轻量刷题自测系统

版本：v1.9.68（题库与章节校验、注册限流、HTTP 安全响应头、请求方法校验及发行包自动化；Schema v7 新增注册限流表及索引，原地迁移保留业务数据）。历史版本记录见[更新日志](https://github.com/jiandan2020/quizlab/blob/main/CHANGELOG.md)。

PHP 8.3+ + SQLite + Vue 3 全局版（本地 vendored）的轻量模块化单体，
无构建、无 CDN、无外部服务依赖，上传即部署。多用户刷题/考试系统：
题库管理、Excel 导入导出、多种练习模式、模拟考试、错题本、收藏、
学习统计、站内更新。

## 功能

- 安装向导自设管理员（无默认账号）；多用户 admin/user，注册可开关；
  共享题库普通用户可只读看题（含答案解析），未共享完全不可见；
  练习/错题/收藏/统计/记录按用户隔离
- 科目/章节/题目管理（单选/多选/判断，选项 A-Z），批量改章节/删除/
  导出选中；固定试卷组卷与考试
- Excel（.xlsx）导入：题库列表页「导入题库」下拉可直接导入题库
  （按科目列新建/合并，先预览题数/章节数/重复数）与下载题库模板；
  题库内导入试题支持预览、错误行提示、重复题检测与跳过/更新/仍导入
  三种处理、跨科目导入；Excel 导出可直接再导入
- 刷题：统一练习配置，科目/章节/题型/来源（全部/错题/收藏/未做题）
  多选组合，顺序/随机/智能排序与背题开关，数量预览与开场同口径；
  固定范围默认续做上次进度；即时判分解析、选项乱序、多选评分策略可配
  （严格/部分/固定）、多选漏选黄色区分
- 模拟考试：随机或固定试卷组卷、服务端计时、自动保存防乱序、
  交卷判分与逐题报告
- 错题本（连对 3 次移出）、收藏、搜索、学习记录（练习与考试合并）、学习统计
  （题型/科目/章节正确率、近 14 天、考试趋势）
- 站点管理：用户管理、站点名/注册开关/页脚版权备案/登录公告/
  品牌标题、上传 zip 更新包站内更新（校验/备份/回滚，不动数据库）
- 桌面工作台 + 手机开放式布局、深色模式、柔和切换动画

## 快速开始（本地）

```bash
php -S 127.0.0.1:8765 -t public
# 打开 http://127.0.0.1:8765
```

首次访问自动建库（`data/quizlab.sqlite` + 示例科目「中国古代文学」10 题），
随后进入安装向导创建管理员。

## 部署与升级

网站根目录指向 `public/`，PHP ≥ 8.3 + `pdo_sqlite`，`data/` 可写。
宝塔 Nginx 必须设伪静态 `location / { try_files $uri $uri/ /index.php?$query_string; }`
否则刷新子路径 404。升级推荐站点管理里上传更新包站内更新（不动数据库），
也可手动覆盖源码（不要动 `data/`、不要套双层目录）。详见
[部署与升级指南](https://github.com/jiandan2020/quizlab/blob/main/docs/DEPLOYMENT.md)。

## 题库导入格式

Excel 表头（第一行）：`科目 | 章节 | 题型 | 题干 | 选项A | 选项B | 选项C | 选项D | 答案 | 解析 | 难度`
（选项列按最大选项字母扩展）。题型填 单选/多选/判断（可省略按答案推断）；
选项分列填写（非连续编号如 A、C、D 时 B 列留空），旧版一栏 `|` 分隔仍可
导入；答案单选 `B`、多选 `ACD`、判断 `正确`/`错误`。导出为分列格式，
选项文本含竖线也能无损导回。科目/章节填名称自动创建；页面选「全部科目」
时按科目列跨科目导入（每题必须填科目）；题库列表页导入题库同理，
同名题库已存在时预览会标明合并、确认后才并入。只读第一个工作表，
.xls 不支持。

## 文档

文档放在顶层 `docs/`，不进站内更新包（更新包只含 `app/`、`public/`、
`VERSION`、`README.md`，见[发布规范](https://github.com/jiandan2020/quizlab/blob/main/docs/DEPLOYMENT.md)）：

- [历史版本记录](https://github.com/jiandan2020/quizlab/blob/main/CHANGELOG.md)
- [架构、目录职责、更新兼容规则](https://github.com/jiandan2020/quizlab/blob/main/docs/ARCHITECTURE.md)
- [action 一览与权限模型](https://github.com/jiandan2020/quizlab/blob/main/docs/API.md)
- [表结构、迁移版本、备份恢复](https://github.com/jiandan2020/quizlab/blob/main/docs/DATABASE.md)
- [UI 设计规范（变量/深色/布局组件约定）](https://github.com/jiandan2020/quizlab/blob/main/docs/DESIGN.md)
- [部署、伪静态、升级、本地验证](https://github.com/jiandan2020/quizlab/blob/main/docs/DEPLOYMENT.md)

## 已知限制

- 按需求不做 PWA 离线、智能复习/间隔记忆与数据库备份恢复界面；
  备份用 `scripts/backup.php` 一致性备份（WAL 模式不要只复制主文件）
- Excel 导入只读第一个工作表；旧版 .xls 不支持，请另存为 .xlsx
- `scripts/` 工具不随站内更新同步，只在本地源码里跑

## 许可证

QuizLab 采用 MIT 许可证（源码中的 [LICENSE](https://github.com/jiandan2020/quizlab/blob/main/LICENSE)）。为兼容旧版更新器，许可原文也随本 README 打包：

```text
MIT License

Copyright (c) 2026 jiandan2020

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

随包附带的 Vue 3.5.13 同样采用 [MIT 许可证](https://github.com/vuejs/core/blob/v3.5.13/LICENSE)：

```text
The MIT License (MIT)

Copyright (c) 2018-present, Yuxi (Evan) You and Vue contributors

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

## AI 创作声明

本项目由 AI 辅助创作。
