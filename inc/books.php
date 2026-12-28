<?php
/**
 * Biblioteca: tipo de contenido "Libro", metadatos, columnas del admin y ayudantes.
 *
 * Meta keys (se conservan los nombres históricos para no perder datos):
 *  _fcb_libro_pdf        URL del PDF (de aquí sale el flipbook propio).
 *  _fcb_libro_ebook      URL de visor externo (heredado del plugin 3D FlipBook).
 *  _fcb_libro_edition    Texto de edición mostrado ("2ª Edit. Monte riego").
 *  _fcb_libro_date       Fecha real de publicación (Y-m-d). Manda en el orden.
 *  _fcb_libro_cover_url  URL de portada de respaldo (si no hay imagen destacada).
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Registro del CPT y la taxonomía
 * ---------------------------------------------------------------------- */

function fcb_register_books_cpt() {
	register_post_type(
		'libro',
		array(
			'labels'             => array(
				'name'               => _x( 'Libros', 'post type general name', 'fcb' ),
				'singular_name'      => _x( 'Libro', 'post type singular name', 'fcb' ),
				'menu_name'          => _x( 'Libros', 'admin menu', 'fcb' ),
				'name_admin_bar'     => _x( 'Libro', 'add new on admin bar', 'fcb' ),
				'add_new'            => _x( 'Añadir nuevo', 'book', 'fcb' ),
				'add_new_item'       => __( 'Añadir nuevo libro', 'fcb' ),
				'new_item'           => __( 'Nuevo libro', 'fcb' ),
				'edit_item'          => __( 'Editar libro', 'fcb' ),
				'view_item'          => __( 'Ver libro', 'fcb' ),
				'all_items'          => __( 'Todos los libros', 'fcb' ),
				'search_items'       => __( 'Buscar libros', 'fcb' ),
				'not_found'          => __( 'No se encontraron libros.', 'fcb' ),
				'not_found_in_trash' => __( 'No se encontraron libros en la papelera.', 'fcb' ),
			),
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			// Cuelga del panel "Biblioteca" (un único menú para todo lo de libros).
			'show_in_menu'       => 'fcb-gestion-biblioteca',
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'libro' ),
			'capability_type'    => 'post',
			'has_archive'        => true,
			'hierarchical'       => false,
			'menu_icon'          => 'dashicons-book-alt',
			'supports'           => array( 'title', 'thumbnail', 'excerpt' ),
			'show_in_rest'       => true,
		)
	);

	register_taxonomy(
		'categoria-libro',
		'libro',
		array(
			'labels'            => array(
				'name'          => __( 'Colecciones', 'fcb' ),
				'singular_name' => __( 'Colección', 'fcb' ),
				'menu_name'     => __( 'Colecciones', 'fcb' ),
				'all_items'     => __( 'Todas las colecciones', 'fcb' ),
				'edit_item'     => __( 'Editar colección', 'fcb' ),
				'add_new_item'  => __( 'Añadir colección', 'fcb' ),
				'search_items'  => __( 'Buscar colecciones', 'fcb' ),
			),
			'rewrite'           => array( 'slug' => 'categoria-libro' ),
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
		)
	);
}
add_action( 'init', 'fcb_register_books_cpt' );

/* -------------------------------------------------------------------------
 * Lectura de datos de un libro
 * ---------------------------------------------------------------------- */

/**
 * Datos normalizados de un libro.
 *
 * @param int|WP_Post $book Libro.
 * @return array
 */
