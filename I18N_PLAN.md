# AiELN 中文／日文／英文完整版規劃

> 狀態：Draft v0.1  
> 建立日期：2026-11-25  
> 目標語系：繁體中文（`zh-hant`）、日文（`ja`）、英文（`en`）

## 1. 目標與原則

AiELN 應以「同一組程式碼、同一個 Docker image、同一個站台」提供中／日／英三語，不建立三個分叉版本。這樣能讓功能、資安更新、資料庫 schema 與測試維持一致。

完整版不只是翻譯選單，範圍包含：

- 使用者與管理者介面、表單、錯誤訊息、email 與權限說明。
- 公開頁面、系統內建內容、範例內容、說明文件與安裝流程。
- AI 助理的系統提示、回答語言、RAG 搜尋與圖表分析說明。
- 語音輸入、日期／時間／數字格式、PDF／列印、搜尋與無障礙標籤。
- 三語的功能回歸測試、版面測試與翻譯結構驗證。

## 2. 目前基線（2026-11-25 程式碼與備份掃描）

### Drupal 與語系狀態

- Drupal 11 已安裝／啟用 `language`、`locale`、`content_translation` 與 `config_translation` 相關能力。
- 資料庫已定義 `en` 與 `zh-hant`，尚無 `ja`。
- `system.site.default_langcode` 目前為 `en`。
- Forum 內容目前雖有 language setting，但 `language_alterable` 為 false；多數其他內容類型的 language content setting 為空或未啟用。
- `config/sync` 幾乎是空的，正式語系設定仍主要只存於資料庫，不利重現、版本管理與 CI 驗證。

### 程式字串狀態

以實際部署來源（`web/modules/custom`、維護中的 `ai_chatbot` 與 `solo_subtheme` patch）為掃描範圍：

- 141 個 PHP／Module／Theme／Twig／JavaScript／YAML 來源檔。
- 26 個來源檔含 CJK 文字，共約 367 個命中行；這是審查佇列，不等於最終字串數。
- 已有約 595 處 PHP `t()`／`$this->t()`、122 處 `Drupal.t()` 與 41 處 Twig 翻譯用法。
- 仍有 Twig HTML、JavaScript template literal、YAML title／description 與 PHP 內嵌 HTML 存在未包裝或中英混合的字串。
- 定製程式同時存在 `custom_patches/modules` 與 `web/modules/custom` 多份副本，需先確定單一來源，否則翻譯很容易漏同步。

### 目前明顯的缺口

- 沒有專案自有的 `zh-hant` / `ja` PO 詞彙庫與自動化匯入流程。
- 日文語系、語言切換器、URL 協商規則與使用者語言偏好尚未完整定義。
- Quick Setup、資產／耗材、筆記本、AI Chatbot 與主題 JavaScript 都有需先做 i18n refactor 的字串。
- 內容是否可翻譯、誰可翻譯、舊實驗記錄是否要翻譯，尚沒有內容政策。
- README 目前中英分散在不同檔案，日文版缺少，且產品描述與部署方式並非完全一致。

## 3. 建議的三語架構

### 3.1 語言代碼與 fallback

| 版本 | Drupal langcode | HTML lang | 內容地區 | Fallback |
| --- | --- | --- | --- | --- |
| 繁體中文 | `zh-hant` | `zh-Hant` | 台灣用語與格式 | `en` |
| 日文 | `ja` | `ja` | 日本用語與格式 | `en` |
| 英文 | `en` | `en` | 國際英文 | source |

建議以英文作為程式字串的 canonical source（msgid），中文與日文存於 PO。現有中文 `t()` 字串應逐步改為英文 source，不再新增「中文當 source string」的寫法。

### 3.2 語言選擇優先順序

1. 使用者帳號偏好（登入後）。
2. URL path prefix（公開、可分享頁面）。
3. 當前 session／cookie 中的語言切換選擇。
4. Browser `Accept-Language`（僅首次造訪推測）。
5. 站台預設語言。

