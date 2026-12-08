#!/usr/bin/env bash
# Confere a versão do plugin em um só lugar de verdade e imprime a versão.
# Version do cabeçalho == WPSL_VERSION == Stable tag do readme.txt, com entrada no changelog.
# Usado pelo CI, pelo workflow Release e antes de cada commit que muda a versão.
set -euo pipefail
cd "$(dirname "$0")/.."

slug="wp-site-lang"
main="$slug.php"

version="$(grep -m1 -E '^[[:space:]]*\*[[:space:]]*Version:' "$main" | sed -E 's/.*Version:[[:space:]]*//; s/[[:space:]]+$//')"
if ! echo "$version" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+$'; then
	echo "Version inválida no cabeçalho de $main: '$version' (use X.Y.Z)." >&2
	exit 1
fi
if ! grep -Fq "define( 'WPSL_VERSION', '$version' );" "$main"; then
	echo "WPSL_VERSION em $main diferente de $version." >&2
	exit 1
fi
stable="$(grep -m1 -E '^Stable tag:' readme.txt | sed -E 's/^Stable tag:[[:space:]]*//; s/[[:space:]]+$//')"
if [ "$stable" != "$version" ]; then
	echo "Stable tag do readme.txt ($stable) diferente de $version." >&2
	exit 1
fi
if ! grep -Fxq "= $version =" readme.txt; then
	echo "O changelog do readme.txt não tem a entrada '= $version ='." >&2
	exit 1
fi
echo "$version"