function fcb_book_data( $book ) {
	$book = get_post( $book );
	if ( ! $book ) {
		return array();
	}

	$id   = $book->ID;
	$date = (string) get_post_meta( $id, '_fcb_libro_date', true );
	if ( '' === $date ) {
		$date = substr( $book->post_date, 0, 10 );
	}

	$year    = (int) substr( $date, 0, 4 );
	$edition = fcb_clean_text( get_post_meta( $id, '_fcb_libro_edition', true ) );

	return array(
		'id'        => $id,
		'title'     => fcb_clean_text( get_the_title( $book ) ),
		'pdf'       => (string) get_post_meta( $id, '_fcb_libro_pdf', true ),
		'ebook'     => (string) get_post_meta( $id, '_fcb_libro_ebook', true ),
		'edition'   => $edition,
		'date'      => $date,
		'year'      => $year > 1900 ? $year : 0,
		'cover_url' => (string) get_post_meta( $id, '_fcb_libro_cover_url', true ),
		'terms'     => wp_get_post_terms( $id, 'categoria-libro' ),
		'permalink' => get_permalink( $book ),
	);
}

/**
 * Los textos importados llegan con entidades (&#8211;, &nbsp;): se limpian
 * para mostrarlos y compararlos.
 */
function fcb_clean_text( $text ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = str_replace( "\xc2\xa0", ' ', $text );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	return ( '–' === $text || '-' === $text ) ? '' : $text;
}

/**
 * Título normalizado para detectar duplicados: sin entidades, tildes,
 * puntuación ni ceros a la izquierda ("Charín 07" == "Charin 7").
 */
function fcb_normalize_title( $title ) {
	$title = fcb_clean_text( $title );
	$title = remove_accents( $title );
	$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
	$title = preg_replace( '/[^a-z0-9]+/', ' ', $title );
	$title = preg_replace( '/\b0+(\d)/', '$1', $title );
	return trim( preg_replace( '/\s+/', ' ', $title ) );
}

/**
 * Si el libro tiene PDF, el visor (flipbook) es su propia página.
 * Si solo conserva una URL externa antigua, se usa esa.
 */
function fcb_book_read_url( $book ) {
	$data = is_array( $book ) ? $book : fcb_book_data( $book );
	if ( empty( $data ) ) {
		return '';
	}
	if ( $data['pdf'] ) {
		return $data['permalink'];
	}
	if ( $data['ebook'] && ! fcb_is_legacy_flipbook_url( $data['ebook'] ) ) {
		return $data['ebook'];
	}
	return '';
}

/**
 * ¿La URL apunta al plugin 3D FlipBook (obsoleto) del propio sitio?
 */
function fcb_is_legacy_flipbook_url( $url ) {
	if ( ! $url ) {
		return false;
	}
	return false !== strpos( $url, '/3d-flip-book/' ) || false !== strpos( $url, 'post_type=3d-flip-book' );
}

/**
 * HTML de la portada (imagen destacada → URL de respaldo → marcador).
 */
function fcb_book_cover_html( $book, $size = 'medium_large', $lazy = true ) {
	$book  = get_post( $book );
	$title = get_the_title( $book );
	$attrs = array(
		'alt'      => $title,
		'loading'  => $lazy ? 'lazy' : 'eager',
		'decoding' => 'async',
	);

	if ( has_post_thumbnail( $book ) ) {
		return get_the_post_thumbnail( $book, $size, $attrs );
	}

	$cover = get_post_meta( $book->ID, '_fcb_libro_cover_url', true );
	if ( $cover ) {
		return sprintf(
			'<img src="%s" alt="%s" loading="%s" decoding="async">',
			esc_url( $cover ),
			esc_attr( $title ),
			$lazy ? 'lazy' : 'eager'
		);
	}

	return '<span class="book-cover-fallback" aria-hidden="true"><i data-lucide="book-open"></i><span>' . esc_html( fcb_clean_text( $title ) ) . '</span></span>';
}

/**
 * Colección principal del libro (nombre) o cadena vacía.
 */
function fcb_book_collection( $book_id ) {
	$terms = wp_get_post_terms( $book_id, 'categoria-libro' );
	if ( empty( $terms ) || is_wp_error( $terms ) ) {
		return null;
	}
	return $terms[0];
}

/**
 * Orden de la biblioteca: fecha real descendente y, a igualdad, título "natural"
 * (así "Capiteles II" va antes que "Capiteles X" y "Charín 2" antes que "Charín 10").
 *
 * @param array $args Argumentos extra para WP_Query.
 * @return array[] Lista de arrays fcb_book_data() ordenada.
 */
