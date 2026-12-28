<?php
/**
 * Convocatorias (premios): listado para la portada, estado administrable y
 * presentación de las páginas de cada premio.
 *
 * Cada premio es una entrada normal (la edita Luisa con Gutenberg). Su estado
 * ("plazo abierto", "cerrada, prepárate para 2027"…) se guarda en metadatos y se
 * edita desde Biblioteca → Convocatorias o desde el panel lateral de la entrada.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slugs conocidos de los premios (se muestran aunque no estén en el menú).
 */
function fcb_convocatoria_known_slugs() {
	return array(
		'premio-nacional-de-poesia-conrado-blanco-leon',
		'premio-nacional-de-poesia-infantil-charo-gonzalez',
	);
}

/**
 * IDs de las categorías que marcan una entrada como convocatoria.
 * (En el sitio real el slug es "convocatoria-premio-poesia", pero se admiten
 * también los nombres más obvios.)
 */
function fcb_convocatoria_term_ids() {
	$ids = array();
	foreach ( array( 'convocatorias', 'convocatoria', 'convocatoria-premio-poesia' ) as $slug ) {
		$term = get_category_by_slug( $slug );
		if ( $term ) {
			$ids[] = (int) $term->term_id;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Convocatorias para la portada: premios conocidos + hijos del menú
 * "Convocatorias" + entradas de la categoría de convocatorias.
 *
 * @return WP_Query
 */
function fcb_get_convocatorias() {
	$post_ids = array();

	$locations = get_nav_menu_locations();
	$menu_id   = isset( $locations['primary'] ) ? (int) $locations['primary'] : 0;

	if ( $menu_id ) {
		$menu_items = wp_get_nav_menu_items( $menu_id );
		if ( ! empty( $menu_items ) ) {
			$parent_id = 0;
			foreach ( $menu_items as $item ) {
				if ( 0 === strcasecmp( $item->title, 'Convocatorias' ) || 0 === strcasecmp( $item->title, 'Concursos' ) ) {
					$parent_id = $item->ID;
					break;
				}
			}
			if ( $parent_id ) {
				foreach ( $menu_items as $item ) {
					if ( (int) $item->menu_item_parent === $parent_id && 'post_type' === $item->type ) {
						$post_ids[] = (int) $item->object_id;
					}
				}
			}
		}
	}

	$known = get_posts(
		array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'post_name__in'  => fcb_convocatoria_known_slugs(),
			'orderby'        => 'post_name__in',
			'posts_per_page' => 10,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$post_ids = array_merge( $post_ids, $known );

	$term_ids = fcb_convocatoria_term_ids();
	if ( $term_ids ) {
		$by_cat = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'category__in'   => $term_ids,
				'posts_per_page' => 10,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$post_ids = array_merge( $post_ids, $by_cat );
	}

	$post_ids = array_values( array_unique( array_map( 'intval', $post_ids ) ) );

	return new WP_Query(
		array(
			'post_type'           => array( 'post', 'page' ),
			'post_status'         => 'publish',
			'post__in'            => $post_ids ? $post_ids : array( 0 ),
			'orderby'             => 'post__in',
			'posts_per_page'      => max( 1, count( $post_ids ) ),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		)
	);
}

/**
 * ¿Es esta entrada la página de un premio?
 */
function fcb_is_convocatoria( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || 'post' !== $post->post_type ) {
		return false;
	}
	if ( in_array( $post->post_name, fcb_convocatoria_known_slugs(), true ) ) {
		return true;
	}
	$term_ids = fcb_convocatoria_term_ids();
	return $term_ids && has_category( $term_ids, $post );
}

/**
 * Noticias de portada y listado: todas las entradas salvo las de convocatorias.
 */
function fcb_get_noticias() {
	$args = array(
		'posts_per_page'      => absint( get_theme_mod( 'fcb_noticias_count', 6 ) ),
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	);
	$exclude = fcb_convocatoria_exclusion_ids();
	if ( $exclude['terms'] ) {
		$args['category__not_in'] = $exclude['terms'];
	}
	if ( $exclude['posts'] ) {
		$args['post__not_in'] = $exclude['posts'];
	}
	return new WP_Query( $args );
}

/**
 * Qué excluir de "Noticias": categorías de convocatorias y los premios conocidos.
 */
function fcb_convocatoria_exclusion_ids() {
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'post_name__in'  => fcb_convocatoria_known_slugs(),
			'posts_per_page' => 10,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	return array(
		'terms' => fcb_convocatoria_term_ids(),
		'posts' => array_map( 'intval', $posts ),
	);
}

/* -------------------------------------------------------------------------
 * Estado de la convocatoria
 * ---------------------------------------------------------------------- */

function fcb_convocatoria_statuses() {
	return array(
		'auto'    => __( 'Automático (según la fecha límite)', 'fcb' ),
		'abierta' => __( 'Plazo abierto', 'fcb' ),
		'cerrada' => __( 'Cerrada', 'fcb' ),
		'proxima' => __( 'Próximamente', 'fcb' ),
	);
}

/**
 * Estado calculado de una convocatoria, listo para pintar.
 *
 * @return array{status:string,tone:string,label:string,detail:string,edition:int,next:int,deadline:string,deadline_text:string}
 */
function fcb_convocatoria_state( $post = null ) {
	$post = get_post( $post );
	$id   = $post ? $post->ID : 0;

	$status   = (string) get_post_meta( $id, '_fcb_conv_status', true );
	$edition  = (int) get_post_meta( $id, '_fcb_conv_edition', true );
	$deadline = (string) get_post_meta( $id, '_fcb_conv_deadline', true );
	$note     = trim( (string) get_post_meta( $id, '_fcb_conv_note', true ) );

	if ( ! isset( fcb_convocatoria_statuses()[ $status ] ) ) {
		$status = 'auto';
	}

	if ( 'auto' === $status ) {
		$status = ( $deadline && current_time( 'Y-m-d' ) > $deadline ) ? 'cerrada' : 'abierta';
	}

	if ( ! $edition ) {
		$edition = $deadline ? (int) substr( $deadline, 0, 4 ) : (int) current_time( 'Y' );
	}

	$deadline_text = $deadline ? date_i18n( 'j \d\e F \d\e Y', strtotime( $deadline ) ) : '';

	switch ( $status ) {
		case 'cerrada':
			$tone   = 'closed';
			/* translators: %d: año de la convocatoria. */
			$label  = sprintf( __( 'Convocatoria %d cerrada', 'fcb' ), $edition );
			/* translators: %d: año de la siguiente convocatoria. */
			$detail = $note ? $note : sprintf( __( 'Prepárate para %d', 'fcb' ), $edition + 1 );
			break;
		case 'proxima':
			$tone   = 'soon';
			$label  = __( 'Próximamente', 'fcb' );
			/* translators: %d: año de la convocatoria. */
			$detail = $note ? $note : sprintf( __( 'Convocatoria %d', 'fcb' ), $edition );
			break;
		default:
			$tone   = 'open';
			$label  = __( 'Plazo abierto', 'fcb' );
			/* translators: %s: fecha límite. */
			$detail = $note ? $note : ( $deadline_text ? sprintf( __( 'Hasta el %s', 'fcb' ), $deadline_text ) : '' );
			break;
	}

	return array(
		'status'        => $status,
		'tone'          => $tone,
		'label'         => $label,
		'detail'        => $detail,
		'edition'       => $edition,
		'next'          => $edition + 1,
		'deadline'      => $deadline,
		'deadline_text' => $deadline_text,
	);
}

/**
 * Pastilla de estado (HTML).
 */
function fcb_convocatoria_badge( $post = null, $with_detail = false ) {
	$state = fcb_convocatoria_state( $post );
	$html  = '<span class="conv-badge conv-badge--' . esc_attr( $state['tone'] ) . '">';
	$html .= '<span class="conv-badge__dot" aria-hidden="true"></span>';
	$html .= '<span class="conv-badge__label">' . esc_html( $state['label'] ) . '</span>';
	if ( $with_detail && $state['detail'] ) {
		$html .= '<span class="conv-badge__detail">' . esc_html( $state['detail'] ) . '</span>';
	}
	$html .= '</span>';
	return $html;
}

/* -------------------------------------------------------------------------
 * Edición: campos compartidos (panel + metabox)
 * ---------------------------------------------------------------------- */

/**
 * Pinta los campos de estado de una convocatoria.
 *
 * @param WP_Post $post   Entrada.
 * @param string  $prefix Prefijo de los name de los inputs.
 */
function fcb_convocatoria_fields( $post, $prefix = 'fcb_conv' ) {
	$status   = (string) get_post_meta( $post->ID, '_fcb_conv_status', true );
	$edition  = (int) get_post_meta( $post->ID, '_fcb_conv_edition', true );
	$deadline = (string) get_post_meta( $post->ID, '_fcb_conv_deadline', true );
	$note     = (string) get_post_meta( $post->ID, '_fcb_conv_note', true );
	$uid      = trim( preg_replace( '/[^a-z0-9_]+/', '_', strtolower( $prefix ) ), '_' ) . '_' . $post->ID;
	?>
	<div class="fcb-field">
		<label for="<?php echo esc_attr( $uid ); ?>_status"><?php esc_html_e( 'Estado', 'fcb' ); ?></label>
		<select id="<?php echo esc_attr( $uid ); ?>_status" name="<?php echo esc_attr( $prefix ); ?>[status]">
			<?php foreach ( fcb_convocatoria_statuses() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status ? $status : 'auto', $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( '«Automático» abre o cierra la convocatoria solo, al llegar la fecha límite.', 'fcb' ); ?></p>
	</div>

	<div class="fcb-metabox__row">
		<div class="fcb-field">
			<label for="<?php echo esc_attr( $uid ); ?>_deadline"><?php esc_html_e( 'Fecha límite', 'fcb' ); ?></label>
			<input type="date" id="<?php echo esc_attr( $uid ); ?>_deadline" name="<?php echo esc_attr( $prefix ); ?>[deadline]" value="<?php echo esc_attr( $deadline ); ?>">
		</div>
		<div class="fcb-field">
			<label for="<?php echo esc_attr( $uid ); ?>_edition"><?php esc_html_e( 'Año de la convocatoria', 'fcb' ); ?></label>
			<input type="number" min="2000" max="2100" id="<?php echo esc_attr( $uid ); ?>_edition" name="<?php echo esc_attr( $prefix ); ?>[edition]" value="<?php echo $edition ? esc_attr( $edition ) : ''; ?>" placeholder="<?php echo esc_attr( gmdate( 'Y' ) ); ?>">
		</div>
	</div>

	<div class="fcb-field">
		<label for="<?php echo esc_attr( $uid ); ?>_note"><?php esc_html_e( 'Mensaje personalizado (opcional)', 'fcb' ); ?></label>
		<input type="text" maxlength="120" id="<?php echo esc_attr( $uid ); ?>_note" name="<?php echo esc_attr( $prefix ); ?>[note]" value="<?php echo esc_attr( $note ); ?>" placeholder="<?php esc_attr_e( 'Ej.: Prepárate para 2027', 'fcb' ); ?>">
		<p class="description"><?php esc_html_e( 'Sustituye al texto secundario de la etiqueta. Déjalo vacío para usar el automático.', 'fcb' ); ?></p>
	</div>
	<?php
}

/**
 * Guarda los campos de estado (con saneado) para una entrada.
 */
function fcb_convocatoria_save_fields( $post_id, $input ) {
	if ( ! is_array( $input ) ) {
		return;
	}

	$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'auto';
	if ( ! isset( fcb_convocatoria_statuses()[ $status ] ) ) {
		$status = 'auto';
	}
	update_post_meta( $post_id, '_fcb_conv_status', $status );

	$deadline = isset( $input['deadline'] ) ? sanitize_text_field( $input['deadline'] ) : '';
	update_post_meta( $post_id, '_fcb_conv_deadline', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $deadline ) ? $deadline : '' );

	$edition = isset( $input['edition'] ) ? (int) $input['edition'] : 0;
	update_post_meta( $post_id, '_fcb_conv_edition', ( $edition >= 2000 && $edition <= 2100 ) ? $edition : '' );

	$note = isset( $input['note'] ) ? sanitize_text_field( $input['note'] ) : '';
	update_post_meta( $post_id, '_fcb_conv_note', mb_substr( $note, 0, 120 ) );
}

/* Metabox lateral en la entrada del premio. */
function fcb_convocatoria_add_metabox( $post ) {
	if ( ! fcb_is_convocatoria( $post ) ) {
		return;
	}
	add_meta_box( 'fcb_convocatoria_state', __( 'Estado de la convocatoria', 'fcb' ), 'fcb_convocatoria_metabox', 'post', 'side', 'high' );
}
add_action( 'add_meta_boxes_post', 'fcb_convocatoria_add_metabox' );

function fcb_convocatoria_metabox( $post ) {
	wp_nonce_field( 'fcb_conv_meta', 'fcb_conv_meta_nonce' );
	echo '<div class="fcb-metabox fcb-metabox--side">';
	echo '<p>' . fcb_convocatoria_badge( $post, true ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	fcb_convocatoria_fields( $post );
	echo '</div>';
}

function fcb_convocatoria_save_metabox( $post_id ) {
	if ( ! isset( $_POST['fcb_conv_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fcb_conv_meta_nonce'] ) ), 'fcb_conv_meta' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	fcb_convocatoria_save_fields( $post_id, isset( $_POST['fcb_conv'] ) ? wp_unslash( $_POST['fcb_conv'] ) : array() );
}
add_action( 'save_post_post', 'fcb_convocatoria_save_metabox' );

/**
 * Primera carga: deduce año y fecha límite de las bases ya publicadas
 * ("…se cerrará el 20 de junio de 2026"), sin tocar lo que ya esté definido.
 */
function fcb_seed_convocatorias() {
	if ( get_option( 'fcb_conv_seed_v1' ) ) {
		return;
	}

	$months = array(
		'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6,
		'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
	);

	$convocatorias = fcb_get_convocatorias();
	foreach ( $convocatorias->posts as $post ) {
		if ( '' !== (string) get_post_meta( $post->ID, '_fcb_conv_deadline', true ) || '' !== (string) get_post_meta( $post->ID, '_fcb_conv_status', true ) ) {
			continue;
		}
		$text = wp_strip_all_tags( $post->post_content );
		if ( preg_match( '/(?:cerrar[áa]|finalizar[áa]|hasta\s+el)\s+(?:el\s+)?(\d{1,2})\s+de\s+([a-záéíóú]+)\s+de\s+(\d{4})/iu', $text, $m ) ) {
			$month = $months[ mb_strtolower( $m[2] ) ] ?? 0;
			if ( $month ) {
				update_post_meta( $post->ID, '_fcb_conv_deadline', sprintf( '%04d-%02d-%02d', $m[3], $month, $m[1] ) );
				update_post_meta( $post->ID, '_fcb_conv_edition', (int) $m[3] );
				update_post_meta( $post->ID, '_fcb_conv_status', 'auto' );
			}
		}
	}

	update_option( 'fcb_conv_seed_v1', time(), false );
}
add_action( 'init', 'fcb_seed_convocatorias', 20 );

/* -------------------------------------------------------------------------
 * Presentación de la página del premio
 * ---------------------------------------------------------------------- */

/**
 * Reorganiza el contenido que escribe Luisa en Gutenberg (estructura fija:
 * h2 título · párrafo · h3 convocatoria · lista de bases · enlace al PDF ·
 * h2 Historial · un párrafo por año) en secciones con diseño propio.
 *
 * No cambia lo guardado: solo la forma de pintarlo. Si el contenido no encaja
 * con la estructura, se devuelve tal cual.
 *
 * @param string $html       Contenido ya filtrado (the_content).
 * @param string $post_title Título de la entrada (para no repetirlo como encabezado).
 * @return string
 */
function fcb_premio_layout_content( $html, $post_title = '' ) {
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return $html;
	}

	$prev = libxml_use_internal_errors( true );
	$dom  = new DOMDocument( '1.0', 'UTF-8' );
	$dom->loadHTML( '<?xml encoding="UTF-8"><div id="fcb-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );

	$root = $dom->getElementById( 'fcb-root' );
	if ( ! $root ) {
		return $html;
	}

	// Cortar en secciones: cada h2/h3 abre una.
	$sections = array();
	$current  = array(
		'tag'   => '',
		'title' => '',
		'nodes' => array(),
	);
	foreach ( iterator_to_array( $root->childNodes ) as $node ) {
		if ( XML_ELEMENT_NODE === $node->nodeType && in_array( strtolower( $node->nodeName ), array( 'h2', 'h3' ), true ) ) {
			if ( $current['title'] || $current['nodes'] ) {
				$sections[] = $current;
			}
			$current = array(
				'tag'   => strtolower( $node->nodeName ),
				'title' => trim( $node->textContent ),
				'nodes' => array(),
			);
			continue;
		}
		if ( XML_TEXT_NODE === $node->nodeType && '' === trim( $node->textContent ) ) {
			continue;
		}
		$current['nodes'][] = $node;
	}
	$sections[] = $current;

	$inner = static function ( $nodes ) use ( $dom ) {
		$out = '';
		foreach ( $nodes as $n ) {
			$out .= $dom->saveHTML( $n );
		}
		return $out;
	};

	$out = '';
	foreach ( $sections as $i => $sec ) {
		$title = $sec['title'];
		$is_history = (bool) preg_match( '/historial|palmar[ée]s|ediciones anteriores/iu', $title );
		$has_list   = false;
		foreach ( $sec['nodes'] as $n ) {
			if ( XML_ELEMENT_NODE === $n->nodeType && in_array( strtolower( $n->nodeName ), array( 'ol', 'ul' ), true ) ) {
				$has_list = true;
			}
		}

		if ( $is_history ) {
			$items = '';
			foreach ( $sec['nodes'] as $n ) {
				if ( XML_ELEMENT_NODE !== $n->nodeType || 'p' !== strtolower( $n->nodeName ) ) {
					continue;
				}
				$text = trim( $n->textContent );
				if ( '' === $text ) {
					continue;
				}
				$year = '';
				if ( preg_match( '/^\s*((?:19|20)\d{2})\b/u', $text, $ym ) ) {
					$year = $ym[1];
				}
				$body = $dom->saveHTML( $n );
				// Quitar el "2024 – " inicial del primer nodo de texto para no repetir el año.
				if ( $year ) {
					$body = preg_replace( '/^(<p[^>]*>)\s*' . $year . '\s*(?:&#8211;|&ndash;|–|-)\s*/u', '$1', $body, 1 );
				}
				$items .= '<li class="premio-timeline__item"><span class="premio-timeline__year">' . esc_html( $year ? $year : '·' ) . '</span><div class="premio-timeline__body">' . $body . '</div></li>';
			}
			if ( $items ) {
				$out .= '<section class="premio-section premio-section--history" id="historial"><h2 class="premio-section__title">' . esc_html( $title ) . '</h2><ol class="premio-timeline">' . $items . '</ol></section>';
				continue;
			}
		}

		if ( 'h3' === $sec['tag'] && $has_list ) {
			$out .= '<section class="premio-section premio-section--bases"><h2 class="premio-section__title">' . esc_html( $title ) . '</h2><div class="premio-bases">' . $inner( $sec['nodes'] ) . '</div></section>';
			continue;
		}

		if ( '' === $title ) {
			continue;
		}
		if ( 0 === $i && $post_title && fcb_normalize_title( $title ) === fcb_normalize_title( $post_title ) ) {
			$title = __( 'Sobre el premio', 'fcb' );
		}
		$out .= '<section class="premio-section premio-section--about"><h2 class="premio-section__title">' . esc_html( $title ) . '</h2><div class="premio-prose">' . $inner( $sec['nodes'] ) . '</div></section>';
	}

	return $out ? $out : $html;
}

/**
 * URL del PDF de bases (primer enlace a .pdf del contenido), para el botón
 * destacado de la cabecera del premio.
 */
function fcb_premio_bases_pdf( $post = null ) {
	$post = get_post( $post );
	if ( $post && preg_match( '/href=["\']([^"\']+\.pdf)["\']/i', $post->post_content, $m ) ) {
		return esc_url( $m[1] );
	}
	return '';
}
