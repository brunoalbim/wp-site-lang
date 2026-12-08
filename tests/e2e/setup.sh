# Prepara o site de teste. Rode: npx @wordpress/env run cli bash wp-content/e2e/setup.sh
# Ordem importa: idioma do site ANTES de ativar o plugin (senão o conteúdo nasce em inglês).
set -e
wp plugin deactivate wp-site-lang >/dev/null 2>&1 || true
wp option delete wpsl_settings >/dev/null 2>&1 || true
wp language core install pt_BR --activate
wp rewrite structure '/%postname%/' --hard
wp theme activate tema-teste
wp post delete $(wp post list --post_type=post,page --format=ids) --force >/dev/null 2>&1 || true
for id in $(wp term list category --field=term_id); do [ "$id" = 1 ] || wp term delete category $id >/dev/null; done
for id in $(wp menu list --format=ids); do wp menu delete $id >/dev/null; done
wp option delete wpsl_option_translations >/dev/null 2>&1 || true
wp plugin activate wp-site-lang seo-by-rank-math >/dev/null 2>&1 || true
wp plugin is-active wp-site-lang
wp option update rank_math_wizard_completed 1 >/dev/null
wp option update rank_math_registration_skip 1 >/dev/null
wp i18n make-mo wp-content/themes/tema-teste/languages >/dev/null
wp i18n make-php wp-content/themes/tema-teste/languages >/dev/null

HOME_ID=$(wp post create --post_type=page --post_title="Início" --post_name=inicio --post_status=publish --post_content="<!-- wp:paragraph --><p>Bem-vindo</p><!-- /wp:paragraph -->" --porcelain)
SOBRE=$(wp post create --post_type=page --post_title="Sobre" --post_name=sobre --post_status=publish --post_content="Somos uma empresa." --porcelain)
EQUIPE=$(wp post create --post_type=page --post_title="Equipe" --post_name=equipe --post_parent=$SOBRE --post_status=publish --post_content="Nossa equipe" --porcelain)
CONTATO=$(wp post create --post_type=page --post_title="Contato" --post_name=contato --post_status=publish --porcelain)
BLOG=$(wp post create --post_type=page --post_title="Blog" --post_name=blog --post_status=publish --porcelain)
PRIV=$(wp post create --post_type=page --post_title="Política de Privacidade" --post_name=politica-de-privacidade --post_status=publish --porcelain)
wp option update show_on_front page >/dev/null; wp option update page_on_front $HOME_ID >/dev/null; wp option update page_for_posts $BLOG >/dev/null; wp option update wp_page_for_privacy_policy $PRIV >/dev/null; wp option update posts_per_page 1 >/dev/null
CAT=$(wp term create category Novidades --slug=novidades --porcelain)
P1=$(wp post create --post_title="Post 1" --post_name=post-1 --post_status=publish --post_category=$CAT --post_date="2026-01-01 10:00:00" --porcelain)
P2=$(wp post create --post_title="Post 2" --post_name=post-2 --post_status=publish --post_category=$CAT --post_date="2026-01-02 10:00:00" --porcelain)
wp post create --post_title="Post 3" --post_name=post-3 --post_status=publish --post_category=$CAT --post_date="2026-01-03 10:00:00" >/dev/null
wp option update theme_global_options '{"slogan":"Qualidade desde 1990"}' --format=json >/dev/null
wp option update blogname "Empresa Teste" >/dev/null

echo '<!-- wp:paragraph --><p>Welcome</p><!-- /wp:paragraph -->' > /tmp/home-en.html
wp site-lang translate-term $CAT en --name=News --slug=news --porcelain >/dev/null
wp site-lang translate $HOME_ID en --title=Home --slug=home --content-file=/tmp/home-en.html --status=publish --seo-title="Home | Test Company" >/dev/null
ABOUT=$(wp site-lang translate $SOBRE en --title=About --slug=about --status=publish --porcelain)
wp site-lang translate $EQUIPE en --title=Team --slug=team --status=publish >/dev/null
wp site-lang translate $CONTATO en --title=Contact --slug=contato --status=publish >/dev/null
wp site-lang translate $BLOG en --title=Blog --slug=blog --status=publish >/dev/null
wp site-lang translate $PRIV en --title="Privacy Policy" --slug=privacy-policy --status=publish >/dev/null
wp site-lang translate $P1 en --title="Post 1 EN" --slug=post-1 --status=publish >/dev/null
wp site-lang translate $P2 en --title="Post 2 EN" --slug=post-2-en --status=publish >/dev/null
wp site-lang strings set theme_global_options en --field=slogan --value="Quality since 1990"
wp site-lang strings set blogname en --value="Test Company"
M=$(wp menu create "Principal" --porcelain)
wp menu item add-post $M $SOBRE >/dev/null; wp menu item add-post $M $CONTATO >/dev/null; wp menu item add-term $M category $CAT >/dev/null
wp menu location assign $M primary

# Casos da revisão de 0.1.0.
wp option update sticky_posts "[$P1]" --format=json >/dev/null                 # fixo em pt não aparece em en
MKT=$(wp term create category Marketing --slug=marketing --porcelain)
wp site-lang translate-term $MKT en --name=Marketing --porcelain >/dev/null       # mesmo nome nos dois idiomas
SERV=$(wp post create --post_type=page --post_title="Serviços" --post_name=servicos --post_status=publish --porcelain)
wp site-lang translate $SERV en --title=Services --slug=services --status=draft >/dev/null   # tradução em rascunho
wp menu item add-post $M $SERV >/dev/null
wp post create --post_type=page --post_title=Feed --post_status=publish >/dev/null            # slug reservado do core
wp post create --post_type=page --post_title=Portfolio --post_status=publish >/dev/null
DUP=$(wp post create --post_type=page --post_title=Portfolio --post_status=publish --porcelain)  # vira portfolio-2 em pt...
wp site-lang set-language $DUP en >/dev/null                                                  # ...e volta a portfolio em en
wp term create wpsl_language xx --slug=xx >/dev/null 2>&1 || true                             # idioma removido
XX=$(wp post create --post_title="Conteudo removido" --post_status=publish --post_date="2026-02-01 10:00:00" --porcelain)
wp post term set $XX wpsl_language xx >/dev/null
wp site-lang assign-default >/dev/null
echo "regressao: idiomas do post removido = $(wp post term list $XX wpsl_language --field=slug | tr '\n' ' ')(esperado: xx)"
echo "regressao: slug da página Feed = $(wp post list --post_type=page --title=Feed --field=post_name) (esperado: feed-2)"
echo "regressao: slug da página Portfolio em en = $(wp post get $DUP --field=post_name) (esperado: portfolio)"
wp rewrite flush --hard
rm -f wp-content/uploads/rank-math/*.xml
wp transient delete --all >/dev/null
echo "Pronto."
