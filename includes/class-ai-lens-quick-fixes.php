<?php
/**
 * Quick fixes: the basic tags AI looks for, for sites without an SEO plugin.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a meta description, Open Graph tags and schema.org structured data
 * to the page header. Off by default. It switches itself off automatically
 * when an SEO plugin is active, so tags are never added twice, and it only
 * adds lines to <head>: it never changes your content or theme files.
 */
class AI_Lens_Quick_Fixes {

	/**
	 * Hooks up.
	 */
	public static function init() {
		add_action(
			'wp_head',
			function () {
				AI_Lens::safely( array( __CLASS__, 'output' ) );
			},
			2
		);
	}

	/**
	 * Name of an active SEO plugin, or '' if none was found.
	 *
	 * @return string
	 */
	public static function seo_plugin() {
		$checks = array(
			'Yoast SEO'          => defined( 'WPSEO_VERSION' ),
			'Rank Math'          => class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ),
			'All in One SEO'     => defined( 'AIOSEO_VERSION' ),
			'SEOPress'           => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework'  => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'Slim SEO'           => defined( 'SLIM_SEO_VER' ),
			'Squirrly SEO'       => defined( 'SQ_VERSION' ),
			'SmartCrawl'         => defined( 'SMARTCRAWL_VERSION' ),
			'Jetpack SEO'        => class_exists( 'Jetpack_SEO' ),
		);
		foreach ( $checks as $name => $active ) {
			if ( $active ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Whether quick fixes are active right now.
	 *
	 * @return bool
	 */
	public static function is_active() {
		$settings = AI_Lens_Settings::get();
		return ! empty( $settings['quick_fixes'] ) && '' === self::seo_plugin();
	}

	/**
	 * Prints the tags.
	 */
	public static function output() {
		if ( ! self::is_active() || is_feed() || is_404() || is_search() ) {
			return;
		}
		$settings = AI_Lens_Settings::get();
		$data     = self::page_data();
		if ( ! $data ) {
			return;
		}

		$lines = array( '<!-- AI Lens quick fixes -->' );

		if ( ! empty( $settings['fix_description'] ) && '' !== $data['description'] ) {
			$lines[] = '<meta name="description" content="' . esc_attr( $data['description'] ) . '" />';
		}

		if ( ! empty( $settings['fix_og'] ) ) {
			$og = array(
				'og:type'        => $data['type'],
				'og:title'       => $data['title'],
				'og:description' => $data['description'],
				'og:url'         => $data['url'],
				'og:site_name'   => get_bloginfo( 'name' ),
				'og:locale'      => get_locale(),
				'og:image'       => $data['image'],
			);
			foreach ( $og as $property => $value ) {
				if ( '' !== (string) $value ) {
					$attr    = in_array( $property, array( 'og:url', 'og:image' ), true ) ? esc_url( $value ) : esc_attr( $value );
					$lines[] = '<meta property="' . esc_attr( $property ) . '" content="' . $attr . '" />';
				}
			}
		}

		if ( ! empty( $settings['fix_schema'] ) ) {
			$schema = self::schema( $data );
			if ( $schema ) {
				// JSON_HEX_TAG stops any "</script>" inside a title from closing the tag.
				$lines[] = '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . '</script>';
			}
		}

		if ( count( $lines ) > 1 ) {
			echo implode( "\n", $lines ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value escaped above.
		}
	}

	/**
	 * Information about the current page.
	 *
	 * @return array|null
	 */
	private static function page_data() {
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
				return null;
			}
			$description = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( strip_shortcodes( $post->post_content ), 40, '' );
			return array(
				'kind'        => 'post' === $post->post_type ? 'article' : 'page',
				'type'        => 'post' === $post->post_type ? 'article' : 'website',
				'post'        => $post,
				'title'       => wp_strip_all_tags( get_the_title( $post ) ),
				'description' => self::clean_description( $description ),
				'url'         => (string) get_permalink( $post ),
				'image'       => has_post_thumbnail( $post ) ? (string) get_the_post_thumbnail_url( $post, 'full' ) : '',
			);
		}
		if ( is_front_page() || is_home() ) {
			return array(
				'kind'        => 'home',
				'type'        => 'website',
				'post'        => null,
				'title'       => get_bloginfo( 'name' ),
				'description' => self::clean_description( get_bloginfo( 'description' ) ),
				'url'         => home_url( '/' ),
				'image'       => (string) get_site_icon_url( 512 ),
			);
		}
		return null;
	}

	/**
	 * Makes a plain description of at most 160 characters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean_description( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 160 ) {
			$text = rtrim( mb_substr( $text, 0, 157 ) ) . '...';
		}
		return $text;
	}

	/**
	 * schema.org structured data for the page.
	 *
	 * @param array $data Page data.
	 * @return array|null
	 */
	private static function schema( $data ) {
		if ( 'home' === $data['kind'] ) {
			return array(
				'@context' => 'https://schema.org',
				'@type'    => 'WebSite',
				'name'     => $data['title'],
				'url'      => $data['url'],
			);
		}

		$post   = $data['post'];
		$schema = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'article' === $data['kind'] ? 'Article' : 'WebPage',
			'headline'         => function_exists( 'mb_substr' ) ? mb_substr( $data['title'], 0, 110 ) : $data['title'],
			'url'              => $data['url'],
			'mainEntityOfPage' => $data['url'],
			'datePublished'    => get_the_date( 'c', $post ),
			'dateModified'     => get_the_modified_date( 'c', $post ),
			'publisher'        => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
			),
		);
		if ( '' !== $data['description'] ) {
			$schema['description'] = $data['description'];
		}
		if ( '' !== $data['image'] ) {
			$schema['image'] = $data['image'];
		}
		if ( 'article' === $data['kind'] ) {
			$author = get_the_author_meta( 'display_name', (int) $post->post_author );
			if ( '' !== $author ) {
				$schema['author'] = array(
					'@type' => 'Person',
					'name'  => $author,
				);
			}
		}
		return $schema;
	}
}