公開頁面採 `/{langcode}/...`，例如 `/en/help`、`/zh-hant/help`、`/ja/help`。API route 不因語言建立三份，由 request context 與使用者偏好決定訊息語言。

### 3.3 不強制翻譯的資料

使用者建立的實驗記錄、討論、附件、檔名與原始數據預設保持原文，不可在上線過程中自動翻譯或改寫。系統內建教學內容、範例筆記本與公開行銷頁才必須提供三語內容翻譯。

## 4. 工作分流

### A. 程式國際化（i18n）

- 確定定製模組與 patch 的單一編輯來源，建置同步驗證。
- PHP 全部使用 `$this->t()`、`TranslatableMarkup` 或正確的 string translation service；不拼接可翻譯句子。
- JavaScript 使用 `Drupal.t()` / `Drupal.formatPlural()`，並確保 library dependency 有 `core/drupal` 與必要的 translation catalog。
- Twig 使用 `{% trans %}` / `|t`，屬性中的 title、placeholder、aria-label 也必須翻譯。
- YAML 中的 route title、menu link、permission title／description 保持可被 Drupal locale 擷取。
- 名詞、日期、數字、複數、人名排序與句子順序不用 CSS／JS 硬改。
- 清理 UI 中「Forum／筆記本、leader／專案負責人」等混合用語。

### B. Drupal 語系與設定管理

- 加入 `ja`，配置 URL、session 與 user negotiation。
- 在頁首／使用者選單提供可鍵盤操作的語言切換器。
- 匯出並納入版本管理的 active configuration，使新安裝與既有站升級結果一致。
- 定義哪些 content entity／field／menu／block／view 可翻譯，避免將權限、帳號或實驗原始資料錯當成語言副本。
- 建立 update hook 而不是只靠管理介面手動設定，並保留完整回復方法。

### C. 翻譯資產與詞彙

- 建立三語 glossary，先審定高風險科學／系統用語。
- 各定製 module／theme 放置可重現的 PO 檔；不以正式資料庫作為唯一翻譯來源。
- CI 檢查 PO syntax、placeholder 一致性、未翻譯字串與新增硬編碼 CJK 字串。
- 日文與中文都由母語審校，機器翻譯只能當初稿，權限、刪除、還原、AI 資料傳輸與備份等高風險文案必須人工審核。

### D. AI、RAG 與語音

- AI 回答預設跟隨介面語言，但使用者明確指定時應以使用者要求為優先。
- System prompt 不建立三份分叉邏輯；使用共用安全／隱私規則加上 locale-specific 輸出規則。
- RAG 測試中文查詢找英文筆記、日文查詢找中文筆記等交叉語言情境；地端 embedding 優先驗證多語模型（例如專案已支援的 `bge-m3`）。
- 語音輸入預設跟隨使用者語言，編輯器中保留單次覆寫選項；分別測試台灣中文、日文與英文辨識。
- 中文簡繁轉換只在中文 locale 且使用者啟用時執行，不得影響日文漢字。

### E. 內容、文件與 SEO

- 系統頁面、Help、安裝精靈、Quick Setup 與範例內容提供三語版本。
- README 建議分為 `README.md` 英文主版、`README.zh-Hant.md`、`README.ja.md`，三份互相鏈結並共用命令／版本資料來源。
- 公開網頁設定 canonical 與 `hreflang` (`en`, `zh-Hant`, `ja`, `x-default`)；私人筆記、帳號、管理與搜尋頁維持 `noindex`。
- 產品名 `AiELN`、實驗室名與模型／Provider 商標不翻譯，只翻譯說明。

## 5. 分階段交付

