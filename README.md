# FGO 手持ちサーヴァント管理サービス — API（Laravel）

Fate/Grand Order（FGO）の手持ちサーヴァントを登録・管理できる Web サービスのバックエンドです。
フロントエンドは [fgo-web](https://github.com/kei295/fgo-web)（Next.js）です。

- **アプリ**: https://fgo-web.vercel.app
- **API**: https://fgo-api-production.up.railway.app （ブラウザからは直接呼ばず、フロント経由で中継します）

## 主な機能

- メールアドレスとパスワードによる新規登録・ログイン・ログアウト・パスワードリセット（Laravel Sanctum の SPA 認証）
- 手持ちサーヴァントの一覧取得・登録・削除
- 育成状況の更新（レベル・スキル1〜3・宝具レベル・絆レベル）
- Atlas Academy API からサーヴァントのマスターデータを取得する Seeder と、週1回の差分同期コマンド

## 技術スタック

| 分類 | 技術 |
|---|---|
| 言語 / フレームワーク | PHP 8.4 / Laravel 13 |
| 認証 | Laravel Sanctum（Cookie ベースの SPA 認証） |
| DB | MySQL（本番）/ SQLite（ローカル・テスト） |
| 外部 API | [Atlas Academy API](https://api.atlasacademy.io)（FGO のゲームデータ、JP） |
| テスト / 整形 | PHPUnit / Laravel Pint |
| デプロイ | Railway（API・MySQL・cron） |

## システム構成

```mermaid
flowchart LR
    Browser[ブラウザ] -->|/backend/*| Vercel[Next.js<br/>Vercel]
    Vercel -->|rewrite で中継| API[Laravel API<br/>Railway]
    API --> DB[(MySQL<br/>Railway)]
    Cron[cron: fgo-sync<br/>週1回] -->|servants:sync| DB
    Cron -.->|取得| Atlas[Atlas Academy API]
    Vercel -.->|画面表示用データ| Atlas
```

Vercel（フロント）と Railway（API）はドメインが異なるため、そのままでは Sanctum の Cookie が
サードパーティ Cookie として扱われます。そこで、ブラウザからは同じオリジンの `/backend/*` を呼び、
Next.js の rewrite で Railway へ中継する構成にしています。ブラウザから見ると同じサイトとの通信になるため、
セッション Cookie と XSRF-TOKEN Cookie をそのまま扱えます。Laravel 側はプロキシの内側で動くため、
`trustProxies(at: '*')` を有効にしています（`bootstrap/app.php`）。

## API

| メソッド | エンドポイント | 説明 | 認証 |
|---|---|---|---|
| POST | `/api/register` | 新規登録 | 不要 |
| POST | `/api/login` | ログイン | 不要 |
| POST | `/api/forgot-password` | パスワードリセットメール送信 | 不要 |
| POST | `/api/reset-password` | パスワードリセット実行 | 不要 |
| POST | `/api/logout` | ログアウト | 必要 |
| GET | `/api/user` | ログインユーザー情報 | 必要 |
| GET | `/api/servants` | 手持ちサーヴァント一覧 | 必要 |
| POST | `/api/servants` | 手持ちに追加 | 必要 |
| PATCH | `/api/servants/{servant_id}` | 育成状況の更新 | 必要 |
| DELETE | `/api/servants/{servant_id}` | 手持ちから削除 | 必要 |

## データベース

| テーブル | 内容 |
|---|---|
| `users` | ユーザー（Laravel 標準） |
| `servants` | Atlas Academy API のマスターデータのキャッシュ（ID は Atlas Academy のサーヴァント ID） |
| `user_servants` | ユーザーごとの所持・育成状況（`user_id` と `servant_id` の組はユニーク） |

カラムの詳細は [`CLAUDE.md`](./CLAUDE.md) を参照してください。

## ローカル環境での起動

必要なもの: PHP 8.4 以上、Composer

```bash
git clone https://github.com/kei295/fgo-api.git
cd fgo-api
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate

# サーヴァントのマスターデータを投入（Atlas Academy API から全件取得するため数分かかります）
php artisan db:seed --class=ServantSeeder

php artisan serve --port=8000
```

フロントエンド（fgo-web）を `http://localhost:3000` で起動すると、ブラウザから利用できます。
別のポートで動かす場合は、`.env` の `FRONTEND_URL`・`FRONTEND_URLS`・`SANCTUM_STATEFUL_DOMAINS` を合わせて変更してください。

パスワードリセットのメールは、ローカルでは送信されずに `storage/logs/laravel.log` へ出力されます（`MAIL_MAILER=log`）。

## サーヴァントマスターデータの同期

`servants` テーブルは、Atlas Academy API の JP リージョンのデータをキャッシュしたものです。

| 方法 | コマンド | 内容 |
|---|---|---|
| 初回投入 | `php artisan db:seed --class=ServantSeeder` | 全件を取得して upsert します。再実行しても安全です |
| 差分同期 | `php artisan servants:sync` | `servants` テーブルにない ID だけを検知して追加します |

差分同期は `routes/console.php` でスケジューラに週1回として登録しています。
本番（Railway）では cron サービス `fgo-sync` が `php artisan servants:sync` を直接実行します
（スケジュール `0 18 * * 0`、日本時間で毎週月曜 3:00）。

## テスト

```bash
composer test        # または php artisan test
./vendor/bin/pint    # コード整形
```

## ドキュメント

- [`CLAUDE.md`](./CLAUDE.md) — 仕様（画面・DB・API・認証・デプロイ構成）
- [`docs/`](./docs) — 開発チケット（[一覧](./docs/0000_index.md)）

## データの出典

サーヴァントのデータと画像は [Atlas Academy](https://atlasacademy.io) の API を利用しています。
本サービスは個人のポートフォリオで、TYPE-MOON / FGO PROJECT とは関係ありません。
