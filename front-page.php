<?php
/**
 * Portada: hero, convocatorias, noticias, La Fundación, biblioteca,
 * Fundación TV y comunidad.
 *
 * @package fcb
 */

get_header();

$convocatorias = fcb_get_convocatorias();
$noticias      = fcb_get_noticias();
$cards         = fcb_get_fundacion_cards();
$video_url     = fcb_hero_video_url();
$social        = fcb_social_links();
$first_conv    = $convocatorias->have_posts() ? get_permalink( $convocatorias->posts[0] ) : '';
$hero_buttons  = fcb_hero_buttons( $convocatorias->have_posts() ? '#convocatorias' : $first_conv );
$logo_url      = 'https://hosted.inled.es/logo.fundacionconradoblanco.sf_.png';
?>

<section class="hero is-loading">
	<?php if ( $video_url ) : ?>
		<video class="hero-video" autoplay muted loop playsinline preload="metadata">
			<source src="<?php echo esc_url( $video_url ); ?>" type="video/mp4">
		</video>
		<div class="hero-overlay" aria-hidden="true"></div>
		<div class="hero-loader" aria-hidden="true">
			<span class="hero-loader__content">
				<img class="hero-loader__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="" />
				<span class="hero-loader__bar"><span class="hero-loader__bar-fill"></span></span>
			</span>
		</div>
	<?php endif; ?>

	<div class="container hero-inner">
		<div class="hero-logo">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php bloginfo( 'name' ); ?>" />
			</a>
		</div>

		<h1 class="hero-title"><?php echo fcb_split_words( fcb_hero_title() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
		<p class="hero-subtitle"><?php echo esc_html( fcb_hero_subtitle() ); ?></p>

		<div class="hero-actions">
			<?php foreach ( $hero_buttons as $button ) : ?>
				<a class="btn btn--ghost" href="<?php echo esc_url( $button[1] ); ?>"><?php echo esc_html( $button[0] ); ?></a>
			<?php endforeach; ?>

			<?php if ( ! empty( $social ) ) : ?>
				<ul class="hero-social">
					<?php foreach ( $social as $net ) : ?>
						<li>
							<a href="<?php echo esc_url( $net['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $net['label'] ); ?>">
								<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr( $net['path'] ); ?>"></path></svg>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>

	<a class="hero-scroll" href="#convocatorias">
		<span class="hero-scroll__label"><?php esc_html_e( 'Desliza para ver más', 'fcb' ); ?></span>
		<svg class="hero-scroll__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 5v14"></path><path d="M19 12l-7 7-7-7"></path></svg>
	</a>
</section>

<?php if ( $convocatorias->have_posts() ) : ?>
	<section class="section section--soft" id="convocatorias">
		<div class="container">
			<header class="section-head">
				<h2 class="section-title"><?php echo fcb_split_words( get_theme_mod( 'fcb_section_concursos', '' ) ? get_theme_mod( 'fcb_section_concursos', '' ) : 'Convocatorias' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
			</header>

			<div class="conv-grid">
				<?php
				$conv_index = 0;
				while ( $convocatorias->have_posts() ) :
					$convocatorias->the_post();
					$state = fcb_convocatoria_state();
					?>
					<article class="conv conv--<?php echo esc_attr( $state['tone'] ); ?>">
						<a class="conv__link" href="<?php the_permalink(); ?>">
							<div class="conv__logo">
								<?php if ( has_post_thumbnail() ) : ?>
									<?php the_post_thumbnail( 'large', array( 'alt' => get_the_title(), 'loading' => 'lazy' ) ); ?>
								<?php else : ?>
									<span class="conv__logo-text"><?php the_title(); ?></span>
								<?php endif; ?>
							</div>

<div class="conv__body">
								<h3 class="conv__title"><?php the_title(); ?></h3>
								<p class="conv__state"><?php echo fcb_convocatoria_badge( null, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
								<span class="card-cta">
									<?php echo esc_html( 'open' === $state['tone'] ? __( 'Ver bases y participar', 'fcb' ) : __( 'Ver bases y palmarés', 'fcb' ) ); ?>
									<i data-lucide="arrow-right" aria-hidden="true"></i>
								</span>
							</div>
						</a>
					</article>
					<?php
					$conv_index++;
				endwhile;
				?>
			</div>
		</div>
	</section>
	<?php
	wp_reset_postdata();
endif;
?>

<?php if ( $noticias->have_posts() ) : ?>
	<section class="section section--soft" id="noticias">
		<div class="container">
			<header class="section-head section-head--row">
				<h2 class="section-title"><?php echo fcb_split_words( get_theme_mod( 'fcb_section_noticias', '' ) ? get_theme_mod( 'fcb_section_noticias', '' ) : 'Noticias' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
				<a class="text-link" href="<?php echo esc_url( home_url( '/noticias/' ) ); ?>"><?php esc_html_e( 'Ver todas', 'fcb' ); ?><i data-lucide="arrow-right" aria-hidden="true"></i></a>
			</header>

			<div class="cards-grid cards-grid--3">
				<?php
				while ( $noticias->have_posts() ) :
					$noticias->the_post();
					get_template_part( 'template-parts/news-card' );
				endwhile;
				?>
			</div>
		</div>
	</section>
	<?php
	wp_reset_postdata();
endif;
?>

<?php if ( ! empty( $cards ) ) : ?>
	<section class="section section--alt" id="la-fundacion">
		<div class="container">
			<header class="section-head">
				<h2 class="section-title"><?php echo fcb_split_words( get_theme_mod( 'fcb_section_paginas', '' ) ? get_theme_mod( 'fcb_section_paginas', '' ) : 'La Fundación' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
			</header>

			<div class="cards-grid cards-grid--4">
				<?php foreach ( $cards as $card ) : ?>
					<?php
					$has_subs = ! empty( $card['children'] );
					$classes  = 'card card--page';
					if ( $card['years'] ) {
						$classes .= ' card--years';
					} elseif ( $has_subs ) {
						$classes .= ' card--links';
					}
					?>
					<article class="<?php echo esc_attr( $classes ); ?>">
						<div class="card-body">
							<h3 class="card-title"><a href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['title'] ); ?></a></h3>

							<?php if ( $card['years'] ) : ?>
								<ul class="year-chips" aria-label="<?php echo esc_attr( $card['title'] ); ?>">
									<?php foreach ( $card['children'] as $child ) : ?>
										<li><a href="<?php echo esc_url( $child->url ); ?>"><?php echo esc_html( $child->title ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							<?php elseif ( $has_subs ) : ?>
								<ul class="card-links">
									<?php foreach ( $card['children'] as $child ) : ?>
										<li><a href="<?php echo esc_url( $child->url ); ?>"><?php echo esc_html( $child->title ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							<?php elseif ( $card['excerpt'] ) : ?>
								<p class="card-excerpt"><?php echo esc_html( wp_trim_words( $card['excerpt'], 16 ) ); ?></p>
							<?php endif; ?>

							<?php if ( ! $card['years'] ) : ?>
								<span class="card-cta"><?php esc_html_e( 'Explorar', 'fcb' ); ?><i data-lucide="arrow-right" aria-hidden="true"></i></span>
							<?php endif; ?>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
<?php endif; ?>

<?php
if ( get_theme_mod( 'fcb_section_libros_show', true ) ) :
	$latest = array_slice( fcb_get_library_books(), 0, 4 );
	if ( $latest ) :
		$section_title = get_theme_mod( 'fcb_section_libros_title', __( 'Biblioteca y Publicaciones', 'fcb' ) );
		$view_all_url  = get_theme_mod( 'fcb_section_libros_url', '' );
		$view_all_url  = $view_all_url ? $view_all_url : fcb_library_url();
		?>
		<section class="section" id="libros-portada">
			<div class="container">
				<header class="section-head section-head--row">
					<h2 class="section-title"><?php echo fcb_split_words( $section_title ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
					<a class="text-link" href="<?php echo esc_url( $view_all_url ); ?>"><?php esc_html_e( 'Ver toda la biblioteca', 'fcb' ); ?><i data-lucide="arrow-right" aria-hidden="true"></i></a>
				</header>

				<div class="books-row">
					<?php
					foreach ( $latest as $book ) {
						get_template_part( 'template-parts/book-card', null, array( 'book' => $book ) );
					}
					?>
				</div>
			</div>
		</section>
		<?php
	endif;
endif;
?>

<?php get_template_part( 'template-parts/tv' ); ?>

<?php get_template_part( 'template-parts/facebook' ); ?>

<?php
get_footer();
