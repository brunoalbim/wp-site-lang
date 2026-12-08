<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>"><?php wp_head(); ?></head>
<body <?php body_class(); ?>>
<header>
<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>
<p class="slogan"><?php echo esc_html( tt_opt( 'slogan' ) ); ?></p>
<nav class="primary"><?php wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'fallback_cb' => false ) ); ?></nav>
<?php if ( function_exists( 'wpsl_language_switcher' ) ) { echo wpsl_language_switcher( array( 'show' => 'slug' ) ); } ?>
<form class="search" action="<?php echo esc_url( home_url( '/' ) ); ?>"><input name="s"></form>
</header>
<main>
<p class="ui-string"><?php esc_html_e( 'Leia mais', 'tema-teste' ); ?></p>
<?php if ( have_posts() ) : while ( have_posts() ) : the_post(); ?>
<article><h2 class="title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><div class="content"><?php the_content(); ?></div><?php the_category( ', ' ); ?></article>
<?php endwhile; the_posts_pagination(); endif; ?>
<?php if ( is_single() ) { previous_post_link(); next_post_link(); } ?>
</main>
<footer><a class="privacy" href="<?php echo esc_url( get_privacy_policy_url() ); ?>">privacy</a></footer>
<?php wp_footer(); ?>
</body></html>
