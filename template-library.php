<?php
/**
 * Template Name: Biblioteca (Plantilla de Libros)
 *
 * Biblioteca ordenada: por defecto, de lo más reciente a lo más antiguo y
 * agrupada por año; con buscador, colecciones, orden y vista de cuadrícula o
 * lista (todo se resuelve en el navegador, sin recargar).
 *
 * @package fcb
 */

get_header();

$books = fcb_get_library_books();
$total = count( $books );

// Colecciones con libros y cuántos tiene cada una (el orden de la lista es el de importancia).
$collections = array();
foreach ( $books as $book ) {
	foreach ( $book['terms'] as $term ) {
		if ( ! isset( $collections[ $term->slug ] ) ) {
			$collections[ $term->slug ] = array( 'name' => $term->name, 'count' => 0 );
		}
		$collections[ $term->slug ]['count']++;
	}
}
uasort(
	$collections,
	static function ( $a, $b ) {
		return $b['count'] - $a['count'];
	}
);

$years      = array_filter( wp_list_pluck( $books, 'year' ) );
$year_range = $years ? ( min( $years ) === max( $years ) ? (string) min( $years ) : min( $years ) . '–' . max( $years ) ) : '';
$groups     = fcb_group_books_by_year( $books );
$view       = is_page( 'publicaciones' ) ? 'list' : 'grid';
?>

<main id="main" class="library-page">
	<header class="page-hero">
		<div class="container">
			<p class="page-hero__eyebrow"><?php bloginfo( 'name' ); ?></p>
			<h1 class="page-hero__title"><?php the_title(); ?></h1>
			<p class="page-hero__lead">
				<?php
				echo esc_html(
					has_excerpt()
						? get_the_excerpt()
						: __( 'Revistas, antologías, actas y estudios editados por la Fundación. Léelos online, página a página, o descárgalos en PDF.', 'fcb' )
				);
				?>
			</p>
			<?php if ( $total ) : ?>
				<p class="page-hero__count">
					<?php
					/* translators: 1: número de publicaciones 2: rango de años */
					echo esc_html( sprintf( _n( '%1$d publicación', '%1$d publicaciones', $total, 'fcb' ), $total ) . ( $year_range ? ' · ' . $year_range : '' ) );
					?>
				</p>
			<?php endif; ?>
		</div>
	</header>

	<div class="container library-wrap">
		<?php
		$intro = trim( wp_strip_all_tags( get_the_content() ) );
		if ( $intro ) :
			?>
			<div class="library-intro"><?php the_content(); ?></div>
		<?php endif; ?>

		<?php if ( $total ) : ?>
			<div class="lib-bar" data-library data-default-view="<?php echo esc_attr( $view ); ?>">
				<div class="lib-bar__row">
					<div class="lib-search">
						<i data-lucide="search" aria-hidden="true"></i>
						<label class="screen-reader-text" for="lib-search"><?php esc_html_e( 'Buscar en la biblioteca', 'fcb' ); ?></label>
						<input type="search" id="lib-search" placeholder="<?php esc_attr_e( 'Buscar por título…', 'fcb' ); ?>" autocomplete="off">
					</div>

					<div class="lib-tools">
						<label class="lib-sort">
							<span class="screen-reader-text"><?php esc_html_e( 'Ordenar por', 'fcb' ); ?></span>
							<select id="lib-sort">
								<option value="recent"><?php esc_html_e( 'Más recientes primero', 'fcb' ); ?></option>
								<option value="oldest"><?php esc_html_e( 'Más antiguos primero', 'fcb' ); ?></option>
								<option value="az"><?php esc_html_e( 'Título A–Z', 'fcb' ); ?></option>
							</select>
						</label>
						<div class="lib-view" role="group" aria-label="<?php esc_attr_e( 'Tipo de vista', 'fcb' ); ?>">
							<button type="button" data-view="grid" aria-pressed="<?php echo 'grid' === $view ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Cuadrícula', 'fcb' ); ?>"><i data-lucide="layout-grid" aria-hidden="true"></i><span class="screen-reader-text"><?php esc_html_e( 'Cuadrícula', 'fcb' ); ?></span></button>
							<button type="button" data-view="list" aria-pressed="<?php echo 'list' === $view ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Lista', 'fcb' ); ?>"><i data-lucide="list" aria-hidden="true"></i><span class="screen-reader-text"><?php esc_html_e( 'Lista', 'fcb' ); ?></span></button>
						</div>
					</div>
				</div>

				<?php if ( count( $collections ) > 1 ) : ?>
					<div class="lib-chips" role="group" aria-label="<?php esc_attr_e( 'Colecciones', 'fcb' ); ?>">
						<button type="button" class="lib-chip" data-coleccion="all" aria-pressed="true"><?php esc_html_e( 'Todas', 'fcb' ); ?> <span><?php echo esc_html( $total ); ?></span></button>
						<?php foreach ( $collections as $slug => $col ) : ?>
							<button type="button" class="lib-chip" data-coleccion="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $col['name'] ); ?> <span><?php echo esc_html( $col['count'] ); ?></span></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<p class="lib-count" data-lib-count role="status" aria-live="polite"></p>

				<div class="library" data-lib-list data-view="<?php echo esc_attr( $view ); ?>">
					<?php foreach ( $groups as $year => $group_books ) : ?>
						<section class="lib-year" data-year-group="<?php echo esc_attr( $year ); ?>">
							<h2 class="lib-year__title"><?php echo esc_html( '0' === (string) $year ? __( 'Sin fecha', 'fcb' ) : $year ); ?></h2>
							<div class="lib-year__grid">
								<?php
								foreach ( $group_books as $book ) {
									get_template_part( 'template-parts/book-card', null, array( 'book' => $book ) );
								}
								?>
							</div>
						</section>
					<?php endforeach; ?>
				</div>

				<div class="lib-empty" data-lib-empty hidden>
					<p><?php esc_html_e( 'No hay publicaciones que coincidan con tu búsqueda.', 'fcb' ); ?></p>
					<button type="button" class="btn btn--outline" data-lib-reset><?php esc_html_e( 'Quitar filtros', 'fcb' ); ?></button>
				</div>
			</div>
		<?php else : ?>
			<p class="lib-empty"><?php esc_html_e( 'No hay libros disponibles en este momento.', 'fcb' ); ?></p>
		<?php endif; ?>
	</div>
</main>

<?php
get_footer();
