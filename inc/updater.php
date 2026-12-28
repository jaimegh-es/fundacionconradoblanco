<?php
/**
 * Actualización del tema desde GitHub (manual desde el panel y semanal por cron).
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clase para el control personalizado de botón de actualización desde GitHub.
 */
if ( class_exists( 'WP_Customize_Control' ) ) {
	class FCB_Customize_Update_Control extends WP_Customize_Control {
		public $type = 'github_update_button';

		public function render_content() {
			?>
			<span class="customize-control-title"><?php esc_html_e( 'Actualizar Tema desde GitHub', 'fcb' ); ?></span>
			<span class="description customize-control-description">
				<?php esc_html_e( 'Haz clic para buscar, descargar y auto-aplicar la versión más reciente del repositorio de GitHub.', 'fcb' ); ?>
			</span>
			<button type="button" class="button button-primary" id="fcb-github-update-btn" style="margin-top: 10px; width: 100%;">
				<?php esc_html_e( 'Buscar actualizaciones', 'fcb' ); ?>
			</button>
			<div id="fcb-update-status" style="margin-top: 10px; font-weight: bold; font-size: 11px; line-height: 1.4;"></div>

			<script type="text/javascript">
			jQuery(document).ready(function($) {
				$('#fcb-github-update-btn').on('click', function(e) {
					e.preventDefault();
					var $btn = $('#fcb-github-update-btn');
					var $status = $('#fcb-update-status');

					if ($btn.hasClass('disabled')) {
						return;
					}

					$btn.addClass('disabled').text('<?php esc_html_e( 'Actualizando...', 'fcb' ); ?>');
					$status.css('color', '#666').text('<?php esc_html_e( 'Conectando con GitHub y descargando archivos...', 'fcb' ); ?>');

					$.post(ajaxurl, {
						action: 'fcb_trigger_github_update',
						nonce: '<?php echo wp_create_nonce( "fcb_github_update_nonce" ); ?>'
					}, function(response) {
						$btn.removeClass('disabled').text('<?php esc_html_e( 'Buscar actualizaciones', 'fcb' ); ?>');
						if (response.success) {
							$status.css('color', '#0e943f').text(response.data);
							setTimeout(function() {
								window.parent.location.reload();
							}, 2000);
						} else {
							$status.css('color', '#dc3232').text(response.data);
						}
					}).fail(function() {
						$btn.removeClass('disabled').text('<?php esc_html_e( 'Buscar actualizaciones', 'fcb' ); ?>');
						$status.css('color', '#dc3232').text('<?php esc_html_e( 'Error de red al actualizar.', 'fcb' ); ?>');
					});
				});
			});
			</script>
			<?php
		}
	}
}

/**
 * AJAX Handler para actualización manual de GitHub.
 */
function fcb_trigger_github_update_ajax() {
	check_ajax_referer( 'fcb_github_update_nonce', 'nonce' );

	if ( ! current_user_can( 'update_themes' ) ) {
		wp_send_json_error( __( 'Permisos insuficientes.', 'fcb' ) );
	}

	$result = fcb_execute_silent_update();

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}

	wp_send_json_success( __( '¡Tema actualizado con éxito! Recargando panel...', 'fcb' ) );
}
add_action( 'wp_ajax_fcb_trigger_github_update', 'fcb_trigger_github_update_ajax' );

/**
 * Ejecutar la descarga y sobreescritura de actualización de forma silenciosa.
 */
