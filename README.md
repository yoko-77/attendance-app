# coachtech 勤怠管理アプリ

## 概要

一般ユーザーが日々の出勤・休憩・退勤を打刻し、管理者がスタッフの勤怠を確認・修正・承認する勤怠管理システムです。

実装した機能は以下のとおりです。

### 一般ユーザー

- 会員登録・ログイン・ログアウト
  - （応用）会員登録時のメール認証、認証メールの再送
- 打刻
  - 出勤・休憩入・休憩戻・退勤（休憩は1日に何回でも可）
  - ステータス表示（勤務外・出勤中・休憩中・退勤済）
- 勤怠一覧
  - 月ごとの表示（「前月」「翌月」で切り替え）
  - 「詳細」から勤怠詳細へ移動
- 勤怠詳細
  - 出勤・退勤・休憩・備考の修正申請が可能
  - 修正申請したものは、自分の申請一覧の「承認待ち」と、管理者の申請一覧に表示される
  - 承認待ちの間、該当勤怠の修正はできず、「承認待ちのため修正はできません。」と表示される
- 申請一覧
  - 本人の修正申請が「承認待ち」「承認済み」に分けて表示される
  - 「承認待ち」の申請を管理者が承認すると、その申請は「承認済み」に表示が移る
  - 「詳細」から勤怠詳細画面に移動ができる（修正申請可能な画面もしくは承認待ちの画面が表示される）
- （応用）マイ勤怠レポート
  - 過去6か月の基本サマリー（総労働時間・総残業時間・平均労働時間）
  - 月次推移（月ごとの労働時間・残業時間）
  - 異常検知（当月の遅刻・早退・長時間労働の回数）

### 管理者

- ログイン・ログアウト（一般ユーザーとは別のログイン画面）
- 勤怠一覧
  - 日ごとの全ユーザーの勤怠の表示（「前日」「翌日」で切り替え）
- 勤怠詳細
  - 出勤・退勤・休憩・備考の直接修正が可能
- スタッフ一覧
  - 一般ユーザーの氏名・メールアドレスの表示
- スタッフ別勤怠一覧
  - 月ごとの表示（「前月」「翌月」で切り替え）
  - （応用）CSV出力
- 申請一覧
  - 全ユーザーの申請を「承認待ち」「承認済み」に分けて表示
  - 「詳細」から修正申請の内容表示
    - 未承認であれば画面下部に「承認」ボタンを表示
    - 承認済みであれば画面下部に「承認済み」を表示
- 修正申請の承認
  - 「承認」ボタンを押下すると、該当勤怠の内容が申請内容に書き換わり、管理者・一般ユーザーどちらの申請一覧でも「承認済み」に移る

### （応用）公開API

- 勤怠の一覧・詳細の取得（ログイン不要）
- 勤怠の登録・更新・削除（Sanctumのトークン認証。更新・削除は本人と管理者のみ）
- エラーは日本語のJSONで返す

## ER図

