# Laravel 8 → 13 升級計畫

撰寫日期：2026-12-25，同日在 #117 合併後重新評估。試跑基準：上游 `main` 的 b983bd6，共 216 個測試。之後若又有大改動，開工前要重跑一次「步驟 0」的檢查。

## 結論

- **可行，而且程式碼改動不大。** 以含 #117 的 main 重新試跑，步驟 0 與 9–13 每一版都通過全部 216 個測試。扣除 `composer.lock`，共動到 33 個檔案，約 120 行新增、180 行刪除。
- **目標是 13，12 只是中繼。** 12 的安全更新到 2027-02-24，13 到 2028-03-17。
- **建議分 7 個 PR，正式站部署 3 次**（原本建議 4 次）：步驟 0 + Laravel 9、Laravel 10 + Livewire 3、Laravel 11–13。**#117 要先單獨部署並確認穩定**，不能和升級混在一起。
- **9、10、11 都已停止安全更新**，不要在這些版本停太久。實測要到 12，`composer audit` 才會歸零。

### 最大的三個風險

| 風險 | 發生在 | 後果 | 對策 |
|---|---|---|---|
| Discord logger 與 Monolog 3 不相容 | 10 | 任何例外被回報時，PHP 直接 Fatal error，無法 try/catch，原本的錯誤也看不到 | 與升到 10 放同一個 PR 改寫；`DiscordErrorReportTest` 會抓到這個問題【實測】 |
| `->change()` 不再保留原本的 `nullable` | 11 | **新建的資料庫**（測試、新環境）無法新增租借紀錄；既有正式資料庫不受影響 | 步驟 0 先補 3 個 migration，在 Laravel 8 就能合併 |
| 寄信底層從 SwiftMailer 換成 Symfony Mailer | 9 | 已用本機 SMTP 伺服器實測，但正式站的郵件服務沒測過 | 部署 9 之後立刻實寄一封報名信 |

## 怎麼看這份文件的證據

- **【實測】**：在拋棄式目錄用 PHP 8.4.26、Composer 2.10.3、MySQL 8.0 跑過。
- **【文件】**：依官方升級指南或套件原始碼推論，沒有實際執行。

沒有測到的範圍：正式站環境與郵件服務、Portal 登入、Discord webhook 實際送達、正式資料量。

## 各步驟版本（【實測】可安裝且測試全過）

套件採步驟 0 精簡後的組合。版本是 2026-12-25 解析的結果，開工時小版號可能更新。

| 套件 | 現在 | 9 | 10 | 10 + LW3 | 11 | 12 | 13 |
|---|---|---|---|---|---|---|---|
| laravel/framework | 8.83.29 | 9.52.24 | 10.50.5 | 10.50.5 | 11.57.2 | 12.78.0 | 13.49.0 |
| livewire/livewire | 2.12.8 | 2.12.8 | 2.12.8 | **3.8.15** | 3.8.15 | 3.8.15 | 3.8.15 |
| laravel/socialite | 5.31.0 | 5.31.0 | 5.31.0 | 5.31.0 | 5.31.0 | 5.33.0 | 5.33.0 |
| laravel/tinker | 2.11.1 | 2.11.1 | 2.11.1 | 2.11.1 | 2.11.1 | 2.11.1 | **3.2.0** |
| spatie/laravel-image-optimizer | 1.8.3 | 1.8.3 | 1.8.3 | 1.8.3 | 1.8.3 | 1.8.3 | 1.8.3 |
| doctrine/dbal | 3.10.6 | 3.10.7 | 3.10.7 | 3.10.7 | **移除** | – | – |
| fruitcake/laravel-cors | 2.2.0 | **移除** | – | – | – | – | – |
| Ignition | facade 2.17.7 | spatie 1.7.2 | 2.9.1 | 2.9.1 | 2.12.1 | 2.12.1 | 2.13.0 |
| nunomaduro/collision | 5.11.0 | 6.4.0 | 7.12.0 | 7.12.0 | 8.10.0 | 8.10.0 | 8.10.0 |
| phpunit/phpunit | 9.6.38 | 9.6.39 | 10.5.67 | 10.5.67 | 11.5.58 | 11.5.58 | 12.5.50 |
| *monolog* | 2.11.1 | 2.11.1 | **3.14.0** | 3.14.0 | 3.14.0 | 3.14.0 | 3.14.0 |
| *carbon* | 2.73.0 | 2.73.0 | 2.73.0 | 2.73.0 | **3.16.1** | 3.16.1 | 3.16.1 |
| *flysystem* | 1.1.10 | **3.36.0** | 3.36.0 | 3.36.0 | 3.36.0 | 3.36.0 | 3.36.0 |
| *郵件* | Swift 6.3.0 | **Symfony 6.4.53** | 6.4.53 | 6.4.53 | 7.4.27 | 7.4.27 | 8.2.2 |
| `composer audit` 公告數 | 40 | 40 | 38 | 38 | 35 | **0** | **0** |

