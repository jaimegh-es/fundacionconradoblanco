<?php
/**
 * Visor de libros: pantalla completa e inmersiva, con las páginas del PDF que
 * se pasan como en un libro (escritorio: doble página; móvil: una página, con
 * gesto de deslizar). Sustituye al plugin 3D FlipBook.
 *
 * Los libros sin PDF no tienen visor: se muestra un aviso o se redirige a la
 * URL externa heredada si la hubiera.
 *
 * @package fcb
 */

the_post();

$book = fcb_book_data( get_the_ID() );
$back = fcb_library_url();

if ( ! $book['pdf'] && $book['ebook'] && ! fcb_is_legacy_flipbook_url( $book['ebook'] ) ) {
	wp_redirect( $book['ebook'] ); // phpcs:ignore WordPress.Security.SafeRedirect -- destino editorial indicado por el administrador.
	exit;
}

$uri    = get_template_directory_uri();
$icons  = array(
	'back'       => '<path d="M15 18l-6-6 6-6"/>',
	'prev'       => '<path d="M15 18l-6-6 6-6"/>',
	'next'       => '<path d="M9 18l6-6-6-6"/>',
	'zoom'       => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3M11 8v6M8 11h6"/>',
	'fullscreen' => '<path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/>',
	'share'      => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
	'download'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
	'close'      => '<path d="M18 6L6 18M6 6l12 12"/>',
	'plus'       => '<path d="M12 5v14M5 12h14"/>',
	'minus'      => '<path d="M5 12h14"/>',
);
$icon = static function ( $name ) use ( $icons ) {
	return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
};

$subtitle = trim( implode( ' · ', array_filter( array( $book['edition'], $book['year'] ? (string) $book['year'] : '' ) ) ) );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="theme-color" content="#ffffff">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'reader-body' ); ?>>
<?php wp_body_open(); ?>

