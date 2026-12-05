<?php
/**
 * ListColumn – "Listen" column + row action in the posts list of enabled post types.
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ListColumn {

	/**
	 * Hook up (admin only).
	 */
	public function __construct() {
		add_action( 'admin_init', [ $this, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	/**
	 * Register column hooks for each enabled post type.
	 */
	public function register(): void {
		if ( ! VoiceNarrator::is_enabled() ) {
			return;
		}
		foreach ( (array) VoiceNarrator::get_option( 'post_types' ) as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", [ $this, 'add_column' ] );
			add_action( "manage_{$post_type}_posts_custom_column", [ $this, 'render_column' ], 10, 2 );
		}
		add_filter( 'post_row_actions', [ $this, 'row_action' ], 10, 2 );
		add_filter( 'page_row_actions', [ $this, 'row_action' ], 10, 2 );
	}

	/**
	 * Insert the column after Tags (or after Title when there are no tags).
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_column( array $columns ): array {
		$label = '<span class="frvn-col-head" title="' . esc_attr__( 'Listen', 'flowread' ) . '">' . Player::svg( 'headphones' ) . '<span>' . esc_html__( 'Listen', 'flowread' ) . '</span></span>';
		$after = isset( $columns['tags'] ) ? 'tags' : 'title';
		$out   = [];

		foreach ( $columns as $key => $value ) {
			$out[ $key ] = $value;
			if ( $key === $after ) {
				$out['flowread_listen'] = $label;
			}
		}
		if ( ! isset( $out['flowread_listen'] ) ) {
			$out['flowread_listen'] = $label;
		}
		return $out;
	}

	/**
	 * Column cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function render_column( string $column, int $post_id ): void {
		if ( 'flowread_listen' !== $column ) {
			return;
		}

		$meta = get_post_meta( $post_id, Audio::META, true );
		$post = get_post( $post_id );

		if ( is_array( $meta ) && ! empty( $meta['file'] ) && $post ) {
			$outdated = Audio::is_outdated( $post, $meta );
			$duration = Audio::format_duration( (float) ( $meta['duration'] ?? 0 ) );
			$title    = $outdated
				? __( 'Content changed since the audio was generated', 'flowread' )
				/* translators: 1: voice name, 2: language */
				: sprintf( __( '%1$s · %2$s', 'flowread' ), $meta['voice_name'] ?? '', LanguageRegistry::label( (string) ( $meta['lang'] ?? '' ) ) );
			?>
			<button type="button" class="frvn-list-play<?php echo $outdated ? ' is-outdated' : ''; ?>" data-frvn-list-play="<?php echo esc_attr( $post_id ); ?>" title="<?php echo esc_attr( $title ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: post title */ __( 'Play audio of %s', 'flowread' ), get_the_title( $post_id ) ) ); ?>">
				<span class="frvn-list-play__icon"><?php Player::icon( 'play' ); ?></span>
				<span class="frvn-list-play__time"><?php echo esc_html( $duration ); ?></span>
				<?php if ( $outdated ) : ?>
					<span class="frvn-list-play__warn" aria-hidden="true">!</span>
				<?php endif; ?>
			</button>
			<?php
			return;
		}

		if ( 'device' === VoiceNarrator::get_option( 'fallback' ) ) {
			echo '<span class="frvn-list-device" title="' . esc_attr__( 'No studio audio. Readers hear their device voice.', 'flowread' ) . '">' . esc_html__( 'Device voice', 'flowread' ) . '</span>';
		} else {
			echo '<span class="frvn-list-none" aria-label="' . esc_attr__( 'No audio', 'flowread' ) . '">—</span>';
		}
	}

	/**
	 * Row action "Generate audio" / "Regenerate audio".
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public function row_action( array $actions, \WP_Post $post ): array {
		if ( ! Editor::enabled_for( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) || 'trash' === $post->post_status ) {
			return $actions;
		}

		$has   = (bool) get_post_meta( $post->ID, Audio::META, true );
		$label = $has ? __( 'Regenerate audio', 'flowread' ) : __( 'Generate audio', 'flowread' );
		$url   = add_query_arg( 'flowread_voice', '1', get_edit_post_link( $post->ID, 'raw' ) );

		$actions['flowread_voice'] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		return $actions;
	}

	/**
	 * Assets on list screens.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue( string $hook ): void {
		if ( 'edit.php' !== $hook || ! VoiceNarrator::is_enabled() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! Editor::enabled_for( (string) $screen->post_type ) ) {
			return;
		}

		wp_enqueue_style( 'flowread-voice-editor', FLOWREAD_PLUGIN_URL . 'assets/admin/css/voice-narrator-editor.css', [], FLOWREAD_VERSION );
		wp_enqueue_script( 'flowread-voice-list', FLOWREAD_PLUGIN_URL . 'assets/admin/js/voice-narrator-list.js', [ 'wp-api-fetch' ], FLOWREAD_VERSION, true );
		wp_localize_script(
			'flowread-voice-list',
			'flowreadVoiceList',
			[
				'i18n' => [
					'play'  => __( 'Play', 'flowread' ),
					'pause' => __( 'Pause', 'flowread' ),
					'error' => __( 'Could not play this audio.', 'flowread' ),
				],
			]
		);
	}
}
