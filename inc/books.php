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
			'supports'           => array( 'title' ),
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
			'show_in_menu'      => false, // los grupos son fijos: se eligen desde la ficha del libro.
			'meta_box_cb'       => false,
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
 * Grupos fijos de la biblioteca, en el orden en que se muestran.
 *
 * @return string[] slug => nombre
 */
function fcb_book_groups() {
	return array(
		'revistas-charin'   => __( 'Revistas Charín', 'fcb' ),
		'antologias-charin' => __( 'Antologías Charín', 'fcb' ),
		'libros-de-conrado' => __( 'Libros de Conrado', 'fcb' ),
		'otros-libros'      => __( 'Otros libros', 'fcb' ),
	);
}

/**
 * Grupo que le corresponde a un libro según su título.
 */
function fcb_infer_group_slug( $title ) {
	$t = fcb_normalize_title( $title );

	if ( preg_match( '/\b(capiteles|conradosias)\b/', $t ) || false !== strpos( $t, 'biografia conrado' ) ) {
		return 'libros-de-conrado';
	}
	if ( preg_match( '/\bantologia\b/', $t ) || preg_match( '/^corazon de\b/', $t ) ) {
		return 'antologias-charin';
	}
	if ( false !== strpos( $t, 'charin' ) || preg_match( '/^revista\b/', $t ) ) {
		return 'revistas-charin';
	}
	return 'otros-libros';
}

/* -------------------------------------------------------------------------
 * Pantalla de edición del libro: una sola ficha
 * ---------------------------------------------------------------------- */

