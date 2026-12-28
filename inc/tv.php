<?php
/**
 * Fundación TV: últimos vídeos del canal de YouTube.
 *
 * Se leen en el servidor (feed RSS oficial del canal, sin claves de API ni
 * servicios de terceros), se guardan en caché y se pintan con carátula y título
 * propios. Al pulsar uno se reproduce dentro de la web (assets/js/tv.js).
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function fcb_youtube_channel_id() {
	$id = get_theme_mod( 'fcb_youtube_channel_id', '' );
	return $id ? $id : 'UCnUwBTXcKoNd55YP977t9Dg';
}

function fcb_youtube_channel_url() {
	$url = get_theme_mod( 'fcb_social_youtube', '' );
	return $url ? $url : 'https://www.youtube.com/@fundacionconradoblanco';
}

/**
 * Vídeos del canal, más recientes primero.
 *
 * @param int $limit Máximo de vídeos (el feed ofrece 15).
 * @return array[] id, title, date (timestamp), url, thumb
 */
function fcb_get_tv_videos( $limit = 12 ) {
	$cache_key = 'fcb_tv_videos_v1';
	$videos    = get_transient( $cache_key );

	if ( ! is_array( $videos ) ) {
		$videos = fcb_fetch_tv_videos();
		if ( $videos ) {
			set_transient( $cache_key, $videos, 2 * HOUR_IN_SECONDS );
			update_option( 'fcb_tv_videos_stale', $videos, false );
		} else {
			// Si YouTube no responde, se sirve la última copia buena durante 15 min más.
			$videos = get_option( 'fcb_tv_videos_stale', array() );
			set_transient( $cache_key, is_array( $videos ) ? $videos : array(), 15 * MINUTE_IN_SECONDS );
		}
	}

	return array_slice( (array) $videos, 0, $limit );
}

function fcb_fetch_tv_videos() {
	$response = wp_remote_get(
		'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( fcb_youtube_channel_id() ),
		array(
			'timeout'    => 8,
			'user-agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
		)
	);
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}

	$prev = libxml_use_internal_errors( true );
	$xml  = simplexml_load_string( wp_remote_retrieve_body( $response ), 'SimpleXMLElement', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	if ( ! $xml || ! isset( $xml->entry ) ) {
		return array();
	}

	$videos = array();
	foreach ( $xml->entry as $entry ) {
		$yt = $entry->children( 'yt', true );
		$id = (string) $yt->videoId;
		if ( ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
			continue;
		}
		$videos[] = array(
			'id'    => $id,
			'title' => wp_strip_all_tags( (string) $entry->title ),
			'date'  => (int) strtotime( (string) $entry->published ),
			'url'   => 'https://www.youtube.com/watch?v=' . $id,
			'thumb' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
		);
	}

	usort(
		$videos,
		static function ( $a, $b ) {
			return $b['date'] - $a['date'];
		}
	);

	return $videos;
}
