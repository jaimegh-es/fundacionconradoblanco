<?php
/**
 * Template Name: Noticias
 *
 * Todas las entradas excepto las convocatorias, con o sin categoría.
 *
 * @package fcb
 */

get_header();

$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );

$args = array(
	'post_type'           => 'post',
	'posts_per_page'      => 12,
	'paged'               => $paged,
	'ignore_sticky_posts' => true,
);

$exclude = fcb_convocatoria_exclusion_ids();
if ( $exclude['terms'] ) {
	$args['category__not_in'] = $exclude['terms'];
}
if ( $exclude['posts'] ) {
	$args['post__not_in'] = $exclude['posts'];
}

$noticias = new WP_Query( $args );
?>

<main id="main" class="news-page">
	<header class="page-hero">
		<div class="container">
			<p class="page-hero__eyebrow"><?php bloginfo( 'name' ); ?></p>
			<h1 class="page-hero__title"><?php esc_html_e( 'Noticias y actualidad', 'fcb' ); ?></h1>
			<p class="page-hero__lead"><?php esc_html_e( 'Toda la actualidad, novedades y actividades de la Fundación Conrado Blanco.', 'fcb' ); ?></p>
		</div>
	</header>

	<div class="container news-wrap">
		<?php if ( $noticias->have_posts() ) : ?>
			<div class="cards-grid cards-grid--3">
				<?php
				while ( $noticias->have_posts() ) :
					$noticias->the_post();
					get_template_part( 'template-parts/news-card' );
				endwhile;
				?>
			</div>

			<nav class="pagination" aria-label="<?php esc_attr_e( 'Paginación', 'fcb' ); ?>">
				<?php
				echo paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput
					array(
						'base'      => trailingslashit( get_permalink() ) . 'page/%#%/',
						'format'    => '',
						'current'   => $paged,
						'total'     => $noticias->max_num_pages,
						'prev_text' => __( '« Anterior', 'fcb' ),
						'next_text' => __( 'Siguiente »', 'fcb' ),
					)
				);
				?>
			</nav>
			<?php wp_reset_postdata(); ?>
		<?php else : ?>
			<p class="lib-empty"><?php esc_html_e( 'No hay noticias publicadas en este momento.', 'fcb' ); ?></p>
		<?php endif; ?>
	</div>
</main>

<?php
get_footer();
