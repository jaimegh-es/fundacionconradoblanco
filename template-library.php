<?php
/**
 * Template Name: Biblioteca (Plantilla de Libros)
 *
 * Biblioteca en cuatro grupos fijos (Revistas Charín, Antologías Charín, Libros
 * de Conrado y Otros libros), de lo más reciente a lo más antiguo dentro de cada
 * uno; con buscador (que cuenta resultados por grupo), orden y vista de
 * cuadrícula o lista. Todo se resuelve en el navegador, sin recargar.
 *
 * @package fcb
 */

get_header();

$books = fcb_get_library_books();
$total = count( $books );

// Cada libro en su grupo (Revistas Charín, Antologías Charín, Libros de Conrado, Otros libros).
$groups   = fcb_book_groups();
$by_group = array_fill_keys( array_keys( $groups ), array() );
foreach ( $books as $book ) {
	$slug = ! empty( $book['terms'] ) ? $book['terms'][0]->slug : '';
	if ( ! isset( $groups[ $slug ] ) ) {
		$slug = fcb_infer_group_slug( $book['title'] );
	}
	$by_group[ $slug ][] = $book + array( 'group' => $slug );
}
$by_group = array_filter( $by_group );

$years      = array_filter( wp_list_pluck( $books, 'year' ) );
$year_range = $years ? ( min( $years ) === max( $years ) ? (string) min( $years ) : min( $years ) . '–' . max( $years ) ) : '';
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
						<input type="search" id="lib-search" placeholder="<?php esc_attr_e( 'Buscar por título, año o número…', 'fcb' ); ?>" autocomplete="off">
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

				<div class="lib-chips" role="group" aria-label="<?php esc_attr_e( 'Tipo de publicación', 'fcb' ); ?>">
					<button type="button" class="lib-chip" data-coleccion="all" aria-pressed="true"><?php esc_html_e( 'Todo', 'fcb' ); ?> <span data-count><?php echo esc_html( $total ); ?></span></button>
					<?php foreach ( $by_group as $slug => $group_books ) : ?>
						<button type="button" class="lib-chip" data-coleccion="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $groups[ $slug ] ); ?> <span data-count><?php echo esc_html( count( $group_books ) ); ?></span></button>
					<?php endforeach; ?>
				</div>

				<p class="lib-count" data-lib-count role="status" aria-live="polite"></p>

				<div class="library" data-lib-list data-view="<?php echo esc_attr( $view ); ?>">
					<?php foreach ( $by_group as $slug => $group_books ) : ?>
						<section class="lib-group" data-group="<?php echo esc_attr( $slug ); ?>">
							<h2 class="lib-group__title"><?php echo esc_html( $groups[ $slug ] ); ?></h2>
							<div class="lib-group__grid">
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
					<p data-lib-empty-text><?php esc_html_e( 'No hay publicaciones que coincidan con tu búsqueda.', 'fcb' ); ?></p>
					<button type="button" class="btn btn--outline" data-lib-reset><?php esc_html_e( 'Ver toda la biblioteca', 'fcb' ); ?></button>
				</div>
			</div>
		<?php else : ?>
			<p class="lib-empty"><?php esc_html_e( 'No hay libros disponibles en este momento.', 'fcb' ); ?></p>
		<?php endif; ?>
	</div>
</main>

<?php
get_footer();
