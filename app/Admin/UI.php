<?php
/**
 * Admin UI component helpers.
 *
 * Every settings screen is built from these helpers so the whole admin shares
 * one look, one layout and one set of behaviours (conditional fields, live
 * preview bindings, dirty-state tracking). Input `name` attributes are passed
 * through untouched, so the stored option structure never changes.
 *
 * @package FlowRead\Admin
 * @since   1.1.0
 */

namespace FlowRead\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * UI class.
 */
class UI {

	/**
	 * Inline SVG icon paths (24×24 viewBox, stroke based).
	 *
	 * @var array<string,string>
	 */
	private static $icons = [
		'logo'       => '<path d="M4 5.5C4 4.7 4.7 4 5.5 4H10a2 2 0 0 1 2 2v13a2 2 0 0 0-2-2H5.5C4.7 17 4 16.3 4 15.5z"/><path d="M20 5.5c0-.8-.7-1.5-1.5-1.5H14a2 2 0 0 0-2 2v13a2 2 0 0 1 2-2h4.5c.8 0 1.5-.7 1.5-1.5z"/>',
		'dashboard'  => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
		'progress'   => '<path d="M3 7h18"/><path d="M3 7h11" stroke-width="3.5"/><rect x="3" y="12" width="18" height="8" rx="1.5"/>',
		'clock'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'counter'    => '<path d="M4 7V5h16v2"/><path d="M12 5v14"/><path d="M9 19h6"/><path d="M17 13h4M19 11v4"/>',
		'voice'      => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0"/><path d="M12 18v3"/>',
		'help'       => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6"/><path d="M12 17h.01"/>',
		'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
		'eye'        => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
		'palette'    => '<path d="M12 3a9 9 0 1 0 0 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 0 0 5-5c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="10.5" r="1"/><circle cx="10.5" cy="7" r="1"/><circle cx="15" cy="7.5" r="1"/>',
		'layout'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
		'target'     => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
		'type'       => '<path d="M4 7V5h16v2"/><path d="M12 5v14"/><path d="M9 19h6"/>',
		'sliders'    => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
		'edit'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 1 1 3 3L7 19l-4 1 1-4z"/>',
		'globe'      => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/>',
		'check'      => '<path d="M20 6 9 17l-5-5"/>',
		'arrow'      => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
		'external'   => '<path d="M14 4h6v6"/><path d="M10 14 20 4"/><path d="M19 13v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h6"/>',
		'info'       => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
		'zap'        => '<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>',
		'code'       => '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
		'file'       => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/>',
		'monitor'    => '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
		'menu'       => '<path d="M4 6h16M4 12h16M4 18h16"/>',
	];

	/**
	 * Allowed SVG markup for wp_kses().
	 *
	 * @return array
	 */
	public static function svg_allowed() {
		$common = [
			'd'               => true,
			'x'               => true,
			'y'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'rx'              => true,
			'width'           => true,
			'height'          => true,
			'stroke-width'    => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		];

		return [
			'svg'    => array_merge(
				$common,
				[
					'xmlns'       => true,
					'viewbox'     => true,
					'class'       => true,
					'aria-hidden' => true,
					'focusable'   => true,
				]
			),
			'path'   => $common,
			'rect'   => $common,
			'circle' => $common,
		];
	}

	/**
	 * Return an icon SVG string.
	 *
	 * @param string $name  Icon key.
	 * @param int    $size  Pixel size.
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function get_icon( $name, $size = 20, $class = '' ) {
		$paths = isset( self::$icons[ $name ] ) ? self::$icons[ $name ] : self::$icons['info'];

		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="fr-icon %2$s" aria-hidden="true" focusable="false">%3$s</svg>',
			absint( $size ),
			esc_attr( $class ),
			$paths
		);
	}

	/**
	 * Echo an icon.
	 *
	 * @param string $name  Icon key.
	 * @param int    $size  Pixel size.
	 * @param string $class Extra class.
	 */
	public static function icon( $name, $size = 20, $class = '' ) {
		echo wp_kses( self::get_icon( $name, $size, $class ), self::svg_allowed() );
	}

	// ---------------------------------------------------------------------
	// Layout
	// ---------------------------------------------------------------------

	/**
	 * Open a settings card.
	 *
	 * @param string $title       Card title.
	 * @param string $description Optional description.
	 * @param string $icon        Optional icon key.
	 * @param array  $attrs       Extra attributes (e.g. data-fr-show-if).
	 */
	public static function card_open( $title, $description = '', $icon = '', $attrs = [] ) {
		?>
		<section class="fr-card"<?php self::attrs( $attrs ); ?>>
			<header class="fr-card__header">
				<?php if ( $icon ) : ?>
					<span class="fr-card__icon"><?php self::icon( $icon, 18 ); ?></span>
				<?php endif; ?>
				<div>
					<h2 class="fr-card__title"><?php echo esc_html( $title ); ?></h2>
					<?php if ( $description ) : ?>
						<p class="fr-card__desc"><?php echo esc_html( $description ); ?></p>
					<?php endif; ?>
				</div>
			</header>
			<div class="fr-card__body">
		<?php
	}