function fcb_execute_silent_update() {
	$repo_owner = 'jaimegh-es';
	$repo_name  = 'fundacionconradoblanco';
	$branch     = 'main';
	
	$token = get_theme_mod( 'fcb_github_token', '' );
	$url   = "https://api.github.com/repos/{$repo_owner}/{$repo_name}/zipball/{$branch}";

	$args = array(
		'timeout' => 120,
		'headers' => array(
			'User-Agent' => 'WordPress-Theme-Updater',
			'Accept'     => 'application/vnd.github.v3+json',
		),
	);

	if ( ! empty( $token ) ) {
		$args['headers']['Authorization'] = 'token ' . $token;
	}

	$response = wp_remote_get( $url, $args );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = wp_remote_retrieve_response_code( $response );
	if ( $code !== 200 ) {
		return new WP_Error( 'http_error', sprintf( __( 'Error HTTP %d de GitHub. Verifica la conexión o el token.', 'fcb' ), $code ) );
	}

	$body = wp_remote_retrieve_body( $response );
	if ( empty( $body ) ) {
		return new WP_Error( 'empty_body', __( 'El archivo zip de actualización está vacío.', 'fcb' ) );
	}

	// Guardar temporalmente
	$temp_zip = wp_tempnam( 'theme_update_' );
	global $wp_filesystem;
	if ( empty( $wp_filesystem ) ) {
		require_once( ABSPATH . 'wp-admin/includes/file.php' );
		WP_Filesystem();
	}

	if ( ! $wp_filesystem->put_contents( $temp_zip, $body ) ) {
		return new WP_Error( 'write_error', __( 'No se pudo escribir el archivo zip temporal.', 'fcb' ) );
	}

	// Carpeta de extracción
	$temp_extract = get_temp_dir() . 'fcb_update_extract_' . time() . '/';
	wp_mkdir_p( $temp_extract );

	// Descomprimir
	$unzip_status = unzip_file( $temp_zip, $temp_extract );
	@unlink( $temp_zip );

	if ( is_wp_error( $unzip_status ) ) {
		$wp_filesystem->delete( $temp_extract, true );
		return $unzip_status;
	}

	// Buscar subdirectorio
	$subdirs = glob( $temp_extract . '*', GLOB_ONLYDIR );
	if ( empty( $subdirs ) ) {
		$wp_filesystem->delete( $temp_extract, true );
		return new WP_Error( 'invalid_zip', __( 'Estructura de zip de GitHub inválida.', 'fcb' ) );
	}

	$source_dir = $subdirs[0] . '/';
	$theme_dir  = get_template_directory() . '/';

	// Copiar archivos recursivamente
	$copy_status = copy_dir( $source_dir, $theme_dir );
	
	// Limpieza
	$wp_filesystem->delete( $temp_extract, true );

	if ( is_wp_error( $copy_status ) ) {
		return $copy_status;
	}

	flush_rewrite_rules();
	fcb_cleanup_files_htaccess();
	fcb_purge_page_cache();

	return true;
}

/**
 * Vacía la caché de páginas (LiteSpeed Cache, WP Rocket, W3TC, WP Super Cache,
 * WP Fastest Cache) para que un despliegue se vea al momento.
 */
function fcb_purge_page_cache() {
	do_action( 'litespeed_purge_all' );
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
	if ( function_exists( 'wpfc_clear_all_cache' ) ) {
		wpfc_clear_all_cache( true );
	}
}

/**
 * Despliegue manual (FTP, zip): al detectar una versión nueva del tema, refresca
 * enlaces permanentes (CPT «libro») y vacía la caché una sola vez.
 */
function fcb_on_new_version() {
	if ( get_option( 'fcb_deployed_version' ) === FCB_VERSION ) {
		return;
	}
	update_option( 'fcb_deployed_version', FCB_VERSION, false );
	flush_rewrite_rules( false );
	fcb_purge_page_cache();
}
add_action( 'init', 'fcb_on_new_version', 99 );

/**
 * Planificación de Cron Semanal para Actualización Automática.
 */
function fcb_schedule_weekly_update() {
	if ( ! wp_next_scheduled( 'fcb_weekly_github_update' ) ) {
		wp_schedule_event( time(), 'weekly', 'fcb_weekly_github_update' );
	}
}
add_action( 'wp', 'fcb_schedule_weekly_update' );

function fcb_run_weekly_github_update() {
	// Ejecutar la actualización en segundo plano
	fcb_execute_silent_update();
}
add_action( 'fcb_weekly_github_update', 'fcb_run_weekly_github_update' );