斜體是間接相依，不用寫進 `composer.json`。

sitemap 已移除，並已決定移除 Sanctum、PWA、Sail（2026-12-25）。下表只在確認後發現必須保留某個套件時參考，這些組合【實測】可解析，但沒有安裝或跑測試：

| 套件 | 9 | 10 | 11 | 12 | 13 |
|---|---|---|---|---|---|
| laravel/sanctum | 2.15.1 | 3.3.3 | 4.4.0 | 4.5.0 | 4.5.0 |
| spatie/laravel-sitemap | 6.4.0 | 6.4.0 | 7.4.0 | 7.4.0 | 8.2.2（需 PHP 8.4） |
| ladumor/laravel-pwa | 0.0.4 | 0.0.4 | 0.0.4 | 0.0.4 | 0.0.4 |
| laravel/sail | 1.70.0 | 1.70.0 | 1.70.0 | 1.72.0 | 1.72.0 |

sitemap 6.x 會經由 `spatie/image` 要求 `ext-exif`，而 `laradock-php-fpm` 映像沒有這個擴充（workspace 有）。

---

## 步驟 0：準備工作（仍在 Laravel 8）

這一步對使用者沒有可見變化，可以先合併。

**進度：#118 已合併，並隨第 1 次部署上線（2026-12-25）。**

### 0.1 先處理 Composer 會裝到開發版的陷阱【實測】

直接執行 `composer update`，Laravel 會變成 `8.x-dev`，不是正式版。原因是兩件事湊在一起：

1. 新版 Composer 會排除有安全公告的正式版。
2. `composer.json` 的 `minimum-stability` 是 `dev`，於是改選沒被公告標記的開發分支。

改法：

```json
"require": { "ncucc/portal-oauth2-provider": "@dev" },
"minimum-stability": "stable",
"config": { "audit": { "block-insecure": false } }
```

- `block-insecure: false` 只為了能裝上 9、10、11，**到 12 就要移除**。12、13 開著封鎖也能安裝。
- 每一步都檢查 `composer.lock`，除了 `ncucc/portal-oauth2-provider` 的 `dev-main`，不該有其他 `dev`。

```bash
grep -nE '"version": ".*dev' composer.lock
```

### 0.2 移除沒有使用的套件【實測：移除後 216 個測試全過】

**已決定移除 Sanctum、PWA 套件、Sail（2026-12-25）**，在 PR 1 執行。原本同列的 `spatie/laravel-sitemap` 已在資安修正 PR 移除。

| 套件 | 依據 | 一併處理 |
|---|---|---|
| `laravel/sanctum` | 沒有任何地方呼叫 `createToken()`，`EnsureFrontendRequestsAreStateful` 被註解，唯一用到的是骨架預設的 `GET /api/user` | `app/Models/User.php` 的 `HasApiTokens`、`routes/api.php` 的路由、`config/sanctum.php` |
| `ladumor/laravel-pwa` | 只提供 `laravel-pwa:publish` 指令；網站用的 `public/sw.js`、`manifest.json`、`offline.html` 都是已提交的靜態檔 | `config/app.php` 第 164、233 行的 provider 與 alias |
| `laravel/sail` | 開發環境用 laradock | 無 |

- **Sanctum 移除前的檢查已完成（2026-12-25）**：正式站的 `personal_access_tokens` 是空的，近兩個月也沒有成功的 `/api/user` 請求。資料表與 migration 先留著，日後再另外清除。
- 移除 PWA 套件不影響「安裝到桌面」與離線頁。

### 0.3 補齊 3 個 migration 的欄位屬性【實測】

Laravel 11 起，`->change()` 沒寫到的屬性會被拿掉。比對 8 與 11 建出的完整結構，只有 5 個欄位不同：

| 檔案 | 改法 | 不改的後果 |
|---|---|---|
| `2024_07_07_181850_add_comments_to_rentals_table.php` 第 19–21 行 | `rental_date`、`return_date`、`actual_return_date` 加 `->nullable()` | 三欄變成 `NOT NULL`，**新增租借失敗** |
| `2024_09_07_213633_add_start_date_and_end_date_to_courses_table.php` 第 17 行 | `date` 加 `->comment('社課日期')` | 只掉欄位註解 |
| `2024_09_11_224902_modify_name_en_nullable_in_users_table.php` 第 17 行 | `name_en` 加 `->comment('英文名字')` | 只掉欄位註解 |

