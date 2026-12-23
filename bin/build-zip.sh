#!/usr/bin/env bash
# Monta dist/wp-site-lang.zip com a pasta wp-site-lang/ na raiz, só com os arquivos que vão para o site.
# Ficam de fora: tests/, docs/, bin/, .github/, README.md, AGENTS.md, .wp-env.json, assets/src/ e afins.
set -euo pipefail
cd "$(dirname "$0")/.."

slug="wp-site-lang"
root="$(pwd)"
incluir=("$slug.php" uninstall.php readme.txt LICENSE includes assets languages templates vendor)

stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage/$slug" dist
for item in "${incluir[@]}"; do
	if [ -e "$item" ]; then
		cp -R "$item" "$stage/$slug/"
	fi
done
rm -f "dist/$slug.zip"
(cd "$stage" && zip -qr -X "$root/dist/$slug.zip" "$slug" -x '*.DS_Store' '*/.gitkeep' "$slug/assets/src/*")
echo "dist/$slug.zip"
