<?php
/**
 * Tarjeta de noticia (dentro de un bucle).
 *
 * @package fcb
 */
?>
<article <?php post_class( 'card card--news' ); ?>>
	<?php if ( has_post_thumbnail() ) : ?>
		<div class="card-thumb">
			<a href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true"><?php the_post_thumbnail( 'medium_large', array( 'loading' => 'lazy' ) ); ?></a>
		</div>
	<?php endif; ?>
	<div class="card-body">
		<time class="card-date" datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
		<h3 class="card-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
		<p class="card-excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 20 ) ); ?></p>
		<span class="card-cta"><?php esc_html_e( 'Leer más', 'fcb' ); ?><i data-lucide="arrow-right" aria-hidden="true"></i></span>
	</div>
</article>
