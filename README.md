# WP Site Lang

Sites multilíngues sem plugin de terceiros: uma página por idioma, URLs com prefixo (/en/), slugs próprios, hreflang, menus e seletor de idioma, tradução de opções e ferramentas para agentes de IA (WP-CLI e Site MCP).

| | |
|---|---|
| Slug | `wp-site-lang` |
| Repositório | [brunoalbim/wp-site-lang](https://github.com/brunoalbim/wp-site-lang) (público) |
| Requisitos | WordPress 6.5+ e PHP 8.2+ |
| Prefixo | funções e options `wpsl_`, constantes `WPSL_`, namespace `WPSiteLang` |

## Instalação

1. Baixe `wp-site-lang.zip` do [último release](https://github.com/brunoalbim/wp-site-lang/releases/latest).
2. No site: Plugins › Adicionar novo › Enviar plugin, e ative.

## Atualizações

O plugin se atualiza pelo fluxo normal do WordPress (Painel › Atualizações, inclusive atualização automática). Ele consulta o último release deste repositório: o cabeçalho `Update URI` aponta para o GitHub e `includes/class-updater.php` responde com a versão e o pacote. O "Verificar novamente" do painel ignora o cache de 6 horas.

Repositório público: não precisa de token.

## Desenvolvimento

- **Ambiente local:** `npx @wordpress/env start` (WordPress em http://localhost:8888 com este plugin ativo; `admin` / `password`).
- **Testes:** `for t in tests/*_test.php; do php "$t"; done`.
- **Versão:** `bash bin/check-version.sh` confere `Version`, `WPSL_VERSION`, `Stable tag` e changelog.
- **Pacote:** `bash bin/build-zip.sh` gera `dist/wp-site-lang.zip` só com os arquivos do plugin.

### Release

1. Suba a versão (semver) no cabeçalho de `wp-site-lang.php`, em `WPSL_VERSION`, no `Stable tag` do `readme.txt` e adicione a entrada no changelog.
2. Faça o push na `main`. O workflow **Release** cria a tag `vX.Y.Z` e o release com `wp-site-lang.zip`, usando o changelog como notas.
3. Também dá para publicar enviando a tag à mão (`git tag vX.Y.Z && git push origin vX.Y.Z`): o release sai se a tag bater com a versão do cabeçalho.

## Estrutura

```text
wp-site-lang/
├── wp-site-lang.php            cabeçalho, constantes e boot
├── uninstall.php           limpeza na exclusão do plugin
├── readme.txt              versão estável e changelog (notas dos releases)
├── includes/
│   ├── class-plugin.php    carrega os módulos
│   └── class-updater.php   atualização pelo GitHub (não editar por plugin)
├── bin/                    check-version.sh e build-zip.sh
├── tests/                  testes em PHP puro (rodam no CI)
├── docs/                   documentação interna, quando existir
└── .github/workflows/      ci.yml e release.yml
```
