<?php
/**
 * Panel "Biblioteca": un único sitio para libros, convocatorias y herramientas.
 *
 * Pestañas:
 *  - Resumen         estado de la biblioteca y qué falta por arreglar.
 *  - Convocatorias   estado (abierto/cerrado) de cada premio en la portada.
 *  - Mantenimiento   portadas, colecciones, duplicados, catálogo oficial.
 *  - Importar        JSON y libros del plugin 3D FlipBook antiguo.
 *  - Actividades     crear página de memoria de actividades desde un PDF.
 *  - Sistema         actualización del tema y capacidades del servidor.
 *
 * Los editores (Luisa) ven Resumen, Convocatorias y Actividades; el resto es
 * solo para administradores.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FCB_ADMIN_SLUG = 'fcb-gestion-biblioteca';

/**
 * Pestañas: slug => [etiqueta, capacidad, icono].
 */
function fcb_admin_tabs() {
	return array(
		'resumen'       => array( __( 'Resumen', 'fcb' ), 'edit_others_posts', 'dashicons-dashboard' ),
		'convocatorias' => array( __( 'Convocatorias', 'fcb' ), 'edit_others_posts', 'dashicons-awards' ),
		'mantenimiento' => array( __( 'Mantenimiento', 'fcb' ), 'manage_options', 'dashicons-admin-tools' ),
		'importar'      => array( __( 'Importar', 'fcb' ), 'manage_options', 'dashicons-upload' ),
		'actividades'   => array( __( 'Actividades', 'fcb' ), 'edit_pages', 'dashicons-media-document' ),
		'sistema'       => array( __( 'Sistema', 'fcb' ), 'manage_options', 'dashicons-admin-generic' ),
	);
}

function fcb_admin_menu() {
	add_menu_page(
		__( 'Biblioteca de la Fundación', 'fcb' ),
		__( 'Biblioteca', 'fcb' ),
		'edit_others_posts',
		FCB_ADMIN_SLUG,
		'fcb_render_admin_page',
		'dashicons-book-alt',
		5
	);
}
// Antes de que WordPress cuelgue el CPT "libro" como submenú.
add_action( 'admin_menu', 'fcb_admin_menu', 5 );

/**
 * El primer submenú repite el nombre del menú: se renombra a "Panel".
 */
