<?php
/**
 * Fundación Conrado Blanco - funciones del tema.
 *
 * Este fichero solo contiene la configuración base y los ayudantes de portada;
 * cada área vive en su módulo dentro de /inc.
 *
 * @package fcb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FCB_VERSION', '1.5.0' );

foreach ( array( 'books', 'covers', 'catalog', 'convocatorias', 'tv', 'facebook', 'files', 'updater' ) as $fcb_module ) {
	require_once get_template_directory() . '/inc/' . $fcb_module . '.php';
}
if ( is_admin() ) {
	require_once get_template_directory() . '/inc/admin-ajax.php';
	require_once get_template_directory() . '/inc/admin-page.php';
}
unset( $fcb_module );

/* -------------------------------------------------------------------------
 * Configuración base
 * ---------------------------------------------------------------------- */

function fcb_setup() {
	load_theme_textdomain( 'fcb', get_template_directory() . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'customize-selective-refresh-widgets' );
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 110,
			'width'       => 220,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );

	register_nav_menus( array( 'primary' => __( 'Menú principal', 'fcb' ) ) );
}
add_action( 'after_setup_theme', 'fcb_setup' );

/**
 * Versión de un recurso del tema (fecha de modificación → caché al día).
 */
function fcb_asset_version( $relative_path ) {
	$file = get_template_directory() . '/' . ltrim( $relative_path, '/' );
	return file_exists( $file ) ? (string) filemtime( $file ) : FCB_VERSION;
}

/**
 * URL del listado de noticias (página «Noticias», que incluye todas las entradas
 * que no son convocatorias, tengan o no categoría).
 */
function fcb_news_url() {
	$page = get_page_by_path( 'noticias' );
	return $page ? get_permalink( $page ) : home_url( '/noticias/' );
}

/**
 * ¿Estamos en la página de biblioteca o publicaciones?
 */
function fcb_is_library_page() {
	return is_page_template( 'template-library.php' ) || is_page( array( 'biblioteca', 'publicaciones' ) );
}

/**
 * Estilos y scripts.
 */
function fcb_assets() {
	$uri = get_template_directory_uri();

	// El visor de libros es una pantalla aparte, con sus propios recursos.
	if ( is_singular( 'libro' ) ) {
		wp_enqueue_style( 'fcb-reader', $uri . '/assets/css/reader.css', array(), fcb_asset_version( 'assets/css/reader.css' ) );
		wp_enqueue_script( 'fcb-pageflip', $uri . '/assets/vendor/pageflip/page-flip.browser.js', array(), '2.0.7', true );
		wp_enqueue_script( 'fcb-reader', $uri . '/assets/js/reader.js', array( 'fcb-pageflip' ), fcb_asset_version( 'assets/js/reader.js' ), true );
		return;
	}

	wp_enqueue_style( 'fcb-fonts', 'https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;600;700;800&display=swap', array(), null );
	wp_enqueue_style( 'fcb-style', get_stylesheet_uri(), array( 'fcb-fonts' ), fcb_asset_version( 'style.css' ) );
	wp_enqueue_script( 'lucide-icons', 'https://unpkg.com/lucide@1.96.0/dist/umd/lucide.min.js', array(), '1.96.0', true );
	wp_enqueue_script( 'fcb-nav', $uri . '/assets/js/nav.js', array( 'lucide-icons' ), fcb_asset_version( 'assets/js/nav.js' ), true );

	if ( is_front_page() || fcb_is_library_page() ) {
		wp_enqueue_script( 'fcb-scrollhint', $uri . '/assets/js/scrollhint.js', array(), fcb_asset_version( 'assets/js/scrollhint.js' ), true );
	}
	if ( is_front_page() ) {
		wp_enqueue_script( 'fcb-carousel', $uri . '/assets/js/carousel.js', array(), fcb_asset_version( 'assets/js/carousel.js' ), true );
		wp_enqueue_script( 'fcb-tv', $uri . '/assets/js/tv.js', array(), fcb_asset_version( 'assets/js/tv.js' ), true );
	}
	if ( fcb_is_library_page() ) {
		wp_enqueue_script( 'fcb-library', $uri . '/assets/js/library.js', array( 'lucide-icons' ), fcb_asset_version( 'assets/js/library.js' ), true );
	}
}
add_action( 'wp_enqueue_scripts', 'fcb_assets' );

