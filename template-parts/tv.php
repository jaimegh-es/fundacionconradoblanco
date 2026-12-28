<?php
/**
 * Fundación TV: carátulas de los últimos vídeos; al pulsar, se reproducen
 * dentro de la web (assets/js/tv.js) en lugar de salir a YouTube.
 *
 * @package fcb
 */

$videos  = fcb_get_tv_videos( 12 );
$title   = get_theme_mod( 'fcb_section_tv', '' );
$title   = $title ? $title : __( 'Fundación TV', 'fcb' );
$channel = fcb_youtube_channel_url();
$visible = 6;
?>
<section class="section section--tv" id="fundacion-tv">
	<div class="container">
		<header class="section-head section-head--row">
			<h2 class="section-title"><?php echo fcb_split_words( $title ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
			<a class="text-link" href="<?php echo esc_url( $channel ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Canal de YouTube', 'fcb' ); ?><i data-lucide="arrow-up-right" aria-hidden="true"></i></a>
		</header>

		<?php if ( $videos ) : ?>
			<div class="tv-grid" data-tv-grid>
				<?php foreach ( $videos as $i => $video ) : ?>
					<a class="tv-card<?php echo $i >= $visible ? ' is-extra' : ''; ?>"
						href="<?php echo esc_url( $video['url'] ); ?>"
						data-tv-id="<?php echo esc_attr( $video['id'] ); ?>"
						data-tv-title="<?php echo esc_attr( $video['title'] ); ?>"
						<?php echo $i >= $visible ? 'hidden' : ''; ?>>
						<span class="tv-card__thumb">
							<img src="<?php echo esc_url( $video['thumb'] ); ?>" alt="" loading="lazy" decoding="async" width="480" height="360">
							<span class="tv-card__play" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.14v13.72a1 1 0 0 0 1.5.86l11.04-6.86a1 1 0 0 0 0-1.72L9.5 4.28A1 1 0 0 0 8 5.14z"/></svg></span>
						</span>
						<span class="tv-card__info">
							<span class="tv-card__title"><?php echo esc_html( $video['title'] ); ?></span>
							<?php if ( $video['date'] ) : ?>
								<time class="tv-card__date" datetime="<?php echo esc_attr( gmdate( 'Y-m-d', $video['date'] ) ); ?>"><?php echo esc_html( date_i18n( 'j \d\e F \d\e Y', $video['date'] ) ); ?></time>
							<?php endif; ?>
						</span>
					</a>
				<?php endforeach; ?>
			</div>

			<?php if ( count( $videos ) > $visible ) : ?>
				<div class="tv-more">
					<button type="button" class="btn btn--outline" data-tv-more><?php esc_html_e( 'Ver más vídeos', 'fcb' ); ?></button>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<div class="tv-empty">
				<p><?php esc_html_e( 'Ahora mismo no podemos mostrar los vídeos aquí, pero puedes verlos todos en nuestro canal.', 'fcb' ); ?></p>
				<a class="btn btn--red" href="<?php echo esc_url( $channel ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ir al canal de YouTube', 'fcb' ); ?></a>
			</div>
		<?php endif; ?>
	</div>

	<div class="tv-modal" data-tv-modal hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Reproductor de vídeo', 'fcb' ); ?>">
		<div class="tv-modal__backdrop" data-tv-close></div>
		<div class="tv-modal__panel">
			<button type="button" class="tv-modal__close" data-tv-close aria-label="<?php esc_attr_e( 'Cerrar vídeo', 'fcb' ); ?>"><i data-lucide="x" aria-hidden="true"></i></button>
			<div class="tv-modal__frame" data-tv-frame></div>
			<div class="tv-modal__bar">
				<h3 class="tv-modal__title" data-tv-title></h3>
				<div class="tv-modal__nav">
					<button type="button" class="tv-modal__step" data-tv-prev aria-label="<?php esc_attr_e( 'Vídeo anterior', 'fcb' ); ?>"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
					<button type="button" class="tv-modal__step" data-tv-next aria-label="<?php esc_attr_e( 'Vídeo siguiente', 'fcb' ); ?>"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
				</div>
			</div>
		</div>
	</div>
</section>