- 修改後，Laravel 8、11、12、13 建出的結構都與原本相同（忽略 `mysqldump` 對相同字元集的不同寫法）。
- 正式站已執行過這些 migration，不會重跑，因此沒有資料風險。
- 使用 `->change()` 的 migration 約 20 個，其餘都已在 `change()` 時寫齊屬性。不需要 `schema:dump`。
- 沒有使用 `float`、`double` 或 `unsignedDecimal` 系列，不受 11 的浮點型別變更影響。

### 0.4 測試先改成新舊 PHPUnit 通用

把 `@dataProvider` 用到、還不是 static 的方法都改為 `public static function`，分布在 `ImageUploadTest`、`LivewireAuthorizationTest`、`PersonalRentalTest`、`StateChangingRoutesTest`、`HtmlSanitizingTest`。PHPUnit 11 起必須是 static，在 PHPUnit 9 也能運作【實測】。

**驗證**：全部測試通過；`migrate:fresh` 前後的結構相同；登入後 PWA 與首頁正常。
**回復**：還原該 PR，重新 `composer install`。沒有資料庫變更。

---

## 步驟 1：Laravel 9

**進度：#119 已合併，並由第 1 次部署上線（2026-12-25）**，216 個測試通過，資料表結構不變。

### composer

- `laravel/framework: ^9.52`
- 移除 `fruitcake/laravel-cors`、`facade/ignition`
- 開發相依：`spatie/laravel-ignition: ^1.7`、`nunomaduro/collision: ^6.4`

### 程式修改

| 項目 | 檔案 | 改法 | 證據 |
|---|---|---|---|
| CORS | `app/Http/Kernel.php` | `\Fruitcake\Cors\HandleCors` 改為 `\Illuminate\Http\Middleware\HandleCors`。`config/cors.php` 不用改 | 實測 |
| Symfony Mailer | `config/mail.php` | 刪除 smtp 的 `auth_mode`（不再使用）。三個 Mailable 都沒有 `withSwiftMessage`，不用改 | 實測 |
| Flysystem 3 | `config/filesystems.php`、`.env` | 專案沒有使用 `Storage`，上傳走 `public_path()` 與 `File`，沒有必改項目。可把 `FILESYSTEM_DRIVER` 改名 `FILESYSTEM_DISK`，設定檔與 `.env` 要一起改 | 搜尋程式碼 |
| TrustProxies | `app/Http/Middleware/TrustProxies.php` | 已是新寫法，不用改 | 檢視程式碼 |

唯一**必要**的程式修改是 CORS 那一行。

### SMTP 加密設定

各版讀取 `MAIL_ENCRYPTION` 的方式不同【文件：框架原始碼】：

- 9、10：只認得 `tls`，搭配 465 連接埠時使用 SMTPS，否則是 STARTTLS。
- 11 以後：看 `scheme`；沒設定時依連接埠判斷，465 用 SMTPS，其他用 SMTP + STARTTLS。

正式站的設定已確認屬於可沿用的組合（587 + `tls` 或 465 + `ssl`），但仍要實寄確認。

Laravel 9 已用本機 SMTP 伺服器實測這兩種組合（含 TLS 憑證驗證與帳號登入）：報名信經資料庫佇列與 worker 寄出，提醒信直接寄出，寄件人、中文主旨與內文都正確。Laravel 10（含 Livewire 3）、11、12、13 也以相同方式測過。

**驗證**：全部測試；部署後用測試帳號報名社課，確認收到信，且寄件人、中文主旨、內文正常。
**回復**：見文末「回復方式」。佇列裡的信要先處理完。

---

## 步驟 2：Laravel 10（Livewire 仍是 2）

**進度：#120 已合併，並由第 2 次部署上線（2026-12-25）**，217 個測試通過，資料表結構不變。本機 SMTP 寄信與假 webhook 的 Discord 通知都實際送達。

### composer

- `laravel/framework: ^10.50`
- 開發相依：`spatie/laravel-ignition: ^2.0`、`nunomaduro/collision: ^7.12`、`phpunit/phpunit: ^10.5`

### 程式修改

**`app/Logging/DiscordLogger.php`（必改）**【實測：不改會 Fatal error，改後能正常回報例外】

```php
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;

public function __construct($webhookUrl, int|string|Level $level = Level::Error, bool $bubble = true)

protected function write(LogRecord $record): void
{
    // $record['message'] → $record->message
    // $record['context'] → $record->context
}
```

- 平常瀏覽網站不會載入這個類別，所以**一般頁面測試全過也看不出問題**，第一次發生例外才會爆。
- `DiscordErrorReportTest` 的 `test_unreachable_discord_does_not_throw_or_leak_webhook` 會真的載入這個類別並回報例外，升級時會抓到這個問題。另一個測試用假的 logger，抓不到。
- #117 已改寫這個檔案（只傳例外類別與位置、加上逾時與失敗處理），上述修改仍可直接套用【實測】。

