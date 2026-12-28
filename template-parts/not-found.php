<?php
/**
 * Mensaje cuando WordPress no encuentra lo que se pedía (404, búsquedas y
 * archivos vacíos).
 *
 * @package fcb
 */
?>
<section class="not-found">
	<div class="container">
		<h1 class="not-found__title"><?php esc_html_e( 'No hemos encontrado lo que buscabas', 'fcb' ); ?></h1>
		<a class="btn btn--green" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Ir al inicio', 'fcb' ); ?></a>
	</div>
</section>
