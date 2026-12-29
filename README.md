# TeamSpace

**日本語** · [English guide](README.en.md) · [公開デモ](https://groupware.yuus-program.com/login) · [v1.8.0](https://github.com/Yuusuke9228/groupware/releases/tag/v1.8.0) · [導入手順](#setup)

**v1.8.0**：ホームのカードをドラッグして自由に配置・リサイズ。WEBDBの集計を最大3件までホームに表示できます。[更新手順とテスト結果](docs/releases/v1.8.0.md)

**v1.7.0**：部署・役職ごとのメニュー、ホームの配置設定、複数台帳の横断検索・集計と条件通知を追加しました。[更新手順と設定例](docs/releases/v1.7.0.md)

TeamSpace は、予定表や稟議と一緒に、**自社の業務台帳、入力フォーム、印刷用の帳票**を作れる PHP 製のグループウェアです。自社サーバーや VPS に設置して使えます。

たとえば、納品先と売上明細を別々に管理していても、出荷担当者には一枚の紙で渡したい。アプリスタジオで台帳の列を選び、用紙の上に宛名、明細表、読み取り用のコードを置くと、右のような PDF を出力できます。

| 自由配置エディター | 出力した PDF（上部抜粋） |
|---|---|
| ![日本語の列名を使って売上明細書を配置](docs/tour/canvas-ja.png) | ![青空商事向けの明細2行、合計3,000円、QRとバーコード](docs/tour/canvas-pdf.png) |

## 最初の一枚を出してみる

1. [公開デモ](https://groupware.yuus-program.com/login)にログイン。管理者は `admin`、一般ユーザーは `yamada` / `tanaka` / `suzuki`、デモ専用パスワードは `demo1234` です。
2. [WEBデータベース → アプリスタジオ](https://groupware.yuus-program.com/webdatabase/studio?lang=ja)で、上の自由配置例とは別の表形式の見本 **DEMO-06 売上明細書** を選びます。
3. **保存版・全件 PDF** を押し、S-101 の 20,000 円と S-102 の 40,300 円が **60,300 円** になることを確認します。保存版は画面の一時検索ではなく、保存した条件で再取得します。

> 共有デモは定期的に初期化されます。実データ、機密資料、外部カレンダーの秘密 URL は登録せず、外部への送信もお控えください。

| DEMO-06 売上明細書 | DEMO-10 棚卸表 |
|---|---|
| ![伝票別の数量、単価、売上額と合計](docs/tour/report-06.png) | ![帳簿数と実棚数の差異と実査者欄](docs/tour/report-10.png) |
| **DEMO-12 製造指示書** | **DEMO-20 総合業務帳票** |
| ![必要数量と現在庫から部材の不足を確認](docs/tour/report-12.png) | ![受注、部材、請求を並べた帳票](docs/tour/report-20.png) |

[見本20種類の定義](scripts/seed_report_library.php)には見積書、請求書、ラベルや日報もあります。一部は集計済みの架空データを使用しています。

## 業務台帳から帳票まで

| 1. 台帳を選ぶ | 2. ヘッダーと明細を指定する |
|---|---|
| ![WEBデータベースの台帳一覧](docs/tour/db.png) | ![売上明細書の印字名と計算列を設定](docs/tour/designer-ja.png) |

- **入力**：20種類の項目、セクション、必須指定、計算欄。例えば `{数量} * {単価}` をサーバーで再計算します。
- **検索**：明細 → 売上 → 得意先とたどり、途中の台帳から別の枝も追加。参照の順引き・逆引き、共通キー、必須・任意結合を選べます。実行者には参照先すべての閲覧権限が必要です。
- **出力**：台帳の名前を変えずに印字名を指定。自由配置、サブレポート、条件集計、棒グラフ、クロス集計、QR、Code 128、伝票別 ZIP に対応します。
- **運用**：版の復元、背景 PDF への差し込み、予約出力、管理者本人への添付配送、任意の電子署名。デモの自己署名は発行者の身元を保証しません。
- **拡張**：[表示プラグイン](public/js/webdb-plugins/summary.js)は管理者の承認制です。ページと同じ権限で動くため、信頼できるコードだけを配置してください。

結合結果は最大12ノード、48列、2,000行。超過時は途中までの合計を出さずに停止します。明細と入金のような複数の枝をつなぐと行が増えるので、伝票キーと明細キーを別にして検算してください。[操作・制約](docs/webdb-studio.md) · [署名と予約出力の設定](docs/releases/v1.6.0.md)

## 使い方と設計を読む

- **どの仕事から試すか迷ったら**：[Yuu’s Memo の全機能ガイド](https://www.yuus-program.com/2026/12/29/teamspace-php-groupware-webdb-pdf/)。受注から出荷までを実画面とサンプル SQL でたどります。
- **入金日を足すとなぜ売上が増える？** [note の開発記録](https://note.com/abcdefgh92834/n/n48b6d22d3550)では、60,300 円が 80,300 円に見える例から帳票の設計を説明します。
- **100万件の明細から1,000件を抽出する**：[Zenn の負荷試験](https://zenn.dev/yuusuke9228/articles/4419ffe4e771be)で、並べ替えを後に回せた理由と、まだ時間のかかる条件を比較します。
- **再予約したのに古い PDF が届くのを防ぐ**：[Qiita の実装解説](https://qiita.com/yu9228/items/387a14af5a7b35dc6c6e)で、世代番号と条件付き UPDATE を追います。

## チームの日常業務

| 施設と備品の空き時間 | 申請テンプレート |
|---|---|
| ![施設予約の日表示](docs/tour/room.png) | ![ワークフローのひな形一覧](docs/tour/flow.png) |
| **ファイルの原本と履歴** | **利用者・管理者ガイド** |
| ![ファイル管理のフォルダと履歴](docs/tour/files.png) | ![利用ガイドの目次](docs/tour/help.png) |

ホームのポータルリンクには既存の社内システムを登録できます。既存のファイル共有を使い続けたい場合は、TeamSpace 側のモジュールやユーザー別の操作権限を見直してください。

[利用者ヘルプ](https://groupware.yuus-program.com/help) · [管理者マニュアル](https://groupware.yuus-program.com/help/admin-manual) · [インストールマニュアル](https://groupware.yuus-program.com/help/install-manual)

| ダッシュボード | スケジュール（月表示） | タスクボード |
|---|---|---|
| ![Dashboard](docs/screenshots/dashboard.png) | ![Schedule](docs/screenshots/schedule-month.png) | ![Tasks](docs/screenshots/task-board.png) |

| ワークフロー | メッセージ | 掲示板 |
|---|---|---|
| ![Workflow](docs/screenshots/workflow.png) | ![Messages](docs/screenshots/messages.png) | ![Bulletin](docs/screenshots/bulletin.png) |

---

## Features / 機能一覧

### 📅 スケジュール管理
- 日・週・月ビューでの個人スケジュール管理
- 組織単位でのスケジュール共有（組織 日・週・月ビュー）
- 参加者の管理と参加ステータス追跡
- Google Calendar / iCal 連携（ICSインポート・エクスポート）
- 外部カレンダー購読（iCal URL同期）

### 💬 メッセージ
- 受信トレイ・送信済み・スター付きの管理
- 返信・全員に返信・転送
- 未読管理とスター機能

### 💚 チャット
- 2名以上で自由にグループ作成（組織・権限制約なし）
- リアルタイム更新（短周期ポーリング）
- ファイル添付送信とダウンロード
- 既読表示（送信メッセージの既読人数）
- 未読バッジ表示（メニュー・モバイル）
- PWA / ブラウザ通知対応

### 📋 掲示板
- カテゴリ別の投稿管理
- コメント機能
- 全社・組織・指定ユーザーへの公開

### 📝 ワークフロー（稟議・申請）
- カスタマイズ可能な申請テンプレート
- ドラッグ&ドロップのフォームデザイナー
- 多段階承認経路の設定
- 代理承認、未承認の催促通知
- 申請の統計情報ダッシュボード
- PDF / CSVエクスポート

### ✅ タスク管理（カンバンボード）
- 個人・チーム・組織単位のタスクボード
- ドラッグ&ドロップでのカード移動
- チェックリスト、ラベル、コメント機能
- チームの作成と管理

### 🧠 Visual Boards
- ノードベースの思考整理ボード（カンバンと分離）
- 無限キャンバス（パン / ズーム）
- Enter: 兄弟ノード追加、Tab: 子ノード追加
- 接続線、折りたたみ、Undo / Redo、自動レイアウト
- テンプレート: Blank / Mind Map / Flowchart / Brainstorm / Planning / Team Planning / Personal Thinking
- 親ノード付け替え、ノード複製
- 個人 / チーム / 組織での共有
- タスク連携（ノードからタスク参照）
- JSON / PDF / PNG 出力
- URL: `/visual-boards`

### 📊 日報
- テンプレート + 構造化項目による日報作成
- リッチテキスト本文入力
- 活動ログ（時系列）入力
- 分析明細（案件 / 業種 / 商品 / プロセス）入力
- 月目標管理（予実比較）
- 添付ファイル、コメント、いいね
- 週間 / 月間 / タイムライン / 分析ビュー
- 分析結果のCSV出力

### 📁 ファイル管理
- フォルダ階層によるファイル管理
- バージョン管理（チェックアウト / チェックイン）
- ファイル単位のアクセス権限設定
- 承認リクエスト機能

### ☁️ ファイル共有
- 大容量ファイル共有向けのアップロード/配布
- 公開リンク（ログイン不要）と限定リンク（ログイン必須）
- 共有リンク設定（有効期限 / パスワード / ダウンロード回数上限）
- 共有先のユーザー / 組織 / アドレス帳連絡先 / メールアドレス指定と通知（メールキュー連携）
- 共有リンク画面は対象ファイルのみを表示（専用導線）
- 発行済みリンクの無効化とファイル削除
- 管理者による容量ガバナンス（1ファイル / 全体 / ユーザー / 組織）

### 🗄️ WEBデータベース
- [アプリスタジオの操作・移行手順・表示プラグイン](docs/webdb-studio.md)
- 独自フィールド定義によるカスタムデータ管理
- GUIフォームビルダー（並び替え / セクション / 表示切替 / 必須設定）
- リレーション・ルックアップ機能
- 親子テーブル入力（ヘッダ + 明細）
- 保存ビュー（ユーザー / 組織 / 全体）
- 集計ビュー・グラフビュー（件数 / 合計 / 平均）
- CSV インポート・エクスポート
- レコード間の関連付け
- 管理者向けデモサンプル投入（売上・売上明細を含む）

### 📇 アドレス帳
- 連絡先情報の一元管理
- CSVインポートによる一括登録

### 🏢 施設予約
- 会議室・備品などの施設管理
- 日・週・月表示で予約の作成・管理

### 🔔 通知システム
- リアルタイム通知
- メール通知（SMTP / sendmail / PHP mail()）
- 通知設定のカスタマイズ
- メール送信キュー処理
- PWA Push 通知（購読 / 解除 / テスト送信）

### 📱 PWA（Progressive Web App）
- ホーム画面追加・インストール対応（iOS/Android/PC）
- `manifest.json` / `service-worker.js` によるアプリ体験
- オフライン時のフォールバック画面
- ブラウザ通知基盤（Web Push）連携

### 🔍 全文検索
- 横断的な全文検索機能

### 🔗 外部連携
- Google Calendar 連携
- iCal 形式でのカレンダー公開
- 外部カレンダー購読・同期
- CSV エクスポート
- SSO 連携（OIDC / SAML 2.0）
- SCIM 2.0 によるユーザープロビジョニング

### ⚙️ 管理機能
- ユーザー管理（作成・編集・パスワード変更）
- 組織管理（階層構造対応）
- CSV一括インポート（ユーザー・組織・アドレス帳）
- システム設定（メール設定・通知設定）
- 認証・PWA・SCIM 設定
- 非常用ローカル管理者ログイン導線（SSO誤設定時の復旧）
- デモデータ管理（本日から3年分の補充 / 全再構築）

### 📱 レスポンシブ対応
- モバイルフレンドリーなUI

---

<a id="setup"></a>

## Requirements / 動作環境

| 項目 | 要件 |
|------|------|
| PHP | 8.3 以上 |
| MySQL | 5.7 以上 |
| Webサーバー | Apache（mod_rewrite 有効）または Nginx |
| Composer | 2.x |

---

## Installation / インストール手順

### 手動インストール

#### 1. リポジトリのクローン

```bash
git clone https://github.com/Yuusuke9228/groupware.git
cd groupware
```

#### 2. 依存パッケージのインストール

```bash
composer install
```

#### 3. 設定ファイルの準備

```bash
cp config/database_sample.php config/database.php
cp config/config_sample.php config/config.php
```

#### 4. データベース設定

`config/database.php` を編集し、お使いの環境に合わせて設定してください:

```php
return [
    'host'     => 'localhost',
    'dbname'   => 'groupware',
    'username' => 'your_db_user',
    'password' => 'your_db_password',
    'charset'  => 'utf8mb4',
    'port'     => 3306
];
```

#### 5. アプリケーション設定

`config/config.php` を編集し、必要に応じて設定を変更してください:

```php
return [
    'app' => [
        'name'     => 'GroupWare',
        'version'  => 'v1.8.0',
        'timezone' => 'Asia/Tokyo',
        'debug'    => false,        // 本番環境では false に設定
        'url'      => 'https://your-domain.com'
    ],
    'auth' => [
        'session_name'     => 'gsession_user',
        'session_lifetime' => 86400,
        'remember_me_days' => 30
    ],
    'upload' => [
        'max_size'           => 10485760, // 10MB
        'allowed_extensions' => ['jpg','jpeg','png','gif','pdf','doc','docx','xls','xlsx','ppt','pptx']
    ]
];
```

#### 6. データベースのセットアップ

以下は空の検証用DB専用です。初期スキーマだけでは帳票機能は揃いません。初期化後にインストールマニュアルと各リリースの手順に従い、不足する更新を古い順に適用してください。HTTPS と管理者パスワード変更が済むまで外部には公開しないでください。

```bash
mysql -u root -p -e "CREATE DATABASE groupware CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
mysql -u root -p groupware < db/schema.sql
```

#### 7. Webサーバーの設定

**Apache の場合:**

```apache
<VirtualHost *:80>
    ServerName groupware.example.com
    DocumentRoot /path/to/groupware/public

    <Directory /path/to/groupware/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

`mod_rewrite` が有効であることを確認してください:

```bash
sudo a2enmod rewrite
sudo systemctl restart apache2
```

**Nginx の場合:**

```nginx
server {
    listen 80;
    server_name groupware.example.com;
    root /path/to/groupware/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

#### 8. ディレクトリの権限設定

```bash
# 既存権限を壊さないため、必要最小限のみ設定
chmod 775 uploads exports public/uploads
```

#### 9. メール通知の設定（任意）

管理画面の「設定 > メール設定」から送信方式（SMTP / sendmail / PHP mail()）を設定できます。

メール送信キューを処理するには、cronを設定してください:

```bash
# crontab -e
* * * * * php /path/to/groupware/scripts/process_email_queue.php
```

予約帳票は scripts/process_studio_reports.php、外部予定の取得は scripts/process_calendar_imports.php、CSVなどの自動化は scripts/process_automation_jobs.php を必要に応じて別途定期実行します。

### デモデータの手動実行

> 隔離した使い捨て環境専用です。実運用のDBには実行しないでください。

```bash
# 本日から3年分のデモデータを補充
php scripts/rebuild_demo_data.php --mode=refresh --years=3

# 全データをデモ用に再構築（破壊的）
php scripts/rebuild_demo_data.php --mode=rebuild --years=3
```

### 既存環境のアップグレード

DB・添付・設定を退避し、復元を確認します。初期スキーマを再投入せず、対象版の未適用分だけを順に確認してください。[v1.5.0 から v1.6.0 への更新・切り戻し](docs/releases/v1.6.0.md)

## Default Login / 初期ログイン情報

| 項目 | 値 |
|------|------|
| ユーザー名 | `admin` |
| パスワード | `admin123` |

> **重要:** ログイン後、必ず管理者パスワードを変更してください。

---

## Configuration / 設定

### 環境変数

環境変数による設定の上書きに対応しています。`.env` ファイルまたはサーバー環境変数で設定可能です。

#### メール設定

| 環境変数 | 説明 | 例 |
|----------|------|-----|
| `GW_MAIL_TRANSPORT` | 送信方式 | `smtp`, `sendmail`, `mail` |
| `GW_MAIL_FROM_EMAIL` | 送信元メールアドレス | `noreply@example.com` |
| `GW_MAIL_FROM_NAME` | 送信者名 | `GroupWare` |
| `GW_MAIL_REPLY_TO_EMAIL` | 返信先アドレス | `support@example.com` |

#### SMTP設定

| 環境変数 | 説明 | 例 |
|----------|------|-----|
| `GW_SMTP_HOST` | SMTPサーバー | `smtp.gmail.com` |
| `GW_SMTP_PORT` | ポート番号 | `587` |
| `GW_SMTP_SECURE` | 暗号化方式 | `tls`, `ssl` |
| `GW_SMTP_AUTH` | SMTP認証 | `true` |
| `GW_SMTP_USERNAME` | SMTPユーザー名 | `user@gmail.com` |
| `GW_SMTP_PASSWORD` | SMTPパスワード | `app-password` |
| `GW_SMTP_TIMEOUT` | タイムアウト(秒) | `30` |
| `GW_SMTP_ALLOW_SELF_SIGNED` | 自己署名証明書許可 | `false` |

#### その他

| 環境変数 | 説明 | 例 |
|----------|------|-----|
| `GW_SENDMAIL_PATH` | sendmailパス | `/usr/sbin/sendmail` |
| `GW_APP_URL` | アプリケーションURL | `https://groupware.example.com` |

---

## Project Structure / ディレクトリ構造

```
groupware/
├── config/             # 設定ファイル
├── Controllers/        # コントローラー
├── Core/               # コアライブラリ (Router, Auth 等)
├── db/                 # データベーススキーマ
├── exports/            # エクスポートファイル出力先
├── Models/             # モデル
├── public/             # 公開ディレクトリ (DocumentRoot)
│   ├── index.php       # エントリーポイント
│   ├── css/            # スタイルシート
│   ├── js/             # JavaScript
│   └── uploads/        # アップロードファイル
├── scripts/            # バッチスクリプト
├── uploads/            # ファイル管理用アップロードディレクトリ
└── views/              # ビューテンプレート
```

- ルート直下ファイルの監査結果: `docs/root-file-audit.md`

---

## Testing / テスト

```bash
composer test
# または
vendor/bin/phpunit
```

主なユニットテスト:
- `tests/Unit/WebDatabaseValidationServiceTest.php`
- `tests/Unit/FilePermissionServiceTest.php`
- `tests/Unit/ScheduleDisplaySettingsTest.php`

---

## Contributing / コントリビュート

コントリビュートを歓迎します。詳細は [CONTRIBUTING.md](CONTRIBUTING.md) をご覧ください。

基本的な流れ:

1. このリポジトリをForkする
2. フィーチャーブランチを作成する (`git checkout -b feature/amazing-feature`)
3. 変更をコミットする (`git commit -m 'Add amazing feature'`)
4. ブランチをPushする (`git push origin feature/amazing-feature`)
5. Pull Requestを作成する

---

## License / ライセンス

このプロジェクトは [GNU General Public License v3.0](LICENSE) のもとで公開されています。

---

## Roadmap (Planned) / 今後の予定

- 多言語対応（UI / Help / Docs）の段階的強化
- セルフホスト導入体験の改善
- Issue / Discussion / PR を中心としたコミュニティ運用
- 将来的な導入支援・マネージド提供の選択肢整備

---

## Author / 作者

- **Yuusuke9228** - [GitHub](https://github.com/Yuusuke9228)

---

## Acknowledgements / 謝辞

このプロジェクトは以下のオープンソースライブラリを使用しています:

- [TCPDF](https://github.com/tecnickcom/TCPDF) - PDF生成
- [PHPMailer](https://github.com/PHPMailer/PHPMailer) - メール送信
