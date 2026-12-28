<?php
/**
 * Acciones AJAX del panel de Biblioteca.
 *
 * Todas comparten el nonce "fcb_admin" y responden {message, …}: JSON con
 * wp_send_json_success / wp_send_json_error.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comprueba nonce y permisos; corta con 403 si algo falla.
 */
function fcb_ajax_guard( $cap = 'manage_options' ) {
	check_ajax_referer( 'fcb_admin', 'nonce' );
	if ( ! current_user_can( $cap ) ) {
		wp_send_json_error( array( 'message' => __( 'No tienes permisos para esta acción.', 'fcb' ) ), 403 );
	}
}

/**
 * Registro compacto: acción => [callback, capacidad].
 */
function fcb_register_ajax_actions() {
	$actions = array(
		'fcb_import_books_json'   => 'manage_options',
		'fcb_cover_queue'         => 'manage_options',
		'fcb_cover_upload'        => 'manage_options',
		'fcb_cover_server'        => 'manage_options',
		'fcb_dupes_scan'          => 'manage_options',
		'fcb_dupes_trash'         => 'manage_options',
		'fcb_collections_plan'    => 'manage_options',
		'fcb_collections_apply'   => 'manage_options',
		'fcb_catalog_run'         => 'manage_options',
		'fcb_legacy_sync'         => 'manage_options',
		'fcb_pdf_text'            => 'edit_pages',
		'fcb_create_actividad'    => 'edit_pages',
		'fcb_update_theme'        => 'update_themes',
	);
	foreach ( array_keys( $actions ) as $action ) {
		add_action( 'wp_ajax_' . $action, $action . '_handler' );
	}
}
add_action( 'admin_init', 'fcb_register_ajax_actions' );

/* -------------------------------------------------------------------------
 * Importación desde JSON
 * ---------------------------------------------------------------------- */

/**
 * Crea o actualiza un libro a partir de una fila del JSON.
 *
 * @param array $row   Fila.
 * @param array $index Índice título normalizado/ebook → ID (por referencia).
 * @return array|WP_Error {id, created, warnings[]}
 */