```mermaid
erDiagram
    users ||--o{ attendance_records : "user_id"
    users ||--o{ applications : "user_id"
    users ||..o{ personal_access_tokens : "tokenable_id（外部キーの設定なし）"
    attendance_records ||--o{ breaks : "attendance_record_id"
    attendance_records ||--o{ applications : "attendance_record_id"
    applications ||--o{ proposal_breaks : "application_id"
    breaks |o--o{ proposal_breaks : "break_id"

    users {
        bigint_unsigned id PK
        varchar(255) name "NOT NULL"
        varchar(255) email UK "NOT NULL"
        timestamp email_verified_at
        varchar(255) password "NOT NULL"
        varchar(100) remember_token
        tinyint(1) admin_status "NOT NULL"
        timestamp created_at
        timestamp updated_at
    }

    attendance_records {
        bigint_unsigned id PK
        bigint_unsigned user_id FK "NOT NULL"
        date date "NOT NULL"
        time clock_in "NOT NULL"
        time clock_out
        varchar(255) comment
        timestamp created_at
        timestamp updated_at
    }

    breaks {
        bigint_unsigned id PK
        bigint_unsigned attendance_record_id FK "NOT NULL"
        time break_in "NOT NULL"
        time break_out
        timestamp created_at
        timestamp updated_at
    }

    applications {
        bigint_unsigned id PK
        bigint_unsigned user_id FK "NOT NULL"
        bigint_unsigned attendance_record_id FK "NOT NULL"
        date new_date "NOT NULL"
        time new_clock_in "NOT NULL"
        time new_clock_out
        varchar(255) approval_status "NOT NULL"
        datetime application_date "NOT NULL"
        varchar(255) comment "NOT NULL"
        timestamp created_at
        timestamp updated_at
    }

    proposal_breaks {
        bigint_unsigned id PK
        bigint_unsigned application_id FK "NOT NULL"
        bigint_unsigned break_id FK "NULL可"
        time break_in "NOT NULL"
        time break_out
        timestamp created_at
        timestamp updated_at
    }

    personal_access_tokens {
        bigint_unsigned id PK
        varchar(255) tokenable_type "NOT NULL"
        bigint_unsigned tokenable_id "NOT NULL"
        varchar(255) name "NOT NULL"
        varchar(64) token UK "NOT NULL"
        text abilities
        timestamp last_used_at
        timestamp expires_at
        timestamp created_at
        timestamp updated_at
    }
```
## 環境構築

プロジェクト名「attendance-app」を、以下の手順に従って構築してください。

以下のコマンドは、ターミナル（WindowsはWSLのUbuntu）で実行してください。

### 事前準備

#### ① Docker の起動

Docker Desktop（またはDocker Engine）が起動していることを確認してください。

#### ② 他プロジェクトの停止

他のプロジェクトが起動中の場合、以降の作業が正しく実行できません。  
起動中のプロジェクトがあるか、以下を実行して確認してください。

```bash
docker ps
```

「CONTAINER ID」〜「NAMES」の見出し行の下に、表示されるものがあるか確認してください。

- 何も表示されない場合
  - 「1. リポジトリをクローンする」から作業を開始してください。
- 何か表示される場合
  - 「NAMES」に表示されている名前の前半が、起動中のプロジェクトのフォルダ名です（例：「readme-check-laravel.test-1」なら「readme-check」フォルダ）。
  - 起動中のプロジェクトのフォルダで以下を実行し、停止してください。

    ```bash
    ./vendor/bin/sail down
    ```

  - 停止したら、再度 `docker ps` を実行し、見出し行の下に何も表示されなくなったことを確認してから、「1. リポジトリをクローンする」から作業を開始してください。

### 1. リポジトリをクローンする

任意の作業フォルダで、以下を実行してください。

```bash
git clone https://github.com/yoko-77/attendance-app.git
cd attendance-app
```

### 2. 依存パッケージ（vendor）をインストールする

以下を実行してください。

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
    laravelsail/php82-composer:latest \
    composer install --ignore-platform-reqs
```

### 3. .env を作成・修正する

以下を実行してください。

```bash
cp .env.example .env
```

`.env` を開き、「DB_CONNECTION」を検索してください。  
データベース接続に関する「DB_CONNECTION」から「DB_PASSWORD」までを、以下に書き換えます。

```
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

上記が完了したら、`.env` を上書き保存して閉じてください。

### 4. Sail を起動する

以下を実行してください。

```bash
./vendor/bin/sail up -d
```

※ 初回は、実行環境（PHP 8.5）のイメージを作るため時間がかかります。

> ⚠️ **M1/M2/M3/M4 Mac（Apple Silicon）をお使いの方**
>
> `compose.yaml` を開き、「mysql:」を検索してください。  
> 「image:」の行の直下に `platform: 'linux/amd64'` を追加します。
>
> ```yaml
> mysql:
>     image: 'mysql:8.4'
>     platform: 'linux/amd64'  # ← この行を追加
>     ports:
>         ...
> ```
>
> 編集後、`compose.yaml` を保存して閉じてから、上記のSailを起動するコマンドを実行してください。

### 5. Sail のエイリアスを設定する