/**
 * El visor usa módulos ES (pdf.js 4): el script del lector se marca como module.
 */
function fcb_reader_script_type( $tag, $handle, $src ) {
	if ( 'fcb-reader' === $handle ) {
		return '<script type="module" src="' . esc_url( $src ) . '" id="fcb-reader-js"></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
	}
	return $tag;
}
add_filter( 'script_loader_tag', 'fcb_reader_script_type', 10, 3 );

/**
 * En el visor no se muestra la barra de administración (ocupa la pantalla).
 */
function fcb_hide_admin_bar_in_reader( $show ) {
	return is_singular( 'libro' ) ? false : $show;
}
add_filter( 'show_admin_bar', 'fcb_hide_admin_bar_in_reader' );

/**
 * Marca HTML con clase .js antes del primer paint para que el CSS solo oculte
 * estados de animación cuando hay JavaScript disponible (evita FOUC sin JS).
 */
function fcb_js_flag() {
	echo '<script>document.documentElement.classList.add("js");</script>';
}
add_action( 'wp_head', 'fcb_js_flag', 1 );

function fcb_excerpt_length() {
	return 24;
}
add_filter( 'excerpt_length', 'fcb_excerpt_length' );

/* -------------------------------------------------------------------------
 * Personalizador
 * ---------------------------------------------------------------------- */

