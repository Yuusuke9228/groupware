# TeamSpace メニューとホームの運用

- 管理者：システム設定 → 全社メニュー設定（`/settings/menu`）。「基本だけ」で予定・メッセージ・タスク・ワークフロー・掲示板を選択。必要な入口だけ「固定」にすると、個人設定より前に並ぶ。全員に同じ配置を求める場合のみ個人設定を一時停止する。解除すると各人の配置が戻る。
- 個人：右上のユーザー名 → マイメニュー（`/preferences/menu`）、またはホームの日付横「表示設定」。ドラッグまたは上下ボタンで並べ替えて保存。非表示でも設定画面のアプリ名から開ける。全社標準に戻すと自分の設定だけ消える。個人設定を保存した人には後から標準を変更しても固定・ロック以外は原則反映されない。
- ホーム：今日・週間・タスク・未読・通知・社内リンク・クイックアクセスを個別に選択。メニューの非表示とは独立。スマホはホームと最初の5機能。ワークフローは従来どおり承認一覧へのショートカット。
- 利用禁止：システム設定 → セキュリティ → 機能・権限制御。管理者は既存仕様どおり利用可能。個人メニューや固定は権限を付与しない。すでに発行済みの公開共有リンクやICSトークンの失効、定期ジョブの停止は別操作。
- 保存：既存 settings の navigation_defaults と navigation_user_ユーザーID。DDL不要。切り戻しは変更コミットの revert で旧表示になり保存行は無視される。機能の利用禁止自体は別の設定なので、旧版への切り戻しで一部の制御が失われる点に注意。

## v1.8.0の拡張

[ホームの自由配置と個人集計カード](releases/v1.8.0.md)

## v1.7.0の拡張

[部署・役職別設定、12列グリッド、階層メニュー、横断集計、条件通知の手順](releases/v1.7.0.md)。以下は拡張前の比較です。

## 初期比較と検証対象

|公式資料|今回の対応|この変更では扱わない差分|
|---|---|---|
|[kintone お気に入り](https://jp.kintone.help/k/ja/id/040635)|よく使う機能を先頭へ|個別WEBDB・レコード・絞り込みの横断お気に入り|
|[Garoon](https://jp.cybozu.help/g6/ja/user/personal/header_footer.html)|管理者標準と個人変更可否|組織別テンプレートと異動時の優先順位|
|[Exment](https://exment.net/docs/ja/menu.html)|既存の社内システム入口と標準モジュールの選択|カスタムテーブル・プラグインを含む階層メニュー|
|[プリザンター](https://pleasanter.org/ja/manual/dashboard-add-parts)|ホームの部品選択|リサイズ・任意のグリッド配置、集計パーツ|
|[SharePoint](https://support.microsoft.com/en-gb/sharepoint/sites-pages/target-content-to-a-specific-audience-on-a-sharepoint-site?appver=spo160&helpid=spo_audiencetargeting&ns=spostandard&syslcid=2057&uilcid=2057)|権限と表示の分離|対象グループごとの情報配信とプレビュー|
|[Nextcloud](https://docs.nextcloud.com/server/stable/admin_manual/configuration_server/dashboard_configuration.html)|標準と個人のウィジェット選択|外部ウィジェット追加と安全な実行環境|

次の優先対象は部門別の管理。複数所属・主所属変更・退職時に参照権限が残らないことを先に検証する。次に個人の保存ビューと集計パーツ。導入前後の目的画面までのクリック数、初回表示時間、権限エラー件数を比較する。上表はナビゲーションに関する比較で、製品全体の同等性を示すものではない。

## 回帰テスト

`vendor/bin/phpunit -c phpunit.xml` と `node tests/e2e/navigation.cjs`。後者は設定を書き換えるため使い捨てDBと localhost (127.0.0.1:18949) 専用。Chrome と Playwright が必要。全機能有効・配置未設定から開始。admin、TEST_MANAGER、TEST_USER の3ユーザーに同じテスト専用 TEST_PASSWORD を設定。一般ユーザーは chat/file_share/visual_boards/integrations/messages、管理職は workflow/files の can_access を0にする。他は既定値。テスト後はDBコピーを破棄。実運用データで実行しない。
