#!/usr/bin/env bash
# EC-CUBE のローカル環境を docker compose で操作する。
# 引数はそのまま docker compose に渡す。
#
#   bin/eccube.sh up -d             # 起動（バックグラウンド）
#   bin/eccube.sh logs -f ec-cube   # 起動ログを見る
#   bin/eccube.sh down              # 停止（DB の中身はボリュームに残る）
#   bin/eccube.sh down -v           # 停止して DB なども削除
#
# EC-CUBE 本体は ec-cube/ に公式リポジトリから取得する（git 管理外）。
# 環境変数 EC_PORT でショップのポートを、EC_HOST で公開するアドレスを変えられる（既定は 8080 と 0.0.0.0）。
# DB を確認するための phpMyAdmin も一緒に起動する。ポートは PMA_PORT で変えられる（既定は 8081）。
set -euo pipefail

# 使う EC-CUBE のバージョン。タグは付け替えられる可能性があるので、コミットも照合する。
EC_VERSION="4.3.1-p1"
EC_COMMIT="47c2a4266987a943e589fc073ccc4ac85ee48129"

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
EC_DIR="$ROOT/ec-cube"

# 本体が無ければ取得する
if [ ! -d "$EC_DIR" ]; then
  echo "EC-CUBE $EC_VERSION を取得します"
  git -c advice.detachedHead=false clone --depth 1 --branch "$EC_VERSION" \
    https://github.com/EC-CUBE/ec-cube.git "$EC_DIR"
fi

# 取得済みの本体が、指定のバージョンかを確かめる
actual="$(git -C "$EC_DIR" rev-parse HEAD)"
if [ "$actual" != "$EC_COMMIT" ]; then
  echo "ec-cube/ のコミット（$actual）が EC-CUBE $EC_VERSION（$EC_COMMIT）と一致しません。" >&2
  echo "ec-cube/ を削除してから、もう一度実行してください。" >&2
  exit 1
fi

# 自作プラグインのマウント先を先に作る（docker に作らせると root 所有になるため）
for plugin in "$ROOT"/plugins/*/; do
  [ -d "$plugin" ] || continue
  mkdir -p "$EC_DIR/app/Plugin/$(basename "$plugin")"
done
# テーマの画像のマウント先も同じ理由で先に作る
mkdir -p "$EC_DIR/html/user_data/fuhaha"

# コンテナ内の www-data を自分の UID/GID に合わせる（マウントしたソースを書き換えられるように）
GID="$(id -g)"
export UID GID

cd "$EC_DIR"
exec docker compose --project-name ai_shop_01 \
  -f docker-compose.yml \
  -f docker-compose.dev.yml \
  -f docker-compose.mysql.yml \
  -f "$ROOT/docker-compose.local.yml" \
  -f "$ROOT/docker-compose.phpmyadmin.yml" \
  "$@"
