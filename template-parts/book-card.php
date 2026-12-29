<?php
/**
 * Tarjeta de libro (biblioteca y portada). En la biblioteca la misma tarjeta
 * se convierte en fila al cambiar a vista de lista (solo CSS).
 *
 * La portada y el título llevan al visor de páginas; el PDF se descarga aparte.
 *
 * @var array $args {book: array de fcb_book_data()}
 * @package fcb
 */

$book = $args['book'];
$read = fcb_book_read_url( $book );
$term = ! empty( $book['terms'] ) ? $book['terms'][0] : null;
$slugs = $term ? wp_list_pluck( $book['terms'], 'slug' ) : array();

$meta = array();
if ( $book['edition'] ) {
	$meta[] = $book['edition'];
}

$tag   = $read ? 'a' : 'span';
$href  = $read ? ' href="' . esc_url( $read ) . '"' : '';
$ext   = ( $read && false === strpos( $read, home_url() ) ) ? ' target="_blank" rel="noopener"' : '';
?>
<article class="book<?php echo $read ? '' : ' book--no-file'; ?>"
	data-search="<?php echo esc_attr( fcb_normalize_title( $book['title'] . ' ' . $book['edition'] . ' ' . ( $term ? $term->name : '' ) . ' ' . $book['year'] ) ); ?>"
	data-year="<?php echo esc_attr( $book['year'] ); ?>"
	data-group="<?php echo esc_attr( isset( $book['group'] ) ? $book['group'] : '' ); ?>"
	data-date="<?php echo esc_attr( $book['date'] ); ?>"
	data-title="<?php echo esc_attr( fcb_normalize_title( $book['title'] ) ); ?>"
	data-cats="<?php echo esc_attr( implode( ' ', $slugs ) ); ?>">

	<<?php echo $tag; ?> class="book__cover"<?php echo $href . $ext; // phpcs:ignore WordPress.Security.EscapeOutput ?> tabindex="-1" aria-hidden="true">
		<?php echo fcb_book_cover_html( $book['id'], 'medium_large' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php if ( $read ) : ?>
			<span class="book__cover-hint"><i data-lucide="book-open" aria-hidden="true"></i><?php esc_html_e( 'Leer', 'fcb' ); ?></span>
		<?php endif; ?>
	</<?php echo $tag; ?>>

	<div class="book__body">
		<?php if ( $term ) : ?>
			<p class="book__collection"><?php echo esc_html( $term->name ); ?></p>
		<?php endif; ?>

		<h3 class="book__title">
			<<?php echo $tag; ?><?php echo $href . $ext; // phpcs:ignore WordPress.Security.EscapeOutput ?>><?php echo esc_html( $book['title'] ); ?></<?php echo $tag; ?>>
		</h3>

		<p class="book__meta">
			<?php if ( $book['year'] ) : ?>
				<span class="book__year"><?php echo esc_html( $book['year'] ); ?></span>
			<?php endif; ?>
			<?php if ( $meta ) : ?>
				<span class="book__edition"><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
			<?php endif; ?>
		</p>

		<div class="book__actions">
			<?php if ( $read ) : ?>
				<a class="btn-book btn-book--read" href="<?php echo esc_url( $read ); ?>"<?php echo $ext; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
					<i data-lucide="book-open" aria-hidden="true"></i><?php esc_html_e( 'Leer', 'fcb' ); ?>
				</a>
			<?php else : ?>
				<span class="btn-book btn-book--off"><?php esc_html_e( 'Sin versión digital', 'fcb' ); ?></span>
			<?php endif; ?>
			<?php if ( $book['pdf'] ) : ?>
				<a class="btn-book btn-book--pdf" href="<?php echo esc_url( $book['pdf'] ); ?>" download aria-label="<?php echo esc_attr( sprintf( /* translators: %s: título */ __( 'Descargar PDF de %s', 'fcb' ), $book['title'] ) ); ?>">
					<i data-lucide="download" aria-hidden="true"></i><span><?php esc_html_e( 'PDF', 'fcb' ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	</div>
</article>
