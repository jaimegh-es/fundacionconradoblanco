<?php
/**
 * Orden automático de la biblioteca: fechas del catálogo oficial, grupos
 * (Revistas Charín, Antologías Charín, Libros de Conrado, Otros libros) y
 * limpieza de duplicados. Cada paso se ejecuta una sola vez por versión, sin
 * que nadie tenga que pulsar nada; lo que se edite a mano después se respeta.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filas del catálogo oficial, fusionadas por título normalizado.
 * Si un título aparece en varias ediciones, manda la fecha más antigua
 * (primera edición) y se conservan los enlaces que existan.
 *
 * @return array[] clave = título normalizado.
 */
function fcb_catalog_rows() {
	$raw  = include get_template_directory() . '/inc/data/publicaciones.php';
	$rows = array();

	foreach ( $raw as $row ) {
		$key = fcb_normalize_title( $row['title'] );
		if ( '' === $key ) {
			continue;
		}
		$date = substr( $row['date'], 0, 10 );

		if ( ! isset( $rows[ $key ] ) ) {
			$rows[ $key ] = array(
				'title'   => fcb_clean_text( $row['title'] ),
				'edition' => fcb_clean_text( $row['edition'] ),
				'date'    => $date,
				'pdf'     => $row['pdf'],
			);
			continue;
		}

		if ( $date < $rows[ $key ]['date'] ) {
			$rows[ $key ]['date']    = $date;
			$rows[ $key ]['edition'] = fcb_clean_text( $row['edition'] );
		}
		if ( '' === $rows[ $key ]['pdf'] && '' !== $row['pdf'] ) {
			$rows[ $key ]['pdf'] = $row['pdf'];
		}
	}

	return $rows;
}


/* -------------------------------------------------------------------------
 * Identidad de un libro (para detectar duplicados)
 * ---------------------------------------------------------------------- */

/**
 * Número romano o arábigo → entero ("XI" → 11, "3" → 3); 0 si no lo es.
 */
function fcb_roman_or_int( $token ) {
	$token = strtolower( $token );
	if ( ctype_digit( $token ) ) {
		return (int) $token;
	}
	if ( ! preg_match( '/^[ivx]+$/', $token ) ) {
		return 0;
	}
	$map   = array( 'i' => 1, 'v' => 5, 'x' => 10 );
	$total = 0;
	$len   = strlen( $token );
	for ( $i = 0; $i < $len; $i++ ) {
		$v    = $map[ $token[ $i ] ];
		$next = $i + 1 < $len ? $map[ $token[ $i + 1 ] ] : 0;
		$total += $v < $next ? -$v : $v;
	}
	return $total;
}

/**
 * Clave de título: dos títulos distintos del mismo libro dan la misma clave
 * ("Charin 5", "Revista Charín 05" y "Revista 5 – Charin Literaria"; "Capiteles
 * … III" y "Capiteles … 3").
 */
function fcb_book_title_key( $title ) {
	$t = fcb_normalize_title( $title );

	$loose = fcb_catalog_loose_key( $title );
	if ( $loose ) {
		return $loose;
	}
	if ( preg_match( '/\bcapiteles\b.*?\b([ivx]+|\d+)$/', $t, $m ) && fcb_roman_or_int( $m[1] ) ) {
		return 'capiteles-' . fcb_roman_or_int( $m[1] );
	}
	if ( preg_match( '/\bcapiteles\b\s+([ivx]+|\d+)\b/', $t, $m ) && fcb_roman_or_int( $m[1] ) ) {
		return 'capiteles-' . fcb_roman_or_int( $m[1] );
	}
	if ( preg_match( '/^antologia (\d{1,2})\b/', $t, $m ) ) {
		return 'antologia-' . (int) $m[1];
	}
	if ( preg_match( '/^antologia (?!\d)(.+)$/', $t, $m ) ) {
		return $m[1];
	}
	return $t;
}

/**
 * Clave del archivo PDF: nombre sin extensión ni sufijos de WordPress
 * ("-1", "-2") para que dos subidas del mismo archivo coincidan.
 */
function fcb_pdf_key( $url ) {
	$file = basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
	$file = strtolower( remove_accents( rawurldecode( $file ) ) );
	$file = preg_replace( '/\.pdf$/', '', $file );
	$file = preg_replace( '/[^a-z0-9]+/', '-', $file );
	$file = trim( $file, '-' );
	while ( preg_match( '/^(.*\d.*)-\d$/', $file, $m ) ) {
		$file = $m[1];
	}
	return ( strlen( $file ) >= 8 && preg_match( '/\d/', $file ) ) ? $file : '';
}

/**
 * Clave de "serie y número" ("revista-charin-5"), o '' si el libro no es de una serie numerada.
 */
