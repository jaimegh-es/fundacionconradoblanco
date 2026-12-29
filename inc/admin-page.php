<?php
/**
 * Panel "Biblioteca": una página de inicio sencilla con lo que se usa de
 * verdad (añadir libro, gestionar libros, eventos) y dos herramientas:
 * Convocatorias (estado de cada premio) y Actividades (página desde un PDF).
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FCB_ADMIN_SLUG        = 'fcb-gestion-biblioteca';
const FCB_ADMIN_SLUG_CONV   = 'fcb-convocatorias';
const FCB_ADMIN_SLUG_ACTIVI = 'fcb-actividades';

function fcb_admin_menu() {
	add_menu_page(
		__( 'Biblioteca de la Fundación', 'fcb' ),
		__( 'Biblioteca', 'fcb' ),
		'edit_others_posts',
		FCB_ADMIN_SLUG,
		'fcb_render_admin_home',
		'dashicons-book-alt',
		5
	);
}
// Antes de que WordPress cuelgue el CPT "libro" como submenú.
add_action( 'admin_menu', 'fcb_admin_menu', 5 );

/**
 * Submenús: Inicio (el propio menú), los del tipo "libro" y las dos herramientas.
 */
function fcb_admin_submenus() {
	global $submenu;
	if ( isset( $submenu[ FCB_ADMIN_SLUG ][0] ) ) {
		$submenu[ FCB_ADMIN_SLUG ][0][0] = __( 'Inicio', 'fcb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}
	add_submenu_page( FCB_ADMIN_SLUG, __( 'Convocatorias', 'fcb' ), __( 'Convocatorias', 'fcb' ), 'edit_others_posts', FCB_ADMIN_SLUG_CONV, 'fcb_render_admin_convocatorias' );
	add_submenu_page( FCB_ADMIN_SLUG, __( 'Actividades', 'fcb' ), __( 'Actividades', 'fcb' ), 'edit_pages', FCB_ADMIN_SLUG_ACTIVI, 'fcb_render_admin_actividades' );
}
add_action( 'admin_menu', 'fcb_admin_submenus', 99 );

function fcb_admin_assets() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! in_array( $page, array( FCB_ADMIN_SLUG, FCB_ADMIN_SLUG_CONV, FCB_ADMIN_SLUG_ACTIVI ), true ) ) {
		return;
	}

	$dir = get_template_directory_uri();
	wp_enqueue_style( 'fcb-admin', $dir . '/assets/admin/fcb-admin.css', array(), fcb_asset_version( 'assets/admin/fcb-admin.css' ) );

	if ( FCB_ADMIN_SLUG_ACTIVI === $page ) {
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
					'working'      => __( 'Trabajando…', 'fcb' ),
					'networkError' => __( 'Error de conexión. Inténtalo de nuevo.', 'fcb' ),
					'pickPdf'      => __( 'Elige primero un archivo PDF.', 'fcb' ),
					'needTitle'    => __( 'Escribe un título para la página.', 'fcb' ),
					'needText'     => __( 'Primero sube el PDF para sacar el texto.', 'fcb' ),
					'reading'      => __( 'Leyendo el PDF…', 'fcb' ),
					'noText'       => __( 'Este PDF no tiene texto (puede ser un escaneo).', 'fcb' ),
					'openEditor'   => __( 'Abrir en el editor', 'fcb' ),
					'preview'      => __( 'Vista previa', 'fcb' ),
				),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'fcb_admin_assets' );

/* -------------------------------------------------------------------------
 * Estructura común
 * ---------------------------------------------------------------------- */

function fcb_admin_shell_open( $title, $lead = '', $back = true ) {
	?>
	<div class="wrap fcb-admin">
		<header class="fcb-admin__head">
			<?php if ( $back ) : ?>
				<a class="fcb-admin__back" href="<?php echo esc_url( admin_url( 'admin.php?page=' . FCB_ADMIN_SLUG ) ); ?>">← <?php esc_html_e( 'Inicio', 'fcb' ); ?></a>
			<?php endif; ?>
			<h1><?php echo esc_html( $title ); ?></h1>
			<?php if ( $lead ) : ?>
				<p><?php echo esc_html( $lead ); ?></p>
			<?php endif; ?>
		</header>
	<?php
}