function fcb_import_book_row( array $row, array &$index ) {
	$title = isset( $row['title'] ) ? sanitize_text_field( $row['title'] ) : '';
	if ( '' === $title ) {
		return new WP_Error( 'no_title', __( 'Falta el título.', 'fcb' ) );
	}

	$warnings = array();
	$pdf      = isset( $row['pdf'] ) ? esc_url_raw( $row['pdf'] ) : '';
	$ebook    = isset( $row['ebook'] ) ? esc_url_raw( $row['ebook'] ) : '';
	$norm     = fcb_normalize_title( $title );

	$post_id = 0;
	if ( isset( $index[ $norm ] ) ) {
		$post_id = $index[ $norm ];
	} elseif ( $pdf && isset( $index[ 'pdf:' . strtolower( $pdf ) ] ) ) {
		$post_id = $index[ 'pdf:' . strtolower( $pdf ) ];
	}

	$created = false;
	if ( $post_id ) {
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => $title,
			)
		);
	} else {
		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_type'   => 'libro',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$created = true;
	}

	$index[ $norm ] = $post_id;
	if ( $pdf ) {
		$index[ 'pdf:' . strtolower( $pdf ) ] = $post_id;
		update_post_meta( $post_id, '_fcb_libro_pdf', $pdf );
	}
	if ( $ebook ) {
		update_post_meta( $post_id, '_fcb_libro_ebook', $ebook );
	}

	// Fecha: "date" (Y-m-d) → año en edición → año en el título.
	$date = '';
	if ( ! empty( $row['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['date'] ) ) {
		$date = $row['date'];
	} else {
		$source = ( isset( $row['edition'] ) ? $row['edition'] : '' ) . ' ' . $title;
		if ( preg_match( '/\b(19\d{2}|20\d{2})\b/', $source, $m ) ) {
			$date = $m[1] . '-01-01';
		}
	}
	if ( $date ) {
		fcb_set_book_date( $post_id, $date );
	}

	$edition = isset( $row['edition'] ) ? sanitize_text_field( $row['edition'] ) : '';
	if ( '' !== $edition ) {
		update_post_meta( $post_id, '_fcb_libro_edition', $edition );
	}

	// Colección.
	$cat = isset( $row['cat'] ) ? sanitize_text_field( $row['cat'] ) : '';
	if ( '' !== $cat ) {
		$term = term_exists( $cat, 'categoria-libro' );
		if ( ! $term ) {
			$term = wp_insert_term( $cat, 'categoria-libro' );
		}
		if ( ! is_wp_error( $term ) ) {
			wp_set_object_terms( $post_id, array( (int) ( is_array( $term ) ? $term['term_id'] : $term ) ), 'categoria-libro' );
		}
	}

	// Portada: solo si no tiene. El PDF local se deja para el generador de portadas.
	if ( ! fcb_book_has_cover( $post_id ) && ! empty( $row['cover'] ) ) {
		$cover = esc_url_raw( $row['cover'] );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$image_id = media_sideload_image( $cover, $post_id, null, 'id' );
		if ( is_wp_error( $image_id ) ) {
			update_post_meta( $post_id, '_fcb_libro_cover_url', $cover );
			$warnings[] = sprintf( /* translators: %s: título */ __( '«%s»: no se pudo descargar la portada; se enlazó la URL original.', 'fcb' ), $title );
		} else {
			fcb_attach_book_cover( $post_id, $image_id );
		}
	}

	return array(
		'id'       => $post_id,
		'created'  => $created,
		'warnings' => $warnings,
	);
}

function fcb_import_books_json_handler() {
	fcb_ajax_guard();

	$json = isset( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '' === trim( $json ) ) {
		wp_send_json_error( array( 'message' => __( 'Pega primero el JSON.', 'fcb' ) ) );
	}

	$data = json_decode( $json, true );
	if ( JSON_ERROR_NONE !== json_last_error() ) {
		/* translators: %s: error de JSON */
		wp_send_json_error( array( 'message' => sprintf( __( 'JSON no válido: %s', 'fcb' ), json_last_error_msg() ) ) );
	}
	if ( isset( $data['books'] ) && is_array( $data['books'] ) ) {
		$data = $data['books'];
	}
	if ( ! is_array( $data ) || ( $data && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ) {
		wp_send_json_error( array( 'message' => __( 'El JSON debe ser una lista de libros: [ {…}, {…} ].', 'fcb' ) ) );
	}

	// Índice de libros existentes para actualizar en lugar de duplicar.
	$index = array();
	foreach ( fcb_books_by_title() as $norm => $ids ) {
		$index[ $norm ] = $ids[0];
		foreach ( $ids as $id ) {
			$pdf = strtolower( (string) get_post_meta( $id, '_fcb_libro_pdf', true ) );
			if ( $pdf ) {
				$index[ 'pdf:' . $pdf ] = $id;
			}
		}
	}

	$created  = 0;
	$updated  = 0;
	$warnings = array();
	foreach ( $data as $i => $row ) {
		if ( ! is_array( $row ) ) {
			/* translators: %d: número de fila */
			$warnings[] = sprintf( __( 'Fila %d: no es un objeto.', 'fcb' ), $i + 1 );
			continue;
		}
		$result = fcb_import_book_row( $row, $index );
		if ( is_wp_error( $result ) ) {
			/* translators: 1: número de fila 2: error */
			$warnings[] = sprintf( __( 'Fila %1$d: %2$s', 'fcb' ), $i + 1, $result->get_error_message() );
			continue;
		}
		$result['created'] ? $created++ : $updated++;
		$warnings = array_merge( $warnings, $result['warnings'] );
	}

	wp_send_json_success(
		array(
			/* translators: 1: creados 2: actualizados */
			'message'  => sprintf( __( 'Importación terminada: %1$d libros nuevos y %2$d actualizados.', 'fcb' ), $created, $updated ),
			'warnings' => $warnings,
		)
	);
}

/* -------------------------------------------------------------------------
 * Portadas
 * ---------------------------------------------------------------------- */

/**
 * Libros que necesitan portada y tienen PDF desde el que sacarla.
 */
function fcb_cover_queue_handler() {
	fcb_ajax_guard();

	$ids = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	$queue   = array();
	$no_pdf  = 0;
	$covered = 0;
	foreach ( $ids as $id ) {
		if ( fcb_book_has_cover( $id ) ) {
			$covered++;
			continue;
		}
		$pdf = (string) get_post_meta( $id, '_fcb_libro_pdf', true );
		if ( ! $pdf ) {
			$no_pdf++;
			continue;
		}
		$queue[] = array(
			'id'    => $id,
			'title' => fcb_clean_text( get_the_title( $id ) ),
			'pdf'   => $pdf,
		);
	}

	wp_send_json_success(
		array(
			'queue'   => $queue,
			'no_pdf'  => $no_pdf,
			'covered' => $covered,
		)
	);
}

/**
 * Recibe la portada renderizada en el navegador (JPEG) y la asigna.
 */
function fcb_cover_upload_handler() {
	fcb_ajax_guard();

	$book_id = isset( $_POST['book_id'] ) ? absint( $_POST['book_id'] ) : 0;
	if ( ! $book_id || 'libro' !== get_post_type( $book_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Libro no válido.', 'fcb' ) ) );
	}
	if ( empty( $_FILES['cover'] ) || ! empty( $_FILES['cover']['error'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No se recibió la imagen.', 'fcb' ) ) );
	}
	if ( $_FILES['cover']['size'] > 6 * MB_IN_BYTES ) {
		wp_send_json_error( array( 'message' => __( 'La imagen es demasiado grande.', 'fcb' ) ) );
	}

	$check = wp_check_filetype_and_ext( $_FILES['cover']['tmp_name'], 'portada.jpg', array( 'jpg|jpeg' => 'image/jpeg' ) );
	if ( 'image/jpeg' !== $check['type'] ) {
		wp_send_json_error( array( 'message' => __( 'La imagen no es un JPEG válido.', 'fcb' ) ) );
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$_FILES['cover']['name'] = sanitize_title( get_the_title( $book_id ) ) . '-portada.jpg';
	$attachment_id           = media_handle_upload( 'cover', $book_id, array( 'post_title' => get_the_title( $book_id ) ) );
	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
	}

	fcb_attach_book_cover( $book_id, $attachment_id );
	wp_send_json_success( array( 'message' => __( 'Portada creada.', 'fcb' ) ) );
}

/**
 * Respaldo: genera la portada en el servidor (Imagick / Ghostscript).
 */
function fcb_cover_server_handler() {
	fcb_ajax_guard();

	$book_id = isset( $_POST['book_id'] ) ? absint( $_POST['book_id'] ) : 0;
	if ( ! $book_id || 'libro' !== get_post_type( $book_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Libro no válido.', 'fcb' ) ) );
	}

	$path = fcb_pdf_local_path( (string) get_post_meta( $book_id, '_fcb_libro_pdf', true ) );
	if ( ! $path ) {
		wp_send_json_error( array( 'message' => __( 'El PDF no está en este servidor.', 'fcb' ) ) );
	}

	$result = fcb_generate_cover_from_pdf( $path, $book_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	fcb_attach_book_cover( $book_id, $result );
	wp_send_json_success( array( 'message' => __( 'Portada creada en el servidor.', 'fcb' ) ) );
}

/* -------------------------------------------------------------------------
 * Duplicados, colecciones y catálogo
 * ---------------------------------------------------------------------- */

function fcb_dupes_scan_handler() {
	fcb_ajax_guard();
	wp_send_json_success( array( 'items' => fcb_find_duplicates() ) );
}

function fcb_dupes_trash_handler() {
	fcb_ajax_guard();

	$ids = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( empty( $ids ) ) {
		wp_send_json_error( array( 'message' => __( 'No hay libros seleccionados.', 'fcb' ) ) );
	}

	// Solo se aceptan los que el análisis actual marca como duplicados.
	$valid   = wp_list_pluck( fcb_find_duplicates(), 'id' );
	$trashed = 0;
	foreach ( $ids as $id ) {
		if ( in_array( $id, $valid, true ) && 'libro' === get_post_type( $id ) && wp_trash_post( $id ) ) {
			$trashed++;
		}
	}

	wp_send_json_success(
		array(
			/* translators: %d: número de libros */
			'message' => sprintf( _n( '%d libro enviado a la papelera (se puede restaurar).', '%d libros enviados a la papelera (se pueden restaurar).', $trashed, 'fcb' ), $trashed ),
		)
	);
}

function fcb_collections_plan_handler() {
	fcb_ajax_guard();
	wp_send_json_success( array( 'items' => fcb_collections_plan() ) );
}

function fcb_collections_apply_handler() {
	fcb_ajax_guard();
	$done = fcb_collections_apply( fcb_collections_plan() );
	wp_send_json_success(
		array(
			/* translators: %d: número de libros */
			'message' => sprintf( _n( '%d libro organizado en su colección.', '%d libros organizados en su colección.', $done, 'fcb' ), $done ),
		)
	);
}

function fcb_catalog_run_handler() {
	fcb_ajax_guard();
	$apply  = ! empty( $_POST['apply'] );
	$report = fcb_catalog_apply( $apply );

	if ( $apply ) {
		$message = sprintf(
			/* translators: 1: fechas corregidas 2: libros creados 3: PDF enlazados */
			__( 'Catálogo aplicado: %1$d fechas corregidas, %2$d libros añadidos, %3$d PDF enlazados.', 'fcb' ),
			$report['dates'],
			$report['created'],
			$report['pdfs']
		);
	} else {
		$message = sprintf(
			/* translators: 1: fechas a corregir 2: libros a añadir 3: PDF a enlazar */
			__( 'Se corregirían %1$d fechas, se añadirían %2$d libros y se enlazarían %3$d PDF.', 'fcb' ),
			$report['dates'],
			$report['created'],
			$report['pdfs']
		);
	}

	wp_send_json_success(
		array(
			'message' => $message,
			'report'  => $report,
			'pending' => $report['dates'] + $report['created'] + $report['pdfs'],
		)
	);
}

/* -------------------------------------------------------------------------
 * Libros del plugin antiguo 3D FlipBook
 * ---------------------------------------------------------------------- */

function fcb_legacy_sync_handler() {
	fcb_ajax_guard();

	$flipbooks = get_posts(
		array(
			'post_type'      => '3d-flip-book',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
		)
	);
	if ( empty( $flipbooks ) ) {
		wp_send_json_error( array( 'message' => __( 'No hay libros del plugin 3D FlipBook en la base de datos.', 'fcb' ) ) );
	}

	$map      = fcb_books_by_title();
	$imported = 0;
	$existing = 0;
	$warnings = array();

	foreach ( $flipbooks as $fb ) {
		$norm = fcb_normalize_title( $fb->post_title );
		if ( isset( $map[ $norm ] ) ) {
			// Si el libro ya existe pero no tiene PDF, se completa desde el flipbook.
			$existing++;
			$book_id = $map[ $norm ][0];
			if ( ! get_post_meta( $book_id, '_fcb_libro_pdf', true ) ) {
				$pdf = fcb_legacy_flipbook_pdf( $fb->ID );
				if ( $pdf ) {
					update_post_meta( $book_id, '_fcb_libro_pdf', esc_url_raw( $pdf ) );
				}
			}
			continue;
		}

		$book_id = wp_insert_post(
			array(
				'post_title'  => $fb->post_title,
				'post_status' => 'publish',
				'post_type'   => 'libro',
				'post_date'   => $fb->post_date,
			),
			true
		);
		if ( is_wp_error( $book_id ) ) {
			$warnings[] = $book_id->get_error_message();
			continue;
		}

		$pdf = fcb_legacy_flipbook_pdf( $fb->ID );
		if ( $pdf ) {
			update_post_meta( $book_id, '_fcb_libro_pdf', esc_url_raw( $pdf ) );
		}
		update_post_meta( $book_id, '_fcb_libro_ebook', esc_url_raw( get_permalink( $fb->ID ) ) );

		$year = preg_match( '/\b(19\d{2}|20\d{2})\b/', $fb->post_title . ' ' . $pdf, $m ) ? $m[1] . '-01-01' : substr( $fb->post_date, 0, 10 );
		fcb_set_book_date( $book_id, $year );

		$thumb = get_post_thumbnail_id( $fb->ID );
		if ( $thumb ) {
			fcb_attach_book_cover( $book_id, $thumb );
		}

		$terms = wp_get_object_terms( $fb->ID, '3d-flip-book-category' );
		if ( ! is_wp_error( $terms ) && $terms ) {
			$ids = array();
			foreach ( $terms as $t ) {
				$target = term_exists( $t->name, 'categoria-libro' );
				if ( ! $target ) {
					$target = wp_insert_term( $t->name, 'categoria-libro', array( 'slug' => $t->slug ) );
				}
				if ( ! is_wp_error( $target ) ) {
					$ids[] = (int) ( is_array( $target ) ? $target['term_id'] : $target );
				}
			}
			if ( $ids ) {
				wp_set_object_terms( $book_id, $ids, 'categoria-libro' );
			}
		}

		$map[ $norm ] = array( $book_id );
		$imported++;
	}

	wp_send_json_success(
		array(
			/* translators: 1: importados 2: ya existían */
			'message'  => sprintf( __( '%1$d libros importados; %2$d ya estaban en la biblioteca.', 'fcb' ), $imported, $existing ),
			'warnings' => $warnings,
		)
	);
}

/**
 * URL del PDF de un 3D FlipBook (datos serializados del plugin).
 */
function fcb_legacy_flipbook_pdf( $flipbook_id ) {
	$data = get_post_meta( $flipbook_id, '3dfb_data', true );
	if ( is_string( $data ) ) {
		$data = maybe_unserialize( $data );
	}
	if ( is_array( $data ) ) {
		if ( ! empty( $data['guid'] ) ) {
			return $data['guid'];
		}
		if ( ! empty( $data['post_ID'] ) ) {
			$url = wp_get_attachment_url( (int) $data['post_ID'] );
			return $url ? $url : '';
		}
	}
	return '';
}

/* -------------------------------------------------------------------------
 * Páginas de Actividades desde un PDF
 * ---------------------------------------------------------------------- */

function fcb_pdf_text_handler() {
	fcb_ajax_guard( 'edit_pages' );

	if ( empty( $_FILES['pdf_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['pdf_file']['tmp_name'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No se recibió ningún PDF.', 'fcb' ) ) );
	}

	$tmp  = $_FILES['pdf_file']['tmp_name'];
	$name = sanitize_file_name( $_FILES['pdf_file']['name'] );
	if ( 'pdf' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) || 0 !== strpos( (string) file_get_contents( $tmp, false, null, 0, 5 ), '%PDF-' ) ) {
		wp_send_json_error( array( 'message' => __( 'El archivo no es un PDF válido.', 'fcb' ) ) );
	}

	$text = '';
	if ( fcb_is_exec_enabled() ) {
		exec( 'pdftotext -layout ' . escapeshellarg( $tmp ) . ' - 2>/dev/null', $lines, $rc ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( 0 === $rc && $lines ) {
			$text = implode( "\n", $lines );
		}
	}

	// Respaldo muy básico (PDF con texto sin comprimir).
	if ( '' === trim( $text ) ) {
		$raw = (string) file_get_contents( $tmp );
		if ( preg_match_all( '/BT[\r\n\s]+(.*?)[\r\n\s]+ET/s', $raw, $blocks ) ) {
			$parts = array();
			foreach ( $blocks[1] as $block ) {
				if ( preg_match_all( '/\((.*?)\)\s*T[jJ]/s', $block, $t ) ) {
					$parts[] = implode( ' ', $t[1] );
				}
			}
			$text = implode( "\n\n", $parts );
		}
	}

	$text = trim( str_replace( array( "\0", "\r", "\f" ), array( '', '', "\n\n" ), $text ) );
	if ( '' === $text ) {
		wp_send_json_error( array( 'message' => __( 'No se pudo extraer texto: el PDF puede ser una imagen escaneada o este servidor no tiene pdftotext.', 'fcb' ) ) );
	}

	wp_send_json_success( array( 'text' => $text ) );
}

/**
 * Convierte texto plano en bloques de Gutenberg (párrafos y títulos cortos),
 * para que Luisa pueda editarlo cómodamente después.
 */
function fcb_text_to_blocks( $text ) {
	$blocks = array();
	foreach ( preg_split( '/\n{2,}/', trim( $text ) ) as $chunk ) {
		$chunk = trim( preg_replace( '/\s*\n\s*/', ' ', $chunk ) );
		if ( '' === $chunk ) {
			continue;
		}
		$safe = esc_html( $chunk );
		$is_heading = mb_strlen( $chunk ) <= 70 && ! preg_match( '/[.,;:]$/u', $chunk );
		if ( $is_heading ) {
			$blocks[] = "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">{$safe}</h3>\n<!-- /wp:heading -->";
		} else {
			$blocks[] = "<!-- wp:paragraph -->\n<p>{$safe}</p>\n<!-- /wp:paragraph -->";
		}
	}
	return implode( "\n\n", $blocks );
}

function fcb_create_actividad_handler() {
	fcb_ajax_guard( 'edit_pages' );

	$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
	$text   = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
	$parent = isset( $_POST['parent'] ) ? absint( $_POST['parent'] ) : 0;

	if ( '' === $title || '' === trim( $text ) ) {
		wp_send_json_error( array( 'message' => __( 'Hacen falta un título y el texto de la página.', 'fcb' ) ) );
	}

	$page_id = wp_insert_post(
		array(
			'post_title'   => $title,
			'post_content' => fcb_text_to_blocks( $text ),
			'post_status'  => 'draft',
			'post_type'    => 'page',
			'post_parent'  => $parent,
		),
		true
	);
	if ( is_wp_error( $page_id ) ) {
		wp_send_json_error( array( 'message' => $page_id->get_error_message() ) );
	}

	$menu_note = '';
	if ( ! empty( $_POST['add_to_menu'] ) ) {
		$menu_note = fcb_add_page_to_activities_menu( $page_id, $title );
	}

	wp_send_json_success(
		array(
			'message'   => __( 'Página creada como borrador. Revísala y publícala cuando quieras.', 'fcb' ),
			'edit_url'  => admin_url( 'post.php?post=' . $page_id . '&action=edit' ),
			'view_url'  => get_preview_post_link( $page_id ),
			'menu_note' => $menu_note,
		)
	);
}

/**
 * Cuelga la página del elemento "Actividades" del menú principal.
 */
function fcb_add_page_to_activities_menu( $page_id, $title ) {
	$locations = get_nav_menu_locations();
	$menu_id   = isset( $locations['primary'] ) ? (int) $locations['primary'] : 0;
	if ( ! $menu_id ) {
		return __( 'No se añadió al menú: no hay ningún menú asignado a «Menú principal».', 'fcb' );
	}

	$parent = 0;
	foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
		if ( 'actividades' === strtolower( trim( $item->title ) ) && 0 === (int) $item->menu_item_parent ) {
			$parent = $item->ID;
			break;
		}
	}

	$item_id = wp_update_nav_menu_item(
		$menu_id,
		0,
		array(
			'menu-item-title'     => $title,
			'menu-item-object-id' => $page_id,
			'menu-item-object'    => 'page',
			'menu-item-type'      => 'post_type',
			'menu-item-status'    => 'publish',
			'menu-item-parent-id' => $parent,
		)
	);

	if ( is_wp_error( $item_id ) ) {
		return $item_id->get_error_message();
	}
	return $parent ? __( 'Añadida al desplegable «Actividades» del menú (se verá cuando la publiques).', 'fcb' ) : __( 'Añadida al menú (no se encontró «Actividades», quedó en el primer nivel).', 'fcb' );
}

/* -------------------------------------------------------------------------
 * Actualización del tema desde GitHub
 * ---------------------------------------------------------------------- */

function fcb_update_theme_handler() {
	fcb_ajax_guard( 'update_themes' );

	$result = fcb_execute_silent_update();
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( array( 'message' => __( 'Tema actualizado. Recargando…', 'fcb' ) ) );
}
