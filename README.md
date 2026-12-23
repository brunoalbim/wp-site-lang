# WP Site Lang

Sites WordPress em mais de um idioma sem plugin de terceiros. Cada tradução é uma página (ou post, ou termo) própria, ligada às outras do mesmo grupo, com título, slug, conteúdo e SEO próprios. O idioma principal fica sem prefixo na URL (`/sobre/`) e os demais usam o prefixo do idioma (`/en/about/`). Agentes de IA gerenciam tudo pelo WP-CLI e pelo Site MCP.

| | |
|---|---|
| Slug | `wp-site-lang` |
| Repositório | [brunoalbim/wp-site-lang](https://github.com/brunoalbim/wp-site-lang) (público) |
| Requisitos | WordPress 6.5+ e PHP 8.2+ |
| Prefixo | funções e options `wpsl_`, constantes `WPSL_`, namespace `WPSiteLang` |
| Integração com temas | [docs/integracao-tema.md](docs/integracao-tema.md) |

## O que faz

- **URLs por idioma:** `/en/`, `/es/`… sem regras de reescrita novas (não precisa salvar os links permanentes ao criar idiomas). `/pt/sobre/` redireciona para `/sobre/`; uma página aberta com o prefixo errado redireciona para o link certo.
- **Slugs próprios:** `/sobre/` e `/en/about/`, e também o mesmo slug em idiomas diferentes (`/contato/` e `/en/contato/`). Páginas filhas espelham a hierarquia (`/en/about/team/`).
- **Locale do WordPress** segue a URL: o WordPress, o tema (`.mo`/`.l10n.php`) e os plugins falam o idioma da página; `<html lang>` acompanha.
- **Listagens no idioma:** blog, busca, arquivos, categorias, feed, post anterior/próximo, `get_posts()` e `get_terms()` trazem só o idioma atual.
- **Página inicial, página de posts e Política de Privacidade** por idioma.
- **Menus por idioma:** cada localização do tema ganha uma versão por idioma; sem ela, os itens apontam para as traduções.
- **Seletor de idioma:** dados para o tema desenhar (`wpsl_language_links()`), HTML simples e shortcode.
- **SEO com o Rank Math:** `hreflang`, `x-default` e `og:locale:alternate`; o Rank Math recebe canonical, sitemap e `og:locale` do idioma, e o nome do site e os títulos fixos dele entram nos textos traduzidos.
- **Textos traduzidos de opções:** nome e descrição do site, Configurações globais do tema e opções do Rank Math.
- **Para agentes:** comandos `wp site-lang` e 9 ferramentas no Site MCP (`wpsl-*`); REST com `wpsl_lang` e `wpsl_translations`.
- **Painel:** Configurações › Idiomas, coluna e filtro de idioma nas listas, caixa "Idioma" no editor, "Criar tradução" (duplica como rascunho ligado) e idioma nos termos.

Fora desta versão (backlog): WooCommerce, widgets por idioma, idioma por domínio ou subdomínio, redirecionamento pelo idioma do navegador e `hreflang` dentro do sitemap.

## Instalação

1. **Antes de ativar**, defina o idioma do site em Configurações › Geral (ex.: Português do Brasil). Na ativação, o plugin cadastra esse idioma como principal, mais o inglês, e marca o conteúdo existente com o idioma principal.
2. Baixe `wp-site-lang.zip` do [último release](https://github.com/brunoalbim/wp-site-lang/releases/latest), envie em Plugins › Adicionar novo › Enviar plugin e ative.
3. Em **Configurações › Idiomas**, confira os idiomas. Para adicionar um, escolha na lista da última linha: prefixo, nome e hreflang são preenchidos sozinhos, e o pacote de tradução do WordPress é baixado ao salvar. O prefixo de um idioma já criado não muda. Valor inválido mostra um aviso e nada é salvo.
4. Traduza a página inicial: o idioma só aparece no seletor e no `hreflang` quando a página inicial dele está publicada.
5. Em **Aparência › Menus › Gerenciar localizações**, atribua os menus de cada idioma.
6. Com o Rank Math, limpe o cache do sitemap depois de criar traduções em lote (Rank Math › Sitemap, ou `wp transient delete --all`).

Se o plugin foi ativado antes do idioma do site e o conteúdo antigo ficou no idioma errado: `wp site-lang assign-default --all`.

## Como usar

### Pelo painel

- Lista de páginas e posts: abre no idioma principal. O seletor de idioma, ao lado do filtro de datas, troca a lista na hora e tem a opção "Todos os idiomas". As contagens (Todos, Publicados, Rascunhos) e o botão **Adicionar** seguem o idioma escolhido. A coluna **Idiomas** mostra o idioma do item em destaque (selo cheio com ✓), as traduções com contorno e ícone de editar, e a que falta tracejada com `+` para criar.
- Editor: caixa **Idioma** com o idioma do conteúdo e as traduções.
- Categorias e tags: campo **Idioma** e, na edição, a tradução em cada idioma.
- **Configurações › Idiomas › Textos traduzidos**: nome do site, slogan e demais textos de opções.

### Pelo WP-CLI

```bash
wp site-lang languages                         # idiomas
wp site-lang add-language es_ES                # novo idioma (instala o pacote do core)
wp site-lang missing en --post_type=page       # o que falta traduzir
wp site-lang translate-term 4 en --name=News --slug=news
wp site-lang translate 12 en --title="About us" --slug=about-us \
  --content-file=sobre-en.html --status=publish \
  --seo-title="About us | Acme" --seo-description="..."
wp site-lang update 30 --slug=about --seo-description="..."
wp site-lang translations 12                   # grupo de traduções
wp site-lang link 12 30                        # ligar posts que já existiam
wp site-lang strings list --format=json
wp site-lang strings set theme_global_options en --field=slogan --value="Quality since 1990"
wp site-lang strings set blogname en --value="Acme"
```

`wp help site-lang <comando>` mostra todas as opções.

### Pelo Site MCP

Com o [Site MCP](https://github.com/brunoalbim/site-mcp) ativo, as ferramentas aparecem em Configurações › Integração com IA (MCP):

| Ferramenta | O que faz |
|---|---|
| `wpsl-listar-idiomas` | idiomas, principal, tipos e taxonomias traduzíveis |
| `wpsl-listar-traducoes` | idioma e traduções de um conteúdo |
| `wpsl-traducoes-pendentes` | conteúdos sem versão no idioma |
| `wpsl-criar-traducao` | cria a tradução com título, slug, conteúdo, resumo, status e SEO |
| `wpsl-atualizar-traducao` | atualiza esses campos em qualquer idioma |
| `wpsl-definir-idioma` | define o idioma e liga a outro conteúdo |
| `wpsl-traduzir-termo` | cria a tradução de categoria, tag ou termo |
| `wpsl-ler-textos-traduzidos` / `wpsl-salvar-textos-traduzidos` | textos de opções |

Fluxo para traduzir um site inteiro: traduza os termos, depois `wpsl-traducoes-pendentes`, e para cada item leia o original (`ler-conteudo`) e chame `wpsl-criar-traducao` com o conteúdo traduzido na mesma marcação de blocos. Termine pelos textos traduzidos e pelos menus.

### REST API

Tipos e taxonomias com `show_in_rest` ganham os campos `wpsl_lang` (gravável nos posts) e `wpsl_translations`, e as listagens aceitam `?wpsl_lang=en` ou `?wpsl_lang=all`.

## Para temas

Leia o contrato em [docs/integracao-tema.md](docs/integracao-tema.md). Resumo da API (sempre dentro de `function_exists()`):

| Função | Retorno |
|---|---|
| `wpsl_current_language()` / `wpsl_default_language()` | slug do idioma atual / principal |
| `wpsl_languages()` | idiomas cadastrados |
| `wpsl_language_links()` | itens do seletor (url, current, has_translation…) |
| `wpsl_language_switcher( $args )` | HTML simples do seletor |
| `wpsl_register_option( $option, $fields, $label )` | registra campos traduzíveis de uma option |
| `wpsl_get_translation( $post_id, $lang )` / `wpsl_get_translations( $post_id )` | traduções de um post |
| `wpsl_get_term_translation( $term_id, $lang )` | tradução de um termo |
| `wpsl_home_url( $lang )` / `wpsl_localize_url( $url, $lang )` | URLs no idioma |

### Hooks

| Hook | Tipo | Uso |
|---|---|---|
| `wpsl_post_types` / `wpsl_taxonomies` | filtro | tipos e taxonomias traduzíveis |
| `wpsl_language_links` | filtro | itens do seletor |
| `wpsl_language_available` | filtro | idioma visível no seletor e no hreflang |
| `wpsl_print_hreflang` | filtro | desliga a saída de hreflang |
| `wpsl_skip_meta_keys` | filtro | meta que não é copiada para a tradução |
| `wpsl_translation_created` | ação | depois de criar uma tradução (`$new_id, $source_id, $lang`) |

## Como funciona

- **Idioma do post:** taxonomia oculta `wpsl_language`. **Idioma do termo:** term meta `_wpsl_lang`. Sem idioma, conta como principal. Conteúdo de um idioma removido das configurações sai das listagens de todos os idiomas e volta quando o idioma é cadastrado de novo.
- **Rascunhos:** traduções em rascunho não viram destino de menus, da página inicial, da página de posts nem da Política de Privacidade, e só aparecem na REST para quem pode lê-las.
- **Posts fixos:** só os do idioma atual.
- **Grupo de traduções:** meta `_wpsl_translations` (`idioma => ID`), igual em todos os membros.
- **URL:** o prefixo é lido do `REQUEST_URI` no carregamento do plugin, retirado enquanto o WordPress interpreta a URL e devolvido em seguida. Links de posts e termos recebem o prefixo do idioma do objeto; os demais links (`home_url`) recebem o do idioma atual (exceto REST, wp-admin, arquivos e sitemaps).
- **Listagens:** posts e termos de outros idiomas saem das consultas no site (`NOT IN` na taxonomia e no term meta). Admin, REST, MCP e WP-CLI veem todos os idiomas, a menos que peçam `wpsl_lang`.
- **Criar tradução:** copia tipo, template, imagem destacada, ordem, data (posts publicados), campos personalizados e termos (traduzidos quando existem). O SEO textual do Rank Math não é copiado.

## Desinstalar

Excluir o plugin apaga as configurações, os textos traduzidos, a taxonomia de idioma e os vínculos entre traduções. **As páginas, posts e termos de todos os idiomas continuam no site** como conteúdo comum; apague os de outros idiomas antes, se não forem mais usados.

## Atualizações

O plugin se atualiza pelo fluxo normal do WordPress (Painel › Atualizações, inclusive atualização automática). Ele consulta o último release deste repositório: o cabeçalho `Update URI` aponta para o GitHub e `includes/class-updater.php` responde com a versão e o pacote. O "Verificar novamente" do painel ignora o cache de 6 horas.

## Desenvolvimento

- **Ambiente local:** `npx @wordpress/env start` (WordPress em http://localhost:8888 com este plugin ativo; `admin` / `password`).
- **Testes unitários:** `for t in tests/*_test.php; do php "$t"; done` (prefixo de URL, links, configurações, textos traduzidos, atualizador).
- **Teste de ponta a ponta:** site bilíngue com tema de teste e Rank Math em http://localhost:8894:

  ```bash
  cd tests/e2e
  npx @wordpress/env start
  npx @wordpress/env run cli bash wp-content/e2e/setup.sh
  python3 check.py
  ```

- **Versão:** `bash bin/check-version.sh` confere `Version`, `WPSL_VERSION`, `Stable tag` e changelog.
- **Pacote:** `bash bin/build-zip.sh` gera `dist/wp-site-lang.zip` só com os arquivos do plugin.

### Release

1. Suba a versão (semver) no cabeçalho de `wp-site-lang.php`, em `WPSL_VERSION`, no `Stable tag` do `readme.txt` e adicione a entrada no changelog.
2. Faça o push na `main`. O workflow **Release** cria a tag `vX.Y.Z` e o release com `wp-site-lang.zip`, usando o changelog como notas.
3. Também dá para publicar enviando a tag à mão (`git tag vX.Y.Z && git push origin vX.Y.Z`): o release sai se a tag bater com a versão do cabeçalho.

## Estrutura

```text
wp-site-lang/
├── wp-site-lang.php          cabeçalho, constantes e boot
├── uninstall.php             limpeza na exclusão do plugin
├── readme.txt                versão estável e changelog (notas dos releases)
├── LICENSE                   texto da GPL v2 (vai no ZIP)
├── includes/
│   ├── class-plugin.php      carrega os módulos
│   ├── class-settings.php    idiomas e tipos traduzíveis
│   ├── class-content.php     idioma, grupos de tradução, criar tradução, slugs
│   ├── class-router.php      idioma da URL, locale, links e filtro das consultas
│   ├── class-menus.php       localizações de menu por idioma
│   ├── class-switcher.php    seletor e URLs equivalentes
│   ├── class-seo.php         hreflang e integração com o Rank Math
│   ├── class-strings.php     textos traduzidos de opções
│   ├── class-admin.php       telas do painel
│   ├── class-rest.php        campos e filtro na REST API
│   ├── class-cli.php         comandos wp site-lang
│   ├── class-mcp.php         ferramentas do Site MCP
│   ├── functions.php         API pública (wpsl_*)
│   └── class-updater.php     atualização pelo GitHub (não editar por plugin)
├── docs/integracao-tema.md   contrato com os temas
├── bin/                      check-version.sh e build-zip.sh
├── tests/                    testes em PHP puro e e2e/ (wp-env)
└── .github/workflows/        ci.yml e release.yml
```

## Licença

GPL-2.0-or-later. O texto está em [LICENSE](LICENSE), que também vai no ZIP do plugin.