function fcb_customize_register( $wp_customize ) {
	$wp_customize->add_section(
		'fcb_home',
		array(
			'title'    => __( 'Portada', 'fcb' ),
			'priority' => 30,
		)
	);
	$wp_customize->add_section(
		'fcb_social',
		array(
			'title'    => __( 'Redes sociales', 'fcb' ),
			'priority' => 31,
		)
	);

	$text_fields = array(
		'fcb_hero_title'         => __( 'Título del hero', 'fcb' ),
		'fcb_hero_subtitle'      => __( 'Subtítulo del hero', 'fcb' ),
		'fcb_hero_btn_text'      => __( 'Texto del primer botón del hero', 'fcb' ),
		'fcb_hero_btn_url'       => __( 'URL del primer botón del hero (por defecto, convocatorias)', 'fcb' ),
		'fcb_hero_btn2_text'     => __( 'Texto del botón de biblioteca', 'fcb' ),
		'fcb_hero_btn2_url'      => __( 'URL del botón de biblioteca (por defecto, /biblioteca/)', 'fcb' ),
		'fcb_section_concursos'  => __( 'Título sección convocatorias', 'fcb' ),
		'fcb_section_noticias'   => __( 'Título sección noticias', 'fcb' ),
		'fcb_section_paginas'    => __( 'Título sección «La Fundación»', 'fcb' ),
		'fcb_section_tv'         => __( 'Título sección vídeos (por defecto, Fundación TV)', 'fcb' ),
		'fcb_youtube_channel_id' => __( 'ID del canal de YouTube (UC…)', 'fcb' ),
		'fcb_section_facebook'   => __( 'Título sección Facebook (por defecto, Lo último en Facebook)', 'fcb' ),
		'fcb_fb_page_id'         => __( 'Facebook: ID de la página (para mostrar sus publicaciones)', 'fcb' ),
	);
	foreach ( $text_fields as $id => $label ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'label'   => $label,
				'section' => 'fcb_home',
			)
		);
	}

	$wp_customize->add_setting( 'fcb_fb_token', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
	$wp_customize->add_control(
		'fcb_fb_token',
		array(
			'label'       => __( 'Facebook: token de acceso de la página', 'fcb' ),
			'description' => __( 'Token de página de larga duración con permiso de lectura de publicaciones (Meta for Developers). Sin él, la sección solo muestra un enlace a la página.', 'fcb' )
				. ( get_option( 'fcb_fb_last_error' ) ? ' ' . sprintf( /* translators: %s: error de Facebook */ __( 'Último error de Facebook: %s', 'fcb' ), esc_html( get_option( 'fcb_fb_last_error' ) ) ) : '' ),
			'section'     => 'fcb_home',
			'type'        => 'password',
		)
	);

	$wp_customize->add_setting( 'fcb_hero_video', array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ) );
	$wp_customize->add_control(
		'fcb_hero_video',
		array(
			'label'       => __( 'URL del video de fondo del hero', 'fcb' ),
			'description' => __( 'Si se deja vacío se usa assets/video.mp4 del tema.', 'fcb' ),
			'section'     => 'fcb_home',
			'type'        => 'url',
		)
	);

	$wp_customize->add_setting( 'fcb_section_libros_show', array( 'default' => true, 'sanitize_callback' => 'fcb_sanitize_checkbox' ) );
	$wp_customize->add_control(
		'fcb_section_libros_show',
		array(
			'label'   => __( 'Mostrar sección de libros en portada', 'fcb' ),
			'section' => 'fcb_home',
			'type'    => 'checkbox',
		)
	);
	$wp_customize->add_setting( 'fcb_section_libros_title', array( 'default' => 'Biblioteca y Publicaciones', 'sanitize_callback' => 'sanitize_text_field' ) );
	$wp_customize->add_control(
		'fcb_section_libros_title',
		array(
			'label'   => __( 'Título de la sección de libros', 'fcb' ),
			'section' => 'fcb_home',
			'type'    => 'text',
		)
	);
	$wp_customize->add_setting( 'fcb_section_libros_url', array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ) );
	$wp_customize->add_control(
		'fcb_section_libros_url',
		array(
			'label'   => __( 'URL de destino para ver todos los libros', 'fcb' ),
			'section' => 'fcb_home',
			'type'    => 'url',
		)
	);

	$social_fields = array(
		'fcb_social_facebook'  => __( 'Facebook', 'fcb' ),
		'fcb_social_instagram' => __( 'Instagram', 'fcb' ),
		'fcb_social_youtube'   => __( 'YouTube', 'fcb' ),
		'fcb_social_x'         => __( 'X (Twitter)', 'fcb' ),
	);
	foreach ( $social_fields as $id => $label ) {
		$wp_customize->add_setting( $id, array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ) );
		$wp_customize->add_control(
			$id,
			array(
				'label'   => $label,
				'section' => 'fcb_social',
				'type'    => 'url',
			)
		);
	}

	// Actualización desde GitHub.
	$wp_customize->add_section(
		'fcb_github_update_section',
		array(
			'title'    => __( 'Actualizaciones del Tema', 'fcb' ),
			'priority' => 200,
		)
	);
	$wp_customize->add_setting( 'fcb_github_token', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
	$wp_customize->add_control(
		'fcb_github_token',
		array(
			'label'       => __( 'Token de Acceso Personal (GitHub)', 'fcb' ),
			'description' => __( 'Requerido solo si el repositorio git es privado.', 'fcb' ),
			'section'     => 'fcb_github_update_section',
			'type'        => 'password',
		)
	);
	$wp_customize->add_setting( 'fcb_github_trigger_update', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
	$wp_customize->add_control(
		new FCB_Customize_Update_Control(
			$wp_customize,
			'fcb_github_trigger_update',
			array(
				'section'  => 'fcb_github_update_section',
				'settings' => 'fcb_github_trigger_update',
			)
		)
	);
}
add_action( 'customize_register', 'fcb_customize_register' );

function fcb_sanitize_checkbox( $checked ) {
	return (bool) $checked;
}

/* -------------------------------------------------------------------------
 * Portada: textos, hero y redes
 * ---------------------------------------------------------------------- */

function fcb_hero_title() {
	$title = get_theme_mod( 'fcb_hero_title', '' );
	return $title ? $title : get_bloginfo( 'name' );
}

function fcb_hero_subtitle() {
	$subtitle = get_theme_mod( 'fcb_hero_subtitle', '' );
	return $subtitle ? $subtitle : get_bloginfo( 'description' );
}

function fcb_hero_button_text() {
	$text = get_theme_mod( 'fcb_hero_btn_text', '' );
	return $text ? $text : __( 'Ver convocatorias', 'fcb' );
}

/**
 * Botones del hero: [texto, url, icono, estilo]. El primero lleva a las
 * convocatorias; el segundo, a la biblioteca.
 */
function fcb_hero_buttons( $first_convocatoria_url = '' ) {
	$buttons = array();

	$url1 = get_theme_mod( 'fcb_hero_btn_url', '' );
	if ( ! $url1 ) {
		$url1 = $first_convocatoria_url ? $first_convocatoria_url : '#convocatorias';
	}
	$buttons[] = array( fcb_hero_button_text(), $url1, 'award', 'primary' );

	$url2 = get_theme_mod( 'fcb_hero_btn2_url', '' );
	$buttons[] = array(
		get_theme_mod( 'fcb_hero_btn2_text', '' ) ? get_theme_mod( 'fcb_hero_btn2_text', '' ) : __( 'Biblioteca', 'fcb' ),
		$url2 ? $url2 : fcb_library_url(),
		'book-open',
		'secondary',
	);

	return $buttons;
}

/**
 * Divide un texto en palabras envueltas para la animación de entrada
 * (cada palabra sube con desenfoque de forma escalonada vía --wi).
 */
function fcb_split_words( $text ) {
	$words = array_values( array_filter( preg_split( '/\s+/', trim( (string) $text ) ) ) );
	if ( empty( $words ) ) {
		return '';
	}

	$html  = '';
	$count = count( $words );
	foreach ( $words as $i => $word ) {
		$html .= '<span class="word"><span class="word-inner" style="--wi:' . (int) $i . '">' . esc_html( $word ) . '</span></span>';
		if ( $i < $count - 1 ) {
			$html .= ' ';
		}
	}
	return $html;
}

/**
 * Video de fondo del hero: ajuste personalizado o assets/video.mp4 del tema.
 */
function fcb_hero_video_url() {
	$custom = get_theme_mod( 'fcb_hero_video', '' );
	if ( $custom ) {
		return $custom;
	}
	return file_exists( get_template_directory() . '/assets/video.mp4' ) ? get_template_directory_uri() . '/assets/video.mp4' : '';
}

/**
 * Redes sociales configuradas desde el personalizador.
 */
function fcb_social_networks() {
	$networks = array(
		'facebook'  => array(
			'label' => __( 'Facebook', 'fcb' ),
			'mod'   => 'fcb_social_facebook',
			'path'  => 'M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z',
		),
		'instagram' => array(
			'label' => __( 'Instagram', 'fcb' ),
			'mod'   => 'fcb_social_instagram',
			'path'  => 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z',
		),
		'youtube'   => array(
			'label' => __( 'YouTube', 'fcb' ),
			'mod'   => 'fcb_social_youtube',
			'path'  => 'M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z',
		),
		'x'         => array(
			'label' => __( 'X (Twitter)', 'fcb' ),
			'mod'   => 'fcb_social_x',
			'path'  => 'M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z',
		),
	);
	return $networks;
}

/**
 * Redes con URL configurada en el personalizador.
 */
function fcb_social_links() {
	$networks = fcb_social_networks();

	$links = array();
	foreach ( $networks as $key => $network ) {
		$url = get_theme_mod( $network['mod'], '' );
		if ( $url ) {
			$links[ $key ]        = $network;
			$links[ $key ]['url'] = $url;
		}
	}
	return $links;
}

/* -------------------------------------------------------------------------
 * Sección «La Fundación» de la portada
 * ---------------------------------------------------------------------- */

/**
 * Tarjetas de «La Fundación»: cada elemento de primer nivel del menú que sea
 * una página, o un grupo con subpáginas (como «Actividades», que es un enlace
 * vacío con un año por hijo). Así la portada ofrece todo lo que ofrece el menú.
 *
 * @return array[] title, url, excerpt, children[{title,url}], years(bool)
 */
function fcb_get_fundacion_cards() {
	$locations = get_nav_menu_locations();
	$menu_id   = isset( $locations['primary'] ) ? (int) $locations['primary'] : 0;
	$items     = $menu_id ? wp_get_nav_menu_items( $menu_id ) : array();
	$cards     = array();

	if ( ! empty( $items ) ) {
		$children = array();
		foreach ( $items as $item ) {
			$children[ (int) $item->menu_item_parent ][] = $item;
		}

		foreach ( $children[0] ?? array() as $item ) {
			$title = trim( wp_strip_all_tags( $item->title ) );
			if ( preg_match( '/^(inicio|convocatorias|concursos)$/i', $title ) ) {
				continue; // tienen su propia sección o no aportan.
			}

			$subs = array();
			foreach ( $children[ $item->ID ] ?? array() as $child ) {
				$subs[] = (object) array(
					'title' => trim( wp_strip_all_tags( $child->title ) ),
					'url'   => $child->url,
				);
			}

			$is_page = ( 'page' === $item->object );
			$has_url = $item->url && '#' !== $item->url;
			if ( empty( $subs ) && ! $has_url ) {
				continue; // sin enlace ni subpáginas no hay nada que mostrar.
			}

			$excerpt = '';
			if ( $is_page ) {
				$page = get_post( $item->object_id );
				if ( ! $page || 'publish' !== $page->post_status ) {
					continue;
				}
				$excerpt = get_the_excerpt( $page );
			}

			$years = ! empty( $subs ) && count( $subs ) === count( array_filter( $subs, static function ( $s ) {
				return (bool) preg_match( '/^(19|20)\d{2}$/', $s->title );
			} ) );
			if ( $years ) {
				usort(
					$subs,
					static function ( $a, $b ) {
						return (int) $b->title - (int) $a->title;
					}
				);
			}

			$url = $item->url;
			if ( ! $url || '#' === $url ) {
				$url = $subs ? $subs[0]->url : '';
			}

			$cards[] = array(
				'title'    => $title,
				'url'      => $url,
				'excerpt'  => $excerpt,
				'children' => $subs,
				'years'    => $years,
			);
		}
	}

	if ( count( $cards ) < 3 ) {
		$cards = array();
		foreach ( array( 'la-fundacion', 'publicaciones', 'biblioteca', 'contacto' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				$cards[] = array(
					'title'    => get_the_title( $page ),
					'url'      => get_permalink( $page ),
					'excerpt'  => get_the_excerpt( $page ),
					'children' => array(),
					'years'    => false,
				);
			}
		}
	}

	return $cards;
}


/**
 * Redes del pie: las del personalizador o, si no hay ninguna, Facebook y YouTube de la Fundación.
 */
function fcb_footer_social() {
	$links = fcb_social_links();
	if ( $links ) {
		return $links;
	}
	$networks                       = fcb_social_networks();
	$links['facebook']              = $networks['facebook'];
	$links['facebook']['url']       = 'https://www.facebook.com/fundacionconradoblanco/';
	$links['youtube']               = $networks['youtube'];
	$links['youtube']['url']        = 'https://www.youtube.com/@fundacionconradoblanco';
	return $links;
}

/**
 * Título de la portada: solo el nombre del sitio, sin repetirlo con el lema
 * ("Fundación Conrado Blanco - Fundación Conrado Blanco"). El resto de páginas
 * siguen como "Título - Fundación Conrado Blanco".
 */
function fcb_front_page_title( $parts ) {
	if ( is_front_page() || is_home() && ! is_paged() && ! get_option( 'page_for_posts' ) ) {
		$parts = array( 'title' => get_bloginfo( 'name', 'display' ) );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'fcb_front_page_title' );

/**
 * Con Yoast SEO activo, el título lo decide Yoast y no el filtro de WordPress:
 * se fuerza también ahí (portada = solo el nombre del sitio).
 */
function fcb_front_page_yoast_title( $title ) {
	return is_front_page() ? get_bloginfo( 'name', 'display' ) : $title;
}
add_filter( 'wpseo_title', 'fcb_front_page_yoast_title' );