function fcb_get_library_books( $args = array() ) {
	$query = new WP_Query(
		wp_parse_args(
			$args,
			array(
				'post_type'           => 'libro',
				'post_status'         => 'publish',
				'posts_per_page'      => -1,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'orderby'             => 'date',
				'order'               => 'DESC',
			)
		)
	);

	$books = array();
	foreach ( $query->posts as $post ) {
		$books[] = fcb_book_data( $post );
	}

	usort(
		$books,
		static function ( $a, $b ) {
			if ( $a['date'] !== $b['date'] ) {
				return strcmp( $b['date'], $a['date'] );
			}
			return strnatcasecmp( remove_accents( $a['title'] ), remove_accents( $b['title'] ) );
		}
	);

	return $books;
}

/**
 * Agrupa libros ya ordenados por año (más reciente primero).
 */
function fcb_group_books_by_year( array $books ) {
	$groups = array();
	foreach ( $books as $book ) {
		$key = $book['year'] ? (string) $book['year'] : '0';
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array();
		}
		$groups[ $key ][] = $book;
	}
	krsort( $groups, SORT_NUMERIC );
	return $groups;
}

/**
 * Colección sugerida según el título (para organizar libros sin colección).
 * Devuelve el slug de un término existente o por defecto "otras-publicaciones".
 */
function fcb_infer_collection_slug( $title ) {
	$t = fcb_normalize_title( $title );

	if ( preg_match( '/^actas\b/', $t ) ) {
		return 'actas';
	}
	if ( false !== strpos( $t, 'capiteles' ) ) {
		return 'capiteles-para-la-historia-banezana';
	}
	if ( preg_match( '/\brevista\b/', $t ) || preg_match( '/^charin \d/', $t ) ) {
		return 'revistas';
	}
	if ( preg_match( '/\bantologia\b/', $t ) || preg_match( '/^corazon de\b/', $t ) ) {
		return 'corazones';
	}
	if ( preg_match( '/\b(estetica|parroquias|convento|albergue|cronistas|restauraciones|villamontan)\b/', $t ) ) {
		return 'investigacion';
	}
	return 'otras-publicaciones';
}

/* -------------------------------------------------------------------------
 * Meta box del editor
 * ---------------------------------------------------------------------- */

