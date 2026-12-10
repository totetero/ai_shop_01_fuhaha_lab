#!/usr/bin/env bash
# 使っている EC-CUBE（bin/eccube.sh の EC_VERSION）より新しい正式リリースがないかを確かめる。
# GitHub の API を gh コマンドで呼ぶので、gh の認証が必要。
#
#   bin/check_eccube_update.sh                 # 新しい版を表示するだけ
#   bin/check_eccube_update.sh --create-issue  # 新しい版があれば Issue を立てる（同じ Issue が開いていれば立てない）
#
# 終了コード: 新しい版がなければ 0、あれば 10（--create-issue のときは 0）、エラーなら 1。
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
UPSTREAM="EC-CUBE/ec-cube"

create_issue=false
case "${1:-}" in
  "") ;;
  --create-issue) create_issue=true ;;
  *) echo "使い方: $0 [--create-issue]" >&2; exit 1 ;;
esac

current="$(sed -n 's/^EC_VERSION="\(.*\)"$/\1/p' "$ROOT/bin/eccube.sh")"
if [ -z "$current" ]; then
  echo "bin/eccube.sh から EC_VERSION を読み取れませんでした" >&2
  exit 1
fi

# 正式リリース（プレリリースと下書きを除く）のタグを取る。
# 「4.3.1」「4.3.1-p1」の形のものだけを残し、それ以外の名前のタグは無視する。
tags="$(gh api "repos/$UPSTREAM/releases?per_page=100" \
  -q '.[] | select(.prerelease == false and .draft == false) | .tag_name' \
  | grep -E '^[0-9]+\.[0-9]+\.[0-9]+(-p[0-9]+)?$' || true)"

# 今の版より新しいものだけを、古い順に並べる。
# 古い系列（4.2 など）のパッチは、今の版より小さいので含まれない。
newer=()
while read -r tag; do
  [ -n "$tag" ] || continue
  [ "$tag" != "$current" ] || continue
  if [ "$(printf '%s\n%s\n' "$current" "$tag" | sort -V | tail -n 1)" = "$tag" ]; then
    newer+=("$tag")
  fi
done < <(printf '%s\n' "$tags" | sort -V)

if [ "${#newer[@]}" -eq 0 ]; then
  echo "EC-CUBE $current が最新です"
  exit 0
fi

latest="${newer[-1]}"
echo "EC-CUBE $current より新しい版があります: ${newer[*]}"

if [ "$create_issue" = false ]; then
  exit 10
fi

title="EC-CUBE の新しい版（$latest）が公開されました"

# 同じタイトルの Issue が開いていれば、立てない
existing="$(gh issue list --state open --search "in:title \"$title\"" --json number,title \
  -q ".[] | select(.title == \"$title\") | .number")"
if [ -n "$existing" ]; then
  echo "同じ Issue が開いています: #$existing"
  exit 0
fi

list=""
for tag in "${newer[@]}"; do
  list+="- [$tag](https://github.com/$UPSTREAM/releases/tag/$tag)"$'\n'
done

body="$(cat <<EOF
今使っている EC-CUBE（\`bin/eccube.sh\` の \`EC_VERSION\`）は **$current** です。これより新しい正式リリースが公開されています。

$list
## やること
1. リリースノートと、EC-CUBE 公式サイトの脆弱性情報を読み、セキュリティ修正が含まれるかを確かめる。
   - https://www.ec-cube.net/info/weakness/
2. 上げる場合は、ブランチを作って \`bin/eccube.sh\` の \`EC_VERSION\` と \`EC_COMMIT\` を書き換える。
   - コミットは \`gh api repos/$UPSTREAM/commits/<タグ> -q .sha\` で調べられる。
3. 手元で起動し、プラグインと購入の流れが動くことを確かめてから、プルリクを出す。
   - パッチ版（-pN）ではなく、マイナー版（4.3 → 4.4 など）が上がるときは、プラグインの互換性に特に注意する。

この Issue は、ワークフロー「EC-CUBE の更新確認」が自動で立てました。
EOF
)"

gh issue create --title "$title" --body "$body"