エイリアスの設定が必要か、以下を実行して確認してください。

```bash
alias sail
```

- 冒頭に「alias sail='…'」または「sail='…'」が表示された場合
  - エイリアスの設定は不要です。  
    「6. アプリケーションキーを生成する」に進んでください。
- 何も表示されない、または「not found」と表示された場合
  - 以下を実行して、使用しているシェルを確認してください。

    ```bash
    echo $SHELL
    ```

  - 末尾が「bash」と表示された場合は、以下を実行してください。

    ```bash
    echo "alias sail='[ -f sail ] && bash sail || bash vendor/bin/sail'" >> ~/.bashrc
    exec $SHELL
    ```

  - 末尾が「zsh」と表示された場合は、以下を実行してください。

    ```bash
    echo "alias sail='[ -f sail ] && bash sail || bash vendor/bin/sail'" >> ~/.zshrc
    exec $SHELL
    ```

  - 実行後、「6. アプリケーションキーを生成する」に進んでください。

### 6. アプリケーションキーを生成する

※ 以降のコマンドは `sail` で実行します。

以下を実行してください。

```bash
sail artisan key:generate
```

### 7. マイグレーションと初期データの投入

以下を実行してください。

```bash
sail artisan migrate --seed
```

※ Sail 起動直後で MySQL の準備ができていない場合、接続エラーになることがあります。  
その場合は少し待ってから再度実行してください。

※ 勤怠のダミーデータは、コマンドを実行した日を基準に作られます（user1 は当月と過去5か月分、user2・user3 は先月1日〜前日の平日分）。  
日をまたいでデータを作り直したい場合は、以下を実行してください。

```bash
sail artisan migrate:fresh --seed
```

### 8. フロントエンドのビルド

以下を実行してください。

```bash
sail npm install
sail npm run build
```

### 9. 動作確認

以下のURLをブラウザで開き、表示されることを確認してください。  
ログインに使うメールアドレスとパスワードは「ログイン情報」を参照してください。

- 一般ユーザーのログイン画面：http://localhost/login
- 会員登録画面：http://localhost/register
- 管理者のログイン画面：http://localhost/admin/login
- phpMyAdmin：http://localhost:8080
- Mailpit（認証メールの確認）：http://localhost:8025

## ログイン情報

`sail artisan migrate --seed` で、以下の3人が登録されます（3人ともメール認証済み）。

| 名前                | メールアドレス    | パスワード | 種別         | ログイン画面                 |
| ------------------- | ----------------- | ---------- | ------------ | ---------------------------- |
| ユーザー1（一般）   | user1@example.com | password   | 一般ユーザー | http://localhost/login       |
| ユーザー2（一般）   | user2@example.com | password   | 一般ユーザー | http://localhost/login       |
| ユーザー3（管理者） | user3@example.com | password   | 管理者       | http://localhost/admin/login |

- 一般ユーザーは http://localhost/login 、管理者は http://localhost/admin/login からのみログインできます（違う画面からログインすると「ログイン情報が登録されていません」と表示されます）
- （応用）マイ勤怠レポートの確認には user1 を使用してください（過去6か月分の確認用のダミーデータを登録しています）

## テストの実行方法

「環境構築」の8番（フロントエンドのビルド）まで終わった状態で、以下を実行してください。

```bash
sail artisan test
```

- テストは、開発用とは別のデータベース「testing」を使います（Sail の初回起動時に自動で作られます）。開発用のデータは消えません

## APIエンドポイント一覧

（応用）公開APIのエンドポイントです。

| メソッド    | URL                             | 内容                                                                      | 認証 |
| ----------- | ------------------------------- | ------------------------------------------------------------------------- | ---- |
| GET         | /api/v1/attendance-records      | 勤怠の一覧（user_id・date・month・page・per_page で絞り込み・ページ分け） | 不要 |
| GET         | /api/v1/attendance-records/{id} | 勤怠の詳細                                                                | 不要 |
| POST        | /api/v1/attendance-records      | 勤怠の登録（トークンの本人の勤怠として登録）                              | 必要 |
| PUT / PATCH | /api/v1/attendance-records/{id} | 勤怠の更新（本人と管理者のみ）                                            | 必要 |
| DELETE      | /api/v1/attendance-records/{id} | 勤怠の削除（本人と管理者のみ）                                            | 必要 |

