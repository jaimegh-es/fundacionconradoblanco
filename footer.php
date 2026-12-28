<?php
/**
 * Pie del tema.
 *
 * @package fcb
 */
?>
</div><!-- #content -->

<footer class="site-footer" role="contentinfo">
	<div class="container site-footer__inner">
		<p class="site-footer__brand"><?php bloginfo( 'name' ); ?></p>

		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'primary',
				'container'      => false,
				'depth'          => 1,
				'fallback_cb'    => false,
			)
		);
		?>

		<div class="site-footer__social">
			<?php foreach ( fcb_footer_social() as $net ) : ?>
				<a href="<?php echo esc_url( $net['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $net['label'] ); ?>">
					<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr( $net['path'] ); ?>"></path></svg>
				</a>
			<?php endforeach; ?>
		</div>

		<p class="site-footer__copy">
			&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?> | Web mantenida y diseñada por <a href="https://inled.es" target="_blank" rel="noopener noreferrer">Inled Group</a>
		</p>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
