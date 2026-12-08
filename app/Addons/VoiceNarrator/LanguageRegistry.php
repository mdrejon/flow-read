<?php
/**
 * LanguageRegistry – supported narration languages and voices.
 *
 * "Studio" languages have free, open-source Piper voices that run in the editor's
 * browser and produce a stored MP3. Every voice below was verified on 2026-12-02:
 * gender by pitch measurement, licence from its official MODEL_CARD (only licences
 * that allow commercial use: CC0, public domain, CC BY, CC BY-SA, Apache-2.0).
 *
 * The studio set is kept small on purpose (3 English voices) so every voice is tested
 * end to end on live hosts. Other languages can use the reader's device voice
 * (Web Speech API) only when the site owner turns that fallback on.
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LanguageRegistry {

	/**
	 * Base URL of the official Piper voice repository (model data only).
	 */
	const VOICE_BASE = 'https://huggingface.co/rhasspy/piper-voices/resolve/main/';

	/**
	 * Studio languages and their voices.
	 *
	 * Voice key: "<piper voice id>" or "<piper voice id>#<speaker>" for multi-speaker models.
	 *
	 * @return array<string,array>
	 */
	public static function studio(): array {
		return [
			'en' => [
				'label'  => __( 'English', 'flowread' ),
				'tag'    => 'en-US',
				'voices' => [
					// A small, hand-picked set that is tested end to end on live hosts.
					// First voice of each gender is the default.
					'en_GB-cori-medium'    => [ 'Cori', 'female', 'UK', 'CC BY 4.0', 61 ],
					'en_US-kristin-medium' => [ 'Kristin', 'female', 'US', 'Public domain', 61 ],
					'en_US-joe-medium'     => [ 'Joe', 'male', 'US', 'CC0', 60 ],
				],
			],
		];
	}

	/**
	 * Device-voice languages (Web Speech API on the reader's device).
	 *
	 * @return array<string,array{label:string,tag:string}>
	 */
	public static function device(): array {
		return [
			'bn' => [ 'label' => __( 'Bengali', 'flowread' ), 'tag' => 'bn-BD' ],
			'hi' => [ 'label' => __( 'Hindi', 'flowread' ), 'tag' => 'hi-IN' ],
			'ur' => [ 'label' => __( 'Urdu', 'flowread' ), 'tag' => 'ur-PK', 'rtl' => true ],
			'ar' => [ 'label' => __( 'Arabic', 'flowread' ), 'tag' => 'ar-SA', 'rtl' => true ],
			'fa' => [ 'label' => __( 'Persian', 'flowread' ), 'tag' => 'fa-IR', 'rtl' => true ],
			'it' => [ 'label' => __( 'Italian', 'flowread' ), 'tag' => 'it-IT' ],
			'ru' => [ 'label' => __( 'Russian', 'flowread' ), 'tag' => 'ru-RU' ],
			'uk' => [ 'label' => __( 'Ukrainian', 'flowread' ), 'tag' => 'uk-UA' ],
			'tr' => [ 'label' => __( 'Turkish', 'flowread' ), 'tag' => 'tr-TR' ],
			'id' => [ 'label' => __( 'Indonesian', 'flowread' ), 'tag' => 'id-ID' ],
			'vi' => [ 'label' => __( 'Vietnamese', 'flowread' ), 'tag' => 'vi-VN' ],
			'th' => [ 'label' => __( 'Thai', 'flowread' ), 'tag' => 'th-TH' ],
			'zh' => [ 'label' => __( 'Chinese', 'flowread' ), 'tag' => 'zh-CN' ],
			'ja' => [ 'label' => __( 'Japanese', 'flowread' ), 'tag' => 'ja-JP' ],
			'ko' => [ 'label' => __( 'Korean', 'flowread' ), 'tag' => 'ko-KR' ],
			'sv' => [ 'label' => __( 'Swedish', 'flowread' ), 'tag' => 'sv-SE' ],
			'el' => [ 'label' => __( 'Greek', 'flowread' ), 'tag' => 'el-GR' ],
			'he' => [ 'label' => __( 'Hebrew', 'flowread' ), 'tag' => 'he-IL', 'rtl' => true ],
		];
	}

	/**
	 * All languages: code => label.
	 *
	 * @return array<string,string>
	 */
	public static function all_labels(): array {
		$labels = [];
		foreach ( self::studio() as $code => $lang ) {
			$labels[ $code ] = $lang['label'];
		}
		foreach ( self::device() as $code => $lang ) {
			$labels[ $code ] = $lang['label'];
		}
		asort( $labels );
		return $labels;
	}

	/**
	 * Is this a studio language?
	 *
	 * @param string $code Language code.
	 */
	public static function is_studio( string $code ): bool {
		return isset( self::studio()[ $code ] );
	}

	/**
	 * Is this a known language (studio or device)?
	 *
	 * @param string $code Language code.
	 */
	public static function exists( string $code ): bool {
		return self::is_studio( $code ) || isset( self::device()[ $code ] );
	}

	/**
	 * Label for a language.
	 *
	 * @param string $code Language code.
	 */
	public static function label( string $code ): string {
		$all = self::all_labels();
		return $all[ $code ] ?? strtoupper( $code );
	}

	/**
	 * BCP-47 tag for the device voice / HTML lang.
	 *
	 * @param string $code Language code.
	 */
	public static function tag( string $code ): string {
		if ( self::is_studio( $code ) ) {
			return self::studio()[ $code ]['tag'];
		}
		return self::device()[ $code ]['tag'] ?? $code;
	}

	/**
	 * Voices of a studio language, normalised.
	 *
	 * @param string $code Language code.
	 * @return array<string,array>
	 */
	public static function voices( string $code ): array {
		$lang = self::studio()[ $code ] ?? null;
		if ( ! $lang ) {
			return [];
		}

		$out = [];
		foreach ( $lang['voices'] as $key => $v ) {
			$out[ $key ] = self::voice( $key, $v );
		}
		return $out;
	}

	/**
	 * Find a voice by key in any language.
	 *
	 * @param string $key Voice key.
	 * @return array|null
	 */
	public static function find_voice( string $key ): ?array {
		foreach ( self::studio() as $code => $lang ) {
			if ( isset( $lang['voices'][ $key ] ) ) {
				$voice         = self::voice( $key, $lang['voices'][ $key ] );
				$voice['lang'] = $code;
				return $voice;
			}
		}
		return null;
	}

	/**
	 * Default voice for a language + gender (falls back to the other gender).
	 *
	 * @param string $code   Language code.
	 * @param string $gender female|male.
	 */
	public static function default_voice( string $code, string $gender ): string {
		$voices = self::voices( $code );
		foreach ( $voices as $key => $voice ) {
			if ( $voice['gender'] === $gender ) {
				return $key;
			}
		}
		return (string) array_key_first( $voices );
	}

	/**
	 * Build the full voice record (model URLs etc.).
	 *
	 * @param string $key Voice key.
	 * @param array  $v   [ name, gender, accent, licence, sizeMB ].
	 * @return array
	 */
	private static function voice( string $key, array $v ): array {
		$parts   = explode( '#', $key );
		$id      = $parts[0];
		$speaker = isset( $parts[1] ) ? (int) $parts[1] : 0;

		// en_US-kristin-medium → en/en_US/kristin/medium/en_US-kristin-medium.onnx
		$bits    = explode( '-', $id );
		$locale  = $bits[0];
		$quality = (string) end( $bits );
		$name    = implode( '-', array_slice( $bits, 1, -1 ) );
		$path    = substr( $locale, 0, 2 ) . '/' . $locale . '/' . rawurlencode( $name ) . '/' . $quality . '/' . rawurlencode( $id ) . '.onnx';

		return [
			'key'     => $key,
			'name'    => $v[0],
			'gender'  => $v[1],
			'accent'  => $v[2],
			'licence' => $v[3],
			'size'    => (int) $v[4],
			'speaker' => $speaker,
			// Safe local file name, shared by the speakers of one model (e.g. pt_PT-tug_o-medium).
			'file'    => preg_replace( '/[^A-Za-z0-9_-]/', '_', $id ),
			'model'   => self::VOICE_BASE . $path,
			'config'  => self::VOICE_BASE . $path . '.json',
		];
	}
}
