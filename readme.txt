=== WP Site Lang ===
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 8.2
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sites multilíngues sem plugin de terceiros: uma página por idioma, URLs com prefixo (/en/), slugs próprios, hreflang, menus e seletor de idioma, tradução de opções e ferramentas para agentes de IA (WP-CLI e Site MCP).

== Description ==

Sites multilíngues sem plugin de terceiros: uma página por idioma, URLs com prefixo (/en/), slugs próprios, hreflang, menus e seletor de idioma, tradução de opções e ferramentas para agentes de IA (WP-CLI e Site MCP).

== Installation ==

1. Baixe wp-site-lang.zip do último release em https://github.com/brunoalbim/wp-site-lang/releases e envie em Plugins › Adicionar novo › Enviar plugin.
2. Ative o plugin.
3. As atualizações seguintes chegam por Painel › Atualizações.

== Changelog ==

= 0.2.2 =
* Arquivo LICENSE com o texto da GPL v2, a licença do plugin, no repositório e no ZIP. Nada muda no funcionamento.

= 0.2.1 =
* Coluna Idiomas com selos: o idioma do item fica em destaque com ícone de confirmação, as traduções aparecem com contorno e ícone de editar (em itálico quando não estão publicadas) e a tradução que falta, tracejada com ícone de mais. Vale para posts, páginas, categorias e tags.
* Configurações › Idiomas: o idioma é escolhido numa lista (locales do wordpress.org) e o prefixo, o nome e o hreflang são preenchidos sozinhos. O prefixo de um idioma existente fica fixo. Locale, prefixo ou hreflang inválidos mostram um aviso e nada é salvo; antes, o idioma digitado errado sumia sem aviso.
* Conteúdo traduzível com selos lado a lado, no mesmo visual da coluna Idiomas.

= 0.2.0 =
* Lista de páginas, posts e tipos traduzíveis no painel abre no idioma principal. O seletor de idioma filtra ao mudar e tem a opção "Todos os idiomas".
* As contagens de status (Todos, Publicados, Rascunhos, Meus, Fixos) e os links entre elas seguem o idioma escolhido.
* "Adicionar" na lista cria o conteúdo no idioma que está sendo exibido.

= 0.1.0 =
* Primeira versão: idiomas com prefixo na URL (/en/), um post por idioma com slug e SEO próprios, slugs iguais entre idiomas, locale por idioma, listagens, busca, feed e post anterior/próximo no idioma, página inicial, de posts e Política de Privacidade por idioma.
* Menus por idioma, seletor de idioma (wpsl_language_links, wpsl_language_switcher e shortcode), hreflang, x-default e og:locale:alternate.
* Integração com o Rank Math (canonical, sitemap, og:locale e textos traduzidos das opções).
* Textos traduzidos de opções (wpsl_register_option), painel em Configurações › Idiomas, coluna, filtro, caixa Idioma e Criar tradução.
* WP-CLI (wp site-lang), REST (wpsl_lang, wpsl_translations) e ferramentas do Site MCP (wpsl-*).