**`app/Models/Course.php`**

```php
protected $casts = [
    'start_date' => 'datetime',
    'end_date' => 'datetime',
];
```

`$dates` 在 10 會被**默默忽略**，欄位變回字串。目前不改也不會壞，因為 `DateFormatter::formatRange()` 接受字串，編輯頁顯示的值也相同【實測】。仍應修改，避免日後直接呼叫日期方法時出錯；`CourseDatesTest` 會檢查這件事。

**其他**

| 檔案 | 改法 | 必要性 |
|---|---|---|
| `tests/Feature/ImageUploadTest.php` | `$this->app->instance('path.public', ...)` 改為 `$this->app->usePublicPath(...)`；不改會有 4 個測試失敗，且檔案會寫進真的 `public/` | 必要 |
| 所有使用 `@dataProvider` 的測試檔 | 改為 `#[DataProvider('x')]`。PHPUnit 10 就支援【實測】，提早改可免去 11、12 的棄用提示 | 建議，最晚到步驟 6 |
| `phpunit.xml` | 執行 `vendor/bin/phpunit --migrate-configuration` | 建議 |
| `.gitignore` | 加入 `.phpunit.cache` | 建議 |
| `app/Providers/AuthServiceProvider.php` | 可刪除 `registerPolicies()` | 選擇性 |
| `app/Http/Kernel.php` | `$routeMiddleware` 可改名 `$middlewareAliases` | 選擇性 |

**驗證**：全部測試；`report()` 測試；在測試站觸發一次例外，確認 Discord 收到訊息。
**回復**：可單獨還原成 9，不影響資料庫。

---

## 步驟 3：Livewire 3（仍在 Laravel 10）

**進度：#121 已合併，並由第 2 次部署上線（2026-12-25）**，219 個測試通過，資料表結構不變，並用 nginx + php-fpm 在瀏覽器操作過評分、評論、紀錄換頁與租借。

Livewire 2 最高支援 Laravel 10，Livewire 3 最低要求 10，因此只能在這裡切換。建議獨立成一個 PR，但與步驟 2 一起部署。

### composer 與設定

`livewire/livewire: ^3.8`，並新增 `config/livewire.php`：

```php
return [
    'class_namespace' => 'App\\Http\\Livewire',
    'view_path' => resource_path('views/livewire'),
    'pagination_theme' => 'bootstrap',
];
```

保留 `App\Http\Livewire` 可以不搬檔案，也不會和其他分支衝突。沒有這個設定時，元件會回報找不到【實測】。

### 8 個元件的修改

類別在 `app/Http/Livewire/`，樣板在 `resources/views/livewire/`。

| 元件 | 類別 | 樣板 |
|---|---|---|
| `CourseVideo/Page` | `dispatchBrowserEvent('scroll-to-top')` → `dispatch('scroll-to-top')` | 不用改 |
| `RecordComponent/Page` | 同上 | 不用改 |
| `Equipment/PersonalRental` | 同上 | 不用改 |
| `JudgementComponent/Page` | `deleteJudgement()` 的 `$this->page` → `$this->getPage()` | `wire:model.lazy="searchTerm"` → `wire:model.change`；`wire:model="selectedLevel"` → `wire:model.live` |
| `JudgementComponent/Form` | `emitTo('judgement-component.page', 'reloadJudgements')` → `dispatch('reloadJudgements')->to('judgement-component.page')` | 不用改。`wire:model` 變成按「開始評分」才一次送出，請求變少，結果相同 |
| `RecordComment/RecordComments` | 刪除 `mount()` 裡未宣告的 `$this->newRecordCommentId = null` | 2 處 `wire:model.defer` → `wire:model`；回覆元件的 `wire:key` 加上評論編號（見下方） |
| `RecordComment/RecordCommentReplies` | 不用改 | 3 處 `wire:model.defer` → `wire:model` |
| `User/UserList` | 不用改；`userList.blade.php` 已把它註解掉，可考慮刪除 | 不用改 |

`wire:model` 的逐項決定（Livewire 3 的預設從「立即送出」變成「等下一個動作才送出」）：

| 位置 | 原本 | 現在 | 理由 |
|---|---|---|---|
| 評分列表 `selectedLevel` | `wire:model` | `wire:model.live` | 選了難度就要立即篩選，沒有送出按鈕 |
| 評分列表 `searchTerm` | `.lazy` | `.change` | 兩者在 Livewire 3 是同一個行為：打字時不送，離開欄位或按 Enter 才搜尋。不用 `.blur`，它不會在按 Enter 時觸發 |
| 評分表單 10 個欄位 | `wire:model` | 不變（延後） | 按「開始評分」或「儲存」時一次送出，中間不需要伺服器回應 |
| 評論、回覆的新增與編輯，共 5 處 | `.defer` | `wire:model`（延後） | 行為相同，只是 3 把它變成預設 |

