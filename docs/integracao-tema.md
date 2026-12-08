# Contrato de integração com temas

**Contrato v1 · WP Site Lang 0.1.0 ou mais novo**

Este documento é a fonte de verdade de como um tema (ou plugin do site) funciona com o WP Site Lang. A skill `desenvolvimento-sites-wordpress` mantém um espelho em `skills/desenvolvimento-sites-wordpress/references/multilingue-wp-site-lang.md`, no repositório `brunoalbim/skills-build-websites-ai`. Ao mudar o contrato, atualize os dois no mesmo dia (seção [Sincronização com a skill](#8-sincronização-com-a-skill)).

## Visão geral

| Camada | Onde fica | Quem edita |
|---|---|---|
| Idiomas do site (pt, en, es…), prefixo da URL, locale, hreflang | option `wpsl_settings` | Configurações › Idiomas, `wp site-lang add-language`, MCP |
| Páginas, posts, CPTs: título, slug, conteúdo, SEO (Rank Math) | banco: **um post por idioma**, ligados num grupo | editor, "Criar tradução", `wp site-lang translate`, MCP `wpsl-criar-traducao` |
| Categorias, tags e termos de CPT | banco: um termo por idioma | tela do termo, `wp site-lang translate-term`, MCP `wpsl-traduzir-termo` |
| Textos de opções: nome e descrição do site, Configurações globais do tema, títulos do Rank Math | option `wpsl_option_translations` | Configurações › Idiomas › Textos traduzidos, `wp site-lang strings`, MCP |
| Textos fixos do tema ("Leia mais", rótulos, aria-label) | **arquivos do tema** em `languages/` (`.po`, `.mo`, `.l10n.php`) | agente ou desenvolvedor, versionado no Git |
| Menus | um menu por idioma em cada localização | Aparência › Menus |

O tema nunca depende do plugin para renderizar: toda chamada fica dentro de `function_exists()`. Sem o plugin, o site funciona num idioma só.

## 1. Textos fixos do tema

- Todo texto visível que não vem do banco passa por `__()`, `esc_html__()`, `esc_attr__()`, `_e()`, `_x()` ou `_n()` com o text domain do tema, **escrito em português** (idioma principal dos clientes).
- O tema carrega as traduções em `after_setup_theme`:

  ```php
  load_theme_textdomain( 'slug-do-tema', get_template_directory() . '/languages' );
  ```

- `languages/` tem o `.pot` gerado e, para cada idioma extra, `<locale>.po` (fonte, editada), `<locale>.mo` e `<locale>.l10n.php` (compilados, ambos versionados e no ZIP):

  ```bash
  wp i18n make-pot . languages/slug-do-tema.pot --domain=slug-do-tema
  # traduzir languages/en_US.po (msgstr) a partir do .pot
  wp i18n make-mo languages
  wp i18n make-php languages
  ```

- **Tema de blocos:** templates e parts em HTML não passam pelo `.po`. Texto visível fica num pattern PHP com as funções de tradução; o template só referencia o pattern.
- O plugin troca o locale do WordPress pelo idioma da URL; o arquivo certo carrega sozinho. Idioma sem `.po` mostra o texto em português.
- Nunca use `if ( 'en' === wpsl_current_language() )` para escolher texto: isso é trabalho do `.po`.

## 2. Configurações globais (Settings API)

Campos de texto que mudam por idioma (slogan, horário, endereço por extenso, rótulo e link do CTA) são registrados como traduzíveis. Contatos, CNPJ, redes sociais e IDs ficam iguais em todos os idiomas e não entram na lista.

```php
add_action(
	'after_setup_theme',
	static function () {
		if ( function_exists( 'wpsl_register_option' ) ) {
			wpsl_register_option(
				'theme_global_options',
				array(
					'slogan'    => 'Slogan',
					'hours'     => array( 'label' => 'Horário de atendimento', 'type' => 'textarea' ),
					'cta_label' => 'CTA principal (texto)',
					'cta_url'   => array( 'label' => 'CTA principal (link)', 'type' => 'url' ),
				),
				'Configurações globais'
			);
		}
	}
);
```

- No site, em outro idioma, `get_option( 'theme_global_options' )` já devolve os campos traduzidos (vazio = original). O helper do tema não muda.
- No admin, na REST API, no MCP e no WP-CLI, a option continua com os valores originais. A tradução é editada em **Configurações › Idiomas › Textos traduzidos** ou pelo MCP.
- Tipos aceitos: `text` (padrão), `textarea` e `url`.

## 3. Menus

- Continue registrando as localizações com `register_nav_menus()` e renderizando com `wp_nav_menu( array( 'theme_location' => … ) )`.
- O plugin cria uma localização por idioma extra (`primary___en`, "Menu principal (English)"). No site em inglês, `primary` passa a ser o menu atribuído a `primary___en`.
- Sem menu no idioma, o menu principal é usado e os itens de página, post e termo apontam para as traduções (com o título traduzido quando o item não tem rótulo próprio). Links personalizados e rótulos próprios ficam como estão: para eles, crie o menu do idioma.

## 4. Seletor de idioma

Desenhe o seletor no tema, com os componentes do design system, a partir dos dados:

```php
<?php if ( function_exists( 'wpsl_language_links' ) && count( wpsl_language_links() ) > 1 ) : ?>
	<nav class="language-switcher" aria-label="<?php esc_attr_e( 'Idioma', 'slug-do-tema' ); ?>">
		<ul>
			<?php foreach ( wpsl_language_links() as $language ) : ?>
				<li>
					<a href="<?php echo esc_url( $language['url'] ); ?>"
						lang="<?php echo esc_attr( $language['hreflang'] ); ?>"
						hreflang="<?php echo esc_attr( $language['hreflang'] ); ?>"
						<?php echo $language['current'] ? 'aria-current="true"' : ''; ?>>
						<?php echo esc_html( strtoupper( $language['slug'] ) ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>
<?php endif; ?>
```

Cada item traz `slug`, `locale`, `name`, `hreflang`, `url`, `current` e `has_translation` (falso quando a página não tem tradução e o link leva à home do idioma). Idiomas sem página inicial traduzida e publicada ficam fora da lista. Em tema de blocos, o seletor fica num pattern PHP. Atalhos: `wpsl_language_switcher( array( 'show' => 'slug' ) )` e o shortcode `[wpsl_language_switcher]` geram um `<ul>` sem estilo.

## 5. Links, consultas e JavaScript

- Links: `home_url( '/' )`, `get_permalink()`, `get_term_link()`, `get_post_type_archive_link()`, `get_search_link()`, `get_privacy_policy_url()` e a paginação já saem com o prefixo do idioma. Nunca monte `/en/` à mão; use `wpsl_home_url( 'en' )` ou `wpsl_localize_url( $url, 'en' )` se precisar.
- `page_on_front`, `page_for_posts` e a Política de Privacidade apontam para a tradução no idioma atual.
- `WP_Query`, `get_posts()` e `get_terms()` no site trazem só o idioma atual. Para outro idioma, passe `'wpsl_lang' => 'en'`; para todos, `'wpsl_lang' => 'all'`. Consultas por ID (`p`, `page_id`, `post__in`) não são filtradas.
- `<html lang>` vem de `language_attributes()` (obrigatório no tema).
- JavaScript que chama o `admin-ajax.php` envia `wpsl_lang` com o idioma da página; na REST API, use `?wpsl_lang=en` nas listagens. Passe o idioma pelo `wp_localize_script()` ou por um `data-` no HTML (`wpsl_current_language()`).
- Textos de JavaScript passam pelo `wp_localize_script()` com `__()`, ou por `wp_set_script_translations()` com os `.json` de `wp i18n make-json`.
- Slugs de página iguais ao prefixo de um idioma (`en`, `es`) são reservados na raiz.
- Aviso de cookies e formulários do tema: textos pelas funções de tradução (no módulo de consentimento da skill, pelo filtro `consentimento_cookies_textos`); o link da política usa `get_privacy_policy_url()`, que já sai no idioma.

## 6. SEO

- Título, meta description, canonical, Open Graph e sitemap ficam com o **Rank Math**: cada tradução é um post com o próprio SEO, o canonical e o sitemap usam o link com prefixo e o `og:locale` segue o idioma.
- O plugin imprime `hreflang` de cada tradução publicada, `x-default` (idioma principal) e `og:locale:alternate`.
- Nome do site, nome da organização e títulos fixos do Rank Math entram em Textos traduzidos.
- O tema não imprime canonical, hreflang nem Open Graph.

## 7. Checklist do tema

- [ ] Nenhum texto visível fixo fora das funções de tradução; text domain igual ao slug do tema.
- [ ] `load_theme_textdomain()` em `after_setup_theme` e `languages/` com `.pot` e, por idioma extra, `.po`, `.mo` e `.l10n.php`.
- [ ] Campos traduzíveis das Configurações globais registrados com `wpsl_register_option()` dentro de `function_exists()`.
- [ ] Seletor de idioma no cabeçalho (e no menu mobile) com `wpsl_language_links()`, `lang`, `hreflang` e `aria-current`.
- [ ] Nenhum link com `/en/` ou idioma montado à mão; nenhuma condição por idioma para escolher texto.
- [ ] AJAX e REST do tema enviam `wpsl_lang`.
- [ ] Toda chamada ao plugin protegida por `function_exists()`.

## 8. Sincronização com a skill

| Lado | Arquivo |
|---|---|
| Plugin (fonte) | `docs/integracao-tema.md` neste repositório |
| Skill (espelho) | `skills/desenvolvimento-sites-wordpress/references/multilingue-wp-site-lang.md` |

Mudança de contrato: suba a versão do contrato no topo dos dois arquivos, descreva a mudança no changelog do plugin e ajuste os gates `*.i18n.*` da skill.
