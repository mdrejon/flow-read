<?php
/**
 * TTS Engine Interface.
 *
 * All TTS engines (free and pro) implement this contract.
 *
 * @package FlowRead\Addons\VoiceNarrator\Engines
 */

namespace FlowRead\Addons\VoiceNarrator\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface EngineInterface {

	/**
	 * Human-readable engine label shown in settings.
	 */
	public function get_label(): string;

	/**
	 * Convert plain text to an MP3 file.
	 *
	 * @param string $text    Plain text to synthesise.
	 * @param array  $options Engine-specific options (language, voice, speed, …).
	 * @return string|\WP_Error  Absolute path to a temporary MP3 file on success.
	 */
	public function synthesize( string $text, array $options = [] );

	/**
	 * Return available voices for this engine.
	 *
	 * @return array[]  Each item: { id, name, gender, language }
	 */
	public function get_voices(): array;
}
