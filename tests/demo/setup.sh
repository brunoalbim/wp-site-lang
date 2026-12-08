# Popula o site de demonstração. Rode: npx @wordpress/env run cli bash wp-content/demo/setup.sh
# Ordem importa: idioma do site ANTES de ativar o plugin (senão o conteúdo nasce em inglês).
set -e
wp plugin deactivate wp-site-lang >/dev/null 2>&1 || true
wp option delete wpsl_settings >/dev/null 2>&1 || true
wp language core install pt_BR --activate
wp language theme install twentytwentyfive pt_BR >/dev/null 2>&1 || true
wp language plugin install seo-by-rank-math pt_BR >/dev/null 2>&1 || true
wp option update timezone_string America/Sao_Paulo >/dev/null
wp rewrite structure '/%postname%/' --hard
wp theme activate twentytwentyfive >/dev/null
wp post delete $(wp post list --post_type=post,page,wp_template_part,wp_navigation,nav_menu_item --post_status=any --format=ids) --force >/dev/null 2>&1 || true
for id in $(wp term list category --field=term_id); do [ "$id" = 1 ] || wp term delete category $id >/dev/null; done
wp option delete wpsl_option_translations >/dev/null 2>&1 || true
wp plugin activate wp-site-lang seo-by-rank-math >/dev/null
wp site-lang assign-default --all >/dev/null   # o que o 1º start do wp-env marcou em inglês volta ao pt
wp option update rank_math_wizard_completed 1 >/dev/null
wp option update rank_math_registration_skip 1 >/dev/null
wp option update blogname "Ateliê Aurora" >/dev/null
wp option update blogdescription "Móveis sob medida feitos à mão" >/dev/null

p() { echo "<!-- wp:paragraph --><p>$1</p><!-- /wp:paragraph -->"; }
h() { echo "<!-- wp:heading --><h2 class=\"wp-block-heading\">$1</h2><!-- /wp:heading -->"; }

HOME_ID=$(wp post create --post_type=page --post_title="Início" --post_name=inicio --post_status=publish --post_content="$(h 'Móveis que contam histórias')$(p 'Projetamos e fabricamos móveis sob medida em madeira maciça, no nosso ateliê em Curitiba.')" --porcelain)
SOBRE=$(wp post create --post_type=page --post_title="Sobre" --post_name=sobre --post_status=publish --menu_order=1 --post_content="$(p 'O Ateliê Aurora nasceu em 2012 da vontade de fazer móveis que durem gerações.')" --porcelain)
EQUIPE=$(wp post create --post_type=page --post_title="Equipe" --post_name=equipe --post_parent=$SOBRE --post_status=publish --post_content="$(p 'Somos oito marceneiros, duas designers e um cachorro.')" --porcelain)
SERV=$(wp post create --post_type=page --post_title="Serviços" --post_name=servicos --post_status=publish --menu_order=2 --post_content="$(p 'Projeto de interiores, marcenaria sob medida e restauração.')" --porcelain)
BLOG=$(wp post create --post_type=page --post_title="Blog" --post_name=blog --post_status=publish --menu_order=3 --porcelain)
CONTATO=$(wp post create --post_type=page --post_title="Contato" --post_name=contato --post_status=publish --menu_order=4 --post_content="$(p 'Escreva para contato@exemplo.com ou visite o ateliê de segunda a sexta.')" --porcelain)
PRIV=$(wp post create --post_type=page --post_title="Política de Privacidade" --post_name=politica-de-privacidade --post_status=publish --menu_order=5 --post_content="$(p 'Esta página explica como tratamos seus dados.')" --porcelain)
wp option update show_on_front page >/dev/null
wp option update page_on_front $HOME_ID >/dev/null
wp option update page_for_posts $BLOG >/dev/null
wp option update wp_page_for_privacy_policy $PRIV >/dev/null

