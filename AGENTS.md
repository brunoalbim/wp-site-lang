# AGENTS.md — WP Site Lang

Plugin WordPress `wp-site-lang` (público), criado pela skill `desenvolvimento-plugins-wordpress`. Leia o `README.md` antes de mudar o código e `docs/` quando existir.

## Regras

- **Versão a cada mudança publicada:** semver no cabeçalho de `wp-site-lang.php`, em `WPSL_VERSION`, no `Stable tag` do `readme.txt` e uma entrada nova no changelog, no mesmo commit. Confira com `bash bin/check-version.sh`. O push na `main` com versão nova publica o release `vX.Y.Z` e os sites recebem a atualização pelo painel. Nunca reutilize uma versão já publicada.
- **Semver:** correção = patch; funcionalidade nova compatível = minor; mudança que exige ação no site (option renomeada, hook removido, requisito maior) = major, com a ação descrita no changelog.
- **Atualizador:** `includes/class-updater.php` é padrão da skill. Não altere a lógica; só as constantes. Melhorias vão para a skill e depois para todos os plugins.
- **Nomes:** funções globais, options, transients, hooks, cron e meta com o prefixo `wpsl_`; constantes com `WPSL_`; classes no namespace `WPSiteLang`; text domain `wp-site-lang`.
- **Estrutura:** um módulo por arquivo em `includes/class-<modulo>.php`, iniciado por `Plugin::boot()`. Todo PHP começa com `defined( 'ABSPATH' ) || exit;` (o `uninstall.php` com `WP_UNINSTALL_PLUGIN`).
- **Segurança:** capability em toda ação, nonce em todo formulário e AJAX, `permission_callback` real em toda rota REST, sanitização na entrada, escape na saída e `$wpdb->prepare()` em SQL.
- **Segredos:** token do GitHub, chaves de API e senhas ficam no `wp-config.php` (constantes) ou em options criptografadas, nunca no repositório, em logs ou em mensagens de erro.
- **Pacote:** só `wp-site-lang.php`, `uninstall.php`, `readme.txt`, `LICENSE`, `includes/`, `assets/`, `languages/`, `templates/` e `vendor/` vão para o ZIP. Arquivos novos fora disso não chegam ao site; ajuste `bin/build-zip.sh` e o `paths` do `release.yml` juntos.
- **Documentação:** atualize o `README.md` quando mudar instalação, configuração ou requisitos. Decisões, integrações externas e fluxos que não cabem no README vão para `docs/`.
- **Testes:** `for t in tests/*_test.php; do php "$t"; done` e `php -l` antes do push.

## Regras deste plugin

- **Contrato com temas:** `docs/integracao-tema.md` é a fonte de verdade e tem espelho na skill `desenvolvimento-sites-wordpress` (`references/multilingue-wp-site-lang.md`). Mudou função pública, hook, option ou comportamento que o tema usa: atualize os dois e a versão do contrato.
- **API pública estável:** funções `wpsl_*` de `includes/functions.php`, hooks `wpsl_*`, comandos `wp site-lang`, ferramentas MCP `wpsl-*`, campos REST `wpsl_lang`/`wpsl_translations`, options `wpsl_settings` e `wpsl_option_translations`, taxonomia `wpsl_language` e metas `_wpsl_translations`/`_wpsl_lang`. Renomear ou remover = versão major.
- **Contexto:** o idioma atual só muda links, opções e consultas em páginas do site (`Router::is_frontend()`). Admin, REST, MCP, WP-CLI e cron enxergam todos os idiomas, salvo `wpsl_lang` explícito. Não quebre essa regra: o MCP e o painel dependem dela.
- **Sem terceiros:** nenhuma dependência de plugin de idiomas. Integrações (Rank Math, Site MCP) são opcionais, protegidas por `defined()`/`class_exists()`.
- **Testes:** além de `tests/*_test.php`, rode o e2e (`tests/e2e`, ver README) antes de publicar mudança em rotas, consultas, menus, SEO ou criação de traduções.