	/**
	 * Close a settings card.
	 */
	public static function card_close() {
		echo '</div></section>';
	}

	/**
	 * Small sub-heading inside a card.
	 *
	 * @param string $text Heading text.
	 */
	public static function subheading( $text ) {
		echo '<h3 class="fr-subheading">' . esc_html( $text ) . '</h3>';
	}

	/**
	 * Informational callout.
	 *
	 * @param string $html  Message (limited HTML allowed).
	 * @param string $tone  info|success|warning.
	 */
	public static function notice( $html, $tone = 'info' ) {
		$icon = 'warning' === $tone ? 'info' : ( 'success' === $tone ? 'check' : 'info' );
		?>
		<div class="fr-callout fr-callout--<?php echo esc_attr( $tone ); ?>">
			<?php self::icon( $icon, 18 ); ?>
			<div><?php echo wp_kses( $html, self::inline_html() ); ?></div>
		</div>
		<?php
	}

	/**
	 * Allowed inline HTML for help texts and callouts.
	 *
	 * @return array
	 */
	public static function inline_html() {
		return [
			'code'   => [],
			'strong' => [],
			'em'     => [],
			'br'     => [],
			'a'      => [
				'href'   => true,
				'target' => true,
				'rel'    => true,
			],
		];
	}

	/**
	 * Print an attribute map.
	 *
	 * @param array $attrs Attributes.
	 */
	public static function attrs( $attrs ) {
		foreach ( (array) $attrs as $key => $value ) {
			if ( false === $value || null === $value ) {
				continue;
			}
			if ( true === $value ) {
				echo ' ' . esc_attr( $key );
				continue;
			}
			echo ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}
	}

	// ---------------------------------------------------------------------
	// Fields
	// ---------------------------------------------------------------------

