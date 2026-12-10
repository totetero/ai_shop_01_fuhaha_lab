# ai_shop_01_fuhaha_lab

YouTube チャンネルのグッズを販売する EC サイトです。[EC-CUBE](https://www.ec-cube.net/) 4.3.1-p1 で構築しています。

開発ルールは [AGENTS.md](AGENTS.md) を参照してください。

## 構成

| 役割 | 採用 |
| --- | --- |
| EC パッケージ | EC-CUBE 4.3.1-p1 |
| 言語 / フレームワーク | PHP 8.1 / Symfony 6.4 |
| DB | MySQL 8.0 |
| メール確認（ローカルのみ） | MailCatcher |

EC-CUBE 本体はこのリポジトリでは管理しません。`bin/eccube.sh` が初回に公式リポジトリから `ec-cube/` へ取得します（git 管理外）。
このリポジトリで管理するのは、自作のプラグインと、環境を動かすための設定だけです。

```
bin/eccube.sh              ローカル環境の操作（docker compose のラッパー）
bin/fuhaha_serve.sh        ai_dashboard の「serve 起動」から呼ぶ起動スクリプト
bin/check_eccube_update.sh EC-CUBE の新しい版が出ていないかの確認
docker-compose.local.yml   EC-CUBE 付属の compose に重ねる、このプロジェクト用の設定
plugins/                   自作プラグイン（ec-cube/app/Plugin/ にマウントする）
ec-cube/                   EC-CUBE 本体（自動で取得。git 管理外）
```

## ローカル環境の起動

Docker と Docker Compose が必要です。

```bash
# 起動（初回は本体の取得、composer install、DB の初期化で数分かかる）
bin/eccube.sh up -d

# 起動ログの確認。「resuming normal operations」が出れば起動完了（Ctrl+C でログ表示だけ終了）
bin/eccube.sh logs -f ec-cube
```

| 画面 | URL |
| --- | --- |
| ショップ | http://localhost:8080/ |
| 管理画面 | http://localhost:8080/admin/ （ID: `admin` / パスワード: `password`） |
| 送信メールの確認（MailCatcher） | http://localhost:1080/ |
| MySQL | `localhost:13306`（ユーザー: `dbuser` / パスワード: `secret` / DB: `eccubedb`） |

上の ID とパスワードはローカル開発専用の初期値です。本番環境では使いません。

ショップのポートは `EC_PORT=8113 bin/eccube.sh up -d` のように変えられます。
MailCatcher と MySQL のポートは固定なので、同じポートを使う別の環境とは同時に起動できません。

### ai_dashboard から起動する

開発環境のダッシュボード（ai_dashboard）の「serve 起動」ボタンは、`bin/fuhaha_serve.sh` を呼んで EC-CUBE を起動します。
ショップのポートはダッシュボードが割り当てます。停止ボタンを押すとコンテナが止まります（DB の中身は残ります）。

手で同じ動きをさせるときは次のようにします。Ctrl+C でコンテナごと止まります。

```bash
bin/fuhaha_serve.sh -p 8080
```

### 停止・初期化

```bash
# 停止（DB の中身はボリュームに残る）
bin/eccube.sh down

# DB などのボリュームも削除して、最初からやり直す
bin/eccube.sh down -v
```

## EC-CUBE のバージョンを変えるとき

EC-CUBE の新しい正式リリースが出ると、ワークフロー「EC-CUBE の更新確認」が週に1回確かめて Issue を立てます。手元では `bin/check_eccube_update.sh` で同じ確認ができます。

1. `bin/eccube.sh` の `EC_VERSION` と `EC_COMMIT`（そのタグのコミットのハッシュ）を書き換える
2. `bin/eccube.sh down -v` で停止し、`ec-cube/` を削除する
3. `bin/eccube.sh up -d` で取得し直して起動する

## 自作プラグイン

カスタマイズは EC-CUBE 本体を書き換えず、`plugins/` のプラグインで行います。
プラグインを追加したら、`docker-compose.local.yml` の `volumes` にマウントを1行追記します。

## 参考

- EC-CUBE 公式リポジトリ：https://github.com/EC-CUBE/ec-cube
- EC-CUBE 開発ドキュメント：https://doc4.ec-cube.net/