function fcb_series_key( $key ) {
	return preg_match( '/^(revista-charin|antologia|capiteles)-\d+$/', $key ) ? $key : '';
}

/**
 * Puntuación de "completitud" de un libro: se conserva el más completo.
 */
function fcb_book_completeness( $book_id ) {
	$pdf    = (string) get_post_meta( $book_id, '_fcb_libro_pdf', true );
	$score  = 'publish' === get_post_status( $book_id ) ? 8 : 0;
	$score += fcb_book_has_cover( $book_id ) ? 4 : 0;
	$score += $pdf ? 3 : 0;
	$score += ( $pdf && false !== strpos( $pdf, '/wp-content/uploads/' ) ) ? 1 : 0;
	$score += get_post_meta( $book_id, '_fcb_libro_edition', true ) ? 1 : 0;
	$score += get_post_meta( $book_id, '_fcb_libro_date', true ) ? 1 : 0;
	return $score;
}

/**
 * Todos los libros vivos (no papelera).
 *
 * @return int[]
 */
function fcb_live_book_ids() {
	return get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
}

/**
 * Agrupa libros que son el mismo (mismo título "de serie" o mismo archivo PDF).
 *
 * @return array[] Cada grupo: lista de IDs (ya ordenada: el primero es el que se conserva).
 */
function fcb_find_duplicate_groups() {
	$ids    = fcb_live_book_ids();
	$parent = array();
	$find   = static function ( $x ) use ( &$parent, &$find ) {
		while ( $parent[ $x ] !== $x ) {
			$parent[ $x ] = $parent[ $parent[ $x ] ];
			$x            = $parent[ $x ];
		}
		return $x;
	};

	$owner = array(); // clave → primer libro que la usa.
	$tkeys = array();
	foreach ( $ids as $id ) {
		$parent[ $id ] = $id;
		$tkeys[ $id ]  = fcb_book_title_key( get_the_title( $id ) );
		$keys          = array( 't:' . $tkeys[ $id ] );
		$pk            = fcb_pdf_key( get_post_meta( $id, '_fcb_libro_pdf', true ) );
		if ( $pk ) {
			$keys[] = 'p:' . $pk;
		}
		foreach ( $keys as $key ) {
			if ( isset( $owner[ $key ] ) ) {
				$parent[ $find( $id ) ] = $find( $owner[ $key ] );
			} else {
				$owner[ $key ] = $id;
			}
		}
	}

	$clusters = array();
	foreach ( $ids as $id ) {
		$clusters[ $find( $id ) ][] = $id;
	}

	$groups = array();
	foreach ( $clusters as $members ) {
		if ( count( $members ) < 2 ) {
			continue;
		}
		// Seguridad: si el grupo mezcla números distintos de una misma serie, no se toca.
		$series = array_unique( array_filter( array_map( 'fcb_series_key', array_intersect_key( $tkeys, array_flip( $members ) ) ) ) );
		if ( count( $series ) > 1 ) {
			continue;
		}
		usort(
			$members,
			static function ( $a, $b ) {
				$d = fcb_book_completeness( $b ) - fcb_book_completeness( $a );
				return 0 !== $d ? $d : $a - $b;
			}
		);
		$groups[] = $members;
	}
	return $groups;
}

/**
 * Elimina los libros repetidos: del grupo se conserva el más completo (con lo
 * que le falte tomado de los demás) y el resto va a la papelera, de donde se
 * pueden restaurar. Sus direcciones antiguas redirigen al libro conservado.
 *
 * @param bool $apply false = solo cuenta.
 * @return int Libros enviados a la papelera.
 */
function fcb_dedupe_books( $apply = true ) {
	$trashed = 0;
	foreach ( fcb_find_duplicate_groups() as $members ) {
		$keep  = array_shift( $members );
		$dates = array();
		foreach ( array_merge( array( $keep ), $members ) as $id ) {
			$date = (string) get_post_meta( $id, '_fcb_libro_date', true );
			if ( '' !== $date ) {
				$dates[] = $date;
			}
		}
		foreach ( $members as $id ) {
			$trashed++;
			if ( ! $apply ) {
				continue;
			}
			if ( ! fcb_book_has_cover( $keep ) && fcb_book_has_cover( $id ) ) {
				$thumb = get_post_thumbnail_id( $id );
				if ( $thumb ) {
					set_post_thumbnail( $keep, $thumb );
				}
				$cover = (string) get_post_meta( $id, '_fcb_libro_cover_url', true );
				if ( $cover ) {
					update_post_meta( $keep, '_fcb_libro_cover_url', $cover );
				}
			}
			foreach ( array( '_fcb_libro_pdf', '_fcb_libro_edition', '_fcb_libro_date', '_fcb_libro_ebook' ) as $meta ) {
				$value = (string) get_post_meta( $id, $meta, true );
				if ( '' === (string) get_post_meta( $keep, $meta, true ) && '' !== $value ) {
					update_post_meta( $keep, $meta, $value );
				}
			}
			update_post_meta( $id, '_fcb_dupe_of', $keep );
			wp_trash_post( $id );
		}
		// Una reedición no cambia cuándo se publicó el libro: manda el año más antiguo.
		if ( $apply && $dates ) {
			sort( $dates );
			$current = (string) get_post_meta( $keep, '_fcb_libro_date', true );
			if ( '' === $current || substr( $dates[0], 0, 4 ) < substr( $current, 0, 4 ) ) {
				fcb_set_book_date( $keep, $dates[0] );
			}
		}
		if ( $apply && 'publish' !== get_post_status( $keep ) ) {
			// El conservado era un borrador pero algún duplicado estaba publicado.
			wp_update_post( array( 'ID' => $keep, 'post_status' => 'publish' ) );
		}
	}
	return $trashed;
}