## 公開APIを手で確かめる手順

トークンを発行するAPIは作っていないため、手で確かめるときは以下の手順でトークンを作ってから送ってください。  
「環境構築」の7番（マイグレーションと初期データの投入）まで終わった状態で行います。

### 1. user1 のトークンを作る

以下を実行してください。

```bash
sail artisan tinker
```

「>」が表示されたら、以下を入力してください。

```php
App\Models\User::where('email', 'user1@example.com')->first()->createToken('test')->plainTextToken;
```

`"1|AbCd…"` のような文字が表示されます。`"` の中を全部コピーしてから、`exit` で tinker を終了してください。

※ PHP 8.5 の環境では、トークンの上に「DEPRECATED」で始まる警告が表示されます。Sanctum 側の書き方に対する警告で、その下にトークンが表示されていれば問題ありません。

### 2. トークンをターミナルに覚えさせる

以下の「ここにコピーした文字」を、1でコピーした文字に置き換えて実行してください。

```bash
TOKEN="ここにコピーした文字"
```

※ ターミナルを閉じると消えます。閉じた場合は、2からやり直してください。

### 3. 送って確かめる

上から順に実行してください。どれも、最後の行にステータスコードが表示されます。

① トークン無しで登録 → `401`

```bash
curl -s -w "\n%{http_code}\n" -X POST http://localhost/api/v1/attendance-records
```

② 登録 → `201`

```bash
curl -s -w "\n%{http_code}\n" -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"date":"2025-01-06","clock_in":"09:00:00"}' http://localhost/api/v1/attendance-records
```

表示された `"id":` の数字を、③〜⑦の URL の末尾の `{id}` に置き換えて実行してください。

③ 更新 → `200`

```bash
curl -s -w "\n%{http_code}\n" -X PUT -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"clock_out":"18:00:00"}' http://localhost/api/v1/attendance-records/{id}
```

④ 出勤より前の退勤で更新 → `422`

```bash
curl -s -w "\n%{http_code}\n" -X PUT -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"clock_out":"08:00:00"}' http://localhost/api/v1/attendance-records/{id}
```

⑤ 他のユーザーの勤怠を更新 → `403`

```bash
curl -s -w "\n%{http_code}\n" -X PUT -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"comment":"test"}' http://localhost/api/v1/attendance-records/1
```

※ 初期データを投入した直後は、id が 1 の勤怠は user2 の勤怠です。

⑥ 削除 → `204`

```bash
curl -s -w "\n%{http_code}\n" -X DELETE -H "Authorization: Bearer $TOKEN" http://localhost/api/v1/attendance-records/{id}
```

⑦ 削除した勤怠の詳細を見る → `404`

```bash
curl -s -w "\n%{http_code}\n" http://localhost/api/v1/attendance-records/{id}
```

※ 日本語のメッセージは `\u52e4…` のような形で表示されますが、文字化けではありません。

### 4. ブラウザで確かめる

以下のURLをブラウザで開いてください（ログインは不要です）。

- 一覧：http://localhost/api/v1/attendance-records
- 件数の指定が範囲外（422）：http://localhost/api/v1/attendance-records?per_page=101
  - ログイン画面に移動せず、「1ページあたりの件数は1〜100で指定してください。」が表示されます

## 使用技術(実行環境)

- PHP 8.5
- Laravel 10.50.4
- Laravel Fortify 1.36.2（認証・メール認証）
- Laravel Sanctum 3.3.3（公開APIのトークン認証）
- Laravel Sail 1.69.0（Docker 開発環境）
- MySQL 8.4
- phpMyAdmin
- Mailpit（メールの確認）
- Vite 5
- PHPUnit 10.5
- Docker / Docker Compose