- **最容易漏的是 `selectedLevel`。** 沒加 `.live` 時，選難度不會有反應，也不會報錯；元件測試直接設定屬性，測不出來。因此在 `LivewireListingTest` 加了檢查樣板的測試。
- **回覆元件的 key 不能重複。** 原本是 `wire:key="{{ now() }}"`，同一頁的回覆元件都共用一個 key。Livewire 2 沒有問題，Livewire 3 在新增或編輯評論後，回覆欄會只剩一個【實測】。`RecordCommentListTest` 會檢查這件事。
- `LivewireAuthorizationTest` 在 Livewire 3 仍有效：拿掉元件的權限檢查後，13 個拒絕存取的測試全部失敗【實測】。
- `protected $listeners` 與 `$paginationTheme` 在 3 仍可用。
- `basic/main.blade.php` 的 `@livewireStyles`、`@livewireScripts` 保留。專案沒有自行載入 Alpine，不會衝突。
- `public/js/pageScroll.js` 不用改，事件仍會傳到 `document`【實測】。
- 測試要改 `LivewireListingTest` 的 `assertBrowserEvent()` 與 `assertReloadsJudgements()`，換成 `assertDispatched`、`assertDispatchedTo`；另外 `HtmlSanitizingTest`、`StateChangingRoutesTest` 各有 1 處 `->lastRenderedDom` 要改成 `->html()`，不改會有 2 個錯誤【實測】。

### 部署腳本

`shell/build.sh` 已移除 `php artisan livewire:discover`，Livewire 3 沒有這個指令。留著會在 `&&` 串接中失敗，後面的 `view:cache` 與 `route:cache` 都不會執行。

**驗證**：全部測試，加上瀏覽器手動檢查：

- [ ] 紀錄、社課影片換頁，畫面捲回頂端
- [ ] 評分列表：選難度立即篩選、搜尋、清除、換頁
- [ ] 評分表單：計算、儲存後列表更新、編輯
- [ ] 評論與回覆：新增、編輯、刪除、展開
- [ ] 裝備：切換分類、加入清單、移除、確認租借

以上項目已在本機的 Laravel 10 + Livewire 3.8 用瀏覽器操作過，例外是社課影片換頁、編輯既有評分、回覆的編輯與刪除，這些只有自動測試【實測】。

**回復**：還原此 PR 並清除 view 快取。

---

## 步驟 4：Laravel 11

**進度：已在本機分支 `chore/laravel-11` 完成（2026-12-25）**，219 個測試通過。只改了套件，沒有修改程式碼。

### composer

- `laravel/framework: ^11.57`
- 移除 `doctrine/dbal`。步驟 2、3 還不能移除，因為 Laravel 10 的 `->change()` 仍依賴它
- 開發相依：`nunomaduro/collision: ^8.5`、`phpunit/phpunit: ^11.5`

### 程式修改

| 項目 | 結論 |
|---|---|
| 專案結構 | **不要**改成 11 的新骨架，官方也不建議。現有 `Kernel.php`、`Handler.php`、providers 到 13 都能用【實測】 |
| `->change()` | 步驟 0.3 已處理；沒做的話，這一步會有 3 個租借測試失敗【實測】 |
| Carbon 3 | 專案沒有使用 `diffIn*`，只有 `parse`、`format`、`now()->addDay()` 等，不用改 |
| 移除 `doctrine/dbal` | 程式沒有直接使用。全部 migration 由框架內建的方式執行，建出的結構與 Laravel 10 相同；#117 的 2 個 migration 還原後、再重跑後的結構也相同【實測】 |
| Sanctum | 若保留：升到 `^4.0`，並更新 `config/sanctum.php` 的 middleware 名稱 |
| 密碼重新雜湊 | 使用 Portal 登入，不受影響 |

**驗證**：全部測試；比對 `migrate:fresh` 後的結構與步驟 0 相同；確認課程提醒排程仍在 `schedule:list`。
**回復**：沒有資料庫結構變更，還原程式碼即可。

---

## 步驟 5：Laravel 12

**進度：已在本機分支 `chore/laravel-12` 完成（2026-12-25）**，219 個測試通過，資料表結構不變。`block-insecure` 已移除，`composer audit` 為 0，只改了套件。

- `laravel/framework: ^12.0`，其他限制不變。
- **移除 `config.audit.block-insecure`**，恢復封鎖。恢復後仍可正常 `composer update`【實測】。
- 不需要修改程式碼【實測】。
- `mimes` 規則已明確列出圖片格式，不受 `image` 規則排除 SVG 影響。
- `config/filesystems.php` 已定義 `local` 磁碟，路徑不會改成 `storage/app/private`。

