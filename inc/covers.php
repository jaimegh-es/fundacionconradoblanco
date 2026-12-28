<?php
/**
 * Portadas de libros: ruta local del PDF y generación en el servidor
 * (Imagick / Ghostscript / pdftoppm). La vía principal es la del navegador
 * (assets/admin/fcb-admin.js con pdf.js); esta es el respaldo.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ruta física de un PDF alojado en la mediateca, o '' si es externo.
 */
function fcb_pdf_local_path( $url ) {
	if ( ! $url ) {
		return '';
	}

	$uploads = wp_get_upload_dir();
	$base    = trailingslashit( $uploads['baseurl'] );

	// Tolerar http/https y www distintos entre lo guardado y la config actual.
	$norm_url  = preg_replace( '#^https?://(www\.)?#i', '', $url );
	$norm_base = preg_replace( '#^https?://(www\.)?#i', '', $base );

	if ( 0 === strpos( $norm_url, $norm_base ) ) {
		$relative = rawurldecode( substr( $norm_url, strlen( $norm_base ) ) );
		$path     = $uploads['basedir'] . '/' . ltrim( $relative, '/' );
		$real     = realpath( $path );
		$root     = realpath( $uploads['basedir'] );
		if ( $real && $root && 0 === strpos( $real, $root . DIRECTORY_SEPARATOR ) && is_file( $real ) ) {
			return $real;
		}
	}

	$attachment_id = attachment_url_to_postid( $url );
	if ( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( $file && is_file( $file ) ) {
			return $file;
		}
	}

	return '';
}

/**
 * ¿Está disponible exec()?
 */
function fcb_is_exec_enabled() {
	if ( ! function_exists( 'exec' ) ) {
		return false;
	}
	$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
	return ! in_array( 'exec', $disabled, true );
}

/**
 * Capacidades del servidor para generar portadas (se muestra en el panel).
 */
function fcb_server_cover_capabilities() {
	return array(
		'imagick'   => class_exists( 'Imagick' ),
		'exec'      => fcb_is_exec_enabled(),
		'pdftotext' => fcb_is_exec_enabled() && '' !== trim( (string) @shell_exec( 'command -v pdftotext 2>/dev/null' ) ), // phpcs:ignore WordPress.PHP.NoSilencedErrors
	);
}

/**
 * Genera la portada de un libro con la primera página de su PDF (servidor).
 *
 * @param string $pdf_path Ruta física al PDF.
 * @param int    $post_id  Libro.
 * @return int|WP_Error ID del adjunto.
 */
function fcb_generate_cover_from_pdf( $pdf_path, $post_id ) {
	if ( ! $pdf_path || ! file_exists( $pdf_path ) ) {
		return new WP_Error( 'file_not_found', __( 'El PDF no existe en el disco.', 'fcb' ) );
	}

	$name      = sanitize_file_name( pathinfo( $pdf_path, PATHINFO_FILENAME ) ) . '-portada';
	$temp_base = trailingslashit( get_temp_dir() ) . $name;
	$temp_jpg  = $temp_base . '.jpg';
	$created   = false;

	if ( class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick();
			$im->setResolution( 150, 150 );
			$im->readImage( $pdf_path . '[0]' );
			$im->setImageBackgroundColor( 'white' );
			$im   = $im->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
			$im->setImageFormat( 'jpeg' );
			$im->setImageCompressionQuality( 85 );
			$im->thumbnailImage( 900, 0 );
			$im->writeImage( $temp_jpg );
			$im->clear();
			$created = file_exists( $temp_jpg );
		} catch ( Exception $e ) {
			$created = false; // políticas de ImageMagick restrictivas: probar con exec.
		}
	}

	if ( ! $created && fcb_is_exec_enabled() ) {
		$in  = escapeshellarg( $pdf_path );
		$out = escapeshellarg( $temp_jpg );
		exec( "gs -dNOPAUSE -dBATCH -dQUIET -sDEVICE=jpeg -dJPEGQ=85 -dFirstPage=1 -dLastPage=1 -sOutputFile={$out} -r120 {$in} 2>&1", $o1, $rc ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$created = ( 0 === $rc && file_exists( $temp_jpg ) );

		if ( ! $created ) {
			exec( "pdftoppm -jpeg -f 1 -l 1 -r 120 -singlefile {$in} " . escapeshellarg( $temp_base ) . ' 2>&1', $o2, $rc2 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$created = ( 0 === $rc2 && file_exists( $temp_jpg ) );
		}
	}

	if ( ! $created ) {
		return new WP_Error( 'no_extraction_method', __( 'El servidor no puede extraer la portada (sin Imagick ni exec).', 'fcb' ) );
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$attachment_id = media_handle_sideload(
		array(
			'name'     => $name . '.jpg',
			'tmp_name' => $temp_jpg,
		),
		$post_id,
		get_the_title( $post_id )
	);

	if ( is_wp_error( $attachment_id ) && file_exists( $temp_jpg ) ) {
		wp_delete_file( $temp_jpg );
	}

	return $attachment_id;
}

/**
 * Asigna un adjunto como portada del libro (imagen destacada + URL de respaldo).
 */
function fcb_attach_book_cover( $book_id, $attachment_id ) {
	set_post_thumbnail( $book_id, $attachment_id );
	$url = wp_get_attachment_url( $attachment_id );
	if ( $url ) {
		update_post_meta( $book_id, '_fcb_libro_cover_url', esc_url_raw( $url ) );
	}
}

/**
 * ¿Tiene el libro alguna portada utilizable?
 */
function fcb_book_has_cover( $book_id ) {
	return has_post_thumbnail( $book_id ) || '' !== (string) get_post_meta( $book_id, '_fcb_libro_cover_url', true );
}
