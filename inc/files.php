<?php
/**
 * Servidor de archivos /files/ (con soporte Range para los visores de PDF),
 * ruta del visor de PDF heredado y limpieza de reglas antiguas del .htaccess.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registro de reglas de reescritura para el visor virtual de PDF.
 */
function fcb_pdf_viewer_rewrite_rule() {
	add_rewrite_rule( '^visor-pdf/?$', 'index.php?fcb_pdf_viewer=1', 'top' );
}
add_action( 'init', 'fcb_pdf_viewer_rewrite_rule' );

function fcb_pdf_viewer_query_vars( $vars ) {
	$vars[] = 'fcb_pdf_viewer';
	return $vars;
}
add_filter( 'query_vars', 'fcb_pdf_viewer_query_vars' );

/**
 * Regla de reescritura de respaldo para /files/ (solo alcanza WP si el
 * .htaccess lo permite; el hosting lo regenera, así que no es fiable). Las URLs
 * públicas usan wp-content/uploads, que sí se sirven de forma estática.
 */
function fcb_files_rewrite_rule() {
	add_rewrite_rule( '^files/(.+)$', 'index.php?fcb_file=$1', 'top' );
}
add_action( 'init', 'fcb_files_rewrite_rule' );

function fcb_files_query_vars( $vars ) {
	$vars[] = 'fcb_file';
	return $vars;
}
add_filter( 'query_vars', 'fcb_files_query_vars' );

/**
 * Sirve los archivos de /files/ desde wp-content/uploads con soporte Range
 * (imprescindible para que los visores de PDF funcionen correctamente).
 */
function fcb_serve_files() {
	$file_rel = get_query_var( 'fcb_file' );

	if ( '' === $file_rel ) {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );
		if ( preg_match( '#^/files/(.+)$#', $path, $m ) ) {
			$file_rel = $m[1];
		} else {
			return;
		}
	}

	$file_rel = ltrim( str_replace( '\\', '/', (string) $file_rel ), '/' );
	$file_rel = preg_replace( '#/+#', '/', $file_rel );
	$file_rel = rtrim( $file_rel, '/' ); // Eliminar barra final si la URL llega con trailing slash.

	if ( '' === $file_rel || false !== strpos( $file_rel, '..' ) || false !== strpos( $file_rel, "\0" ) ) {
		status_header( 404 );
		exit;
	}

	$uploads      = wp_upload_dir();
	$basedir_real = realpath( $uploads['basedir'] );
	$file         = realpath( $uploads['basedir'] . '/' . $file_rel );

	if ( false === $basedir_real || false === $file || 0 !== strpos( $file, $basedir_real . DIRECTORY_SEPARATOR ) || ! is_file( $file ) ) {
		status_header( 404 );
		exit;
	}

	$mime  = wp_check_filetype( $file );
	$size  = (int) filesize( $file );
	$range = isset( $_SERVER['HTTP_RANGE'] ) ? (string) $_SERVER['HTTP_RANGE'] : '';

	status_header( 200 );
	header( 'Content-Type: ' . ( ! empty( $mime['type'] ) ? $mime['type'] : 'application/octet-stream' ) );
	header( 'Content-Disposition: inline; filename="' . basename( $file ) . '"' );
	header( 'Content-Length: ' . $size );
	header( 'Cache-Control: public, max-age=31536000, immutable' );
	header( 'Accept-Ranges: bytes' );

	if ( '' !== $range && preg_match( '/bytes=(\d+)-(\d*)/', $range, $m ) ) {
		$start = (int) $m[1];
		$end   = ( '' !== $m[2] ) ? (int) $m[2] : $size - 1;
		if ( $start > $end || $start >= $size || $end >= $size ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}
		status_header( 206 );
		header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		$fp = @fopen( $file, 'rb' );
		if ( $fp ) {
			fseek( $fp, $start );
			$remaining = $end - $start + 1;
			while ( $remaining > 0 && ! feof( $fp ) ) {
				$chunk = min( 8192, $remaining );
				echo fread( $fp, $chunk );
				$remaining -= $chunk;
				flush();
			}
			fclose( $fp );
		}
		exit;
	}

	$fp = @fopen( $file, 'rb' );
	if ( $fp ) {
		while ( ! feof( $fp ) ) {
			echo fread( $fp, 8192 );
			flush();
		}
		fclose( $fp );
	}
	exit;
}
// Prioridad 1: sirve antes de redirect_canonical (prio 10), que en producción
// añadía la barra final (301) a /files/ y rompía el servido.
add_action( 'template_redirect', 'fcb_serve_files', 1 );

/**
 * Limpia el bloque "FCB files" que versiones anteriores escribieron en el
 * .htaccess raíz: el redirect de servidor ya no se usa.
 */
function fcb_cleanup_files_htaccess() {
	$htaccess_file = trailingslashit( ABSPATH ) . '.htaccess';
	if ( ! file_exists( $htaccess_file ) || ! is_writable( $htaccess_file ) ) {
		return;
	}

	$contents = (string) file_get_contents( $htaccess_file );
	if ( false === strpos( $contents, '# BEGIN FCB files' ) ) {
		return;
	}

	$pattern = '/# BEGIN FCB files\s*.*?# END FCB files\s*\n?/s';
	$contents = preg_replace( $pattern, '', $contents );
	file_put_contents( $htaccess_file, $contents ); // phpcs:ignore
}
add_action( 'after_switch_theme', 'fcb_cleanup_files_htaccess' );

function fcb_pdf_viewer_template_redirect() {
	if ( get_query_var( 'fcb_pdf_viewer' ) ) {
		include get_template_directory() . '/template-pdf-viewer.php';
		exit;
	}
}
add_action( 'template_redirect', 'fcb_pdf_viewer_template_redirect' );

/**
 * Forzar la recarga de reglas de reescritura en activación del tema.
 */
function fcb_flush_rewrite_rules_on_switch() {
	flush_rewrite_rules();
}
add_action( 'after_switch_theme', 'fcb_flush_rewrite_rules_on_switch' );