**驗證**：全部測試；`composer audit` 為 0。

---

## 步驟 6：Laravel 13

**進度：已在本機分支 `chore/laravel-13` 完成（2026-12-25）**，資料表結構不變，`composer audit` 為 0。226 個測試通過。程式只改了 CSRF 的父類別，session 格式另成一個 commit。

### composer

- `laravel/framework: ^13.0`、`laravel/tinker: ^3.0`
- 開發相依：`phpunit/phpunit: ^12.5`

### 程式修改

| 項目 | 檔案 | 改法 |
|---|---|---|
| CSRF | `app/Http/Middleware/VerifyCsrfToken.php` | 父類別已改為 `Illuminate\Foundation\Http\Middleware\PreventRequestForgery`。新行為：瀏覽器標示為同源（`Sec-Fetch-Site: same-origin`）的請求可以不帶 token，其他一律照舊檢查。跨站、同站不同子網域、沒有標頭的請求，沒有 token 都回 419【實測】 |
| 測試資料來源 | 所有使用 `@dataProvider` 的測試檔 | `/** @dataProvider x */` 若步驟 2 還沒改，這裡必須改為 `#[DataProvider('x')]`；PHPUnit 12 不再讀註解，不改會失敗【實測】 |
| Session 序列化 | `config/session.php` | 已改為 `json`，**所有人要重新登入一次**。Laravel 12 留下的 session 只會變成未登入，不會 500；登入、CSRF、提示訊息、表單錯誤與原輸入值都正常【實測】。不想讓大家重新登入時，還原這個 commit 即可，舊 session 會繼續有效【實測】 |
| 快取 | `config/cache.php` | 沒有設定 `serializable_classes`，維持原本行為；專案也沒有自行使用 `Cache` |
| Cookie 與快取前綴 | `config/session.php`、`config/cache.php` | 專案的設定檔已明確設定，不會套用 13 的新預設值。在 12 與 13 印出的名稱相同【實測】 |

**驗證**：全部測試、步驟 3 的瀏覽器清單、Portal 登入登出、報名收信、Discord 告警、`composer audit`。

**暫不處理**：Livewire 4、Guzzle 8、PHPUnit 13。都不是 Laravel 13 的必要條件。

---

## PR 與部署切點

| PR | 內容 | 可單獨合併 | 正式站部署 |
|---|---|---|---|
| 前置 | #117（已合併） | – | **已單獨部署（2026-12-25）** |
| 1 | 步驟 0（#118，已合併） | 是 | 等 PR 2 |
| 2 | Laravel 9 | 是 | **第 1 次**，觀察寄信幾天 |
| 3 | Laravel 10 | 是 | 等 PR 4 |
| 4 | Livewire 3 | 需要 PR 3 | **第 2 次**，驗證互動功能 |
| 5 | Laravel 11 | 需要 PR 4 | 等 PR 7 |
| 6 | Laravel 12 | 是 | 等 PR 7，除非 13 遇到阻礙 |
| 7 | Laravel 13 | 是 | **第 3 次** |

- 這樣切是把三種風險分開：寄信、前端互動、框架版本。出問題時容易判斷原因。
- 步驟 0 對使用者沒有可見變化，#117 又已先移除 sitemap 並更新套件，不值得單獨部署一次，所以併入第 1 次。
- 不建議再合併成更少次，出錯時會較難定位。
- **#117 要先部署**：它會加密既有的身分證字號、改變登入比對方式。已於 2026-12-25 部署，公開頁面正常。真實帳號的 Portal 登入、租借歸還、個人資料頁也已確認正常。
- 若時程只夠到 12，2027-02-24 前仍要再升 13。

## 三次部署的前提與步驟

共同步驟見下一節，這裡只列每次不同的地方。**main 上只合併到該次要部署的 PR**，下一批等這次部署穩定後再合併，正式站才不會拉到還不該上線的版本。

### 第 1 次：步驟 0 + Laravel 9（2026-12-25 完成）

- **前提**：#118、#119 已合併（完成）；真實帳號已在正式站確認 Portal 登入、租借歸還、個人資料頁（完成）。
- **部署前**：依步驟 1 的「SMTP 加密設定」核對 `.env`。
- **部署後**：立刻報名一次社課，確認收到信；再登入一次。觀察寄信幾天。

### 第 2 次：Laravel 10 + Livewire 3（2026-12-25 完成）

- **前提**：第 1 次部署後寄信正常；PR 3、PR 4 都已合併，不要只上 PR 3。
- **部署時**：選離峰時間。view 快取一定要清，否則幾乎所有頁面都是 500。
- **部署後**：確認 `/livewire/livewire.min.js` 的內容是 JavaScript 而不是網頁；依步驟 3 的清單操作評分、評論、換頁、租借；確認 Discord 告警收得到。已開著的舊頁面要重新整理。

