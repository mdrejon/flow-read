<?php
/**
 * TextExtractor – turns a post into clean, narratable text.
 *
 * Reads the post's own blocks (never `the_content`), so share buttons,
 * related-post widgets, ads and other plugins' output are never narrated.
 * Returns paragraphs separated by a blank line; the title comes first.
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextExtractor {

	/**
	 * Blocks that are never narrated.
	 */
	const SKIP_BLOCKS = [
		'core/code',
		'core/preformatted',
		'core/html',
		'core/embed',
		'core/image',
		'core/gallery',
		'core/video',
		'core/audio',
		'core/table',
		'core/buttons',
		'core/button',
		'core/shortcode',
		'core/file',
		'core/spacer',
		'core/separator',
		'core/more',
		'core/nextpage',
		'core/latest-posts',
		'core/search',
		'core/social-links',
		'flowread/voice-player',
	];

	/**
	 * Extract narratable text from a post.
	 *
	 * @param \WP_Post $post       Post.
	 * @param bool     $with_title Prepend the title.
	 * @return string Paragraphs separated by "\n\n".
	 */
	public static function from_post( \WP_Post $post, bool $with_title = true ): string {
		$parts = [];

		if ( $with_title ) {
			$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
			if ( '' !== $title ) {
				$parts[] = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}

		if ( has_blocks( $post->post_content ) ) {
			foreach ( parse_blocks( $post->post_content ) as $block ) {
				self::walk( $block, $parts );
			}
		} else {
			$parts = array_merge( $parts, self::html_to_paragraphs( $post->post_content ) );
		}

		return implode( "\n\n", $parts );
	}

	/**
	 * Walk a block tree.
	 *
	 * @param array $block Parsed block.
	 * @param array $parts Collected paragraphs (by reference).
	 */
	private static function walk( array $block, array &$parts ): void {
		$name = $block['blockName'] ?? null;

		if ( $name && in_array( $name, self::SKIP_BLOCKS, true ) ) {
			return;
		}

		// Opt-out: any block with the CSS class "no-tts".
		if ( ! empty( $block['attrs']['className'] ) && preg_match( '/(^|\s)no-tts(\s|$)/', $block['attrs']['className'] ) ) {
			return;
		}

		// Containers (group, columns, list, quote, details…): narrate their children only.
		if ( ! empty( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $inner ) {
				self::walk( $inner, $parts );
			}
			return;
		}

		$parts = array_merge( $parts, self::html_to_paragraphs( (string) ( $block['innerHTML'] ?? '' ) ) );
	}

	/**
	 * Convert an HTML fragment to clean paragraphs.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function html_to_paragraphs( string $html ): array {
		$html = strip_shortcodes( $html );
		$html = preg_replace( '#<(script|style|pre|code|figure|figcaption|table|noscript|iframe|svg|button)\b[^>]*>.*?</\1>#is', ' ', $html );
		$html = preg_replace( '#<\s*br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</\s*(p|h[1-6]|li|div|blockquote|section|article|tr|dd|dt|summary)\s*>#i', "\n\n", $html );

		$text = wp_strip_all_tags( (string) $html, false );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		$paragraphs = preg_split( '/\n\s*\n/u', $text );
		$clean      = [];

		foreach ( (array) $paragraphs as $paragraph ) {
			$paragraph = trim( preg_replace( '/\s+/u', ' ', $paragraph ) );
			if ( '' !== $paragraph ) {
				$clean[] = $paragraph;
			}
		}

		return $clean;
	}
}
