<?php
/**
 * StreamElements TTS Engine with Google Translate TTS fallback.
 *
 * Tries StreamElements first (Amazon Polly voices, male/female selection).
 * If StreamElements returns 401/403/429 (auth or rate-limit), automatically
 * falls back to Google Translate TTS — no API key required for either.
 *
 * @package FlowRead\Addons\VoiceNarrator\Engines
 */

namespace FlowRead\Addons\VoiceNarrator\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StreamElementsEngine implements EngineInterface {

	const SE_ENDPOINT     = 'https://api.streamelements.com/kappa/v2/speech';
	const SE_CHUNK_SIZE   = 250;  // StreamElements limit
	const GT_CHUNK_SIZE   = 100;  // Google Translate limit
	const ENDPOINT        = self::SE_ENDPOINT; // kept for BC

	public function get_label(): string {
		return __( 'StreamElements TTS (Free — Amazon Polly voices, no API key)', 'flowread' );
	}

	/**
	 * Synthesize text to an MP3 temp file.
	 *
	 * @param string $text    Plain text to synthesize.
	 * @param array  $options {
	 *   @type string|null $voice_id  Exact StreamElements voice name (bypasses language/gender).
	 *   @type string      $language  Language code (default: en).
	 *   @type string      $voice     Gender — 'female' or 'male' (default: female).
	 * }
	 * @return string|\WP_Error Absolute path to temp MP3 file, or WP_Error.
	 */
	public function synthesize( string $text, array $options = [] ) {
		$language = strtolower( sanitize_text_field( $options['language'] ?? 'en' ) );

		// Resolve StreamElements voice
		if ( ! empty( $options['voice_id'] ) ) {
			$voice = sanitize_text_field( $options['voice_id'] );
		} else {
			$gender = sanitize_text_field( $options['voice'] ?? 'female' );
			$voice  = $this->resolve_voice( $language, $gender );
		}

		$chunks = $this->split_text( $text, self::SE_CHUNK_SIZE );
		if ( empty( $chunks ) ) {
			return new \WP_Error( 'empty_text', __( 'No text to convert.', 'flowread' ) );
		}

		$mp3_data     = '';
		$use_fallback = false;

		foreach ( $chunks as $i => $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}

			$url = self::SE_ENDPOINT . '?' . http_build_query( [
				'voice' => $voice,
				'text'  => $chunk,
			] );

			$response = wp_remote_get( $url, [
				'timeout'    => 30,
				'user-agent' => 'Mozilla/5.0 (compatible; WordPress/' . get_bloginfo( 'version' ) . '; +https://wordpress.org)',
				'headers'    => [ 'Accept' => 'audio/mpeg, audio/*, */*' ],
			] );

			if ( is_wp_error( $response ) ) {
				// Network error — try Google Translate
				$use_fallback = true;
				break;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			// Auth / rate-limit / server-side block → fall back immediately
			if ( in_array( $code, [ 401, 403, 429, 503 ], true ) ) {
				$use_fallback = true;
				break;
			}

			if ( 200 !== $code ) {
				return new \WP_Error(
					'http_error',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'StreamElements TTS returned HTTP %d. Please try again later.', 'flowread' ),
						$code
					)
				);
			}

			$content_type = wp_remote_retrieve_header( $response, 'content-type' );
			if ( false === strpos( $content_type, 'audio' ) && false === strpos( $content_type, 'octet-stream' ) ) {
				$use_fallback = true;
				break;
			}

			$mp3_data .= wp_remote_retrieve_body( $response );

