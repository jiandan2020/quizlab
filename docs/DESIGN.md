# QuizLab UI 设计规范

设计语言：桌面 Ant Design Pro 风格（顶栏全宽 logo 加站名在左侧、侧栏在顶栏下方浅色白底选中浅灰底父菜单蓝字、右侧图标加头像用户名、面包屑在内容区 + Pro 灰底 #f0f2f5 + 白卡片 8px 圆角，主蓝 #1677ff；表格 ProTable 风格：查询区三列白卡标签右对齐、表格卡标题工具栏、表头 #fafafa、状态圆点、操作蓝字链接、分页页码数字；深色模式侧栏与顶栏 #141414 深底、选中半透明白底、父菜单亮蓝字，查询与表格卡深色适配；纯 CSS 模仿不引组件库，v1.9.51–v1.9.55 分阶段改造），
手机是开放式无卡片布局（纯色底靠留白与细分隔线分层）。原生 CSS +
语义变量实现，未引入组件库；Ant Design 风格只做视觉复刻（如四点 Spin、
图标工具条），不引 Ant Design Vue。

## 设计变量（public/assets/css/tokens.css）

- 两套主蓝不混用、不强行统一（色值与语义都不同）：品牌蓝
  `--ql-brand`（浅色 `#2563eb`、深色 `#7db4ff`）给品牌标识、手机端与
  全局强调（logo/头像底、链接、当前态文字）；实心主按钮用
  `--ql-action`（两主题均为 `#2563eb`，hover `--ql-action-hover`，浅底
  `--ql-action-tint: #eff6ff`），保证白字对比度；`--ql-primary` 是
  brand/action 的别名（浅色指 brand、深色指 action）。
  Ant Pro 蓝 `--ql-pro-primary`（浅色 `#1677ff`、深色 `#69b1ff`）只给
  桌面 Ant Design Pro 风格组件（ProTable/表单/答题卡/步骤条的文字与
  选中态）；其实心底用 `--ql-pro-primary-solid: #1677ff`（深色不提亮），
  hover/active 用 `--ql-pro-primary-hover: #4096ff` /
  `--ql-pro-primary-active`，选中浅底/边用 `--ql-pro-selected-bg: #e6f4ff` /
  `--ql-pro-selected-border: #91caff`。主蓝只给最重要的操作，次级操作用
  浅蓝底 + 深蓝字，不抢戏。
- Ant 桌面语义变量：边框 `--ql-pro-border: #d9d9d9`（控件边）/
  `--ql-pro-border-secondary: #f0f0f0`（卡片与分隔边，深色组件覆盖用
  `--ql-pro-dark-border: #303030`、`--ql-pro-dark-surface: #141414`）；
  填充 `--ql-pro-fill-secondary/tertiary/quaternary`
  （`#f0f0f0`/`#f5f5f5`/`#fafafa`），表头与行 hover 分别用
  `--ql-pro-table-header-bg` / `--ql-pro-row-hover-bg`（同为 `#fafafa`
  但语义不同，不合并），查询输入填充 `--ql-pro-input-fill`
  （浅 `#f5f5f5`、深 `#262626`）；文字四级
  `--ql-pro-text/-secondary/-tertiary/-quaternary`
  （黑 88%/65%/45%/25%）；弹出阴影 `--ql-pro-shadow-popup`。
  Ant 状态色 `--ql-ant-success/error/warning`（`#52c41a`/`#ff4d4f`/
  `#faad14`）及各自 `-text/-bg/-border`（成功/错误浅底边在深色下有
  对应深值），与站内语义色 `--ql-success/warning/danger` 分开：
  前者只给 Ant 风格标签、反馈框、状态点与选项标记。
  图表用 `--ql-chart-bar/-done/-track`，登录输入边 `--ql-auth-border`。
  剩余硬编码只留一处性色值：登录渐变、入口语义色（紫）、个别深色
  组件覆盖、打印与遮罩；新增样式优先复用上述变量，不要按色值相同
  全局替换不同语义。
- 页面底 `--ql-page: #f0f2f5`（桌面 Pro 灰底；手机浅色 body 用
  `--ql-surface` 纯白开放式底），表面 `--ql-surface: #fff`，文字
  `--ql-text: #0f172a` / 次级 `--ql-subtle: #475569` / 弱化
  `--ql-meta: #64748b`，边框 `--ql-border: #e2e8f0`。
- 语义色：成功 `--ql-success: #059669`、警告 `--ql-warning: #d97706`、
  危险 `--ql-danger: #be123c`，各带浅底 tint；入口语义色：练习蓝、
  考试/题型紫、错题/背题橙、收藏玫红、中性灰。
- 圆角：卡片 12px、按钮/输入 8-10px、标签 4-6px；阴影极浅
  （`--ql-shadow-sm/md/popup`），不套卡片、不堆渐变与多彩标签。