	/**
	 * Render one field row.
	 *
	 * Common args:
	 *  type        text|number|range|select|segmented|color|toggle|textarea|chips|post_types
	 *  name        input name (unchanged option structure)
	 *  id          element id (auto from name)
	 *  value       current value
	 *  label       row label
	 *  help        help text (inline HTML allowed)
	 *  layout      inline (label left, control right) | stacked
	 *  show_if     [ 'input name' => 'value' | [ values ] ] conditional visibility
	 *
	 * @param array $args Field args.
	 */
	public static function field( array $args ) {
		$args = wp_parse_args(
			$args,
			[
				'type'        => 'text',
				'name'        => '',
				'id'          => '',
				'value'       => '',
				'label'       => '',
				'help'        => '',
				'layout'      => 'inline',
				'show_if'     => [],
				'options'     => [],
				'min'         => null,
				'max'         => null,
				'step'        => null,
				'unit'        => '',
				'placeholder' => '',
				'default'     => '',
				'rows'        => 3,
				'empty_hint'  => '',
			]
		);

		if ( '' === $args['id'] ) {
			$args['id'] = 'fr_' . trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( $args['name'] ) ), '_' );
		}

		$row_attrs = [ 'class' => 'fr-field fr-field--' . $args['layout'] . ' fr-field--type-' . $args['type'] ];
		if ( ! empty( $args['show_if'] ) ) {
			$row_attrs['data-fr-show-if'] = wp_json_encode( $args['show_if'] );
		}

		$label_for = in_array( $args['type'], [ 'segmented', 'chips', 'post_types' ], true ) ? '' : $args['id'];
		?>
		<div<?php self::attrs( $row_attrs ); ?>>
			<div class="fr-field__label">
				<?php if ( $label_for ) : ?>
					<label for="<?php echo esc_attr( $label_for ); ?>"><?php echo esc_html( $args['label'] ); ?></label>
				<?php else : ?>
					<span class="fr-field__label-text" id="<?php echo esc_attr( $args['id'] ); ?>_label"><?php echo esc_html( $args['label'] ); ?></span>
				<?php endif; ?>
				<?php if ( $args['help'] ) : ?>
					<p class="fr-field__help"><?php echo wp_kses( $args['help'], self::inline_html() ); ?></p>
				<?php endif; ?>
			</div>
			<div class="fr-field__control">
				<?php self::control( $args ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render only the control for a field.
	 *
	 * @param array $args Field args (see field()).
	 */
	private static function control( array $args ) {
		$name  = $args['name'];
		$id    = $args['id'];
		$value = $args['value'];

		switch ( $args['type'] ) {
			case 'toggle':
				?>
				<label class="fr-switch">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $value ) ); ?> />
					<span class="fr-switch__track" aria-hidden="true"><span class="fr-switch__thumb"></span></span>
				</label>
				<?php
				break;

			case 'select':
				?>
				<div class="fr-select">
					<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
						<?php foreach ( $args['options'] as $opt_value => $opt_label ) : ?>
							<option value="<?php echo esc_attr( $opt_value ); ?>" <?php selected( (string) $value, (string) $opt_value ); ?>><?php echo esc_html( $opt_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php
				break;

			case 'segmented':
				?>
				<div class="fr-segmented" role="radiogroup" aria-labelledby="<?php echo esc_attr( $id ); ?>_label">
					<?php foreach ( $args['options'] as $opt_value => $opt_label ) : ?>
						<label class="fr-segmented__option">
							<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $opt_value ); ?>" <?php checked( (string) $value, (string) $opt_value ); ?> />
							<span><?php echo esc_html( $opt_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php
				break;

			case 'number':
				?>
				<div class="fr-input-group">
					<input type="number" class="fr-input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"
						<?php
						self::attrs(
							[
								'min'         => null !== $args['min'] ? $args['min'] : null,
								'max'         => null !== $args['max'] ? $args['max'] : null,
								'step'        => null !== $args['step'] ? $args['step'] : null,
								'placeholder' => $args['placeholder'] ? $args['placeholder'] : null,
							]
						);
						?>
					/>
					<?php if ( $args['unit'] ) : ?>
						<span class="fr-input-group__unit"><?php echo esc_html( $args['unit'] ); ?></span>
					<?php endif; ?>
				</div>
				<?php
				break;

			case 'range':
				$min = null !== $args['min'] ? $args['min'] : 0;
				$max = null !== $args['max'] ? $args['max'] : 100;
				?>
				<div class="fr-range">
					<input type="range" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"
						min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" step="<?php echo esc_attr( null !== $args['step'] ? $args['step'] : 1 ); ?>" />
					<output class="fr-range__value" for="<?php echo esc_attr( $id ); ?>" data-unit="<?php echo esc_attr( $args['unit'] ); ?>"><?php echo esc_html( $value . $args['unit'] ); ?></output>
				</div>
				<?php
				break;

			case 'color':
				$hex = $value ? $value : $args['default'];
				?>
				<div class="fr-color">
					<input type="text" class="fr-input fr-color__hex" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $hex ); ?>"
						maxlength="7" spellcheck="false" autocomplete="off" data-default="<?php echo esc_attr( $args['default'] ); ?>" />
				</div>
				<?php
				break;

			case 'textarea':
				?>
				<textarea class="fr-input fr-textarea" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="<?php echo absint( $args['rows'] ); ?>" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" spellcheck="false"><?php echo esc_textarea( $value ); ?></textarea>
				<?php
				break;

			case 'post_types':
				$options = [];
				foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $post_type ) {
					if ( 'attachment' === $post_type->name ) {
						continue;
					}
					$options[ $post_type->name ] = $post_type->label;
				}
				$args['options'] = $options;
				// Fall through to chips.

			case 'chips':
				$selected = array_map( 'strval', (array) $value );
				?>
				<div class="fr-chips" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>_label">
					<?php foreach ( $args['options'] as $opt_value => $opt_label ) : ?>
						<label class="fr-chip">
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $opt_value ); ?>" <?php checked( in_array( (string) $opt_value, $selected, true ) ); ?> />
							<span><?php self::icon( 'check', 14, 'fr-chip__check' ); ?><?php echo esc_html( $opt_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php if ( $args['empty_hint'] ) : ?>
					<p class="fr-chips__hint"><?php echo esc_html( $args['empty_hint'] ); ?></p>
				<?php endif; ?>
				<?php
				break;

			case 'text':
			default:
				?>
				<input type="text" class="fr-input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" />
				<?php
				break;
		}
	}

	// ---------------------------------------------------------------------
	// Preview
	// ---------------------------------------------------------------------

	/**
	 * Open the sticky live-preview panel.
	 *
	 * @param string $title Panel title.
	 */
	public static function preview_open( $title = '' ) {
		?>
		<aside class="fr-preview" aria-label="<?php esc_attr_e( 'Live preview', 'flowread' ); ?>">
			<div class="fr-preview__header">
				<span class="fr-preview__live"><span class="fr-dot fr-dot--pulse"></span><?php esc_html_e( 'Live preview', 'flowread' ); ?></span>
				<?php if ( $title ) : ?>
					<span class="fr-preview__title"><?php echo esc_html( $title ); ?></span>
				<?php endif; ?>
			</div>
			<div class="fr-preview__body">
		<?php
	}

	/**
	 * Close the preview panel.
	 *
	 * @param string $note Optional footnote.
	 */
	public static function preview_close( $note = '' ) {
		echo '</div>';
		if ( $note ) {
			echo '<p class="fr-preview__note">' . esc_html( $note ) . '</p>';
		}
		echo '</aside>';
	}

	/**
	 * Mock article lines used inside previews.
	 *
	 * @param int $lines Number of text lines.
	 */
	public static function mock_lines( $lines = 6 ) {
		echo '<div class="fr-mock-lines" aria-hidden="true">';
		for ( $i = 0; $i < $lines; $i++ ) {
			$width = [ 100, 94, 98, 88, 96, 72, 100, 90 ][ $i % 8 ];
			echo '<span style="width:' . absint( $width ) . '%"></span>';
		}
		echo '</div>';
	}
}