function fcb_add_libro_meta_boxes() {
	add_meta_box( 'fcb_libro_details', __( 'Ficha del libro', 'fcb' ), 'fcb_libro_meta_box_callback', 'libro', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'fcb_add_libro_meta_boxes' );

function fcb_libro_meta_box_callback( $post ) {
	wp_nonce_field( 'fcb_save_libro_meta', 'fcb_libro_meta_nonce' );

	$data = fcb_book_data( $post );
	$date = $data['date'];
	?>
	<div class="fcb-metabox">
		<div class="fcb-metabox__row">
			<div class="fcb-field">
				<label for="fcb_libro_date"><?php esc_html_e( 'Fecha de publicación', 'fcb' ); ?></label>
				<input type="date" id="fcb_libro_date" name="fcb_libro_date" value="<?php echo esc_attr( $date ); ?>">
				<p class="description"><?php esc_html_e( 'Ordena la biblioteca de más nuevo a más antiguo. Si solo conoces el año, pon el 1 de enero.', 'fcb' ); ?></p>
			</div>
			<div class="fcb-field">
				<label for="fcb_libro_edition"><?php esc_html_e( 'Edición (texto visible)', 'fcb' ); ?></label>
				<input type="text" id="fcb_libro_edition" name="fcb_libro_edition" value="<?php echo esc_attr( $data['edition'] ); ?>" placeholder="<?php esc_attr_e( 'Ej.: 2ª Edit. Monte Riego', 'fcb' ); ?>">
				<p class="description"><?php esc_html_e( 'Opcional. Si lo dejas vacío se muestra solo el año.', 'fcb' ); ?></p>
			</div>
		</div>

		<div class="fcb-field">
			<label for="fcb_libro_pdf"><?php esc_html_e( 'Archivo PDF', 'fcb' ); ?></label>
			<div class="fcb-field__inline">
				<input type="url" id="fcb_libro_pdf" name="fcb_libro_pdf" value="<?php echo esc_url( $data['pdf'] ); ?>" placeholder="https://…/libro.pdf">
				<button type="button" class="button" data-fcb-media="#fcb_libro_pdf" data-fcb-media-type="application/pdf"><?php esc_html_e( 'Elegir de la mediateca', 'fcb' ); ?></button>
			</div>
			<p class="description"><?php esc_html_e( 'El libro se lee en nuestro visor de páginas a partir de este PDF, y también se puede descargar. Preferible un PDF alojado en este mismo sitio.', 'fcb' ); ?></p>
		</div>

		<details class="fcb-metabox__advanced"<?php echo ( $data['ebook'] && ! $data['pdf'] ) ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Avanzado: visor externo', 'fcb' ); ?></summary>
			<div class="fcb-field">
				<label for="fcb_libro_ebook"><?php esc_html_e( 'URL de un visor externo', 'fcb' ); ?></label>
				<input type="url" id="fcb_libro_ebook" name="fcb_libro_ebook" value="<?php echo esc_url( $data['ebook'] ); ?>" placeholder="https://…">
				<p class="description"><?php esc_html_e( 'Solo se usa si el libro no tiene PDF. Las direcciones del antiguo plugin 3D FlipBook ya no son necesarias.', 'fcb' ); ?></p>
			</div>
		</details>

		<p class="description"><?php esc_html_e( 'La portada es la imagen destacada (columna derecha). Si no la subes, se puede generar automáticamente desde el PDF en Biblioteca → Mantenimiento.', 'fcb' ); ?></p>
	</div>
	<?php
}

function fcb_save_libro_meta( $post_id ) {
	if ( ! isset( $_POST['fcb_libro_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fcb_libro_meta_nonce'] ) ), 'fcb_save_libro_meta' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( 'libro' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( isset( $_POST['fcb_libro_pdf'] ) ) {
		update_post_meta( $post_id, '_fcb_libro_pdf', esc_url_raw( wp_unslash( $_POST['fcb_libro_pdf'] ) ) );
	}
	if ( isset( $_POST['fcb_libro_ebook'] ) ) {
		update_post_meta( $post_id, '_fcb_libro_ebook', esc_url_raw( wp_unslash( $_POST['fcb_libro_ebook'] ) ) );
	}
	if ( isset( $_POST['fcb_libro_edition'] ) ) {
		update_post_meta( $post_id, '_fcb_libro_edition', sanitize_text_field( wp_unslash( $_POST['fcb_libro_edition'] ) ) );
	}

	if ( ! empty( $_POST['fcb_libro_date'] ) ) {
		$date = sanitize_text_field( wp_unslash( $_POST['fcb_libro_date'] ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			fcb_set_book_date( $post_id, $date );
		}
	}
}
add_action( 'save_post_libro', 'fcb_save_libro_meta' );

/**
 * Guarda la fecha real y la sincroniza con post_date, de modo que cualquier
 * consulta estándar de WordPress también ordene bien.
 */
function fcb_set_book_date( $post_id, $date ) {
	update_post_meta( $post_id, '_fcb_libro_date', $date );

	$local = $date . ' 12:00:00';
	$post  = get_post( $post_id );
	if ( $post && substr( $post->post_date, 0, 10 ) === $date ) {
		return;
	}

	remove_action( 'save_post_libro', 'fcb_save_libro_meta' );
	wp_update_post(
		array(
			'ID'            => $post_id,
			'post_date'     => $local,
			'post_date_gmt' => get_gmt_from_date( $local ),
			'edit_date'     => true,
		)
	);
	add_action( 'save_post_libro', 'fcb_save_libro_meta' );
}

/* -------------------------------------------------------------------------
 * Listado de libros en el admin: columnas, orden y filtros útiles
 * ---------------------------------------------------------------------- */

function fcb_libro_columns( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		if ( 'cb' === $key ) {
			$new[ $key ]    = $label;
			$new['portada'] = __( 'Portada', 'fcb' );
			continue;
		}
		if ( 'date' === $key ) {
			$new['anio']     = __( 'Año', 'fcb' );
			$new['edicion']  = __( 'Edición', 'fcb' );
			$new['archivos'] = __( 'Archivos', 'fcb' );
			continue;
		}
		$new[ $key ] = $label;
	}
	return $new;
}
add_filter( 'manage_libro_posts_columns', 'fcb_libro_columns' );

function fcb_libro_column_content( $column, $post_id ) {
	$data = fcb_book_data( $post_id );
	switch ( $column ) {
		case 'portada':
			if ( has_post_thumbnail( $post_id ) ) {
				echo get_the_post_thumbnail( $post_id, array( 48, 64 ), array( 'style' => 'width:48px;height:64px;object-fit:cover;border-radius:4px;' ) );
			} elseif ( $data['cover_url'] ) {
				echo '<img src="' . esc_url( $data['cover_url'] ) . '" alt="" style="width:48px;height:64px;object-fit:cover;border-radius:4px;">';
			} else {
				echo '<span class="fcb-pill fcb-pill--warn">' . esc_html__( 'Sin portada', 'fcb' ) . '</span>';
			}
			break;
		case 'anio':
			echo $data['year'] ? esc_html( $data['year'] ) : '<span class="fcb-pill fcb-pill--warn">' . esc_html__( 'Sin fecha', 'fcb' ) . '</span>';
			break;
		case 'edicion':
			echo $data['edition'] ? esc_html( $data['edition'] ) : '—';
			break;
		case 'archivos':
			if ( $data['pdf'] ) {
				echo '<span class="fcb-pill fcb-pill--ok">PDF · ' . esc_html__( 'visor', 'fcb' ) . '</span>';
			} elseif ( $data['ebook'] && ! fcb_is_legacy_flipbook_url( $data['ebook'] ) ) {
				echo '<span class="fcb-pill">' . esc_html__( 'Visor externo', 'fcb' ) . '</span>';
			} else {
				echo '<span class="fcb-pill fcb-pill--warn">' . esc_html__( 'Sin archivo', 'fcb' ) . '</span>';
			}
			break;
	}
}
add_action( 'manage_libro_posts_custom_column', 'fcb_libro_column_content', 10, 2 );

function fcb_libro_sortable_columns( $columns ) {
	$columns['anio'] = 'fcb_year';
	return $columns;
}
add_filter( 'manage_edit-libro_sortable_columns', 'fcb_libro_sortable_columns' );

/**
 * - Listado del admin: por defecto, fecha real descendente; filtros ?fcb_filter=…
 * - Front: los archivos de libros siguen el mismo orden.
 */
function fcb_libro_pre_get_posts( $query ) {
	if ( ! $query->is_main_query() ) {
		return;
	}

	if ( is_admin() ) {
		global $pagenow;
		if ( 'edit.php' !== $pagenow || 'libro' !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( ! isset( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$query->set( 'orderby', array( 'date' => 'DESC', 'title' => 'ASC' ) );
		} elseif ( 'fcb_year' === $query->get( 'orderby' ) ) {
			$query->set( 'orderby', 'date' );
		}

		$filter = isset( $_GET['fcb_filter'] ) ? sanitize_key( wp_unslash( $_GET['fcb_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $filter ) {
			fcb_apply_book_filter( $query, $filter );
		}
		return;
	}

	if ( is_tax( 'categoria-libro' ) || is_post_type_archive( 'libro' ) ) {
		$query->set( 'orderby', array( 'date' => 'DESC', 'title' => 'ASC' ) );
		$query->set( 'posts_per_page', -1 );
	}
}
add_action( 'pre_get_posts', 'fcb_libro_pre_get_posts' );

/**
 * Filtros de "cosas por arreglar" (enlazados desde el panel de la biblioteca).
 */
function fcb_apply_book_filter( $query, $filter ) {
	switch ( $filter ) {
		case 'sin_portada':
			$query->set(
				'meta_query',
				array(
					'relation' => 'AND',
					array(
						'key'     => '_thumbnail_id',
						'compare' => 'NOT EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_fcb_libro_cover_url',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_fcb_libro_cover_url',
							'value'   => '',
						),
					),
				)
			);
			break;
		case 'sin_pdf':
			$query->set(
				'meta_query',
				array(
					'relation' => 'OR',
					array(
						'key'     => '_fcb_libro_pdf',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => '_fcb_libro_pdf',
						'value' => '',
					),
				)
			);
			break;
		case 'sin_coleccion':
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => 'categoria-libro',
						'operator' => 'NOT EXISTS',
					),
				)
			);
			break;
		case 'sin_fecha':
			$query->set(
				'meta_query',
				array(
					'relation' => 'OR',
					array(
						'key'     => '_fcb_libro_date',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => '_fcb_libro_date',
						'value' => '',
					),
				)
			);
			break;
	}
}

/**
 * Estilos del listado/editor de libros (pastillas y metabox).
 */
function fcb_admin_libro_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || 'libro' !== $screen->post_type ) {
		return;
	}
	wp_enqueue_style( 'fcb-admin', get_template_directory_uri() . '/assets/admin/fcb-admin.css', array(), fcb_asset_version( 'assets/admin/fcb-admin.css' ) );

	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		wp_enqueue_media();
		wp_enqueue_script( 'fcb-admin-metabox', get_template_directory_uri() . '/assets/admin/fcb-metabox.js', array(), fcb_asset_version( 'assets/admin/fcb-metabox.js' ), true );
	}
}
add_action( 'admin_enqueue_scripts', 'fcb_admin_libro_assets' );