- 字体：系统字体优先（system-ui / PingFang SC / 微软雅黑 / Noto Sans
  CJK SC，MiSans 仅靠后回退，不内嵌网页字体）；数字等宽 tabular-nums。

## 深色模式

`[data-theme=dark]` 下整套 `--ql-*` 变量换深色值（页面 `#090d14`、表面
`#161e2b`、文字 `#f8fafc` 等）。语义色不简单反色：成功/警告/危险与
入口色在深色下单独调亮保证对比度；卡片靠边框与表面分层辨认。

## 布局与组件约定

- 登录/注册/安装：桌面浅蓝渐变背景 + 居中分栏大卡片（左品牌插画叠 logo 与品牌标题、右盒式表单），手机开放式不显示插画；深色页面深蓝渐变、插画压暗。手机页脚 `.auth-mobile-footer` 只有一条规则，字号 `clamp(11px, 2.6vw, 12px)`，长页脚文案允许换行（`overflow-wrap:anywhere`）不溢出窄屏。
- 容器限宽 1120px（答题页可放宽 1280px）；顶栏桌面 56px / 手机 52px，
  无 logo 标志只留站名；面包屑首级为动态站点名。
- 手机首页顺序：问候 → 概况/继续练习 → 练习方式两格（开始练习 / 模拟考试） → 我的科目 →
  本周练习（每天数字在柱子上方，没答显示 0，今日品牌蓝加粗）。
- 当前科目只用轻量描边「当前」标签标识，不用整块蓝底/左色条/卡片底；
  点选无蓝底、无闪框（触屏去掉 focus 描边，桌面键盘焦点环保留）。
- 配置表单（v1.9.58）：桌面 Ant Pro basic-form——分组白卡、标签右对齐带冒号、
  输入/选择/开关 32px Ant v5 规范、底部提交栏右对齐；练习配置单页分组
  不分步（保续练/预览语义），站点设置同式；手机标签在上原布局。
- 前台题库入口管理员也只读查看，后台入口（管理后台/后台侧栏）才进题库管理。
- 练习/考试配置：手机底部面板、桌面居中弹窗，共用表单，底部固定开始
  按钮；答题底栏上一题/下一题/结束或交卷，无提交按钮；进度按已答数
  显示「已答 x / y · 第 n 题」，百分比不足 10% 保留一位小数。
- 桌面答题页（v1.9.59）：ProCard 答题卡片 + 右侧答题卡导航（题号网格、
  已答蓝/当前描边/标记黄点图例）+ 选项单选圆圈多选方框标记 + 卡片底部
  操作栏右对齐；手机答题布局不变。
- 多选复盘三态：选对绿、漏选黄（虚线边 + 警告图标，不带绿）、选错红；
  只漏选反馈框黄色「回答不完整 · 漏选」，含错选红色， 全对绿色。
  反馈图标用 SVG 对勾/叉/警告，不用 emoji。
- 个人设置（v1.9.61）：桌面 account/settings 左侧菜单（基本/安全）+
  右侧表单，手机顶部页签单列。
- 学习记录（v1.9.60）：桌面 ProTable（查询区 + 表格卡 + 状态圆点 +
  操作蓝字 + 分页页码），手机卡片列表；首页指标用「科目正确率」。
- 筛选工具条：手机单行搜索框（前缀图标 + 清除）+ 漏斗/查询/重置图标
  按钮 40px 统一边框轮廓，筛选面板下拉展开不用角标；桌面选项平铺
  文字按钮。表格手机单列题干 + 元信息行，整行点开详情藏操作。
- 加载：页面级 Ant Design 4 风格四点 Spin（纯 CSS），按钮内圆形
  spinner；动画柔和缓慢（淡入上滑、题目按方向滑入），尊重
  `prefers-reduced-motion`，不闪烁。
- 触控目标一般 ≥44px（紧凑工具条按钮 40px 为已定例外）；通知手机端
  右上角小卡约半屏宽。

## 改样式的规矩

样式在 `public/assets/css/` 下按职责分八个文件，`public/index.php` 按
tokens→base→layout→components→auth→practice→admin→responsive 固定顺序
加载。直接改对应职责文件的规则，**不要在任何文件末尾追加版本覆盖层**
（历史补丁堆积已在 v1.9.0 合并清理）。组件自身断点规则随组件文件，
responsive.css 只放页面级手机开放布局覆盖；移动规则到别的文件前先确认
不会改变同选择器级联胜负。`public/assets/style.css` 是兼容旧更新器的
保留文件，不再被页面引用，不要往里加样式。改完先跑计算样式对比
`node scripts/regression-css.mjs --baseline <上一版 tag>`（390/768/769/1280
× 浅/深色，有意改动用 `--allow` 豁免并说明），再跑基线截图对比桌面/手机
× 浅色/深色，确认无意外变化。

## 文案

界面文案遵循 `docs/COPYWRITING.md`：简洁客观、不鼓励不营销、
不重复解释按钮，空状态与操作反馈用标准表达。