function fcb_admin_submenu_labels() {
	global $submenu;
	if ( isset( $submenu[ FCB_ADMIN_SLUG ][0] ) ) {
		$submenu[ FCB_ADMIN_SLUG ][0][0] = __( 'Panel', 'fcb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}
}
add_action( 'admin_menu', 'fcb_admin_submenu_labels', 99 );

function fcb_admin_assets( $hook ) {
	if ( 'toplevel_page_' . FCB_ADMIN_SLUG !== $hook ) {
		return;
	}

	$dir = get_template_directory_uri();
	wp_enqueue_style( 'fcb-admin', $dir . '/assets/admin/fcb-admin.css', array(), fcb_asset_version( 'assets/admin/fcb-admin.css' ) );
	wp_enqueue_script( 'fcb-admin', $dir . '/assets/admin/fcb-admin.js', array(), fcb_asset_version( 'assets/admin/fcb-admin.js' ), true );
	wp_localize_script(
		'fcb-admin',
		'fcbAdmin',
		array(
			'ajax'      => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'fcb_admin' ),
			'pdfjs'     => $dir . '/assets/vendor/pdfjs/pdf.min.js',
			'pdfWorker' => $dir . '/assets/vendor/pdfjs/pdf.worker.min.js',
			'i18n'      => array(
				'working'         => __( 'Trabajando…', 'fcb' ),
				'networkError'    => __( 'Error de conexión. Inténtalo de nuevo.', 'fcb' ),
				'confirmImport'   => __( '¿Importar estos libros? Los que ya existan se actualizarán, no se duplicarán.', 'fcb' ),
				'confirmTrash'    => __( 'Se enviarán a la papelera los libros marcados. Se pueden restaurar desde allí. ¿Continuar?', 'fcb' ),
				'confirmCatalog'  => __( '¿Aplicar el catálogo oficial? Se corregirán fechas y se añadirán los libros que falten.', 'fcb' ),
				'confirmLegacy'   => __( '¿Importar los libros del plugin 3D FlipBook a la biblioteca?', 'fcb' ),
				'confirmUpdate'   => __( '¿Descargar e instalar la última versión del tema desde GitHub?', 'fcb' ),
				'noCovers'        => __( 'Todos los libros con PDF ya tienen portada.', 'fcb' ),
				'coverDone'       => __( 'Portadas terminadas', 'fcb' ),
				'noDupes'         => __( 'No hay libros duplicados. 🎉', 'fcb' ),
				'noPlan'          => __( 'Todos los libros ya tienen colección.', 'fcb' ),
				'pickPdf'         => __( 'Elige primero un archivo PDF.', 'fcb' ),
				'needTitle'       => __( 'Escribe un título para la página.', 'fcb' ),
				'needText'        => __( 'Primero extrae el texto del PDF.', 'fcb' ),
				'keepLabel'       => __( 'Se conserva:', 'fcb' ),
				'applyRegexDone'  => __( 'Filtros aplicados.', 'fcb' ),
				'openEditor'      => __( 'Abrir en el editor', 'fcb' ),
				'preview'         => __( 'Vista previa', 'fcb' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'fcb_admin_assets' );

/* -------------------------------------------------------------------------
 * Datos del resumen
 * ---------------------------------------------------------------------- */

/**
 * Cuenta los libros que necesitan atención.
 */
function fcb_library_stats() {
	$ids = get_posts(
		array(
			'post_type'      => 'libro',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	$stats = array(
		'total'         => count( $ids ),
		'with_pdf'      => 0,
		'no_cover'      => 0,
		'no_pdf'        => 0,
		'no_collection' => 0,
		'no_date'       => 0,
		'no_cover_pdf'  => 0,
	);

	foreach ( $ids as $id ) {
		$pdf = (string) get_post_meta( $id, '_fcb_libro_pdf', true );
		if ( $pdf ) {
			$stats['with_pdf']++;
		} else {
			$stats['no_pdf']++;
		}
		if ( ! fcb_book_has_cover( $id ) ) {
			$stats['no_cover']++;
			if ( $pdf ) {
				$stats['no_cover_pdf']++;
			}
		}
		if ( ! has_term( '', 'categoria-libro', $id ) ) {
			$stats['no_collection']++;
		}
		if ( '' === (string) get_post_meta( $id, '_fcb_libro_date', true ) ) {
			$stats['no_date']++;
		}
	}

	return $stats;
}

function fcb_admin_tab_url( $tab, $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => FCB_ADMIN_SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
}

/* -------------------------------------------------------------------------
 * Renderizado
 * ---------------------------------------------------------------------- */

function fcb_render_admin_page() {
	$tabs    = array_filter(
		fcb_admin_tabs(),
		static function ( $tab ) {
			return current_user_can( $tab[1] );
		}
	);
	$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'resumen'; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( $tabs[ $current ] ) ) {
		$current = 'resumen';
	}
	?>
	<div class="wrap fcb-admin">
		<header class="fcb-admin__head">
			<div>
				<h1><?php esc_html_e( 'Biblioteca de la Fundación', 'fcb' ); ?></h1>
				<p><?php esc_html_e( 'Libros, premios y herramientas de la web, en un solo sitio.', 'fcb' ); ?></p>
			</div>
			<div class="fcb-admin__head-actions">
				<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=libro' ) ); ?>">
					<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Añadir libro', 'fcb' ); ?>
				</a>
			</div>
		</header>

		<nav class="fcb-tabs" aria-label="<?php esc_attr_e( 'Secciones del panel', 'fcb' ); ?>">
			<?php foreach ( $tabs as $slug => $tab ) : ?>
				<a href="<?php echo esc_url( fcb_admin_tab_url( $slug ) ); ?>" class="fcb-tabs__item<?php echo $slug === $current ? ' is-active' : ''; ?>"<?php echo $slug === $current ? ' aria-current="page"' : ''; ?>>
					<span class="dashicons <?php echo esc_attr( $tab[2] ); ?>" aria-hidden="true"></span><?php echo esc_html( $tab[0] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php
		if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification
			?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Cambios guardados.', 'fcb' ); ?></p></div>
		<?php endif; ?>

		<div class="fcb-panel">
			<?php call_user_func( 'fcb_admin_tab_' . $current ); ?>
		</div>
	</div>
	<?php
}

/**
 * Tarjeta genérica: título, descripción, cuerpo.
 */
function fcb_admin_card_open( $title, $desc = '', $icon = '', $classes = '' ) {
	?>
	<section class="fcb-card <?php echo esc_attr( $classes ); ?>">
		<header class="fcb-card__head">
			<?php if ( $icon ) : ?>
				<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<?php endif; ?>
			<div>
				<h2><?php echo esc_html( $title ); ?></h2>
				<?php if ( $desc ) : ?>
					<p><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
		</header>
		<div class="fcb-card__body">
	<?php
}

function fcb_admin_card_close() {
	echo '</div></section>';
}

/* ---- Resumen ---- */

function fcb_admin_tab_resumen() {
	$stats = fcb_library_stats();
	$list  = admin_url( 'edit.php?post_type=libro' );

	$issues = array(
		array(
			'count' => $stats['no_cover'],
			'label' => __( 'sin portada', 'fcb' ),
			'url'   => add_query_arg( 'fcb_filter', 'sin_portada', $list ),
			'fix'   => current_user_can( 'manage_options' ) ? fcb_admin_tab_url( 'mantenimiento' ) . '#portadas' : '',
			'fixl'  => __( 'Generar portadas', 'fcb' ),
		),
		array(
			'count' => $stats['no_pdf'],
			'label' => __( 'sin PDF (no se pueden leer)', 'fcb' ),
			'url'   => add_query_arg( 'fcb_filter', 'sin_pdf', $list ),
		),
		array(
			'count' => $stats['no_collection'],
			'label' => __( 'sin colección', 'fcb' ),
			'url'   => add_query_arg( 'fcb_filter', 'sin_coleccion', $list ),
			'fix'   => current_user_can( 'manage_options' ) ? fcb_admin_tab_url( 'mantenimiento' ) . '#colecciones' : '',
			'fixl'  => __( 'Organizar', 'fcb' ),
		),
		array(
			'count' => $stats['no_date'],
			'label' => __( 'sin fecha de publicación', 'fcb' ),
			'url'   => add_query_arg( 'fcb_filter', 'sin_fecha', $list ),
			'fix'   => current_user_can( 'manage_options' ) ? fcb_admin_tab_url( 'mantenimiento' ) . '#catalogo' : '',
			'fixl'  => __( 'Aplicar catálogo', 'fcb' ),
		),
	);
	$pending = array_filter(
		$issues,
		static function ( $i ) {
			return $i['count'] > 0;
		}
	);
	?>
	<div class="fcb-stats">
		<a class="fcb-stat" href="<?php echo esc_url( $list ); ?>">
			<strong><?php echo esc_html( $stats['total'] ); ?></strong><span><?php esc_html_e( 'libros publicados', 'fcb' ); ?></span>
		</a>
		<div class="fcb-stat fcb-stat--ok">
			<strong><?php echo esc_html( $stats['with_pdf'] ); ?></strong><span><?php esc_html_e( 'se pueden leer online', 'fcb' ); ?></span>
		</div>
		<a class="fcb-stat<?php echo $stats['no_cover'] ? ' fcb-stat--warn' : ' fcb-stat--ok'; ?>" href="<?php echo esc_url( add_query_arg( 'fcb_filter', 'sin_portada', $list ) ); ?>">
			<strong><?php echo esc_html( $stats['no_cover'] ); ?></strong><span><?php esc_html_e( 'sin portada', 'fcb' ); ?></span>
		</a>
		<a class="fcb-stat<?php echo $stats['no_collection'] ? ' fcb-stat--warn' : ' fcb-stat--ok'; ?>" href="<?php echo esc_url( add_query_arg( 'fcb_filter', 'sin_coleccion', $list ) ); ?>">
			<strong><?php echo esc_html( $stats['no_collection'] ); ?></strong><span><?php esc_html_e( 'sin colección', 'fcb' ); ?></span>
		</a>
	</div>

	<div class="fcb-grid">
		<?php
		fcb_admin_card_open( __( 'Qué conviene revisar', 'fcb' ), '', 'dashicons-flag' );
		if ( $pending ) :
			?>
			<ul class="fcb-todo">
				<?php foreach ( $pending as $issue ) : ?>
					<li>
						<span class="fcb-todo__count"><?php echo esc_html( $issue['count'] ); ?></span>
						<span class="fcb-todo__label"><?php echo esc_html( $issue['label'] ); ?></span>
						<a href="<?php echo esc_url( $issue['url'] ); ?>"><?php esc_html_e( 'Ver', 'fcb' ); ?></a>
						<?php if ( ! empty( $issue['fix'] ) ) : ?>
							<a class="button button-small" href="<?php echo esc_url( $issue['fix'] ); ?>"><?php echo esc_html( $issue['fixl'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="fcb-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Todo en orden: cada libro tiene portada, PDF, fecha y colección.', 'fcb' ); ?></p>
			<?php
		endif;
		fcb_admin_card_close();

		fcb_admin_card_open( __( 'Accesos rápidos', 'fcb' ), '', 'dashicons-admin-links' );
		?>
		<ul class="fcb-links">
			<li><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=libro' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Añadir un libro', 'fcb' ); ?></a></li>
			<li><a href="<?php echo esc_url( $list ); ?>"><span class="dashicons dashicons-list-view" aria-hidden="true"></span> <?php esc_html_e( 'Ver y editar todos los libros', 'fcb' ); ?></a></li>
			<li><a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=categoria-libro&post_type=libro' ) ); ?>"><span class="dashicons dashicons-category" aria-hidden="true"></span> <?php esc_html_e( 'Colecciones', 'fcb' ); ?></a></li>
			<li><a href="<?php echo esc_url( fcb_library_url() ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span> <?php esc_html_e( 'Ver la biblioteca en la web', 'fcb' ); ?></a></li>
			<li><a href="<?php echo esc_url( fcb_admin_tab_url( 'convocatorias' ) ); ?>"><span class="dashicons dashicons-awards" aria-hidden="true"></span> <?php esc_html_e( 'Estado de las convocatorias', 'fcb' ); ?></a></li>
		</ul>
		<?php fcb_admin_card_close(); ?>
	</div>

	<?php
	$convocatorias = fcb_get_convocatorias();
	if ( $convocatorias->have_posts() ) :
		fcb_admin_card_open( __( 'Convocatorias en portada', 'fcb' ), __( 'Así se ven ahora en la web.', 'fcb' ), 'dashicons-awards' );
		echo '<ul class="fcb-conv-summary">';
		foreach ( $convocatorias->posts as $post ) {
			echo '<li><strong>' . esc_html( get_the_title( $post ) ) . '</strong>' . fcb_convocatoria_badge( $post, true ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul><p><a class="button" href="' . esc_url( fcb_admin_tab_url( 'convocatorias' ) ) . '">' . esc_html__( 'Cambiar estado', 'fcb' ) . '</a></p>';
		fcb_admin_card_close();
	endif;
}

/* ---- Convocatorias ---- */

function fcb_admin_tab_convocatorias() {
	$convocatorias = fcb_get_convocatorias();

	if ( ! $convocatorias->have_posts() ) {
		echo '<p class="fcb-empty">' . esc_html__( 'No hay convocatorias publicadas. Crea una entrada y asígnale la categoría «Convocatorias».', 'fcb' ) . '</p>';
		return;
	}
	?>
	<p class="fcb-lead"><?php esc_html_e( 'Aquí decides qué etiqueta aparece en cada premio de la portada y en su página: «Plazo abierto», «Convocatoria 2026 cerrada · Prepárate para 2027»… Con el estado «Automático» se cierra sola al pasar la fecha límite.', 'fcb' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="fcb_save_convocatorias">
		<?php wp_nonce_field( 'fcb_save_convocatorias' ); ?>

		<div class="fcb-grid fcb-grid--conv">
			<?php
			foreach ( $convocatorias->posts as $post ) :
				$thumb = get_the_post_thumbnail_url( $post, 'medium_large' );
				?>
				<section class="fcb-card fcb-conv">
					<div class="fcb-conv__logo">
						<?php if ( $thumb ) : ?>
							<img src="<?php echo esc_url( $thumb ); ?>" alt="">
						<?php else : ?>
							<span><?php esc_html_e( 'Sin logo: ponlo como imagen destacada de la entrada.', 'fcb' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="fcb-card__body">
						<h2><?php echo esc_html( get_the_title( $post ) ); ?></h2>
						<p class="fcb-conv__preview"><?php echo fcb_convocatoria_badge( $post, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
						<?php fcb_convocatoria_fields( $post, 'fcb_conv[' . $post->ID . ']' ); ?>
						<p class="fcb-conv__links">
							<a href="<?php echo esc_url( get_edit_post_link( $post ) ); ?>"><?php esc_html_e( 'Editar texto de las bases', 'fcb' ); ?></a>
							·
							<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ver página', 'fcb' ); ?></a>
						</p>
					</div>
				</section>
			<?php endforeach; ?>
		</div>

		<p class="fcb-actions"><button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Guardar convocatorias', 'fcb' ); ?></button></p>
	</form>
	<?php
}

function fcb_save_convocatorias_handler() {
	check_admin_referer( 'fcb_save_convocatorias' );
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( esc_html__( 'No tienes permisos.', 'fcb' ), 403 );
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$input = isset( $_POST['fcb_conv'] ) ? (array) wp_unslash( $_POST['fcb_conv'] ) : array();
	foreach ( $input as $post_id => $fields ) {
		$post_id = absint( $post_id );
		if ( $post_id && fcb_is_convocatoria( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
			fcb_convocatoria_save_fields( $post_id, $fields );
		}
	}

	wp_safe_redirect( fcb_admin_tab_url( 'convocatorias', array( 'saved' => 1 ) ) );
	exit;
}
add_action( 'admin_post_fcb_save_convocatorias', 'fcb_save_convocatorias_handler' );

/* ---- Mantenimiento ---- */

function fcb_admin_tab_mantenimiento() {
	$caps = fcb_server_cover_capabilities();
	?>
	<div class="fcb-grid">
		<?php
		fcb_admin_card_open( __( 'Portadas desde el PDF', 'fcb' ), __( 'Crea la portada de cada libro que no la tenga usando la primera página de su PDF. Se hace en tu navegador, así que no depende del servidor.', 'fcb' ), 'dashicons-format-image' );
		?>
		<div id="portadas" data-fcb-tool="covers">
			<p><button type="button" class="button button-primary" data-fcb-run><?php esc_html_e( 'Generar portadas que faltan', 'fcb' ); ?></button></p>
			<div class="fcb-progress" hidden><div class="fcb-progress__bar"></div></div>
			<p class="fcb-status" role="status" aria-live="polite"></p>
			<ul class="fcb-log" hidden></ul>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: Imagick sí/no 2: exec sí/no */
						__( 'Respaldo en el servidor — Imagick: %1$s · exec: %2$s. Los PDF alojados en otro dominio no se pueden leer desde el navegador.', 'fcb' ),
						$caps['imagick'] ? __( 'sí', 'fcb' ) : __( 'no', 'fcb' ),
						$caps['exec'] ? __( 'sí', 'fcb' ) : __( 'no', 'fcb' )
					)
				);
				?>
			</p>
		</div>
		<?php
		fcb_admin_card_close();

		fcb_admin_card_open( __( 'Organizar en colecciones', 'fcb' ), __( 'Asigna colección (Revistas, Corazones, Capiteles…) a los libros que no tienen ninguna, según su título.', 'fcb' ), 'dashicons-category' );
		?>
		<div id="colecciones" data-fcb-tool="collections">
			<p><button type="button" class="button" data-fcb-run><?php esc_html_e( 'Ver propuesta', 'fcb' ); ?></button>
			<button type="button" class="button button-primary" data-fcb-apply hidden><?php esc_html_e( 'Aplicar propuesta', 'fcb' ); ?></button></p>
			<p class="fcb-status" role="status" aria-live="polite"></p>
			<ul class="fcb-log" hidden></ul>
		</div>
		<?php
		fcb_admin_card_close();

		fcb_admin_card_open( __( 'Catálogo oficial (fechas y enlaces)', 'fcb' ), __( 'Ordena los libros cronológicamente según la tabla oficial de Publicaciones: corrige fechas, añade los libros que falten y enlaza PDF conocidos.', 'fcb' ), 'dashicons-calendar-alt' );
		?>
		<div id="catalogo" data-fcb-tool="catalog">
			<p><button type="button" class="button" data-fcb-run><?php esc_html_e( 'Comprobar', 'fcb' ); ?></button>
			<button type="button" class="button button-primary" data-fcb-apply hidden><?php esc_html_e( 'Aplicar catálogo', 'fcb' ); ?></button></p>
			<p class="fcb-status" role="status" aria-live="polite"></p>
		</div>
		<?php
		fcb_admin_card_close();

		fcb_admin_card_open( __( 'Libros duplicados', 'fcb' ), __( 'Detecta libros repetidos (mismo título o mismo PDF). Se conserva el más completo y el resto va a la papelera, de donde se puede recuperar.', 'fcb' ), 'dashicons-admin-page' );
		?>
		<div id="duplicados" data-fcb-tool="dupes">
			<p><button type="button" class="button" data-fcb-run><?php esc_html_e( 'Buscar duplicados', 'fcb' ); ?></button>
			<button type="button" class="button button-primary" data-fcb-apply hidden><?php esc_html_e( 'Enviar marcados a la papelera', 'fcb' ); ?></button></p>
			<p class="fcb-status" role="status" aria-live="polite"></p>
			<ul class="fcb-log fcb-log--checks" hidden></ul>
		</div>
		<?php fcb_admin_card_close(); ?>
	</div>
	<?php
}

/* ---- Importar ---- */

function fcb_admin_tab_importar() {
	$legacy = (int) wp_count_posts( '3d-flip-book' )->publish;
	?>
	<div class="fcb-grid">
		<?php
		fcb_admin_card_open( __( 'Importar desde JSON', 'fcb' ), __( 'Para cargar muchos libros de una vez. Los que ya existan (mismo título o mismo PDF) se actualizan, no se duplican.', 'fcb' ), 'dashicons-upload', 'fcb-card--wide' );
		?>
		<div data-fcb-tool="import">
			<div class="fcb-split">
				<div>
					<label class="screen-reader-text" for="fcb-json"><?php esc_html_e( 'JSON de libros', 'fcb' ); ?></label>
					<textarea id="fcb-json" class="fcb-code" rows="12" spellcheck="false" placeholder='[
  {
    "title": "Revista Charín 17",
    "pdf": "https://…/charin-17.pdf",
    "cover": "https://…/portada.jpg",
    "edition": "2025",
    "date": "2025-09-01",
    "cat": "Revistas"
  }
]'></textarea>
					<p><button type="button" class="button button-primary" data-fcb-run><?php esc_html_e( 'Importar libros', 'fcb' ); ?></button></p>
					<p class="fcb-status" role="status" aria-live="polite"></p>
					<ul class="fcb-log" hidden></ul>
				</div>
				<div class="fcb-help">
					<h3><?php esc_html_e( 'Campos', 'fcb' ); ?></h3>
					<dl>
						<dt><code>title</code> <em><?php esc_html_e( 'obligatorio', 'fcb' ); ?></em></dt><dd><?php esc_html_e( 'Título del libro.', 'fcb' ); ?></dd>
						<dt><code>pdf</code></dt><dd><?php esc_html_e( 'URL del PDF; de él sale el visor de páginas y la descarga.', 'fcb' ); ?></dd>
						<dt><code>cover</code></dt><dd><?php esc_html_e( 'URL de la portada (se descarga a la mediateca). Si falta, genérala luego desde el PDF.', 'fcb' ); ?></dd>
						<dt><code>date</code> / <code>edition</code></dt><dd><?php esc_html_e( 'Fecha AAAA-MM-DD, y texto de edición. Sin fecha se usa el año que aparezca en la edición o el título.', 'fcb' ); ?></dd>
						<dt><code>cat</code></dt><dd><?php esc_html_e( 'Nombre de la colección (se crea si no existe).', 'fcb' ); ?></dd>
					</dl>
				</div>
			</div>
		</div>
		<?php
		fcb_admin_card_close();

		if ( $legacy > 0 ) :
			fcb_admin_card_open(
				__( 'Libros del plugin 3D FlipBook', 'fcb' ),
				/* translators: %d: número de flipbooks */
				sprintf( _n( 'Hay %d flipbook del plugin antiguo. Impórtalo a la biblioteca para poder desactivar el plugin.', 'Hay %d flipbooks del plugin antiguo. Impórtalos a la biblioteca para poder desactivar el plugin.', $legacy, 'fcb' ), $legacy ),
				'dashicons-book'
			);
			?>
			<div data-fcb-tool="legacy">
				<p><button type="button" class="button button-primary" data-fcb-run><?php esc_html_e( 'Importar flipbooks antiguos', 'fcb' ); ?></button></p>
				<p class="fcb-status" role="status" aria-live="polite"></p>
				<ul class="fcb-log" hidden></ul>
				<p class="description"><?php esc_html_e( 'Las direcciones /3d-flip-book/… antiguas redirigen solas al libro nuevo cuando el plugin se desactiva.', 'fcb' ); ?></p>
			</div>
			<?php
			fcb_admin_card_close();
		endif;
		?>
	</div>
	<?php
}

/* ---- Actividades ---- */

function fcb_admin_tab_actividades() {
	fcb_admin_card_open( __( 'Crear página de actividades desde un PDF', 'fcb' ), __( 'Sube la memoria anual en PDF, límpiala de cabeceras y números de página, y se crea una página editable en borrador.', 'fcb' ), 'dashicons-media-document', 'fcb-card--wide' );
	?>
	<div data-fcb-tool="actividad" class="fcb-steps">
		<ol class="fcb-stepper" aria-hidden="true"><li class="is-current">1 · <?php esc_html_e( 'PDF', 'fcb' ); ?></li><li>2 · <?php esc_html_e( 'Limpiar', 'fcb' ); ?></li><li>3 · <?php esc_html_e( 'Crear', 'fcb' ); ?></li></ol>

		<div class="fcb-step" data-step="1">
			<div class="fcb-field">
				<label for="fcb-act-file"><?php esc_html_e( 'Archivo PDF', 'fcb' ); ?></label>
				<input type="file" id="fcb-act-file" accept="application/pdf,.pdf">
			</div>
			<p><button type="button" class="button button-primary" data-fcb-extract><?php esc_html_e( 'Extraer texto', 'fcb' ); ?></button></p>
		</div>

		<div class="fcb-step" data-step="2" hidden>
			<div class="fcb-field">
				<label for="fcb-act-regex"><?php esc_html_e( 'Qué eliminar (una expresión regular por línea)', 'fcb' ); ?></label>
				<textarea id="fcb-act-regex" class="fcb-code" rows="4" spellcheck="false">/(?:página\s+)?\b\d+\s+(?:de|\/)\s+\d+\b/gi
/^.*memoria\s+de\s+actividades.*$/gim
/^\s*\d+\s*$/gm
/Fundación Conrado Blanco/gi</textarea>
				<p class="description"><?php esc_html_e( 'Por defecto quita «4 de 6», números sueltos y cabeceras repetidas.', 'fcb' ); ?></p>
			</div>
			<p><button type="button" class="button" data-fcb-clean><?php esc_html_e( 'Aplicar filtros', 'fcb' ); ?></button></p>
			<div class="fcb-field">
				<label for="fcb-act-text"><?php esc_html_e( 'Texto resultante (puedes corregirlo a mano)', 'fcb' ); ?></label>
				<textarea id="fcb-act-text" rows="14"></textarea>
				<p class="description"><?php esc_html_e( 'Las líneas cortas sin punto final se convertirán en títulos; el resto, en párrafos.', 'fcb' ); ?></p>
			</div>
		</div>

		<div class="fcb-step" data-step="3" hidden>
			<div class="fcb-split">
				<div class="fcb-field">
					<label for="fcb-act-title"><?php esc_html_e( 'Título de la página', 'fcb' ); ?></label>
					<input type="text" id="fcb-act-title" placeholder="<?php esc_attr_e( 'Ej.: 2026', 'fcb' ); ?>">
				</div>
				<div class="fcb-field">
					<label for="fcb-act-parent"><?php esc_html_e( 'Página superior (opcional)', 'fcb' ); ?></label>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'fcb-act-parent',
							'id'                => 'fcb-act-parent',
							'show_option_none'  => __( '— Ninguna —', 'fcb' ),
							'option_none_value' => '0',
						)
					);
					?>
				</div>
			</div>
			<p><label><input type="checkbox" id="fcb-act-menu" checked> <?php esc_html_e( 'Añadirla al desplegable «Actividades» del menú', 'fcb' ); ?></label></p>
			<p><button type="button" class="button button-primary button-large" data-fcb-create><?php esc_html_e( 'Crear página (borrador)', 'fcb' ); ?></button></p>
		</div>

		<p class="fcb-status" role="status" aria-live="polite"></p>
	</div>
	<?php
	fcb_admin_card_close();
}

/* ---- Sistema ---- */

function fcb_admin_tab_sistema() {
	$caps  = fcb_server_cover_capabilities();
	$theme = wp_get_theme();
	?>
	<div class="fcb-grid">
		<?php
		fcb_admin_card_open( __( 'Actualizar el tema', 'fcb' ), __( 'Descarga la última versión del tema desde el repositorio de GitHub. Además se actualiza sola una vez por semana.', 'fcb' ), 'dashicons-update' );
		?>
		<div data-fcb-tool="update">
			<p><button type="button" class="button button-primary" data-fcb-run><?php esc_html_e( 'Buscar e instalar actualización', 'fcb' ); ?></button></p>
			<p class="fcb-status" role="status" aria-live="polite"></p>
			<p class="description"><a href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=fcb_github_update_section' ) ); ?>"><?php esc_html_e( 'Token de GitHub (solo si el repositorio es privado)', 'fcb' ); ?></a></p>
		</div>
		<?php
		fcb_admin_card_close();

		fcb_admin_card_open( __( 'Estado del servidor', 'fcb' ), '', 'dashicons-info-outline' );
		$rows = array(
			__( 'Versión del tema', 'fcb' )         => $theme->get( 'Version' ),
			__( 'WordPress', 'fcb' )                => get_bloginfo( 'version' ),
			__( 'PHP', 'fcb' )                      => PHP_VERSION,
			__( 'Imagick (portadas)', 'fcb' )       => $caps['imagick'] ? '✔' : '✖',
			__( 'exec() (respaldo portadas)', 'fcb' ) => $caps['exec'] ? '✔' : '✖',
			__( 'pdftotext (actividades)', 'fcb' )  => $caps['pdftotext'] ? '✔' : '✖',
			__( 'Plugin 3D FlipBook', 'fcb' )       => post_type_exists( '3d-flip-book' ) ? __( 'activo — ya se puede desactivar', 'fcb' ) : __( 'desactivado', 'fcb' ),
		);
		echo '<table class="fcb-kv"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		fcb_admin_card_close();
		?>
	</div>
	<?php
}
