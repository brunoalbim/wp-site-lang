# Menus por idioma e cabeçalho do tema. Roda sozinho ou no fim do setup.sh:
# npx @wordpress/env run cli bash wp-content/demo/header-menus.sh
set -e
page() { wp post list --post_type=page --name="$1" --wpsl_lang="$2" --field=ID | head -1; }
term() { wp term list category --slug="$1" --field=term_id | head -1; }
for id in $(wp menu list --format=ids); do wp menu delete $id >/dev/null; done

menu() { # nome, idioma, local, slugs: sobre equipe servicos blog categoria contato
	M=$(wp menu create "$1" --porcelain)
	PARENT=$(wp menu item add-post $M $(page $4 $2) --porcelain)
	wp menu item add-post $M $(page $5 $2) --parent-id=$PARENT >/dev/null
	wp menu item add-post $M $(page $6 $2) >/dev/null
	wp menu item add-post $M $(page $7 $2) >/dev/null
	wp menu item add-term $M category $(term $8) >/dev/null
	wp menu item add-post $M $(page $9 $2) >/dev/null
	wp menu location assign $M $3
}
menu "Principal" pt primary sobre equipe servicos blog novidades contato
menu "Main (English)" en primary___en about team services blog news contact

HEADER='<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:group {"align":"wide","layout":{"type":"flex","justifyContent":"space-between","flexWrap":"wrap"}} -->
<div class="wp-block-group alignwide"><!-- wp:site-title {"level":0} /-->
<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|40"}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"right"}} -->
<div class="wp-block-group"><!-- wp:html -->
[wpsl_demo_menu]
<!-- /wp:html -->
<!-- wp:html -->
[wpsl_language_switcher show="slug"]
<!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->'
PART=$(wp post list --post_type=wp_template_part --name=header --post_status=any --field=ID | head -1)
if [ -n "$PART" ]; then
	wp post update $PART --post_content="$HEADER" >/dev/null
else
	PART=$(wp post create --post_type=wp_template_part --post_name=header --post_title=Header --post_status=publish --post_content="$HEADER" --porcelain)
fi
wp post term set $PART wp_theme twentytwentyfive >/dev/null
wp post term set $PART wp_template_part_area header >/dev/null
wp rewrite structure '/%postname%/' --hard >/dev/null
echo "Menus e cabeçalho prontos."
