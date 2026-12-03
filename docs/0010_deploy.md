# 0010: Vercel + Railway へデプロイ

## 概要
`CLAUDE.md` の「デプロイ構成」節に対応。フロント（Vercel）・バックエンド/DB（Railway）への
本番デプロイとドメイン・CORS設定を行う。

## TODO
【☑️】Railwayプロジェクト作成（Laravel + MySQL）
  - プロジェクト `believable-wisdom`。サービスは `fgo-api`（Web）・`fgo-sync`（週次cron）・`MySQL`
  - 公開URL: https://fgo-api-production.up.railway.app
  - ビルドはRailpack（FrankenPHP + PHP 8.4）。初回ビルドは `composer.json` の `"php": "^8.3"` によりPHP 8.3が選ばれ、
    PHP 8.4.1以上が必要なSymfony 8系のインストールに失敗したため、`^8.4` に修正
  - 公開前に `composer audit` で検出された脆弱性16件（laravel/frameworkのDoS（high）など）を、
    laravel/framework 13.45・symfony/* 8.2 への更新で解消
【☑️】Laravel本番環境変数設定（`.env`, `APP_KEY`, DB接続情報など）
  - `fgo-api`: APP_ENV=production / APP_DEBUG=false / APP_KEY（本番用に新規生成）/ APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}} /
    LOG_CHANNEL=stderr / DB_CONNECTION=mysql / DB_URL=${{MySQL.MYSQL_URL}} / SESSION_DRIVER=database / SESSION_SECURE_COOKIE=true /
    CACHE_STORE=database / QUEUE_CONNECTION=sync / MAIL_MAILER=log（メール送信は後回し）/ RAILPACK_PHP_EXTENSIONS=pdo_mysql
  - `fgo-sync`: APP_KEY=${{fgo-api.APP_KEY}} ほかDB接続など最小限 + RAILPACK_SKIP_MIGRATIONS=true / RAILPACK_START_CMD=php artisan servants:sync
  - Railway・VercelのプロキシでHTTPSが終端されるため `bootstrap/app.php` で `trustProxies(at: '*')` を有効化
【☑️】Railway上での `php artisan migrate` 実行
  - Railpackの起動スクリプト（start-container.laravel.sh）が起動時に `php artisan migrate --force` を自動実行する（Seederは実行しない）
  - `DatabaseSeeder`（test@example.com のテストユーザー作成）は本番で実行されていないことを、本番APIへのログイン失敗で確認
【☑️】Railway上でのServant Seeder初回実行
  - MySQLは外部公開していないため、`fgo-sync`（`servants:sync`）の初回実行で代替。DBが空なので全件が新規として登録される
  - `railway cron run --service fgo-sync --yes` で即時実行 → 417件を新規登録（22秒で正常終了）
【☑️】Railwayスケジューラ（`schedule:run`）の定期実行設定
  - `schedule:run` を常駐させず、Railwayのcronサービス `fgo-sync` で `php artisan servants:sync` を直接実行する方式にした
  - Cron Schedule: `0 18 * * 0`（UTC。日本時間の毎週月曜3:00）
  - 注意: ダッシュボード／`railway environment edit` で設定した起動コマンドが反映されず、Web サーバーが起動して終了しない状態になったため、
    `RAILPACK_START_CMD` で起動コマンドを指定している
【☑️】Vercelプロジェクト作成・GitHub連携（自動デプロイ）
  - チーム `cripcraft` にプロジェクト `fgo-web` を作成し、`kei295/fgo-web` と連携（mainへのpushで本番デプロイ）
  - 公開URL: https://fgo-web.vercel.app
【☑️】Next.js本番環境変数設定（Laravel APIのURLなど）
  - `API_PROXY_TARGET=https://fgo-api-production.up.railway.app`（Production / Preview）。rewriteの転送先としてビルド時に読まれる
  - フロントとAPIが別サイト（vercel.app / railway.app）になると、SanctumのCookieがサードパーティ扱いになり、
    XSRF-TOKENもdocument.cookieから読めなくなる。そのためブラウザからは同一オリジンの `/backend/*` を呼び、
    `next.config.ts` のrewriteでRailwayへ中継する構成に変更した（独自ドメイン不要・CORS不要）
【☑️】本番ドメインに合わせた `config/cors.php` / `SANCTUM_STATEFUL_DOMAINS` の設定
  - Railway（fgo-api）: FRONTEND_URL / FRONTEND_URLS = https://fgo-web.vercel.app、SANCTUM_STATEFUL_DOMAINS = fgo-web.vercel.app
【☑️】本番環境での一連の動作確認（登録→ログイン→所持登録→削除→ログアウト）
  - Playwright + Chromeで https://fgo-web.vercel.app に対して確認: 新規登録 → 所持登録 → 育成状況の編集 → 登録解除 → ログアウト → ログイン → パスワードリセット送信
  - ブラウザの通信先は fgo-web.vercel.app（と /backend）のみ。パスワードリセットのリンクも https://fgo-web.vercel.app/reset-password を指すことをRailwayのログで確認

## 残課題
- パスワードリセットのメール送信（現在は `MAIL_MAILER=log` でRailwayのログに出力されるのみ）
- 本番確認で作成したテストユーザー（e2eprod_…@example.com）の削除。MySQLを外部公開していないため、削除には `railway ssh`（SSH鍵の登録が必要）などが必要
