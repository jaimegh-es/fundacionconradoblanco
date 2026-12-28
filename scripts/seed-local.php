<?php
/**
 * Datos de prueba para el WordPress local (NO se usa en producción).
 * Lee /tmp/seed (premios.json, news.json, books.json, img/, pdfs/) y crea
 * premios, noticias y libros. Se ejecuta con start-wp-local.sh / seed-local.sh.
 */
require_once '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$dir = '/tmp/seed';

function seed_thumb( $post_id, $rel ) {
	global $dir;
	$src = $dir . '/' . $rel;
	if ( ! $rel || ! is_file( $src ) ) { return; }
	$tmp = wp_tempnam( basename( $src ) );
	copy( $src, $tmp );
	$id = media_handle_sideload( array( 'name' => basename( $src ), 'tmp_name' => $tmp ), $post_id );
	if ( ! is_wp_error( $id ) ) { set_post_thumbnail( $post_id, $id ); }
}

function seed_post( $p, $cats ) {
	$exists = get_page_by_path( $p['slug'], OBJECT, 'post' );
	if ( $exists ) { return $exists->ID; }
	$id = wp_insert_post( array(
		'post_type'    => 'post', 'post_status' => 'publish',
		'post_title'   => html_entity_decode( $p['title']['rendered'], ENT_QUOTES, 'UTF-8' ),
		'post_name'    => $p['slug'],
		'post_content' => $p['content']['rendered'],
		'post_date'    => str_replace( 'T', ' ', $p['date'] ),
		'post_category' => $cats,
	) );
	seed_thumb( $id, $p['img'] ?? '' );
	return $id;
}

// Categoría de convocatorias (la usa el tema para detectar los premios).
$conv = wp_insert_term( 'Convocatorias', 'category', array( 'slug' => 'convocatoria-premio-poesia' ) );
$conv_id = is_wp_error( $conv ) ? get_category_by_slug( 'convocatoria-premio-poesia' )->term_id : $conv['term_id'];

foreach ( json_decode( file_get_contents( "$dir/premios.json" ), true ) as $p ) { seed_post( $p, array( $conv_id ) ); }
foreach ( json_decode( file_get_contents( "$dir/news.json" ), true ) as $p ) { seed_post( $p, array( 1 ) ); }

// Libros: algunos con PDF real, otros sin PDF, y un duplicado a propósito para probar la herramienta.
$up = wp_get_upload_dir();
wp_mkdir_p( $up['basedir'] . '/seed' );
$n = 0;
foreach ( json_decode( file_get_contents( "$dir/books.json" ), true ) as $b ) {
	$pdf_url = '';
	if ( ! empty( $b['file'] ) && is_file( "$dir/pdfs/" . $b['file'] ) ) {
		copy( "$dir/pdfs/" . $b['file'], $up['basedir'] . '/seed/' . $b['file'] );
		$pdf_url = $up['baseurl'] . '/seed/' . $b['file'];
	}
	$id = wp_insert_post( array( 'post_type' => 'libro', 'post_status' => 'publish', 'post_title' => $b['title'], 'post_date' => $b['date'] ) );
	if ( $pdf_url ) { update_post_meta( $id, '_fcb_libro_pdf', $pdf_url ); }
	update_post_meta( $id, '_fcb_libro_edition', $b['edition'] );
	if ( ! empty( $b['ebook'] ) ) { update_post_meta( $id, '_fcb_libro_ebook', $b['ebook'] ); }
	$n++;
}
echo "Sembrado: $n libros\n";
flush_rewrite_rules();