/**
 * Las direcciones de los duplicados eliminados llevan al libro conservado.
 */
function fcb_redirect_trashed_duplicate() {
	if ( ! is_404() ) {
		return;
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! preg_match( '#/libro/([^/]+)/?$#', $path, $m ) ) {
		return;
	}
	$slug  = sanitize_title( $m[1] );
	$found = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => 'trash',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'name'           => $slug . '__trashed',
			'no_found_rows'  => true,
		)
	);
	if ( ! $found ) {
		return;
	}
	$keep = (int) get_post_meta( $found[0], '_fcb_dupe_of', true );
	if ( $keep && 'publish' === get_post_status( $keep ) ) {
		wp_safe_redirect( get_permalink( $keep ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'fcb_redirect_trashed_duplicate', 6 );

/* -------------------------------------------------------------------------
 * Grupos de la biblioteca
 * ---------------------------------------------------------------------- */

/**
 * Título uniforme para las revistas Charín ("Charin 5", "Revista Charín 05" →
 * "Revista Charín 5") y los Capiteles ("… Bañezana 3" → "… Bañezana III").
 * '' = no hay nada que unificar.
 */
function fcb_canonical_title( $title ) {
	$key = fcb_catalog_loose_key( $title );
	if ( preg_match( '/^revista-charin-(\d+)$/', $key, $m ) ) {
		return 'Revista Charín ' . (int) $m[1];
	}

	$romans = array( 1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X' );
	if ( 0 === strpos( fcb_normalize_title( $title ), 'capiteles para la historia banezana' ) && preg_match( '/^capiteles-(\d+)$/', fcb_book_title_key( $title ), $m ) && isset( $romans[ (int) $m[1] ] ) ) {
		return 'Capiteles para la Historia Bañezana ' . $romans[ (int) $m[1] ];
	}
	return '';
}

/**
 * Asegura que existen los cuatro grupos y devuelve slug → ID de término.
 */
function fcb_ensure_book_groups() {
	$ids = array();
	foreach ( fcb_book_groups() as $slug => $name ) {
		$term = get_term_by( 'slug', $slug, 'categoria-libro' );
		if ( ! $term ) {
			$created = wp_insert_term( $name, 'categoria-libro', array( 'slug' => $slug ) );
			if ( is_wp_error( $created ) ) {
				continue;
			}
			$ids[ $slug ] = (int) $created['term_id'];
		} else {
			$ids[ $slug ] = (int) $term->term_id;
			if ( $term->name !== $name ) {
				wp_update_term( $term->term_id, 'categoria-libro', array( 'name' => $name ) );
			}
		}
	}
	return $ids;
}

/**
 * Pone cada libro en su grupo (según el título) y retira las colecciones
 * antiguas. Los títulos de las revistas Charín y de los Capiteles se unifican.
 *
 * @return int Libros modificados.
 */
function fcb_migrate_book_groups() {
	$terms   = fcb_ensure_book_groups();
	$changed = 0;
	foreach ( fcb_live_book_ids() as $id ) {
		$title = get_the_title( $id );
		$slug  = fcb_infer_group_slug( $title );
		if ( empty( $terms[ $slug ] ) ) {
			continue;
		}
		wp_set_object_terms( $id, array( $terms[ $slug ] ), 'categoria-libro' );
		$changed++;

		$canonical = fcb_canonical_title( $title );
		if ( $canonical && $canonical !== $title ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => $canonical ) );
		}
	}

	// Las colecciones antiguas ya no se usan.
	foreach ( get_terms( array( 'taxonomy' => 'categoria-libro', 'hide_empty' => false ) ) as $term ) {
		if ( ! isset( fcb_book_groups()[ $term->slug ] ) ) {
			wp_delete_term( $term->term_id, 'categoria-libro' );
		}
	}
	return $changed;
}

/**
 * Primera carga con esta versión: fechas → duplicados → grupos. Una sola vez
 * cada paso; la caché de páginas se vacía si algo cambió.
 */
function fcb_maybe_organize_library() {
	$changed = false;

	if ( ! get_option( 'fcb_dates_migrated_v1' ) ) {
		update_option( 'fcb_dates_migrated_v1', time(), false );
		$changed = fcb_migrate_book_dates( true ) > 0 || $changed;
	}
	if ( ! get_option( 'fcb_dedupe_v1' ) ) {
		update_option( 'fcb_dedupe_v1', time(), false );
		$changed = fcb_dedupe_books( true ) > 0 || $changed;
	}
	if ( ! get_option( 'fcb_groups_v1' ) ) {
		update_option( 'fcb_groups_v1', time(), false );
		$changed = fcb_migrate_book_groups() > 0 || $changed;
	}

	if ( $changed && function_exists( 'fcb_purge_page_cache' ) ) {
		fcb_purge_page_cache();
	}
}
add_action( 'init', 'fcb_maybe_organize_library', 98 );

/**
 * Clave "suelta" para revistas Charín: "Revista Charín 05", "Charin 5" y
 * "Revista 12 – Charin Literaria" se reconocen como la misma revista.
 */
function fcb_catalog_loose_key( $title ) {
	$t = fcb_normalize_title( $title );
	if ( false !== strpos( $t, 'charin' ) && ! preg_match( '/corazon|antologia|solidaria/', $t ) && preg_match( '/\b(\d{1,2})\b/', $t, $m ) ) {
		return 'revista-charin-' . (int) $m[1];
	}
	return '';
}

/**
 * Año que consta en el nombre del archivo de la portada o del PDF
 * ("charin-05-2013-portada.jpg"); 0 si no hay uno fiable.
 */
function fcb_year_from_files( $book_id ) {
	$urls = array(
		(string) get_post_meta( $book_id, '_fcb_libro_cover_url', true ),
		(string) get_the_post_thumbnail_url( $book_id, 'full' ),
		(string) get_post_meta( $book_id, '_fcb_libro_pdf', true ),
	);
	foreach ( $urls as $url ) {
		$file = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		// Un año que no sea parte de una fecha completa (2020-01-27).
		if ( preg_match( '/(?<![0-9])((?:19|20)\d\d)(?![0-9])(?!-\d\d-\d\d)/', $file, $m ) && (int) $m[1] <= (int) gmdate( 'Y' ) ) {
			return (int) $m[1];
		}
	}
	return 0;
}

/**
 * Fecha que le corresponde a un libro según el catálogo oficial y, si no
 * está en él, según el año de sus archivos. '' = no hay motivo para cambiarla.
 */
function fcb_resolved_book_date( $book_id, array $strict, array $loose ) {
	$title = get_the_title( $book_id );
	$key   = fcb_normalize_title( $title );
	if ( isset( $strict[ $key ] ) ) {
		return $strict[ $key ]['date'];
	}
	$lkey = fcb_catalog_loose_key( $title );
	if ( $lkey && isset( $loose[ $lkey ] ) ) {
		return $loose[ $lkey ];
	}

	$year = fcb_year_from_files( $book_id );
	if ( $year ) {
		$current = (string) get_post_meta( $book_id, '_fcb_libro_date', true );
		if ( '' === $current ) {
			$current = substr( (string) get_post_field( 'post_date', $book_id ), 0, 10 );
		}
		return (int) substr( $current, 0, 4 ) === $year ? '' : $year . '-01-01';
	}
	return '';
}

/**
 * Ordena de verdad la biblioteca ya existente: aplica una sola vez las fechas
 * del catálogo (o el año de la portada) a los libros importados con la fecha de
 * subida. No crea ni borra libros. Después manda lo que se edite a mano.
 *
 * @param bool $apply false = solo cuenta.
 * @return int Libros cuya fecha cambia.
 */
function fcb_migrate_book_dates( $apply = true ) {
	$strict = fcb_catalog_rows();
	$loose  = array();
	foreach ( $strict as $row ) {
		$lkey = fcb_catalog_loose_key( $row['title'] );
		if ( $lkey && ( ! isset( $loose[ $lkey ] ) || $row['date'] < $loose[ $lkey ] ) ) {
			$loose[ $lkey ] = $row['date'];
		}
	}

	$changed = 0;
	$ids     = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( $ids as $id ) {
		$date = fcb_resolved_book_date( $id, $strict, $loose );
		if ( '' === $date || $date === (string) get_post_meta( $id, '_fcb_libro_date', true ) ) {
			continue;
		}
		$changed++;
		if ( $apply ) {
			fcb_set_book_date( $id, $date );
		}
	}
	return $changed;
}
