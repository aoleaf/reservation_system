# 公開の手順（本番）

本番は AWS Lightsail のサーバー1台で動かしている（作り方は docs/lightsail-setup.md）。ここには、どのサーバーでも必要なことをまとめる。

## 1. 用意するもの

| もの | 使うところ | メモ |
|---|---|---|
| サーバー（PHP 8.3・MySQL 8・HTTPS） | アプリ本体 | Docker で動かすなら docker-compose.yml をもとにする |
| ドメイン | お客様の予約ページ・メールの送信元 | |
| Stripe のアカウント | 体験の Web 予約の決済 | 最初はテストモードで確かめる |
| Resend のアカウント | メール | 送信元ドメインの DNS 設定（SPF・DKIM）が要る |
| お店の電話番号 | キャンセルの案内・メール | `php artisan settings:shop-phone （番号）` で書く（初めは仮の 000-0000-0000） |
| 生徒さんの一覧と予約の CSV | 最初のデータ | docs/be-design.md の「CSV の取り込み」。あとから入会した生徒さんは、管理画面の生徒一覧から登録する |

## 2. 本番の .env

| キー | 値 |
|---|---|
| APP_ENV | production |
| APP_DEBUG | false |
| APP_URL | https://（ドメイン） |
| APP_TIMEZONE | Asia/Tokyo |
| DB_CONNECTION ほか | MySQL の接続先 |
| QUEUE_CONNECTION | database |
| MAIL_MAILER | resend |
| RESEND_KEY | Resend の API キー |
| MAIL_FROM_ADDRESS | Resend で確認したドメインのアドレス |
| MAIL_FROM_NAME | つちのね |
| STRIPE_SECRET | Stripe のシークレットキー（本番は sk_live_…） |
| STRIPE_WEBHOOK_SECRET | webhook の署名シークレット（whsec_…） |

- 本番で STRIPE_SECRET が空だと、決済のところでエラーにして止まる（開発用の偽物の決済画面は本番では出ない）
- APP_DEBUG は必ず false（エラー画面に設定の値が出てしまうため）

## 3. 公開の手順

```
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # public/hot が無いことを確かめる
php artisan key:generate         # 初回だけ
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan slots:generate 2026-12 && php artisan slots:generate 2027-01   # 最初の枠（以降は毎月1日に自動）
php artisan staff:create （お店のメールアドレス） --name=森下
php artisan import:members 生徒.csv --dry-run && php artisan import:members 生徒.csv
php artisan import:monthly 12月の予約.csv --dry-run && php artisan import:monthly 12月の予約.csv
```

- お休みの日は、スタッフの管理画面のカレンダーで設定する
- 開発用のデータ（BookingDemoSeeder）は本番では入らない（`db:seed` を本番で流しても入れない）

## 本番の作り方

**サーバーの作り方は docs/lightsail-setup.md**（Lightsail のサーバー1台・Caddy で HTTPS・イメージは GitHub Actions で作る）。下の 3〜5 は、どのサーバーでも同じ考え方のまとめ。

- アプリは、前のプロキシ（Caddy）の `X-Forwarded-*` を信用する設定にしてある（bootstrap/app.php の trustProxies）。そのため、**nginx（web）や PHP（app）を外に出さない**こと（deploy/docker-compose.yml では Caddy の 80・443 番だけを開けている）。外から直接届くと、IP を偽ったヘッダーで回数制限をすり抜けられる
- Caddy は、お客様が送ってきた `X-Forwarded-For` を捨てて付け直す（手元の本番と同じ形で確認済み。lightsail-setup.md の 14）
- APP_URL は https の URL にする

## 4. ずっと動かしておくもの

| もの | コマンド | 止まると |
|---|---|---|
| キューのワーカー | `php artisan queue:work --tries=3 --backoff=30` | 予約確認・キャンセル受付のメールが届かない |
| スケジューラー | `php artisan schedule:run` を毎分（cron）か `schedule:work` | 期限切れの仮押さえが状態に残る・翌々月の枠が作られない |

## 5. Stripe

1. ダッシュボードで webhook を登録：`https://（ドメイン）/stripe/webhook`、イベントは `checkout.session.completed`・`checkout.session.async_payment_succeeded`・`checkout.session.expired`
2. テストモードのキーで、テスト用カード（4242 4242 4242 4242）を使い、予約 → 支払い → 予約確認メール → キャンセル → 返金 までを通す
3. 問題が無ければ本番のキーに入れ替える

## LINE 通知（お店の LINE グループ）

毎朝 8:00（config/booking.php の line_digest_at）に、その日の予約をまとめて1通。そのあとに今日の予約が入ったら、その予約だけを1通。キャンセルは送らない。電話番号は載せない。

1. **LINE 公式アカウントを作る**（LINE Official Account Manager）。無料のプランは月の送信数に上限があるので、今のプランの上限を確かめる（朝のまとめで月30通前後＋追加の予約）
2. **Messaging API を有効にする**：アカウントの設定で Messaging API を有効にし、LINE Developers のチャネルを開く
3. **キーを `.env` に書く**（ご自身で）：
   - `LINE_CHANNEL_SECRET`：チャネル基本設定の「チャネルシークレット」
   - `LINE_CHANNEL_ACCESS_TOKEN`：Messaging API 設定の「チャネルアクセストークン（長期）」を発行したもの
   - 書いたら設定を読み直す（Lightsail の構成では `docker compose up -d`。ほかのサーバーでは `php artisan config:cache` と queue の再起動）
4. **webhook を設定する**（Messaging API 設定）：URL は `https://（ドメイン）/line/webhook`、「Webhook の利用」をオン、「検証」で成功を確かめる
5. **グループに招待できるようにする**：Messaging API 設定の「グループトーク・複数人トークへの参加を許可する」をオン。応答メッセージ（自動応答）はオフにしておく
6. **お店の LINE グループに、公式アカウントを招待する**
7. **管理画面の「設定」→「LINE 通知」**に候補のグループが出るので、「このグループに送る」を押す（押すまではどこにも送らない。知らないグループに招待されても送らないため）
8. **「テスト送信」**を押して、グループに届くことを確かめる
9. 翌朝 8:00 にまとめが届くことを確かめる（すぐ試すときは `php artisan line:daily-digest --force`）

- トークンが無いときは、送らずにログ（storage/logs/laravel.log）に残すだけ。予約の受付は止まらない
- 公式アカウントがグループから外されたら、送り先は自動で未設定に戻る

## 6. 公開の前に確かめること

- [ ] お客様：予約 → 支払い → 予約確認メールが届く → メールのリンクからキャンセル → 返金される
- [ ] 支払わずに戻ると、席が戻る
- [ ] 生徒さん：ログインのメールが届く → マイページ → 日程の提出・変更
- [ ] スタッフ：ログイン → 予約一覧 → 電話予約の入力 → キャンセル（お店の都合は全額返金）→ カレンダーでお休み（まとめて選ぶ）→ 生徒さんの登録
- [ ] お店の電話番号が本物になっている（`php artisan settings:shop-phone` で書く。管理画面には設定の画面が無い）

## まだ決まっていないこと

- お店の電話番号・仮押さえの時間（今は60分）
- 色（シック・和風）の差し替え
- 支払い方法をカードだけにするか（今はコードで指定しておらず、Stripe のダッシュボードで有効にした方法が出る。コンビニ払いなどを有効にするなら、`checkout.session.async_payment_failed` の扱いと、仮押さえの時間を見直す）