CAT=$(wp term create category Novidades --slug=novidades --porcelain)
DICAS=$(wp term create category Dicas --slug=dicas --porcelain)
P1=$(wp post create --post_title="Inauguramos o novo showroom" --post_name=novo-showroom --post_status=publish --post_category=$CAT --post_date="2026-10-05 10:00:00" --post_content="$(p 'Agora você pode ver e tocar nossas peças no novo espaço da Rua das Flores.')" --porcelain)
P2=$(wp post create --post_title="Como cuidar de móveis de madeira maciça" --post_name=cuidar-madeira-macica --post_status=publish --post_category=$DICAS --post_date="2026-11-12 10:00:00" --post_content="$(p 'Pano levemente úmido, cera natural a cada seis meses e nada de sol direto.')" --porcelain)
wp post create --post_title="Só em português: feira de Curitiba" --post_name=feira-curitiba --post_status=publish --post_category=$CAT --post_date="2026-11-20 10:00:00" --post_content="$(p 'Este post não tem tradução: o seletor de idioma leva à home em inglês.')" >/dev/null

echo "$(h 'Furniture that tells stories')$(p 'We design and build custom solid-wood furniture in our workshop in Curitiba, Brazil.')" > /tmp/home-en.html
echo "$(p 'Aurora Workshop was born in 2012 from the wish to make furniture that lasts for generations.')" > /tmp/about-en.html
echo "$(p 'We are eight woodworkers, two designers and a dog.')" > /tmp/team-en.html
echo "$(p 'Interior design, custom joinery and restoration.')" > /tmp/services-en.html
echo "$(p 'Write to contato@exemplo.com or visit the workshop Monday to Friday.')" > /tmp/contact-en.html
echo "$(p 'This page explains how we handle your data.')" > /tmp/privacy-en.html
echo "$(p 'You can now see and touch our pieces at the new space on Rua das Flores.')" > /tmp/p1-en.html
echo "$(p 'A slightly damp cloth, natural wax every six months and no direct sunlight.')" > /tmp/p2-en.html

wp site-lang translate-term $CAT en --name=News --slug=news >/dev/null
wp site-lang translate-term $DICAS en --name=Tips --slug=tips >/dev/null
wp site-lang translate $HOME_ID en --title=Home --slug=home --content-file=/tmp/home-en.html --status=publish --seo-title="Aurora Workshop | Custom furniture" --seo-description="Custom solid-wood furniture handmade in Curitiba." >/dev/null
wp site-lang translate $SOBRE en --title=About --slug=about --content-file=/tmp/about-en.html --status=publish --seo-title="About us | Aurora Workshop" >/dev/null
wp site-lang translate $EQUIPE en --title=Team --slug=team --content-file=/tmp/team-en.html --status=publish >/dev/null
wp site-lang translate $SERV en --title=Services --slug=services --content-file=/tmp/services-en.html --status=publish >/dev/null
wp site-lang translate $BLOG en --title=Blog --slug=blog --status=publish >/dev/null
wp site-lang translate $CONTATO en --title=Contact --slug=contact --content-file=/tmp/contact-en.html --status=publish >/dev/null
wp site-lang translate $PRIV en --title="Privacy Policy" --slug=privacy-policy --content-file=/tmp/privacy-en.html --status=publish >/dev/null
wp site-lang translate $P1 en --title="We opened our new showroom" --slug=new-showroom --content-file=/tmp/p1-en.html --status=publish >/dev/null
wp site-lang translate $P2 en --title="How to care for solid-wood furniture" --slug=solid-wood-care --content-file=/tmp/p2-en.html --status=publish >/dev/null
wp post update $HOME_ID --meta_input='{"rank_math_title":"Ateliê Aurora | Móveis sob medida","rank_math_description":"Móveis sob medida em madeira maciça feitos à mão em Curitiba."}' >/dev/null
wp site-lang strings set blogname en --value="Aurora Workshop"
wp site-lang strings set blogdescription en --value="Handmade custom furniture"

bash wp-content/demo/header-menus.sh

wp rewrite flush --hard
rm -f wp-content/uploads/rank-math/*.xml
wp transient delete --all >/dev/null
echo "Pronto."
