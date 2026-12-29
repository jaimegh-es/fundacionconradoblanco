<?php
/**
 * Acciones AJAX del panel de Biblioteca: subida del PDF de un libro, aviso de
 * duplicados, portada y páginas de Actividades.
 *
 * Todas comparten el nonce "fcb_admin" y responden con wp_send_json_success /
 * wp_send_json_error ({message, …}).
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comprueba nonce y permisos; corta con 403 si algo falla.
 */
function fcb_ajax_guard( $cap = 'edit_others_posts' ) {
	check_ajax_referer( 'fcb_admin', 'nonce' );
	if ( ! current_user_can( $cap ) ) {
		wp_send_json_error( array( 'message' => __( 'No tienes permisos para esta acción.', 'fcb' ) ), 403 );
	}
}

/**
 * Libro (en edición) sobre el que se actúa; corta si no es válido o no se puede editar.
 */
function fcb_ajax_book_id() {
	$book_id = isset( $_POST['book_id'] ) ? absint( $_POST['book_id'] ) : 0;
	if ( ! $book_id || 'libro' !== get_post_type( $book_id ) || ! current_user_can( 'edit_post', $book_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Libro no válido.', 'fcb' ) ) );
	}
	return $book_id;
}

foreach ( array(
	'fcb_book_upload_pdf' => 'edit_others_posts',
	'fcb_book_dupe_check' => 'edit_others_posts',
	'fcb_cover_upload'    => 'edit_others_posts',
	'fcb_create_actividad' => 'edit_pages',
) as $fcb_action => $fcb_cap ) {
	add_action( 'wp_ajax_' . $fcb_action, $fcb_action . '_handler' );
}
unset( $fcb_action, $fcb_cap );

/* -------------------------------------------------------------------------
 * Libro: subir el PDF
 * ---------------------------------------------------------------------- */

/**
 * Título legible a partir del nombre del archivo ("17-2026-corazon-de-carino-LIBROweb.pdf").
 */
function fcb_title_from_filename( $filename ) {
	$name = pathinfo( rawurldecode( $filename ), PATHINFO_FILENAME );
	$name = preg_replace( '/[-_.]+/', ' ', $name );
	$name = preg_replace( '/\b(libro|web|comprimido|compr|ok|final|imprenta|portadas?|baja|alta|v\d+)\b/i', '', $name );
	$name = trim( preg_replace( '/\s+/', ' ', $name ) );
	return $name ? ucfirst( mb_strtolower( $name, 'UTF-8' ) ) : '';
}

/**
 * Libro ya existente que parece el mismo (por título o por PDF).
 *
 * @return array|null {id, title, edit_url}
 */
function fcb_find_existing_book( $title, $pdf, $exclude ) {
	$tkey = $title ? fcb_book_title_key( $title ) : '';
	$pkey = $pdf ? fcb_pdf_key( $pdf ) : '';
	foreach ( fcb_live_book_ids() as $id ) {
		if ( (int) $id === (int) $exclude ) {
			continue;
		}
		if ( ( $tkey && fcb_book_title_key( get_the_title( $id ) ) === $tkey ) || ( $pkey && fcb_pdf_key( get_post_meta( $id, '_fcb_libro_pdf', true ) ) === $pkey ) ) {
			return array(
				'id'       => $id,
				'title'    => fcb_clean_text( get_the_title( $id ) ),
				'edit_url' => get_edit_post_link( $id, 'raw' ),
			);
		}
	}
	return null;
}

function fcb_book_upload_pdf_handler() {
	fcb_ajax_guard();
	$book_id = fcb_ajax_book_id();

	$file = isset( $_FILES['pdf'] ) ? $_FILES['pdf'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No se recibió el PDF (puede ser demasiado grande para este servidor).', 'fcb' ) ) );
	}
	if ( 'pdf' !== strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) || 0 !== strpos( (string) file_get_contents( $file['tmp_name'], false, null, 0, 5 ), '%PDF-' ) ) {
		wp_send_json_error( array( 'message' => __( 'El archivo no es un PDF válido.', 'fcb' ) ) );
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	// Sin miniaturas de la primera página del PDF: la portada se hace aparte.
	add_filter( 'fallback_intermediate_image_sizes', '__return_empty_array' );
	$attachment_id = media_handle_upload( 'pdf', $book_id );
	remove_filter( 'fallback_intermediate_image_sizes', '__return_empty_array' );
	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
	}

	$url = (string) wp_get_attachment_url( $attachment_id );
	update_post_meta( $book_id, '_fcb_libro_pdf', esc_url_raw( $url ) );
	delete_post_meta( $book_id, '_fcb_libro_trim_for' );
	$trim = fcb_book_trim( $book_id );

	$title = fcb_title_from_filename( basename( (string) $file['name'] ) );
	$year  = fcb_year_from_files( $book_id );

	wp_send_json_success(
		array(
			'url'       => $url,
			'name'      => basename( (string) $file['name'] ),
			'trim'      => $trim,
			'suggest'   => array(
				'title' => $title,
				'year'  => $year,
				'group' => fcb_infer_group_slug( $title ),
			),
			'duplicate' => fcb_find_existing_book( $title, $url, $book_id ),
		)
	);
}

function fcb_book_dupe_check_handler() {
	fcb_ajax_guard();
	$book_id = fcb_ajax_book_id();
	$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
	wp_send_json_success( array( 'duplicate' => '' === trim( $title ) ? null : fcb_find_existing_book( $title, '', $book_id ) ) );
}

/**
 * Recibe la portada renderizada en el navegador (JPEG) y la asigna.
 */
function fcb_cover_upload_handler() {
	fcb_ajax_guard();
	$book_id = fcb_ajax_book_id();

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

	$title                   = get_the_title( $book_id );
	$_FILES['cover']['name'] = ( sanitize_title( $title ) ? sanitize_title( $title ) : 'libro' ) . '-portada.jpg';
	$attachment_id           = media_handle_upload( 'cover', $book_id, array( 'post_title' => $title ? $title : __( 'Portada', 'fcb' ) ) );
	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
	}

	fcb_attach_book_cover( $book_id, $attachment_id );
	wp_send_json_success(
		array(
			'id'  => $attachment_id,
			'url' => wp_get_attachment_image_url( $attachment_id, 'medium' ),
		)
	);
}

/* -------------------------------------------------------------------------
 * Páginas de Actividades desde un PDF
 * ---------------------------------------------------------------------- */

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
