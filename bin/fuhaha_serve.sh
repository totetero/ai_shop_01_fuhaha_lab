#!/usr/bin/env bash
# ai_dashboard の「serve 起動」ボタンから呼ばれ、EC-CUBE のローカル環境を起動する。
# ダッシュボードは tmux の中で次の形で実行し、停止するときは Ctrl+C を送る。
#
#   bash bin/fuhaha_serve.sh --port-serve <ショップのポート> --port-pma <phpMyAdmin のポート> --host 127.0.0.1
#
# ポートが 1 つだけのときは -p <ポート> でショップのポートを渡す（phpMyAdmin は既定の 8081）。
# 手で動かすときも同じ形で使える（省いたときはショップが 8080、phpMyAdmin が 8081、ショップの公開先が 0.0.0.0）。
# コンテナを起動したら EC-CUBE のログを流し続け、Ctrl+C でコンテナを止める。
# 止めるのは stop なので、コンテナと DB の中身は残り、次の起動が速い。
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
ECCUBE="$ROOT/bin/eccube.sh"

port=8080
pma_port=8081
host=0.0.0.0
while [ $# -gt 0 ]; do
  case "$1" in
    -p | --port | --port-serve)
      port="${2:-}"
      shift 2
      ;;
    --port-pma)
      pma_port="${2:-}"
      shift 2
      ;;
    --host)
      # ショップを公開するアドレス。phpMyAdmin はこの値にかかわらず 127.0.0.1 に限定している
      host="${2:-}"
      shift 2
      ;;
    *)
      echo "不明な引数です: $1" >&2
      exit 2
      ;;
  esac
done

for p in "$port" "$pma_port"; do
  if ! [[ "$p" =~ ^[0-9]+$ ]] || [ "$p" -lt 1 ] || [ "$p" -gt 65535 ]; then
    echo "ポートの指定が正しくありません: $p" >&2
    exit 2
  fi
done
# docker のポート公開に渡すので、IPv4 アドレスだけを受け付ける
if ! [[ "$host" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]]; then
  echo "アドレスの指定が正しくありません（IPv4 アドレスで指定してください）: $host" >&2
  exit 2
fi
if [ "$port" = "$pma_port" ]; then
  echo "ショップと phpMyAdmin に同じポートは使えません: $port" >&2
  exit 2
fi
export EC_HOST="$host"
export EC_PORT="$port"
export PMA_PORT="$pma_port"

logs_pid=""

# このスクリプトが終わるときは、理由（Ctrl+C、起動の失敗、ログの途切れ）にかかわらず
# 必ずコンテナを止める。止め損ねるとポートが開いたまま残り、ダッシュボードには
# 「配信中」と表示されるのに、停止ボタンでは止められなくなる。
#
# ダッシュボードは Ctrl+C を送ってから 5 秒待ち、終わらなければ tmux セッションごと消す。
# セッションを消されると SIGHUP が届くので、止め始めたら以降のシグナルは無視し、
# docker compose も setsid で切り離して、最後まで止めきれるようにする。
# そのため停止の猶予は docker の既定（10 秒）のままにし、MySQL を強制終了させない。
cleanup() {
  trap '' INT TERM HUP
  echo
  echo "EC-CUBE のコンテナを停止します"
  if [ -n "$logs_pid" ]; then
    kill "$logs_pid" 2>/dev/null || true
  fi
  setsid "$ECCUBE" stop || true
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

echo "EC-CUBE を起動します（ショップ: http://localhost:$port/、phpMyAdmin: http://localhost:$pma_port/）"
"$ECCUBE" up -d

# 初回は composer install と DB の初期化で数分かかる。
# 「resuming normal operations」が出れば起動完了。
# バックグラウンドのコマンドは Ctrl+C を受け取らないので、cleanup() で止める。
"$ECCUBE" logs -f --tail 100 ec-cube &
logs_pid=$!
wait "$logs_pid"
