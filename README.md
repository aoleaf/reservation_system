# つちのね 予約システム

陶芸教室「つちのね」の予約システムです。お店からの依頼を想定して、要件の聞き取り・設計・実装から、AWS への公開まで行いました。

体験レッスンの Web 予約と決済、月謝の生徒さんの日程の提出、スタッフの予約管理を1つにまとめています。

## 画面

| お客様の予約 | 生徒さんのマイページ | お店の LINE への通知 |
|:---:|:---:|:---:|
| <img src="docs/images/reserve.jpg" width="220" alt="お客様の予約"> | <img src="docs/images/member.jpg" width="220" alt="生徒さんのマイページ"> | <img src="docs/images/line.jpg" width="220" alt="お店の LINE への通知"> |

**スタッフのカレンダー**

<img src="docs/images/admin-slots.png" alt="スタッフのカレンダー">

## できること

| | |
|---|---|
| お客様 | 体験レッスンを予約して Stripe で支払う。メールのリンクからキャンセルすると、規定どおりに自動で返金 |
| 生徒さん | メールのリンクでログインし、毎月4回の日程を提出・変更 |
| スタッフ | 予約の一覧と入力、カレンダーでお休みの設定、生徒さんの管理、お店の LINE への通知 |

## 技術構成

| | |
|---|---|
| バックエンド | PHP 8.3 / Laravel 12 / MySQL 8.4 |
| フロントエンド | Inertia.js 2 / React 19 / TypeScript / Tailwind CSS 4 |
| 外部サービス | Stripe Checkout / Resend（メール）/ LINE Messaging API |
| インフラ | Docker / GitHub Actions / AWS Lightsail / Caddy |

## 工夫したこと

- **二重予約を防ぐ**：枠をロックしてから残席を数え直して、予約を入れる
- **決済とずれない**：Stripe の webhook で予約を確定し、仮押さえの期限切れや同じ通知の重なりにも対応する
- **デプロイ**：main にマージすると GitHub Actions がイメージを作り、AWS Lightsail で入れ替える

## もっと詳しく

- [機能と設計の説明](docs/overview.md)：できることの詳細・構成図・設計で気をつけたこと・設計書の一覧
- [手元で動かす](docs/development.md)：起動の手順・開発用のアカウント・テスト
