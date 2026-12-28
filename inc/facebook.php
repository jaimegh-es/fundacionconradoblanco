<?php
/**
 * Publicaciones de Facebook en la portada.
 *
 * Se piden desde el servidor a la API oficial de Meta (Graph API) y se pintan
 * como HTML normal de la web. Así no dependen de ningún script ni iframe de
 * Facebook y los bloqueadores de anuncios no las pueden ocultar.
 *
 * Necesita, en Personalizar → Portada:
 *  - El ID de la página de Facebook.
 *  - Un token de acceso de página (de larga duración) con permiso de lectura.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ajustes guardados en el personalizador.
 *
 * @return array{page_id:string,token:string,page_url:string}
 */
function fcb_facebook_settings() {
	$page_url = get_theme_mod( 'fcb_social_facebook', '' );
	return array(
		'page_id'  => trim( (string) get_theme_mod( 'fcb_fb_page_id', '' ) ),
		'token'    => trim( (string) get_theme_mod( 'fcb_fb_token', '' ) ),
		'page_url' => $page_url ? $page_url : 'https://www.facebook.com/fundacionconradoblanco/',
	);
}

/**
 * Últimas publicaciones. Cacheadas 30 minutos; si Facebook falla se sirve la
 * última copia buena. Devuelve un array vacío si no está configurado.
 *
 * @param int $limit Número máximo.
 * @return array<int,array{id:string,text:string,image:string,url:string,date:int}>
 */
function fcb_get_facebook_posts( $limit = 10 ) {
	$cached = get_transient( 'fcb_fb_posts_v1' );
	if ( is_array( $cached ) ) {
		return array_slice( $cached, 0, $limit );
	}

	$settings = fcb_facebook_settings();
	if ( '' === $settings['page_id'] || '' === $settings['token'] ) {
		return array();
	}

	$posts = fcb_fetch_facebook_posts( $settings, max( $limit, 12 ) );
	if ( null === $posts ) {
		$stale = get_option( 'fcb_fb_posts_stale', array() );
		set_transient( 'fcb_fb_posts_v1', is_array( $stale ) ? $stale : array(), 5 * MINUTE_IN_SECONDS ); // reintenta pronto.
		return is_array( $stale ) ? array_slice( $stale, 0, $limit ) : array();
	}

	set_transient( 'fcb_fb_posts_v1', $posts, 30 * MINUTE_IN_SECONDS );
	update_option( 'fcb_fb_posts_stale', $posts, false );
	return array_slice( $posts, 0, $limit );
}

/**
 * Pide las publicaciones a la Graph API.
 *
 * @param array $settings Ajustes.
 * @param int   $limit    Número de publicaciones.
 * @return array|null Lista, o null si la petición falla.
 */
function fcb_fetch_facebook_posts( $settings, $limit ) {
	$url = add_query_arg(
		array(
			'fields'       => 'id,message,full_picture,permalink_url,created_time',
			'limit'        => (int) $limit,
			'access_token' => $settings['token'],
		),
		'https://graph.facebook.com/v21.0/' . rawurlencode( $settings['page_id'] ) . '/posts'
	);

	$response = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0 ) );
	if ( is_wp_error( $response ) ) {
		update_option( 'fcb_fb_last_error', $response->get_error_message(), false );
		return null;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
		$message = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
		update_option( 'fcb_fb_last_error', sanitize_text_field( $message ), false );
		return null;
	}
	delete_option( 'fcb_fb_last_error' );

	$posts = array();
	foreach ( $body['data'] as $item ) {
		$text  = isset( $item['message'] ) ? trim( wp_strip_all_tags( (string) $item['message'] ) ) : '';
		$image = isset( $item['full_picture'] ) ? esc_url_raw( (string) $item['full_picture'] ) : '';
		$link  = isset( $item['permalink_url'] ) ? esc_url_raw( (string) $item['permalink_url'] ) : '';
		if ( ( '' === $text && '' === $image ) || '' === $link ) {
			continue;
		}
		$posts[] = array(
			'id'    => (string) ( $item['id'] ?? '' ),
			'text'  => $text,
			'image' => $image,
			'url'   => $link,
			'date'  => isset( $item['created_time'] ) ? (int) strtotime( (string) $item['created_time'] ) : 0,
		);
	}

	return $posts;
}

/**
 * Vacía la caché al cambiar los ajustes de Facebook en el personalizador.
 */
function fcb_facebook_flush_cache() {
	delete_transient( 'fcb_fb_posts_v1' );
}
add_action( 'customize_save_after', 'fcb_facebook_flush_cache' );
