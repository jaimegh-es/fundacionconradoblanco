<?php
/**
 * Entrada individual (noticias; los premios usan su propia presentación).
 *
 * @package fcb
 */

get_header();
?>

<?php
while ( have_posts() ) :
	the_post();

	if ( fcb_is_convocatoria() ) {
		get_template_part( 'template-parts/premio' );
		continue;
	}
	?>
	<div class="container blog-list">
		<article <?php post_class( 'entry' ); ?>>
			<header class="entry-header">
				<h1 class="entry-title"><?php the_title(); ?></h1>
				<div class="entry-meta">
					<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
				</div>
			</header>

			<?php if ( has_post_thumbnail() ) : ?>
				<div class="entry-thumb"><?php the_post_thumbnail( 'full' ); ?></div>
			<?php endif; ?>

			<div class="entry-content">
				<?php
				the_content();
				wp_link_pages();
				?>
			</div>

			<?php get_template_part( 'template-parts/share' ); ?>

			<div class="entry-links">
				<a class="btn btn--outline back-link" href="<?php echo esc_url( fcb_news_url() ); ?>">&larr; <?php esc_html_e( 'Todas las noticias', 'fcb' ); ?></a>
			</div>
		</article>
	</div>
<?php endwhile; ?>

<?php
get_footer();