<div class="reader" id="reader"
	data-pdf="<?php echo esc_url( $book['pdf'] ); ?>"
	data-trim="<?php echo esc_attr( fcb_book_trim( $book['id'] ) ); ?>"
	data-book-id="<?php echo esc_attr( $book['id'] ); ?>"
	data-title="<?php echo esc_attr( $book['title'] ); ?>"
	data-pdfjs="<?php echo esc_url( $uri . '/assets/vendor/pdfjs/pdf.min.js' ); ?>"
	data-worker="<?php echo esc_url( $uri . '/assets/vendor/pdfjs/pdf.worker.min.js' ); ?>"
	data-share-url="<?php echo esc_url( $book['permalink'] ); ?>">

	<header class="reader-bar reader-bar--top">
		<a class="reader-btn reader-btn--back" href="<?php echo esc_url( $back ); ?>">
			<?php echo $icon( 'back' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<span><?php esc_html_e( 'Biblioteca', 'fcb' ); ?></span>
		</a>

		<div class="reader-title">
			<h1><?php echo esc_html( $book['title'] ); ?></h1>
			<?php if ( $subtitle ) : ?>
				<p><?php echo esc_html( $subtitle ); ?></p>
			<?php endif; ?>
		</div>

		<div class="reader-tools">
			<?php if ( $book['pdf'] ) : ?>
				<button type="button" class="reader-btn reader-btn--icon" data-act="zoom" title="<?php esc_attr_e( 'Ampliar la página', 'fcb' ); ?>">
					<?php echo $icon( 'zoom' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="screen-reader-text"><?php esc_html_e( 'Ampliar la página', 'fcb' ); ?></span>
				</button>
				<button type="button" class="reader-btn reader-btn--icon" data-act="fullscreen" title="<?php esc_attr_e( 'Pantalla completa', 'fcb' ); ?>" hidden>
					<?php echo $icon( 'fullscreen' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="screen-reader-text"><?php esc_html_e( 'Pantalla completa', 'fcb' ); ?></span>
				</button>
			<?php endif; ?>
			<button type="button" class="reader-btn reader-btn--icon" data-act="share" title="<?php esc_attr_e( 'Compartir', 'fcb' ); ?>">
				<?php echo $icon( 'share' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="screen-reader-text"><?php esc_html_e( 'Compartir', 'fcb' ); ?></span>
			</button>
			<?php if ( $book['pdf'] ) : ?>
				<a class="reader-btn reader-btn--icon" href="<?php echo esc_url( $book['pdf'] ); ?>" download title="<?php esc_attr_e( 'Descargar PDF', 'fcb' ); ?>">
					<?php echo $icon( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="screen-reader-text"><?php esc_html_e( 'Descargar PDF', 'fcb' ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	</header>

	<main class="reader-stage" id="stage">
		<div class="reader-book" id="book" aria-label="<?php echo esc_attr( $book['title'] ); ?>"></div>

		<div class="reader-loading" id="loading" role="status" aria-live="polite">
			<?php if ( has_post_thumbnail() ) : ?>
				<?php the_post_thumbnail( 'medium', array( 'class' => 'reader-loading__cover', 'alt' => '' ) ); ?>
			<?php endif; ?>
			<p id="loading-text"><?php esc_html_e( 'Preparando el libro…', 'fcb' ); ?></p>
			<div class="reader-loading__bar"><i id="loading-bar"></i></div>
			<noscript><p><?php esc_html_e( 'Para leer el libro online hace falta activar JavaScript.', 'fcb' ); ?></p></noscript>
		</div>

		<div class="reader-error" id="error" hidden>
			<h2><?php esc_html_e( 'No hemos podido abrir el libro', 'fcb' ); ?></h2>
			<p id="error-text"><?php echo esc_html( $book['pdf'] ? __( 'Puedes descargar el PDF y leerlo en tu dispositivo.', 'fcb' ) : __( 'Este libro todavía no tiene una versión digital.', 'fcb' ) ); ?></p>
			<div class="reader-error__actions">
				<?php if ( $book['pdf'] ) : ?>
					<a class="reader-cta" href="<?php echo esc_url( $book['pdf'] ); ?>" download><?php esc_html_e( 'Descargar PDF', 'fcb' ); ?></a>
				<?php endif; ?>
				<a class="reader-cta reader-cta--ghost" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Volver a la biblioteca', 'fcb' ); ?></a>
			</div>
		</div>

		<div class="reader-resume" id="resume" hidden>
			<span></span>
			<button type="button" data-resume="yes"><?php esc_html_e( 'Continuar', 'fcb' ); ?></button>
			<button type="button" data-resume="no" aria-label="<?php esc_attr_e( 'Descartar', 'fcb' ); ?>"><?php echo $icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
		</div>

		<div class="reader-hint" id="hint" hidden aria-hidden="true">
			<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
			<span><?php esc_html_e( 'Arrastra la página o pulsa para pasarla', 'fcb' ); ?></span>
		</div>

		<div class="reader-toast" id="toast" role="status" aria-live="polite" hidden></div>
	</main>

	<footer class="reader-bar reader-bar--bottom">
		<button type="button" class="reader-btn reader-btn--icon" id="prev" aria-label="<?php esc_attr_e( 'Página anterior', 'fcb' ); ?>" disabled><?php echo $icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
		<div class="reader-slider">
			<input type="range" id="slider" min="1" max="1" value="1" step="1" aria-label="<?php esc_attr_e( 'Ir a la página', 'fcb' ); ?>" disabled>
			<output id="pageinfo" for="slider">–</output>
		</div>
		<button type="button" class="reader-btn reader-btn--icon" id="next" aria-label="<?php esc_attr_e( 'Página siguiente', 'fcb' ); ?>" disabled><?php echo $icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
	</footer>

	<div class="reader-zoom" id="zoom" hidden role="region" aria-label="<?php esc_attr_e( 'Página ampliada', 'fcb' ); ?>">
		<div class="reader-zoom__bar">
			<button type="button" class="reader-btn reader-btn--icon" data-zoom="out" aria-label="<?php esc_attr_e( 'Alejar', 'fcb' ); ?>"><?php echo $icon( 'minus' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
			<span id="zoom-level">100%</span>
			<button type="button" class="reader-btn reader-btn--icon" data-zoom="in" aria-label="<?php esc_attr_e( 'Acercar', 'fcb' ); ?>"><?php echo $icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
			<button type="button" class="reader-btn reader-btn--icon" data-zoom="close" aria-label="<?php esc_attr_e( 'Cerrar', 'fcb' ); ?>"><?php echo $icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
		</div>
		<div class="reader-zoom__scroller" id="zoom-scroller"><div class="reader-zoom__pages" id="zoom-pages"></div></div>
	</div>
</div>

<?php wp_footer(); ?>
</body>
</html>