### 第 3 次：Laravel 11–13（2026-12-29 完成）

- **前提**：第 2 次部署後互動功能正常；PR 5、6、7 都已合併；PHP 在 8.4.1 以上（見下方 laradock）。
- **部署前**：依步驟 1 的「SMTP 加密設定」再核對一次，11 以後會依連接埠判斷加密方式。
- **部署時**：所有人會被登出一次，建議先公告。
- **部署後**：執行步驟 6 的驗證清單，並再寄一次報名信。

## 部署注意事項

每次部署依序執行：

1. 備份資料庫、`.env` 與 `public/uploads`，記下目前的 commit。**`APP_KEY` 不能更換或遺失**：#117 之後身分證字號以它加密，換掉就解不開。Laravel 8 加密的值在 13 可以解開【實測】。
2. 開啟維護模式：`php artisan down`。
3. **清空佇列**。報名信以序列化物件存在 `jobs` 資料表，跨大版本不保證能還原：
   `php artisan queue:work --stop-when-empty --force`（維護模式下要加 `--force` 才會處理），再確認 `jobs` 是空的。暫停 cron，避免新的 worker 啟動。
   **要用執行排程的帳號執行，不要用 root**：root 會在 `storage/framework/cache/data` 留下排程無法寫入的資料夾，之後排程每分鐘都失敗，信也寄不出去【第 1 次部署時發生過】。
4. **更新程式碼之前，先清除舊快取**：`php artisan optimize:clear`，再刪除 `bootstrap/cache/*.php`。舊快取記著已移除的套件，更新後網站與 artisan 都無法啟動，連 `optimize:clear` 也不能執行【實測】。
5. 更新程式碼，執行 `composer install --no-dev --optimize-autoloader`。**只用 `install`**，不要在正式站執行 `update`。
6. 再執行一次 `php artisan optimize:clear`。實測升 Livewire 3 後沒清 view 快取，幾乎所有頁面都是 500。
7. `php artisan migrate --force`。這次升級本身沒有新的 migration；#117 的 2 個已在前置部署時執行。
8. `php artisan config:cache`、`route:cache`、`view:cache`。若退回 Livewire 2 的版本，還要執行 `php artisan livewire:discover`，否則用到 Livewire 的頁面都是 500【第 1 次部署時發生過】。
   開放網站前，用 `php artisan down --secret=<隨機字串>` 的網址在維護模式中先看過主要頁面。
9. 重新啟動 PHP-FPM 讓 OPcache 失效，恢復 cron，`php artisan up`。
10. 執行該步驟的驗證清單，觀察 `storage/logs`，並確認排程在開放後一兩分鐘內沒有錯誤。

若更新後才發現無法啟動，刪除 `bootstrap/cache/*.php` 再重跑 `composer install`。只跑 `composer install`（不加 `--no-scripts`）也會恢復，但它不清路由快取，舊路由會留著【實測】。

執行 migration 的資料庫帳號不需要最高權限。以只有讀寫與 CREATE、ALTER、DROP、INDEX、REFERENCES 的帳號，在本機跑過完整的 `migrate:fresh`【實測】。

升 Livewire 3 時，已開著舊頁面的使用者需要重新整理，建議在離峰時間部署。

### laradock

- **PHP 需要 8.4.1 以上。** Laravel 13 本身只要求 8.3，但每一版 `composer.lock` 的正式套件都要求 8.4.1（13 有 16 個 Symfony 8 套件）。版本不足時 `composer install` 會拒絕安裝。
- 本機的 `php-fpm` 與 `workspace` 映像是 PHP 8.4，測試用 8.4.26，不用再改。
- 正式站的 PHP 版本已確認符合需求（2026-12-25）。第 3 次部署前仍要用 `php -v` 核對 `php-fpm`、執行 Composer 與 cron 的容器都在 8.4.1 以上；不足時先把 laradock 的 `PHP_VERSION` 設為 `8.4`、重建映像，確認目前版本正常後再部署。
- 9 與 10 官方沒有宣告支援 PHP 8.4，會出現棄用訊息但測試全過【實測】。這是不在這兩版久留的另一個理由。
- 若啟用 `php-worker` 容器，PHP 版本要與 `php-fpm` 一致，並安裝相同擴充。
- 現有 nginx 設定會把 `/livewire/livewire.min.js` 轉給 `index.php`，不用改【實測】。`APP_DEBUG=false` 時只有 min 版，`livewire.js` 不存在。正式站若有靜態 `.js` 的規則要另外確認。

## 回復方式

升級過程不改變資料庫結構，所以每一步都能只還原程式碼：

