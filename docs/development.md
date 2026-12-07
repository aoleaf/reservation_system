# 手元で動かす

[README に戻る](../README.md)

Docker（Docker Desktop）と Node.js 22 が要ります。

```bash
cp .env.example .env                 # APP_URL を http://localhost:8080 にする
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed   # 開発用の枠・生徒さん・予約が入る
npm install
npm run dev
```

| 画面 | URL | |
|---|---|---|
| お客様の予約 | http://localhost:8080/reserve | |
| 生徒さんのログイン | http://localhost:8080/member/login | 例：`m01@example.com`。ログインのリンクは `storage/logs/laravel.log` に出る |
| スタッフの管理画面 | http://localhost:8080/login | `staff@example.com` / `password` |

- Stripe のキーを入れないときは、開発用の偽の決済画面になる（本番では出ない）
- メールは送らずに `storage/logs/laravel.log` に書く（`.env` の `MAIL_MAILER=log`）

## テスト

```bash
docker compose exec app php artisan test
```

PHPUnit で 200 件以上。テストは `.env` に頼らず、`phpunit.xml` で値を決めている（DB は SQLite のメモリー）。
