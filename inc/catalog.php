<?php
/**
 * Catálogo oficial de publicaciones y herramientas de orden de la biblioteca:
 * aplicar fechas/enlaces del catálogo, asignar colecciones y detectar duplicados.
 *
 * Todo es manual (desde Biblioteca → Mantenimiento) y con vista previa.
 * Antes esto se ejecutaba solo en cada carga del sitio; ya no.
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

/**
 * Mapa título normalizado → IDs de libros (cualquier estado menos papelera).
 */
function fcb_books_by_title() {
	$map   = array();
	$books = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	foreach ( $books as $book ) {
		$map[ fcb_normalize_title( $book->post_title ) ][] = $book->ID;
	}
	return $map;
}

/**
 * Aplica (o simula) el catálogo oficial sobre la biblioteca.
 *
 * @param bool $apply false = solo informe.
 * @return array{matched:int,dates:int,created:int,pdfs:int}
 */
function fcb_catalog_apply( $apply = false ) {
	$report = array(
		'matched' => 0,
		'dates'   => 0,
		'created' => 0,
		'pdfs'    => 0,
	);
	$map = fcb_books_by_title();

	foreach ( fcb_catalog_rows() as $key => $row ) {
		if ( isset( $map[ $key ] ) ) {
			// Todas las copias del mismo título reciben el mismo dato.
			foreach ( $map[ $key ] as $book_id ) {
				$report['matched']++;
				$current = (string) get_post_meta( $book_id, '_fcb_libro_date', true );
				if ( $current !== $row['date'] ) {
					$report['dates']++;
					if ( $apply ) {
						fcb_set_book_date( $book_id, $row['date'] );
					}
				}
				if ( '' === (string) get_post_meta( $book_id, '_fcb_libro_edition', true ) && '' !== $row['edition'] && $apply ) {
					update_post_meta( $book_id, '_fcb_libro_edition', $row['edition'] );
				}
				if ( '' !== $row['pdf'] && '' === (string) get_post_meta( $book_id, '_fcb_libro_pdf', true ) ) {
					$report['pdfs']++;
					if ( $apply ) {
						update_post_meta( $book_id, '_fcb_libro_pdf', esc_url_raw( $row['pdf'] ) );
					}
				}
			}
			continue;
		}

		$report['created']++;
		if ( ! $apply ) {
			continue;
		}

		$local   = $row['date'] . ' 12:00:00';
		$book_id = wp_insert_post(
			array(
				'post_type'     => 'libro',
				'post_status'   => 'publish',
				'post_title'    => $row['title'],
				'post_date'     => $local,
				'post_date_gmt' => get_gmt_from_date( $local ),
			)
		);
		if ( ! is_wp_error( $book_id ) ) {
			update_post_meta( $book_id, '_fcb_libro_date', $row['date'] );
			if ( $row['edition'] ) {
				update_post_meta( $book_id, '_fcb_libro_edition', $row['edition'] );
			}
			if ( $row['pdf'] ) {
				update_post_meta( $book_id, '_fcb_libro_pdf', esc_url_raw( $row['pdf'] ) );
			}
		}
	}

	return $report;
}

/**
 * Libros sin colección y la que se les asignaría.
 *
 * @return array[] id, title, slug, name
 */
function fcb_collections_plan() {
	$books = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'tax_query'      => array(
				array(
					'taxonomy' => 'categoria-libro',
					'operator' => 'NOT EXISTS',
				),
			),
		)
	);

	$plan = array();
	foreach ( $books as $book ) {
		$slug = fcb_infer_collection_slug( $book->post_title );
		$term = get_term_by( 'slug', $slug, 'categoria-libro' );
		$plan[] = array(
			'id'    => $book->ID,
			'title' => fcb_clean_text( $book->post_title ),
			'slug'  => $slug,
			'name'  => $term ? $term->name : $slug,
		);
	}
	return $plan;
}

/**
 * Asigna las colecciones propuestas (crea el término si falta).
 */
function fcb_collections_apply( array $plan ) {
	$done = 0;
	foreach ( $plan as $item ) {
		$term = get_term_by( 'slug', $item['slug'], 'categoria-libro' );
		if ( ! $term ) {
			$created = wp_insert_term( ucfirst( str_replace( '-', ' ', $item['slug'] ) ), 'categoria-libro', array( 'slug' => $item['slug'] ) );
			if ( is_wp_error( $created ) ) {
				continue;
			}
			$term_id = (int) $created['term_id'];
		} else {
			$term_id = (int) $term->term_id;
		}
		wp_set_object_terms( $item['id'], array( $term_id ), 'categoria-libro' );
		$done++;
	}
	return $done;
}

/**
 * Puntuación de "completitud" de un libro: se conserva el más completo.
 */
function fcb_book_completeness( $book_id ) {
	$score  = 0;
	$score += has_post_thumbnail( $book_id ) ? 4 : 0;
	$score += get_post_meta( $book_id, '_fcb_libro_pdf', true ) ? 3 : 0;
	$score += get_post_meta( $book_id, '_fcb_libro_edition', true ) ? 1 : 0;
	$score += get_post_meta( $book_id, '_fcb_libro_date', true ) ? 1 : 0;
	$score += has_term( '', 'categoria-libro', $book_id ) ? 1 : 0;
	return $score;
}

/**
 * Duplicados: mismo título normalizado o mismo PDF. De cada grupo se conserva el
 * libro más completo (a igualdad, el más antiguo) y el resto va a la papelera.
 *
 * @return array[] id, title, reason, keep_id, keep_title
 */
function fcb_find_duplicates() {
	$books = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);

	$groups = array();
	foreach ( $books as $book ) {
		$groups[ 't:' . fcb_normalize_title( $book->post_title ) ][] = $book->ID;
	}
	// Libros con distinto título pero el mismo PDF.
	$by_pdf = array();
	foreach ( $books as $book ) {
		$pdf = strtolower( trim( (string) get_post_meta( $book->ID, '_fcb_libro_pdf', true ) ) );
		if ( $pdf ) {
			$by_pdf[ $pdf ][] = $book->ID;
		}
	}
	foreach ( $by_pdf as $pdf => $ids ) {
		if ( count( $ids ) > 1 ) {
			$groups[ 'p:' . $pdf ] = $ids;
		}
	}

	$dupes   = array();
	$flagged = array();
	foreach ( $groups as $key => $ids ) {
		$ids = array_values( array_unique( $ids ) );
		if ( count( $ids ) < 2 ) {
			continue;
		}
		usort(
			$ids,
			static function ( $a, $b ) {
				$d = fcb_book_completeness( $b ) - fcb_book_completeness( $a );
				return 0 !== $d ? $d : $a - $b;
			}
		);
		$keep = array_shift( $ids );
		foreach ( $ids as $id ) {
			if ( isset( $flagged[ $id ] ) || isset( $flagged[ $keep ] ) ) {
				continue;
			}
			$flagged[ $id ] = true;
			$dupes[]        = array(
				'id'         => $id,
				'title'      => fcb_clean_text( get_the_title( $id ) ),
				'reason'     => 0 === strpos( $key, 'p:' ) ? __( 'Mismo PDF', 'fcb' ) : __( 'Mismo título', 'fcb' ),
				'keep_id'    => $keep,
				'keep_title' => fcb_clean_text( get_the_title( $keep ) ),
			);
		}
	}

	return $dupes;
}
