<?php
/**
 * Página de un premio: cabecera con logo y estado, y el texto que escribe
 * Luisa en Gutenberg reorganizado en secciones (sobre el premio, bases,
 * historial).
 *
 * @package fcb
 */

$state   = fcb_convocatoria_state();
$pdf     = fcb_premio_bases_pdf();
$content = apply_filters( 'the_content', get_the_content() );
$content = fcb_premio_layout_content( $content, get_the_title() );
?>
<main id="main" class="premio premio--<?php echo esc_attr( $state['tone'] ); ?>">
	<header class="premio-hero">
		<div class="container premio-hero__inner">
			<a class="premio-back" href="<?php echo esc_url( home_url( '/#convocatorias' ) ); ?>"><i data-lucide="arrow-left" aria-hidden="true"></i><?php esc_html_e( 'Convocatorias', 'fcb' ); ?></a>

			<?php if ( has_post_thumbnail() ) : ?>
				<div class="premio-hero__logo"><?php the_post_thumbnail( 'full', array( 'alt' => get_the_title() ) ); ?></div>
			<?php endif; ?>

			<h1 class="premio-hero__title<?php echo has_post_thumbnail() ? ' screen-reader-text' : ''; ?>"><?php the_title(); ?></h1>

			<div class="premio-hero__state">
				<?php echo fcb_convocatoria_badge( null, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>

			<div class="premio-hero__actions">
				<?php if ( $pdf ) : ?>
					<a class="btn btn--green" href="<?php echo esc_url( $pdf ); ?>" target="_blank" rel="noopener"><i data-lucide="download" aria-hidden="true"></i><?php esc_html_e( 'Descargar las bases (PDF)', 'fcb' ); ?></a>
				<?php endif; ?>
				<a class="btn btn--outline" href="#historial"><?php esc_html_e( 'Ver palmarés', 'fcb' ); ?></a>
			</div>
		</div>
	</header>

	<div class="container premio-body">
		<article <?php post_class( 'premio-content' ); ?>>
			<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</article>

		<?php get_template_part( 'template-parts/share' ); ?>
	</div>
</main>