/* -------------------------------------------------------------------------
 * URLs antiguas del plugin 3D FlipBook → nuevo visor
 * ---------------------------------------------------------------------- */

/**
 * Al retirar el plugin obsoleto, los enlaces /3d-flip-book/<slug>/ que ya estén
 * compartidos o indexados redirigen (301) al libro equivalente.
 */
function fcb_redirect_legacy_flipbook() {
	if ( ! is_404() ) {
		return;
	}

	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! preg_match( '#/3d-flip-book/([^/]+)/?$#', $path, $m ) ) {
		return;
	}

	$slug  = sanitize_title( $m[1] );
	$books = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_fcb_libro_ebook',
					'value'   => '/3d-flip-book/' . $slug,
					'compare' => 'LIKE',
				),
			),
		)
	);

	if ( empty( $books ) ) {
		$books = get_posts(
			array(
				'post_type'      => 'libro',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'name'           => $slug,
			)
		);
	}

	wp_safe_redirect( $books ? get_permalink( $books[0] ) : home_url( '/biblioteca/' ), 301 );
	exit;
}
add_action( 'template_redirect', 'fcb_redirect_legacy_flipbook' );

/**
 * Los archivos automáticos de libros (/libro/, /categoria-libro/xxx/) no tienen
 * diseño propio: la biblioteca es la única vista, con la colección preseleccionada.
 */
function fcb_redirect_book_archives() {
	if ( is_post_type_archive( 'libro' ) ) {
		wp_safe_redirect( fcb_library_url(), 301 );
		exit;
	}
	if ( is_tax( 'categoria-libro' ) ) {
		$term = get_queried_object();
		wp_safe_redirect( add_query_arg( 'coleccion', $term->slug, fcb_library_url() ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'fcb_redirect_book_archives', 5 );

/**
 * URL de la página de biblioteca.
 */
function fcb_library_url() {
	$page = get_page_by_path( 'biblioteca' );
	return $page ? get_permalink( $page ) : home_url( '/biblioteca/' );
}
