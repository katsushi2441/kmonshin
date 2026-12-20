#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-ai-monshin.zip; tmp=$(mktemp -d); d="$tmp/kurage-ai-monshin"
mkdir -p "$d/docs"
cp -r public/kmonshin.php public/kmonshin_config.php.example public/kmonshin-mascot.png public/.htaccess public/lib README.md LICENSE "$d/"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
[ ! -e "$d/kmonshin_config.php" ] && [ ! -e "$d/kmonshin_data" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-ai-monshin) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