| 階段 | 主要結果 | 離開條件 | 粗估人日 |
| --- | --- | --- | ---: |
| 0. 基線與決策 | 字串／內容／設定清單、glossary v1、確定預設語言與 URL 規則 | 關鍵決策簽核 | 3–5 |
| 1. i18n refactor | PHP／JS／Twig／YAML 全面可擷取，單一程式來源 | 掃描無 P0 硬編碼字串 | 8–12 |
| 2. Drupal 三語底座 | `ja`、negotiation、switcher、config export、update path | 全新安裝與既有站升級均可重現 | 4–6 |
| 3. 翻譯與內容 | zh-Hant／ja PO、內建內容與文件 | 關鍵流程 100%，其餘 UI ≥ 98% | 10–15 |
| 4. AI／RAG／語音 | 三語回答與辨識、交叉語言搜尋驗證 | 通過三語情境集 | 4–6 |
| 5. QA 與可及性 | 三語×角色×裝置測試，視覺回歸 | P0/P1 = 0，無字串截斷 | 7–10 |
| 6. 發行 | migration runbook、rollback、release notes、翻譯維護流程 | staging 簽核與備份復原演練 | 3–4 |

總計粗估約 39–58 人日，不含「大量歷史實驗內容人工翻譯」。實際排程要在階段 0 完成字數盤點後重估。

## 6. 必測功能矩陣

每種語言至少覆蓋 Anonymous、Lab Member、Project Leader、Property & Supplies 與 Administrator，並測試 desktop 與 mobile：

- 登入／登出、帳號偏好、語言切換與權限錯誤。
- 筆記本清單、新增／編輯貼文、評論、修訂歷史、附件與分享。
- 搜尋、書籤、私訊、行事曆、相簿、資產／耗材。
- CKEditor、drag-and-drop、語音輸入、Plotly 圖表、PDF 與列印。
- AI chat、筆記 RAG、科學分析、連線測試、錯誤／fallback 訊息。
- Quick Setup、建立使用者與指派筆記本、backup／restore、system update、email 測試。
- 頁面 `<html lang>`、鍵盤導覽、screen reader label、字體 fallback、文字放大 200% 與長文案排版。

## 7. 驗收標準

- 三語在同一 build 可用，切換語言不改變帳號、權限、筆記與附件。
- 所有關鍵工作流程的 UI／email／錯誤訊息翻譯率 100%，全站可擷取 UI 字串翻譯率至少 98%。
- 字串 placeholder、HTML escaping、複數與句子順序在三語皆正確。
- 沒有因 locale 導致的 access bypass、快取資料串語、跨語言資料覆寫或公開私人內容。
- AI 資料隱私路由與 Zero Raw-Data Egress 承諾不因語言改變。
- 新安裝、舊站升級、快取清除與備份回復後，語系設定均可重現。
- CI 能阻擋 PO 錯誤、placeholder 不一致與新增未包裝的可見字串。

## 8. 階段 0 待確認決策

1. **站台預設語言**：建議既有站升級時先保留 `en`，新發行版再依主要市場選擇 `en` 或 `zh-hant`，避免升級時大量內容語言被重標。
2. **URL 策略**：公開頁是否三語都強制 prefix，以及舊 URL 的 301 redirect 規則。
3. **內容範圍**：確定哪些「系統內建／範例／公開」頁面必須三語；歷史實驗記錄不納入預設翻譯範圍。
4. **產品詞彙**：確定 Notebook、Forum、Project Leader、Lab Member、Little Star／小星的三語正式名稱。
5. **審校負責人**：指定繁中、日文與科學用語審校者，並定義簽核 SLA。

## 9. 建議立即開始的 backlog

- [ ] 建立可機讀的字串盤點報告，排除 vendor／bundle 檔。
- [ ] 比對 `custom_patches/modules` 與 `web/modules/custom`，宣告單一 source of truth。
- [ ] 匯出 active Drupal config 到受控的 staging branch，審查機密與環境特定值後再納入版本管理。
- [ ] 建立 glossary v1 與英文 source-string style guide。
- [ ] 先改造 Quick Setup、Notebook Hub、Inventory 與 AI Chatbot 四個最大字串面。
- [ ] 新增 `ja` 的可回復 staging migration，不先在正式站手動修改。
- [ ] 建立三語 smoke test 與 screenshot baseline。
- [ ] 完成字數後，以實際字數與審校人力更新時程。

