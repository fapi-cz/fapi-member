<?php
if (!defined('ABSPATH')) {
	exit;
}
?>
<!doctype html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?php echo esc_html(get_bloginfo('name')) . ' – ' . esc_html__('Výběr úrovně', 'fapi-member'); ?></title>
	<?php wp_head() ?>
</head>
<body class="FapiLevelSelection">
<div id="Wrapper">
    <h1><?php echo esc_html__('Výběr sekce', 'fapi-member'); ?></h1>
    <p><?php echo esc_html__('Prosím, zvolte jednu ze stránek, kam chcete vstoupit', 'fapi-member'); ?></p>
    <div class="pages">
		<?php
		$fapiMemberPages = get_posts([
			'post_type' =>  FapiMember\Utils\PostTypeHelper::getSupportedPostTypes(),
			'post__in'  => array_values($pages),
			'orderby'   => 'post_title',
			'order'     => 'ASC'
		]);

		foreach ($fapiMemberPages as $fapiMemberPage) {
			if (has_excerpt($fapiMemberPage)) {
				$fapiMemberExcerpt = get_the_excerpt($fapiMemberPage);
			} else {
				$fapiMemberText = strip_shortcodes(
					wp_strip_all_tags(
						get_the_content(null, null, $fapiMemberPage)
					)
				);
				$fapiMemberExcerpt = str_starts_with($fapiMemberText, '[') ? '' : wp_trim_words($fapiMemberText, 16, '');
			}

			?>
            <div>
				<?php
				if (has_post_thumbnail($fapiMemberPage)) {
					echo wp_kses_post(get_the_post_thumbnail($fapiMemberPage, 'fapi-member-level-selection'));
				} else {
					echo '<div class="thumbPlaceholder"></div>';
				}
				?>
                <h3><?php echo esc_html(get_the_title($fapiMemberPage)); ?></h3>
                <p>
					<?php echo esc_html($fapiMemberExcerpt); ?>
                </p>
                <div class="actions">
                    <a href="<?php echo esc_url(get_permalink($fapiMemberPage)); ?>"><?php echo esc_html__('Vstoupit', 'fapi-member'); ?></a>
                </div>
            </div>
		<?php } ?>
    </div>
</div>
<?php wp_footer(); ?>
</body>
</html>
