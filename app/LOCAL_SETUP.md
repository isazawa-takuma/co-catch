# ローカル起動手順

Docker Desktopを起動し、リポジトリの `app` ディレクトリで実行します。PHP 8.4系とLaravel 13を使用します。

```bash
cd app
docker run --rm -v "$PWD:/app" -w /app laravelsail/php84-composer:latest composer install
cp -n .env.example .env
./vendor/bin/sail build --pull laravel.test
./vendor/bin/sail up -d
```

新規のローカル環境でのみ、`./vendor/bin/sail artisan key:generate` と `./vendor/bin/sail artisan migrate --seed` を続けて実行します。既存環境の更新では `.env`・アプリキー・DBをそのまま使用してください。今回のPHP更新にデータの再投入は不要です。

本番への配備は別作業です。WebとCLI双方でセキュリティ修正済みのPHP 8.4が使えることを確認し、DBと現行リリースをバックアップしてください。配備物は以前のZIPを流用せず、更新した `composer.lock` から `composer install --no-dev --optimize-autoloader` で作成し、対象環境で `composer check-platform-reqs --no-dev` を実行してください。

ブラウザで以下を開きます。

```text
http://localhost:8080
```

停止する場合:

```bash
./vendor/bin/sail down
```

## メールサーバーなしでのユーザー追加

管理者は「管理者ユーザー」、アポインターは「アポインター管理」の「追加」から登録します。登録後の画面に表示される「ログイン情報をコピー」で、本人の個別チャットへ共有してください。メール送信やSMTP設定は不要です。

この一覧分離を既存環境に配備する際は、DBをバックアップし、利用を一時停止した状態で新しいコードと `php artisan migrate --force` を適用してください。同じメールアドレスは管理者ログインとユーザーログインに各1件まで登録できます。営業とアポインターは同じユーザーログインを利用するため、両者間での重複はできません。区分をまたいで同じメールを登録した後は、旧版へ戻す前に重複の解消が必要です。

初期パスワードの有効期限は7日間です。本人が初回ログインすると氏名・新しいパスワードの設定画面へ進み、完了するまで通常画面を利用できません。共有情報は一度だけ表示され、確認できなくなった場合はユーザー行の三点メニューから「初期パスワード再発行」を実行します。再発行もメールを送信せず、同じ共有欄を表示します。

Mailpitは通常の起動には含まれません。別機能のメール送信を開発中に確認する場合のみ、明示して起動できます。

```bash
docker compose --profile mail up -d mailpit
```

すでに起動済みのMailpitを停止する場合は `docker compose --profile mail stop mailpit` を実行します。

## よくあるエラー

### `Table 'opnavi_crm.opnavi_customers' doesn't exist`

原因は、MySQLには接続できているが、Laravelのマイグレーションがまだ実行されておらず、必要なテーブルが作成されていない状態です。

以下を実行してください。

```bash
cd /Users/torto/Documents/Codex/2026-07-12/new-chat/app
./vendor/bin/sail artisan migrate --seed
```

MySQL起動直後で失敗する場合は、10秒ほど待ってからもう一度実行してください。

開発初期でデータを消して作り直してよい場合のみ、以下でも復旧できます。

```bash
./vendor/bin/sail artisan migrate:fresh --seed
```

`migrate:fresh` は既存データを削除するため、運用データが入った後は使わないでください。

初期担当者:

- 砂澤
- 荒

CSVインポートテンプレート:

```text
public/templates/opnavi_import_template.csv
```

## 取込済み顧客の掲載OTAを補正する場合

掲載数はCSV「国内掲載OTA」の媒体数です。「その他1」「その他2」等は「その他OTA名」の同じ順番の名前を使用します。
同じ媒体の複数URLは件数を増やしません。URLがない媒体は「URL未登録」、掲載媒体欄にない媒体のURLは「参考リンク」として表示します。リンク先の公開状況は自動検証しません。

本番ではDBをバックアップし、更新したアプリとマイグレーションを配備してください。CSVは**実際に取り込んだコピー**を公開ディレクトリ外に置きます。以下はLaravelのアプリディレクトリで実行します。

```bash
php artisan migrate --force
php artisan opnavi:repair-listings "/path/to/import.csv"
```

2つ目のコマンドは確認のみです。対象ごとの掲載数、リンクの変更前後、Web URLの補正を確認してください。問題がなければ次で適用します。

```bash
php artisan opnavi:repair-listings "/path/to/import.csv" --apply
```

営業日数などは通常の取り込みと同じ判定です。事業者名・住所で照合し、未登録の顧客は作成しません。CSVの重複、掲載媒体の不一致、CSVにない既存リンクなどは「要確認」としてスキップします。既存のWeb URLはCSVと同じ無効な値だけが補正対象です。担当者・営業メモ・架電履歴は更新しません。適用後は再び確認のみで実行し、「差分あり」が0件になったことと「要確認」の内訳を確認してください。通常のCSV再インポートで代用しないでください。

### 1事業者のOTAだけを復旧する場合

旧版では「媒体名: URL」の形式でないURLが保存されず、リンクが0件のときは「Activity Japan」も空白で分割して掲載数を1件多く数えることがありました。アプリの更新だけでは既存のデータは変わりません。上記のバックアップ・配備・マイグレーション後に、対象を絞って確認します。

```bash
php artisan opnavi:repair-listings "/path/to/import.csv" --business-name="Debut icci 代官山" --ota-only
```

東京の取り込み用CSVでは、この事業者の正しい内訳は掲載7社、リンク4本（じゃらん・楽天トラベル・アソビュー！・Activity Japan）、URL未登録3社です。差分が想定どおりなら同じコマンドの末尾に `--apply` を付けて反映し、再度 `--apply` なしで「差分あり: 0」を確認します。氏名ではなく**事業者名の完全一致**で絞り込み、同名の複数候補がある場合や、既存リンクを安全に照合できない場合は更新しません。`--ota-only` では公式WebサイトのURLも変更しません。