1. `php artisan down`，停止 cron。
2. 清空佇列。新版寫入的工作不要留給舊版執行。
3. `php artisan optimize:clear` 並刪除 `bootstrap/cache/*.php`，再切回部署前的 commit，執行 `composer install --no-dev --optimize-autoloader`。
4. `php artisan optimize:clear`，重新建立快取，重啟 PHP-FPM，`php artisan up`。

- **最多退回含 #117 的版本。** 更早的程式不會解密，會把身分證字號的密文當成原值。
- **不要用 `migrate:rollback` 回復。** 既有 migration 本來就無法完整 rollback（見下方第 6 項）。
- 從第 3 次部署退回時，所有人會再登出一次，不會出錯【實測】。
- 除非資料損毀，不需要還原資料庫備份；還原會遺失部署後的報名與租借。

## 測試安全網

Laravel 8 時共 216 個測試，試跑的每一版都通過；之後各步驟又補了一些，數量見各步驟的進度。為升級新增的是這 4 個檔案、50 個測試：

| 檔案 | 涵蓋 |
|---|---|
| `tests/Feature/PublicPagesTest.php` | 所有公開頁面，有資料與沒資料兩種情況 |
| `tests/Feature/OfficerContentTest.php` | 公告、行事曆、FAQ、社課、紀錄的新增與編輯 |
| `tests/Feature/CourseMailTest.php` | 社課報名、信件內容、佇列、`CourseReminder::sendEmail()`、排程 |
| `tests/Feature/LivewireListingTest.php` | 分頁、搜尋、篩選、評分表單 |

刪除、歸還、登出、租借確認、Portal 登入、Discord、HTML 過濾與圖片上傳，由 #117 的其他測試涵蓋。仍沒有涵蓋：瀏覽器端的 JavaScript。

## 盤點時發現的既有問題

都不是升級造成，盤點時已實際重現（第 7 項為檢視程式碼）。升級完成後已全部修正並補上測試。

1. **（已修正）篩選後無法換頁**：`JudgementComponent/Page.php` 的 `render()` 只要有搜尋或篩選條件就呼叫 `resetPage()`，因此超過 10 筆時永遠停在第 1 頁。改為只在條件改變時重設。
2. **（已修正）社課影片顯示的日期是今天**：`livewire/course-video/page.blade.php` 讀取舊欄位 `date`，新社課不再寫入，`Carbon::parse(null)` 就變成今天。改用 `start_date`，早期社課沒有才用 `date`。
3. **（已修正）可以重複報名同一社課**：`CourseController::register()` 沒有檢查，資料表也沒有唯一限制，提醒信可能重複寄送。改為鎖住社課後檢查；沒有加唯一限制，既有的重複資料也不會自動清除。
4. **（已修正）網址帶不存在的編號會 500**：`/course/edit/{id}`、`/post/{id}/edit`、`/course/register/{id}`。報名那一個會先留下無效的報名紀錄才出錯。
5. **（已修正，移除路由）兩個壞掉的路由**：`GET /post/{id}` 使用未定義的常數 `id`；`POST /record/imgur` 指向不存在的 `callImgurApi()`。
6. **（已修正）migration 無法完整 rollback**：`2023_05_22_204105_add_new_colume_to_courses_table.php` 的 `down()` 把 `date` 打成 `dete`，另有多個 `down()` 欄位名稱、資料表名稱寫錯或漏刪欄位。`MigrationRollbackTest` 會完整退回再重跑。
7. **（已修正，儲存時重算）評分結果可能與輸入不符**：計算後再改欄位直接儲存，存的是舊分數。
8. （已刪除）`MailController` 沒有路由，使用的 `mail.test` 樣板也不存在。

## 已決定

- 2026-12-25：移除 Sanctum、PWA 套件、Sail（sitemap 已移除）。已確認沒有外部程式使用 `/api/user`。
- 2026-12-25：正式站分 3 次部署（步驟 0 + Laravel 9、Laravel 10 + Livewire 3、Laravel 11–13），#117 先單獨部署。
- 2026-12-25：升 13 時 session 改用 `json`，獨立成一個 commit，方便拿掉。

## 參考資料

- 官方升級指南：[9](https://laravel.com/docs/9.x/upgrade)、[10](https://laravel.com/docs/10.x/upgrade)、[11](https://laravel.com/docs/11.x/upgrade)、[12](https://laravel.com/docs/12.x/upgrade)、[13](https://laravel.com/docs/13.x/upgrade)
- [Laravel 支援期限](https://laravel.com/docs/13.x/releases#support-policy)
- [Livewire 3 升級指南](https://livewire.laravel.com/docs/3.x/upgrading)
- [Monolog 升級說明](https://github.com/Seldaek/monolog/blob/main/UPGRADE.md)