※ プロジェクト概要の開発言語は PHP 8.2 ですが、環境構築手順どおりに Sail を導入した結果、実行環境は PHP 8.5 になっています。

## URL

- 開発環境：http://localhost/
  - 一般ユーザーのログイン画面：http://localhost/login
  - 会員登録画面：http://localhost/register
  - 管理者のログイン画面：http://localhost/admin/login
- 公開API：http://localhost/api/v1/attendance-records
- phpMyAdmin：http://localhost:8080/
- Mailpit：http://localhost:8025/

## 要件外の追加・要件から変えた所

### 要件にない追加

#### 承認済みの申請を、古い画面から承認させない確かめ

「admin-application-detail.blade.php」の承認画面表示について、承認後、承認済みとなった申請に対して、ボタン2回押しやブラウザバック、なんらかの画面表示不具合等の最新の画面表示ではない状態で、誤った情報・状況での承認を実行させないように、念のため機能を追加しています（不要であれば削除可能）。

記載箇所：app/Http/Controllers/ApplicationDetailController.php の `approve()`

```php
if ($application->approval_status !== '承認待ち') {
    return redirect('/stamp_correction_request/approve/'.$application->id);
}
```

#### PHP 8.5 で出る非推奨の警告（Deprecated）への対応

基本機能のテストを行った際に、PHP 8.5 で非推奨の警告（Deprecated）が出ないように、config/database.php の1行を以下に変更しています。

変更前

```php
PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
```

変更後（あわせてファイルの先頭に `use Pdo\Mysql;` を追加）

```php
(PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
```

要件にはありませんが、テスト作業時に採点者に不要な表示をしない目的です。Laravel のバージョンは 10 のままで、本環境（PHP 8.5）で動作を確認しています。

### コーディング規約について

#### クラスの行数目安（200行）を超えているファイル

app/Http/Controllers/ApplicationDetailController.php は、コーディング規約のクラス行数目安（200行）を超えています。

理由：勤怠詳細と申請一覧は一般ユーザー・管理者で同じURLを使うため、同じURLの画面と、その申請の承認処理を1つのコントローラーにまとめた方が、どの画面がどこで処理されているか追いやすいと判断しました。

※ 他のクラスは200行以内、すべての関数は関数の行数目安（80行）以内です。

#### 「マジックナンバーを避ける」について

規約には数字や文字列を定数にするようにとありますが、意図が明確でわかりやすい文字（申請の状態「承認待ち」「承認済み」、打刻のステータス「勤務外」「出勤中」「休憩中」「退勤済」）は、定数にすることで逆に可読性が下がるため対象外にしています。  
また、提供されたBladeがこの文字そのもので比べているため、文字のまま使っています。  
数字（1日の所定労働時間480分・長時間労働600分・始業9:00・終業18:00・レポートの集計月数6・APIの1ページの件数20）は定数にしています。

### 要件のままでは動かなかったため変えた所

#### 公開APIのエラーをJSONにする所（app/Exceptions/Handler.php）

要件（機能要件 H72）は ModelNotFoundException・AuthorizationException の名前で変換する、と書いてありますが、Laravel が Handler.php に届く前に名前を付け替えるので、そのままでは当てはまらず英語のまま出ます。  
そのため、付け替えた後の名前（NotFoundHttpException・AccessDeniedHttpException）で書いています。返すステータスコードと文は要件どおりです。

あわせて、要件に書いていない `shouldReturnJson` を追加しています。  
（無いと、ブラウザで開いたときに422・401がログイン画面への移動になり、JSONで返らないため）

#### 公開APIの一覧の並び順（app/Http/Controllers/Api/V1/AttendanceRecordController.php の `index()`）

要件（API仕様書（応用） D37）は `latest('date')`（日付の新しい順）です。そのうえで、同じ日付の中はidの大きい順になるよう `latest('id')` を追加しています。

理由：同じ日付に複数人の勤怠があり、日付だけだと同じ日の中の順番が決まらず、ページを分けたときに同じ勤怠が2回出たり、出ない勤怠があったりしたためです。

## 作成者
yoko-77