<?php
/**
 * Player – renders the frontend audio player (auto-insert, shortcode and block).
 *
 * Two modes:
 *   studio – a generated, encrypted MP3 exists; the URL is fetched securely on play.
 *   device – no studio audio; the reader's device voice reads the text (Web Speech API).
 *
 * The HTML never contains an audio URL.
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Player {

	/**
	 * Player skins.
	 *
	 * @return array<string,string>
	 */
	public static function skins(): array {
		return [
			'card'    => __( 'Card', 'flowread' ),
			'minimal' => __( 'Minimal', 'flowread' ),
			'bar'     => __( 'Bar', 'flowread' ),
			'pill'    => __( 'Pill', 'flowread' ),
		];
	}

	/**
	 * Header icons.
	 *
	 * @return array<string,string>
	 */
	public static function icons(): array {
		return [
			'headphones' => __( 'Headphones', 'flowread' ),
			'speaker'    => __( 'Speaker', 'flowread' ),
			'microphone' => __( 'Microphone', 'flowread' ),
			'waveform'   => __( 'Waveform', 'flowread' ),
			'book'       => __( 'Book', 'flowread' ),
			'none'       => __( 'No icon', 'flowread' ),
		];
	}

	/**
	 * Inline SVG for an icon (24×24, currentColor).
	 *
	 * @param string $name Icon key.
	 */
	public static function svg( string $name ): string {
		$paths = [
			'headphones' => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="7" rx="1.5"/><rect x="17" y="14" width="4" height="7" rx="1.5"/>',
			'speaker'    => '<path d="M11 5 6 9H3v6h3l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/>',
			'microphone' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0"/><path d="M12 18v3"/>',
			'waveform'   => '<path d="M3 12h2M7 8v8M11 5v14M15 9v6M19 7v10M21 12h0"/>',
			'book'       => '<path d="M4 5.5C4 4.7 4.7 4 5.5 4H10a2 2 0 0 1 2 2v13a2 2 0 0 0-2-2H5.5C4.7 17 4 16.3 4 15.5z"/><path d="M20 5.5c0-.8-.7-1.5-1.5-1.5H14a2 2 0 0 0-2 2v13a2 2 0 0 1 2-2h4.5c.8 0 1.5-.7 1.5-1.5z"/>',
			'play'       => '<path d="M8 5.5v13l11-6.5z" fill="currentColor" stroke="none"/>',
			'pause'      => '<rect x="6.5" y="5" width="4" height="14" rx="1" fill="currentColor" stroke="none"/><rect x="13.5" y="5" width="4" height="14" rx="1" fill="currentColor" stroke="none"/>',
			'back'       => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><text x="12" y="15.5" font-size="7.5" text-anchor="middle" fill="currentColor" stroke="none" font-family="system-ui,sans-serif" font-weight="700">10</text>',
			'forward'    => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/><text x="12" y="15.5" font-size="7.5" text-anchor="middle" fill="currentColor" stroke="none" font-family="system-ui,sans-serif" font-weight="700">10</text>',
			'close'      => '<path d="M18 6 6 18M6 6l12 12"/>',
		];

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="frvn-svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed SVG markup for wp_kses.
	 *
	 * @return array
	 */
	public static function kses(): array {
		$attrs = [
			'class' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true,
			'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true, 'focusable' => true,
			'd' => true, 'x' => true, 'y' => true, 'rx' => true, 'font-size' => true, 'text-anchor' => true,
			'font-family' => true, 'font-weight' => true,
		];
		return [ 'svg' => $attrs, 'path' => $attrs, 'rect' => $attrs, 'text' => $attrs ];
	}

	/**
	 * Echo an SVG icon safely.
	 *
	 * @param string $name Icon key.
	 */
	public static function icon( string $name ): void {
		echo wp_kses( self::svg( $name ), self::kses() );
	}

	/**
	 * Render the player for a post.
	 *
	 * @param \WP_Post $post      Post.
	 * @param array    $overrides Optional: skin, label.
	 * @return string HTML or '' when nothing to play.
	 */
	public static function render( \WP_Post $post, array $overrides = [] ): string {
		$opts = VoiceNarrator::get_option();
		$meta = Audio::get( $post->ID );

		if ( $meta ) {
			$mode     = 'studio';
			$duration = (float) ( $meta['duration'] ?? 0 );
			$lang     = (string) ( $meta['lang'] ?? '' );
			$text     = null;
		} elseif ( 'device' === $opts['fallback'] ) {
			$mode     = 'device';
			$plain    = TextExtractor::from_post( $post );
			if ( '' === trim( $plain ) ) {
				return '';
			}
			$detected = LanguageDetector::for_post( $post, $plain );
			$lang     = $detected['code'];
			$words    = count( preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY ) );
			$duration = $words / 150 * 60;
			$text     = [
				'tag'        => LanguageRegistry::tag( $lang ),
				'paragraphs' => explode( "\n\n", $plain ),
			];
		} else {
			return '';
		}

		$skin  = isset( $overrides['skin'] ) && isset( self::skins()[ $overrides['skin'] ] ) ? $overrides['skin'] : $opts['player_skin'];
		$label = isset( $overrides['label'] ) && '' !== $overrides['label'] ? $overrides['label'] : $opts['player_label'];

		$prefs  = get_post_meta( $post->ID, VoiceNarrator::META_PREFS, true );
		$gender = is_array( $prefs ) && ! empty( $prefs['gender'] ) ? $prefs['gender'] : $opts['voice_gender'];

		$minutes = max( 1, (int) round( $duration / 60 ) );
		/* translators: %d: minutes */
		$listen = sprintf( _n( '%d min listen', '%d min listen', $minutes, 'flowread' ), $minutes );

		ob_start();
		self::markup(
			[
				'post'     => $post->ID,
				'mode'     => $mode,
				'skin'     => $skin,
				'label'    => $label,
				'listen'   => $listen,
				'duration' => $duration,
				'gender'   => $gender,
				'lang'     => $lang ? LanguageRegistry::tag( $lang ) : '',
				'text'     => $text,
				'opts'     => $opts,
			]
		);
		return (string) ob_get_clean();
	}

	/**
	 * Inline CSS custom properties from settings.
	 *
	 * @param array $opts Settings.
	 */
	public static function style_vars( array $opts ): string {
		$vars = [
			'--frvn-accent' => $opts['accent_color'],
			'--frvn-bg'     => $opts['bg_color'],
			'--frvn-text'   => $opts['text_color'],
			'--frvn-track'  => $opts['track_color'],
			'--frvn-radius' => absint( $opts['radius'] ) . 'px',
		];
		$out = '';
		foreach ( $vars as $name => $value ) {
			$out .= $name . ':' . $value . ';';
		}
		return $out;
	}

	/**
	 * Print player markup (also used by the admin live preview).
	 *
	 * @param array $a Arguments.
	 */
	public static function markup( array $a ): void {
		$opts    = $a['opts'];
		$classes = [
			'frvn',
			'frvn--' . $a['skin'],
			'frvn--' . $a['mode'],
			! empty( $opts['shadow'] ) ? 'frvn--shadow' : '',
			! empty( $opts['theme_font'] ) ? 'frvn--theme-font' : '',
		];
		?>
		<div class="<?php echo esc_attr( implode( ' ', array_filter( $classes ) ) ); ?>"
			style="<?php echo esc_attr( self::style_vars( $opts ) ); ?>"
			data-frvn
			data-post="<?php echo esc_attr( $a['post'] ); ?>"
			data-mode="<?php echo esc_attr( $a['mode'] ); ?>"
			data-duration="<?php echo esc_attr( round( (float) $a['duration'], 1 ) ); ?>"
			data-gender="<?php echo esc_attr( $a['gender'] ); ?>"
			data-lang="<?php echo esc_attr( $a['lang'] ); ?>"
			role="region"
			aria-label="<?php echo esc_attr( $a['label'] ); ?>">

			<button type="button" class="frvn__play" data-frvn-play aria-label="<?php esc_attr_e( 'Play', 'flowread' ); ?>">
				<span class="frvn__play-icon"><?php self::icon( 'play' ); ?></span>
				<span class="frvn__pause-icon"><?php self::icon( 'pause' ); ?></span>
				<span class="frvn__spinner" aria-hidden="true"></span>
			</button>

			<div class="frvn__body">
				<div class="frvn__head">
					<?php if ( 'none' !== $opts['player_icon'] ) : ?>
						<span class="frvn__icon"><?php self::icon( $opts['player_icon'] ); ?></span>
					<?php endif; ?>
					<span class="frvn__label"><?php echo esc_html( $a['label'] ); ?></span>
					<?php if ( ! empty( $opts['show_duration'] ) ) : ?>
						<span class="frvn__meta"><?php echo esc_html( $a['listen'] ); ?></span>
					<?php endif; ?>
				</div>

				<div class="frvn__progress" data-frvn-progress role="slider" tabindex="0"
					aria-label="<?php esc_attr_e( 'Seek', 'flowread' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="0:00">
					<span class="frvn__fill" data-frvn-fill></span>
					<span class="frvn__knob"></span>
				</div>

				<div class="frvn__controls">
					<span class="frvn__time"><span data-frvn-current>0:00</span><span class="frvn__sep"> / </span><span data-frvn-total><?php echo esc_html( Audio::format_duration( (float) $a['duration'] ) ); ?></span></span>
					<span class="frvn__buttons">
						<?php if ( ! empty( $opts['skip_control'] ) ) : ?>
							<button type="button" class="frvn__btn" data-frvn-back aria-label="<?php esc_attr_e( 'Back 10 seconds', 'flowread' ); ?>"><?php self::icon( 'back' ); ?></button>
							<button type="button" class="frvn__btn" data-frvn-forward aria-label="<?php esc_attr_e( 'Forward 10 seconds', 'flowread' ); ?>"><?php self::icon( 'forward' ); ?></button>
						<?php endif; ?>
						<?php if ( ! empty( $opts['speed_control'] ) ) : ?>
							<button type="button" class="frvn__btn frvn__speed" data-frvn-speed aria-label="<?php esc_attr_e( 'Playback speed', 'flowread' ); ?>">1×</button>
						<?php endif; ?>
					</span>
				</div>
				<p class="frvn__error" data-frvn-error hidden></p>
			</div>

			<?php if ( 'device' === $a['mode'] && is_array( $a['text'] ) ) : ?>
				<script type="application/json" data-frvn-text><?php echo wp_json_encode( $a['text'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ); ?></script>
			<?php endif; ?>
		</div>
		<?php
	}
}
