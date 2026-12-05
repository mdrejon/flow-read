<?php
/**
 * LanguageRegistry – supported narration languages and voices.
 *
 * "Studio" languages have free, open-source Piper voices that run in the editor's
 * browser and produce a stored MP3. Every voice below was verified on 2026-12-02:
 * gender by pitch measurement, licence from its official MODEL_CARD (only licences
 * that allow commercial use: CC0, public domain, CC BY, CC BY-SA, Apache-2.0).
 *
 * All other languages use the reader's device voice (Web Speech API).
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
					// First voice of each gender is the default. Cori is clearly female (≈223 Hz);
					// Kristin is female but low-pitched (≈145 Hz), so she is not the default.
					'en_GB-cori-medium'                  => [ 'Cori', 'female', 'UK', 'CC BY 4.0', 61 ],
					'en_GB-alba-medium'                  => [ 'Alba', 'female', 'UK', 'CC BY 4.0', 60 ],
					'en_US-kristin-medium'               => [ 'Kristin', 'female', 'US', 'Public domain', 61 ],
					'en_GB-southern_english_female-low'  => [ 'Southern English', 'female', 'UK', 'CC BY-SA 4.0', 60 ],
					'en_US-joe-medium'                   => [ 'Joe', 'male', 'US', 'CC0', 60 ],
					'en_US-john-medium'                  => [ 'John', 'male', 'US', 'Public domain', 61 ],
					'en_US-bryce-medium'                 => [ 'Bryce', 'male', 'US', 'Public domain', 61 ],
					'en_US-norman-medium'                => [ 'Norman', 'male', 'US', 'Public domain', 61 ],
					'en_GB-northern_english_male-medium' => [ 'Northern English', 'male', 'UK', 'CC BY-SA 4.0', 60 ],
				],
			],
			'es' => [
				'label'  => __( 'Spanish', 'flowread' ),
				'tag'    => 'es-ES',
				'voices' => [
					'es_ES-mls_10246-low'     => [ 'Lucía', 'female', 'Spain', 'CC BY 4.0', 60 ],
					'es_ES-mls_9972-low'      => [ 'Elena', 'female', 'Spain', 'CC BY 4.0', 60 ],
					'es_ES-sharvard-medium#1' => [ 'Marta', 'female', 'Spain', 'CC BY 3.0', 73 ],
					'es_ES-davefx-medium'     => [ 'Dave', 'male', 'Spain', 'CC0', 60 ],
					'es_ES-sharvard-medium#0' => [ 'Pablo', 'male', 'Spain', 'CC BY 3.0', 73 ],
					'es_ES-carlfm-x_low'      => [ 'Carlos', 'male', 'Spain', 'Public domain', 27 ],
				],
			],
			'fr' => [
				'label'  => __( 'French', 'flowread' ),
				'tag'    => 'fr-FR',
				'voices' => [
					'fr_FR-siwis-medium'   => [ 'Siwis', 'female', 'France', 'CC BY 4.0', 60 ],
					'fr_FR-upmc-medium#0'  => [ 'Jessica', 'female', 'France', 'CC BY-SA 4.0', 73 ],
					'fr_FR-upmc-medium#1'  => [ 'Pierre', 'male', 'France', 'CC BY-SA 4.0', 73 ],
				],
			],
			'de' => [
				'label'  => __( 'German', 'flowread' ),
				'tag'    => 'de-DE',
				'voices' => [
					'de_DE-kerstin-low'     => [ 'Kerstin', 'female', 'Germany', 'CC0', 60 ],
					'de_DE-thorsten-medium' => [ 'Thorsten', 'male', 'Germany', 'CC0', 60 ],
				],
			],
			'pl' => [
				'label'  => __( 'Polish', 'flowread' ),
				'tag'    => 'pl-PL',
				'voices' => [
					'pl_PL-gosia-medium'     => [ 'Gosia', 'female', 'Poland', 'CC0', 60 ],
					'pl_PL-darkman-medium'   => [ 'Darkman', 'male', 'Poland', 'CC0', 60 ],
					'pl_PL-mc_speech-medium' => [ 'Marek', 'male', 'Poland', 'CC0', 60 ],
					'pl_PL-mls_6892-low'     => [ 'Tomasz', 'male', 'Poland', 'CC BY 4.0', 60 ],
				],
			],
			'nl' => [
				'label'  => __( 'Dutch', 'flowread' ),
				'tag'    => 'nl-NL',
				'voices' => [
					'nl_NL-mls_5809-low' => [ 'Anna', 'female', 'Netherlands', 'CC BY 4.0', 60 ],
					'nl_NL-mls_7432-low' => [ 'Sanne', 'female', 'Netherlands', 'CC BY 4.0', 60 ],
					'nl_BE-rdh-medium'   => [ 'Rik', 'male', 'Belgium', 'CC0', 60 ],
				],
			],
			'pt' => [
				'label'  => __( 'Portuguese', 'flowread' ),
				'tag'    => 'pt-BR',
				'voices' => [
					'pt_PT-tugão-medium' => [ 'Tugão', 'female', 'Portugal', 'CC0', 60 ],
					'pt_BR-faber-medium' => [ 'Faber', 'male', 'Brazil', 'CC0', 60 ],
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
