<?php
/**
 * Lo último en Facebook: publicaciones individuales en un carrusel horizontal.
 * Si todavía no está conectada la API, se muestra un acceso a la página.
 *
 * @package fcb
 */

$settings = fcb_facebook_settings();
$posts    = fcb_get_facebook_posts( 10 );
$title    = get_theme_mod( 'fcb_section_facebook', '' );
$title    = $title ? $title : __( 'Lo último en Facebook', 'fcb' );
?>
<section class="section section--alt" id="facebook">
	<div class="container">
		<header class="section-head section-head--row">
			<h2 class="section-title"><?php echo fcb_split_words( $title ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
			<a class="text-link" href="<?php echo esc_url( $settings['page_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ir a la página', 'fcb' ); ?><i data-lucide="arrow-up-right" aria-hidden="true"></i></a>
		</header>

		<?php if ( $posts ) : ?>
			<div class="fb-carousel" data-carousel>
				<div class="fb-track" data-carousel-track>
					<?php foreach ( $posts as $post_fb ) : ?>
						<article class="fb-post<?php echo $post_fb['image'] ? '' : ' fb-post--text'; ?>">
							<a class="fb-post__link" href="<?php echo esc_url( $post_fb['url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<?php if ( $post_fb['image'] ) : ?>
									<span class="fb-post__media"><img src="<?php echo esc_url( $post_fb['image'] ); ?>" alt="" loading="lazy" decoding="async"></span>
								<?php endif; ?>
								<span class="fb-post__body">
									<?php if ( $post_fb['date'] ) : ?>
										<time class="fb-post__date" datetime="<?php echo esc_attr( gmdate( 'Y-m-d', $post_fb['date'] ) ); ?>"><?php echo esc_html( date_i18n( 'j \d\e F \d\e Y', $post_fb['date'] ) ); ?></time>
									<?php endif; ?>
									<?php if ( $post_fb['text'] ) : ?>
										<span class="fb-post__text"><?php echo esc_html( $post_fb['text'] ); ?></span>
									<?php endif; ?>
									<span class="card-cta"><?php esc_html_e( 'Ver en Facebook', 'fcb' ); ?><i data-lucide="arrow-up-right" aria-hidden="true"></i></span>
								</span>
							</a>
						</article>
					<?php endforeach; ?>
				</div>
				<div class="carousel-nav">
					<button type="button" class="carousel-btn" data-carousel-prev aria-label="<?php esc_attr_e( 'Anteriores', 'fcb' ); ?>"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
					<button type="button" class="carousel-btn" data-carousel-next aria-label="<?php esc_attr_e( 'Siguientes', 'fcb' ); ?>"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
				</div>
			</div>
		<?php else : ?>
			<div class="fb-empty">
				<p><?php esc_html_e( 'Actividades, presentaciones y novedades de la Fundación, al día en nuestra página de Facebook.', 'fcb' ); ?></p>
				<a class="btn btn--green" href="<?php echo esc_url( $settings['page_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ir a nuestra página', 'fcb' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
</section>