function fcb_add_libro_meta_boxes() {
	add_meta_box( 'fcb_libro_details', __( 'Ficha del libro', 'fcb' ), 'fcb_libro_meta_box_callback', 'libro', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'fcb_add_libro_meta_boxes' );

/**
 * Solo queda la ficha y el cuadro de publicar: fuera SEO, extracto, slug,
 * campos personalizados y cualquier cosa que añadan otros plugins.
 */
function fcb_strip_libro_meta_boxes() {
	global $wp_meta_boxes;
	if ( empty( $wp_meta_boxes['libro'] ) ) {
		return;
	}
	$keep = array( 'fcb_libro_details', 'submitdiv' );
	foreach ( $wp_meta_boxes['libro'] as $context => $priorities ) {
		foreach ( (array) $priorities as $priority => $boxes ) {
			foreach ( (array) $boxes as $id => $box ) {
				if ( ! in_array( $id, $keep, true ) ) {
					unset( $wp_meta_boxes['libro'][ $context ][ $priority ][ $id ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				}
			}
		}
	}
}
add_action( 'add_meta_boxes', 'fcb_strip_libro_meta_boxes', 99999 );

/**
 * Yoast SEO no tiene nada que hacer con los libros (ni caja, ni columnas).
 */
function fcb_yoast_skip_libro( $types ) {
	unset( $types['libro'] );
	return $types;
}
add_filter( 'wpseo_accessible_post_types', 'fcb_yoast_skip_libro' );

/**
 * Mensajes de WordPress con «libro» en vez de «entrada».
 */
function fcb_libro_updated_messages( $messages ) {
	$view = '';
	global $post;
	if ( $post && 'libro' === $post->post_type && 'publish' === $post->post_status ) {
		$view = ' <a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'Ver el libro', 'fcb' ) . '</a>';
	}
	$messages['libro'] = array_fill( 0, 11, '' );
	$messages['libro'][1]  = __( 'Libro actualizado.', 'fcb' ) . $view;
	$messages['libro'][4]  = __( 'Libro actualizado.', 'fcb' ) . $view;
	$messages['libro'][6]  = __( 'Libro publicado.', 'fcb' ) . $view;
	$messages['libro'][7]  = __( 'Libro guardado.', 'fcb' );
	$messages['libro'][10] = __( 'Borrador actualizado.', 'fcb' );
	return $messages;
}
add_filter( 'post_updated_messages', 'fcb_libro_updated_messages' );

function fcb_libro_title_placeholder( $text, $post ) {
	return ( $post && 'libro' === $post->post_type ) ? __( 'Título del libro', 'fcb' ) : $text;
}
add_filter( 'enter_title_here', 'fcb_libro_title_placeholder', 10, 2 );

function fcb_libro_meta_box_callback( $post ) {
	wp_nonce_field( 'fcb_save_libro_meta', 'fcb_libro_meta_nonce' );

	$data      = fcb_book_data( $post );
	$groups    = fcb_book_groups();
	$current   = fcb_book_collection( $post->ID );
	$group     = $current ? $current->slug : '';
	$thumb_id  = (int) get_post_thumbnail_id( $post->ID );
	$cover_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'medium' ) : $data['cover_url'];
	$pdf_name  = $data['pdf'] ? rawurldecode( basename( (string) wp_parse_url( $data['pdf'], PHP_URL_PATH ) ) ) : '';
	$is_new    = 'auto-draft' === $post->post_status;
	?>
	<div class="fcb-book" data-fcb-book>
		<input type="hidden" id="fcb_libro_pdf" name="fcb_libro_pdf" value="<?php echo esc_url( $data['pdf'] ); ?>">
		<input type="hidden" id="fcb_libro_cover_id" name="fcb_libro_cover_id" value="<?php echo esc_attr( $thumb_id ); ?>">

		<div class="fcb-book__side">
			<div class="fcb-cover" data-fcb-cover data-state="<?php echo $cover_url ? 'ready' : 'empty'; ?>">
				<img src="<?php echo esc_url( (string) $cover_url ); ?>" alt="" <?php echo $cover_url ? '' : 'hidden'; ?>>
				<span class="fcb-cover__empty"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span><?php esc_html_e( 'La portada aparecerá aquí al subir el PDF', 'fcb' ); ?></span>
				<span class="fcb-cover__busy" aria-hidden="true"></span>
			</div>
			<p class="fcb-book__cover-actions">
				<button type="button" class="button-link" data-fcb-cover-media><?php esc_html_e( 'Elegir otra imagen', 'fcb' ); ?></button>
				<button type="button" class="button-link" data-fcb-cover-regen <?php echo $data['pdf'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Volver a generar desde el PDF', 'fcb' ); ?></button>
			</p>
		</div>

		<div class="fcb-book__main">
			<div class="fcb-drop" data-fcb-drop data-state="<?php echo $data['pdf'] ? 'done' : 'idle'; ?>">
				<input type="file" id="fcb-pdf-file" accept="application/pdf,.pdf" hidden>
				<div class="fcb-drop__idle">
					<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
					<strong><?php echo esc_html( $is_new ? __( 'Empieza subiendo el PDF del libro', 'fcb' ) : __( 'Subir el PDF del libro', 'fcb' ) ); ?></strong>
					<span><?php esc_html_e( 'Arrástralo aquí o', 'fcb' ); ?> <button type="button" class="button-link" data-fcb-pick><?php esc_html_e( 'elige el archivo', 'fcb' ); ?></button></span>
				</div>
				<div class="fcb-drop__busy">
					<strong data-fcb-drop-name></strong>
					<div class="fcb-progress"><div class="fcb-progress__bar" data-fcb-bar></div></div>
					<span data-fcb-drop-msg></span>
				</div>
				<div class="fcb-drop__done">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<span><strong data-fcb-file><?php echo esc_html( $pdf_name ); ?></strong><br><small><?php esc_html_e( 'PDF subido. Se puede leer online y descargar.', 'fcb' ); ?></small></span>
					<button type="button" class="button" data-fcb-pick><?php esc_html_e( 'Cambiar PDF', 'fcb' ); ?></button>
				</div>
			</div>

			<ul class="fcb-checks" data-fcb-checks aria-live="polite">
				<li data-check="pdf" class="<?php echo $data['pdf'] ? 'is-done' : ''; ?>"><?php esc_html_e( 'PDF subido', 'fcb' ); ?></li>
				<li data-check="cover" class="<?php echo $cover_url ? 'is-done' : ''; ?>"><span data-fcb-cover-text><?php echo $cover_url ? esc_html__( 'Portada lista', 'fcb' ) : esc_html__( 'Portada pendiente', 'fcb' ); ?></span></li>
			</ul>

			<div class="notice notice-warning inline fcb-dupe" data-fcb-dupe hidden><p></p></div>

			<div class="fcb-book__title" data-fcb-title-slot></div>

			<div class="fcb-book__row">
				<div class="fcb-field">
					<label for="fcb_libro_group"><?php esc_html_e( 'Tipo de publicación', 'fcb' ); ?></label>
					<select id="fcb_libro_group" name="fcb_libro_group">
						<?php foreach ( $groups as $slug => $name ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $group ? $group : 'otros-libros', $slug ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="fcb-field">
					<label for="fcb_libro_year"><?php esc_html_e( 'Año', 'fcb' ); ?></label>
					<input type="number" id="fcb_libro_year" name="fcb_libro_year" min="1900" max="2100" value="<?php echo ( $data['year'] && ! $is_new ) ? esc_attr( $data['year'] ) : ''; ?>" placeholder="<?php echo esc_attr( gmdate( 'Y' ) ); ?>">
				</div>
				<div class="fcb-field fcb-field--grow">
					<label for="fcb_libro_edition"><?php esc_html_e( 'Edición (opcional)', 'fcb' ); ?></label>
					<input type="text" id="fcb_libro_edition" name="fcb_libro_edition" value="<?php echo esc_attr( $data['edition'] ); ?>" placeholder="<?php esc_attr_e( 'Ej.: 2ª edición', 'fcb' ); ?>">
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'Cuando todo esté listo, pulsa «Publicar» (a la derecha).', 'fcb' ); ?></p>
		</div>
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
	if ( isset( $_POST['fcb_libro_edition'] ) ) {
		update_post_meta( $post_id, '_fcb_libro_edition', sanitize_text_field( wp_unslash( $_POST['fcb_libro_edition'] ) ) );
	}

	// Portada: el adjunto elegido (o generado) es la imagen destacada.
	if ( isset( $_POST['fcb_libro_cover_id'] ) ) {
		$cover = absint( $_POST['fcb_libro_cover_id'] );
		if ( $cover && 'attachment' === get_post_type( $cover ) ) {
			fcb_attach_book_cover( $post_id, $cover );
		}
	}

	// Grupo: el elegido, o el que sugiere el título.
	$groups = fcb_book_groups();
	$slug   = isset( $_POST['fcb_libro_group'] ) ? sanitize_key( wp_unslash( $_POST['fcb_libro_group'] ) ) : '';
	if ( ! isset( $groups[ $slug ] ) ) {
		$slug = fcb_infer_group_slug( get_the_title( $post_id ) );
	}
	$terms = fcb_ensure_book_groups();
	if ( isset( $terms[ $slug ] ) ) {
		wp_set_object_terms( $post_id, array( $terms[ $slug ] ), 'categoria-libro' );
	}

	// Año: se conserva el día y mes que ya tuviera el libro.
	$year = isset( $_POST['fcb_libro_year'] ) ? absint( $_POST['fcb_libro_year'] ) : 0;
	if ( $year >= 1900 && $year <= 2100 ) {
		$old  = (string) get_post_meta( $post_id, '_fcb_libro_date', true );
		$tail = preg_match( '/^\d{4}(-\d{2}-\d{2})$/', $old, $m ) ? $m[1] : '-01-01';
		fcb_set_book_date( $post_id, $year . $tail );
	} elseif ( '' === (string) get_post_meta( $post_id, '_fcb_libro_date', true ) ) {
		fcb_set_book_date( $post_id, gmdate( 'Y-m-d' ) );
	}

	// La biblioteca y la portada se ven en caché: que el cambio salga al momento.
	if ( 'publish' === get_post_status( $post_id ) && function_exists( 'fcb_purge_page_cache' ) ) {
		fcb_purge_page_cache();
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
		$new[ $key ] = 'taxonomy-categoria-libro' === $key ? __( 'Tipo', 'fcb' ) : $label;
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
 * - Listado del admin: por defecto, fecha real descendente.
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
		return;
	}

	if ( is_tax( 'categoria-libro' ) || is_post_type_archive( 'libro' ) ) {
		$query->set( 'orderby', array( 'date' => 'DESC', 'title' => 'ASC' ) );
		$query->set( 'posts_per_page', -1 );
	}
}
add_action( 'pre_get_posts', 'fcb_libro_pre_get_posts' );

/**
 * Estilos del listado y de la pantalla de edición de libros.
 */
function fcb_admin_libro_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || 'libro' !== $screen->post_type ) {
		return;
	}
	$dir = get_template_directory_uri();
	wp_enqueue_style( 'fcb-admin', $dir . '/assets/admin/fcb-admin.css', array(), fcb_asset_version( 'assets/admin/fcb-admin.css' ) );

	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		global $post;
		wp_enqueue_media( array( 'post' => $post ? $post->ID : 0 ) );
		wp_enqueue_script( 'fcb-book', $dir . '/assets/admin/fcb-book.js', array(), fcb_asset_version( 'assets/admin/fcb-book.js' ), true );
		wp_localize_script(
			'fcb-book',
			'fcbBook',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'fcb_admin' ),
				'bookId'    => $post ? (int) $post->ID : 0,
				'maxUpload' => (int) wp_max_upload_size(),
				'pdfjs'     => $dir . '/assets/vendor/pdfjs/pdf.min.js',
				'pdfWorker' => $dir . '/assets/vendor/pdfjs/pdf.worker.min.js',
				'trim'      => $post ? fcb_book_trim( $post->ID ) : '',
				'groups'    => array_keys( fcb_book_groups() ),
				'i18n'      => array(
					'notPdf'      => __( 'Ese archivo no es un PDF.', 'fcb' ),
					/* translators: 1: tamaño del archivo 2: tamaño máximo */
					'tooBig'      => __( 'El PDF pesa %1$s y este sitio admite hasta %2$s. Comprímelo y vuelve a intentarlo.', 'fcb' ),
					'uploading'   => __( 'Subiendo el PDF…', 'fcb' ),
					'processing'  => __( 'Guardando el PDF en la mediateca…', 'fcb' ),
					'covering'    => __( 'Generando la portada…', 'fcb' ),
					'coverReady'  => __( 'La portada ya está lista', 'fcb' ),
					'coverFail'   => __( 'No se pudo generar la portada. Elige una imagen a mano.', 'fcb' ),
					'coverPend'   => __( 'Portada pendiente', 'fcb' ),
					'uploaded'    => __( 'PDF subido', 'fcb' ),
					'fail'        => __( 'No se pudo subir el PDF. Inténtalo de nuevo.', 'fcb' ),
					'busy'        => __( 'Todavía se está preparando el libro. Espera unos segundos y pulsa de nuevo.', 'fcb' ),
					'leave'       => __( 'Se está subiendo el PDF. Si sales ahora se perderá.', 'fcb' ),
					'useCover'    => __( 'Usar como portada', 'fcb' ),
					'coverTitle'  => __( 'Portada del libro', 'fcb' ),
					'dupeOpen'    => __( 'Abrir ese libro', 'fcb' ),
					'dupeText'    => __( 'Ya existe un libro parecido:', 'fcb' ),
				),
			)
		);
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
