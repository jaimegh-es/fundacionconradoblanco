<?php
/**
 * Portadas y PDF de los libros: ruta local del PDF, portada asignada y recorte
 * de las guías de impresión (TrimBox).
 *
 * La portada se genera en el navegador de quien sube el libro, con pdf.js
 * (assets/admin/fcb-book.js); aquí solo se guarda.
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

/**
 * Caja de recorte (TrimBox) del PDF: el tamaño real de la página, sin el
 * sangrado ni las marcas de corte que traen los PDF preparados para imprenta.
 * pdf.js no la aplica por sí solo, así que se lee del archivo.
 *
 * @param string $path Ruta física del PDF.
 * @return float[]|null [x0, y0, x1, y1] en puntos, o null si no tiene.
 */
function fcb_pdf_trimbox( $path ) {
	if ( ! $path || ! is_readable( $path ) ) {
		return null;
	}
	$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		return null;
	}

	$carry = '';
	$read  = 0;
	$limit = 120 * MB_IN_BYTES;
	$found = null;
	while ( ! feof( $fh ) && $read < $limit ) {
		$chunk = fread( $fh, MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $chunk || '' === $chunk ) {
			break;
		}
		$read += strlen( $chunk );
		$buf   = $carry . $chunk;
		if ( preg_match( '#/TrimBox\s*\[\s*(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s*\]#', $buf, $m ) ) {
			$found = array( (float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4] );
			break;
		}
		$carry = substr( $buf, -120 );
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	return ( $found && $found[2] > $found[0] && $found[3] > $found[1] ) ? $found : null;
}

/**
 * TrimBox del PDF de un libro, calculado una sola vez y guardado.
 *
 * @param int $book_id Libro.
 * @return string "x0 y0 x1 y1" o '' si no hay que recortar.
 */
function fcb_book_trim( $book_id ) {
	$pdf = (string) get_post_meta( $book_id, '_fcb_libro_pdf', true );
	if ( '' === $pdf ) {
		return '';
	}
	$sig = md5( $pdf );
	if ( get_post_meta( $book_id, '_fcb_libro_trim_for', true ) !== $sig ) {
		$box = fcb_pdf_trimbox( fcb_pdf_local_path( $pdf ) );
		update_post_meta( $book_id, '_fcb_libro_trim', $box ? implode( ' ', $box ) : '' );
		update_post_meta( $book_id, '_fcb_libro_trim_for', $sig );
	}
	return (string) get_post_meta( $book_id, '_fcb_libro_trim', true );
}