function fcb_admin_shell_close() {
	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Inicio
 * ---------------------------------------------------------------------- */

function fcb_render_admin_home() {
	$tiles = array(
		array(
			'icon'    => 'dashicons-plus-alt2',
			'title'   => __( 'Añadir un libro', 'fcb' ),
			'text'    => __( 'Sube el PDF y la portada se prepara sola.', 'fcb' ),
			'url'     => admin_url( 'post-new.php?post_type=libro' ),
			'primary' => true,
		),
		array(
			'icon'  => 'dashicons-book-alt',
			'title' => __( 'Gestionar libros', 'fcb' ),
			'text'  => __( 'Buscar, corregir, cambiar la portada o borrar.', 'fcb' ),
			'url'   => admin_url( 'edit.php?post_type=libro' ),
		),
	);

	if ( post_type_exists( 'tribe_events' ) ) {
		$tiles[] = array(
			'icon'  => 'dashicons-calendar-alt',
			'title' => __( 'Eventos', 'fcb' ),
			'text'  => __( 'Crear y editar los eventos de la agenda.', 'fcb' ),
			'url'   => admin_url( 'edit.php?post_type=tribe_events' ),
			'extra' => array( __( 'Añadir evento', 'fcb' ) => admin_url( 'post-new.php?post_type=tribe_events' ) ),
		);
	}

	$tiles[] = array(
		'icon'  => 'dashicons-awards',
		'title' => __( 'Convocatorias', 'fcb' ),
		'text'  => __( '«Plazo abierto» o «cerrada» en cada premio.', 'fcb' ),
		'url'   => admin_url( 'admin.php?page=' . FCB_ADMIN_SLUG_CONV ),
	);
	if ( current_user_can( 'edit_pages' ) ) {
		$tiles[] = array(
			'icon'  => 'dashicons-media-document',
			'title' => __( 'Actividades', 'fcb' ),
			'text'  => __( 'Crear la página de una memoria anual desde su PDF.', 'fcb' ),
			'url'   => admin_url( 'admin.php?page=' . FCB_ADMIN_SLUG_ACTIVI ),
		);
	}

	fcb_admin_shell_open( __( 'Biblioteca de la Fundación', 'fcb' ), __( '¿Qué quieres hacer?', 'fcb' ), false );
	?>
	<div class="fcb-tiles">
		<?php foreach ( $tiles as $tile ) : ?>
			<div class="fcb-tile<?php echo ! empty( $tile['primary'] ) ? ' fcb-tile--primary' : ''; ?>">
				<a class="fcb-tile__main" href="<?php echo esc_url( $tile['url'] ); ?>">
					<span class="dashicons <?php echo esc_attr( $tile['icon'] ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( $tile['title'] ); ?></strong>
					<span><?php echo esc_html( $tile['text'] ); ?></span>
				</a>
				<?php foreach ( ! empty( $tile['extra'] ) ? $tile['extra'] : array() as $label => $url ) : ?>
					<a class="fcb-tile__extra" href="<?php echo esc_url( $url ); ?>">+ <?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<p class="fcb-admin__foot"><a href="<?php echo esc_url( fcb_library_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ver la biblioteca en la web ↗', 'fcb' ); ?></a></p>
	<?php
	fcb_admin_shell_close();
}

/* -------------------------------------------------------------------------
 * Convocatorias
 * ---------------------------------------------------------------------- */

function fcb_render_admin_convocatorias() {
	$convocatorias = fcb_get_convocatorias();

	fcb_admin_shell_open( __( 'Convocatorias', 'fcb' ), __( 'Decide qué etiqueta aparece en cada premio de la portada y en su página. Con «Automático» se cierra sola al pasar la fecha límite.', 'fcb' ) );

	if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Cambios guardados.', 'fcb' ); ?></p></div>
		<?php
	endif;

	if ( ! $convocatorias->have_posts() ) {
		echo '<p>' . esc_html__( 'No hay convocatorias publicadas. Crea una entrada y asígnale la categoría «Convocatorias».', 'fcb' ) . '</p>';
		fcb_admin_shell_close();
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="fcb_save_convocatorias">
		<?php wp_nonce_field( 'fcb_save_convocatorias' ); ?>

		<div class="fcb-grid">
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
	fcb_admin_shell_close();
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

	wp_safe_redirect( admin_url( 'admin.php?page=' . FCB_ADMIN_SLUG_CONV . '&saved=1' ) );
	exit;
}
add_action( 'admin_post_fcb_save_convocatorias', 'fcb_save_convocatorias_handler' );

/* -------------------------------------------------------------------------
 * Actividades: página desde un PDF
 * ---------------------------------------------------------------------- */

function fcb_render_admin_actividades() {
	fcb_admin_shell_open( __( 'Actividades', 'fcb' ), __( 'Sube la memoria anual en PDF y se crea una página editable en borrador. Las cabeceras repetidas y los números de página se quitan solos.', 'fcb' ) );
	?>
	<section class="fcb-card" data-fcb-tool="actividad">
		<div class="fcb-card__body">
			<div class="fcb-step" data-step="1">
				<h2>1 · <?php esc_html_e( 'PDF de la memoria', 'fcb' ); ?></h2>
				<p><input type="file" id="fcb-act-file" accept="application/pdf,.pdf"></p>
				<div class="fcb-progress" hidden><div class="fcb-progress__bar"></div></div>
			</div>

			<div class="fcb-step" data-step="2" hidden>
				<h2>2 · <?php esc_html_e( 'Texto de la página', 'fcb' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Revísalo y corrígelo si hace falta. Las líneas cortas sin punto final serán títulos; el resto, párrafos.', 'fcb' ); ?></p>
				<textarea id="fcb-act-text" rows="16" class="large-text"></textarea>
			</div>

			<div class="fcb-step" data-step="3" hidden>
				<h2>3 · <?php esc_html_e( 'Crear la página', 'fcb' ); ?></h2>
				<div class="fcb-book__row">
					<div class="fcb-field fcb-field--grow">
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
	</section>
	<?php
	fcb_admin_shell_close();
}