			if ( count( $chunks ) > 1 && $i < count( $chunks ) - 1 ) {
				usleep( 250000 ); // 0.25 s between chunks
			}
		}

		// ── Google Translate TTS fallback ─────────────────────────────────────
		if ( $use_fallback ) {
			// Pass the resolved gender so the fallback can pick a different locale
			$gender_for_fallback = sanitize_text_field( $options['voice'] ?? 'female' );
			return $this->synthesize_via_google( $text, $language, $gender_for_fallback );
		}

		if ( empty( $mp3_data ) ) {
			return new \WP_Error( 'no_data', __( 'No audio data received.', 'flowread' ) );
		}

		return $this->write_temp( $mp3_data );
	}

	public function get_voices(): array {
		$voices = [];
		foreach ( $this->voice_map() as $lang => $genders ) {
			foreach ( $genders as $gender => $name ) {
				$voices[] = [ 'id' => $name, 'name' => $name, 'gender' => $gender, 'language' => $lang ];
			}
		}
		return $voices;
	}

	// ── Google Translate TTS ──────────────────────────────────────────────────

	/**
	 * Synthesize using Google Translate TTS.
	 *
	 * Google Translate only has one voice per locale, but different locales
	 * sound noticeably different. We map 'male' to accent variants (en-GB,
	 * fr-CA, etc.) that tend to have a lower pitch, while 'female' stays on
	 * the default locale. This is the best differentiation available without
	 * an API key.
	 *
	 * @param string $text     Full text.
	 * @param string $language Engine language code (e.g. 'en', 'en-gb').
	 * @param string $gender   'male' or 'female'.
	 * @return string|\WP_Error
	 */
	private function synthesize_via_google( string $text, string $language, string $gender = 'female' ) {
		$tl     = $this->google_lang_code( $language, $gender );
		$chunks = $this->split_text( $text, self::GT_CHUNK_SIZE );

		if ( empty( $chunks ) ) {
			return new \WP_Error( 'empty_text', __( 'No text to convert.', 'flowread' ) );
		}

		$mp3_data = '';

		foreach ( $chunks as $i => $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}

			// Build URL manually — add_query_arg double-encodes which breaks the request
			$url = 'https://translate.google.com/translate_tts'
				. '?ie=UTF-8'
				. '&q=' . rawurlencode( $chunk )
				. '&tl=' . rawurlencode( $tl )
				. '&client=tw-ob'
				. '&ttsspeed=1';

			$response = wp_remote_get( $url, [
				'timeout' => 30,
				'headers' => [
					'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
					'Referer'    => 'https://translate.google.com/',
					'Accept'     => 'audio/mpeg, audio/*, */*',
				],
			] );

			if ( is_wp_error( $response ) ) {
				return new \WP_Error(
					'google_fetch_failed',
					sprintf(
						/* translators: %s: error message */
						__( 'Could not reach Google Translate TTS: %s', 'flowread' ),
						$response->get_error_message()
					)
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				return new \WP_Error(
					'google_http_error',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'Google Translate TTS returned HTTP %d. Both TTS providers are currently unavailable from this server. Please try again later.', 'flowread' ),
						$code
					)
				);
			}

			$mp3_data .= wp_remote_retrieve_body( $response );

			// Small delay between chunks to avoid rate limiting
			if ( count( $chunks ) > 1 && $i < count( $chunks ) - 1 ) {
				usleep( 300000 ); // 0.3 s
			}
		}

		if ( empty( $mp3_data ) ) {
			return new \WP_Error( 'google_no_data', __( 'No audio data received from Google Translate TTS.', 'flowread' ) );
		}

		return $this->write_temp( $mp3_data );
	}

	/**
	 * Map engine language codes → Google Translate locale codes.
	 *
	 * For languages where Google exposes distinct regional voices, 'male'
	 * maps to a locale whose voice tends to sound more masculine/lower-pitched
	 * than the default. This is an approximation; StreamElements (Amazon Polly)
	 * provides true gender selection when it is accessible.
	 *
	 * @param string $lang   Engine language code.
	 * @param string $gender 'male' or 'female'.
	 */
	private function google_lang_code( string $lang, string $gender = 'female' ): string {
		// female map  →  standard/default locale for that language
		// male   map  →  alternate locale that sounds noticeably different
		$female = [
			'en'    => 'en-US',
			'en-gb' => 'en-GB',
			'en-au' => 'en-AU',
			'fr'    => 'fr-FR',
			'de'    => 'de-DE',
			'es'    => 'es-ES',
			'it'    => 'it-IT',
			'pt'    => 'pt-PT',
			'pt-br' => 'pt-BR',
			'nl'    => 'nl-NL',
			'pl'    => 'pl-PL',
			'ru'    => 'ru-RU',
			'ja'    => 'ja-JP',
			'ko'    => 'ko-KR',
			'zh-cn' => 'zh-CN',
			'ar'    => 'ar-SA',
			'hi'    => 'hi-IN',
			'tr'    => 'tr-TR',
			'sv'    => 'sv-SE',
		];

		// Male gets a distinct locale (different sound profile on Google TTS).
		// en-GB, fr-CA and de-AT are subjectively lower-pitched on Google's engine.
		$male = [
			'en'    => 'en-GB',
			'en-gb' => 'en-GB',
			'en-au' => 'en-AU',
			'fr'    => 'fr-CA',
			'de'    => 'de-AT',
			'es'    => 'es-MX',
			'it'    => 'it-IT',
			'pt'    => 'pt-BR',
			'pt-br' => 'pt-BR',
			'nl'    => 'nl-BE',
			'pl'    => 'pl-PL',
			'ru'    => 'ru-RU',
			'ja'    => 'ja-JP',
			'ko'    => 'ko-KR',
			'zh-cn' => 'zh-TW',
			'ar'    => 'ar-AE',
			'hi'    => 'hi-IN',
			'tr'    => 'tr-TR',
			'sv'    => 'sv-SE',
		];

		$map = ( 'male' === $gender ) ? $male : $female;

		return $map[ $lang ] ?? ( 'male' === $gender ? 'en-GB' : 'en-US' );
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Write binary MP3 data to a temp file and return its path.
	 *
	 * @param string $data Raw MP3 binary.
	 * @return string|\WP_Error
	 */
	private function write_temp( string $data ) {
		$tmp     = wp_tempnam( 'flowread_vn_' ) . '.mp3';
		$written = file_put_contents( $tmp, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( false === $written || 0 === $written ) {
			return new \WP_Error( 'write_failed', __( 'Could not write temporary audio file.', 'flowread' ) );
		}

		return $tmp;
	}

	/**
	 * Resolve the StreamElements voice name for a given language + gender.
	 */
	private function resolve_voice( string $lang, string $gender ): string {
		$map  = $this->voice_map();

		if ( isset( $map[ $lang ] ) ) {
			return $map[ $lang ][ $gender ] ?? $map[ $lang ]['female'];
		}

		$base = substr( $lang, 0, 2 );
		if ( isset( $map[ $base ] ) ) {
			return $map[ $base ][ $gender ] ?? $map[ $base ]['female'];
		}

		return 'female' === $gender ? 'Joanna' : 'Matthew';
	}

	/**
	 * Language → { female: voice, male: voice } mapping for StreamElements.
	 */
	private function voice_map(): array {
		return [
			'en'    => [ 'female' => 'Joanna',   'male' => 'Matthew'   ],
			'en-gb' => [ 'female' => 'Amy',       'male' => 'Brian'     ],
			'en-au' => [ 'female' => 'Nicole',    'male' => 'Russell'   ],
			'de'    => [ 'female' => 'Marlene',   'male' => 'Hans'      ],
			'fr'    => [ 'female' => 'Celine',    'male' => 'Mathieu'   ],
			'es'    => [ 'female' => 'Conchita',  'male' => 'Enrique'   ],
			'pt'    => [ 'female' => 'Ines',      'male' => 'Cristiano' ],
			'pt-br' => [ 'female' => 'Vitoria',   'male' => 'Ricardo'   ],
			'it'    => [ 'female' => 'Carla',     'male' => 'Giorgio'   ],
			'nl'    => [ 'female' => 'Lotte',     'male' => 'Ruben'     ],
			'pl'    => [ 'female' => 'Maja',      'male' => 'Jacek'     ],
			'ru'    => [ 'female' => 'Tatyana',   'male' => 'Maxim'     ],
			'ja'    => [ 'female' => 'Mizuki',    'male' => 'Takumi'    ],
			'ko'    => [ 'female' => 'Seoyeon',   'male' => 'Seoyeon'   ],
			'zh-cn' => [ 'female' => 'Zhiyu',     'male' => 'Zhiyu'     ],
			'ar'    => [ 'female' => 'Zeina',     'male' => 'Zeina'     ],
			'hi'    => [ 'female' => 'Aditi',     'male' => 'Aditi'     ],
			'tr'    => [ 'female' => 'Filiz',     'male' => 'Filiz'     ],
			'sv'    => [ 'female' => 'Astrid',    'male' => 'Astrid'    ],
		];
	}

	private function split_text( string $text, int $max ): array {
		$words   = preg_split( '/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		$chunks  = [];
		$current = '';

		foreach ( $words as $word ) {
			$candidate = '' === $current ? $word : $current . ' ' . $word;
			if ( mb_strlen( $candidate ) <= $max ) {
				$current = $candidate;
			} else {
				if ( '' !== $current ) {
					$chunks[] = $current;
				}
				if ( mb_strlen( $word ) > $max ) {
					foreach ( str_split( $word, $max ) as $part ) {
						$chunks[] = $part;
					}
					$current = '';
				} else {
					$current = $word;
				}
			}
		}

		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}
}
