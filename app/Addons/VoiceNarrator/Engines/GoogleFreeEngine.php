<?php
/**
 * Google Translate TTS – Free Engine (no API key required).
 *
 * Splits long text into ≤200-char word-boundary chunks, fetches each as MP3
 * via the Google Translate public TTS endpoint, then concatenates the binary
 * data into a single temporary file.
 *
 * Works on every WordPress host with outbound HTTP. No Python, no API key,
 * no extra server software required.
 *
 * @package FlowRead\Addons\VoiceNarrator\Engines
 */

namespace FlowRead\Addons\VoiceNarrator\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GoogleFreeEngine implements EngineInterface {

	const CHUNK_SIZE = 200;
	const ENDPOINT   = 'https://translate.google.com/translate_tts';

	public function get_label(): string {
		return __( 'Google TTS Free (no API key required)', 'flowread' );
	}

	/**
	 * @inheritDoc
	 */
	public function synthesize( string $text, array $options = [] ) {
		$lang   = $this->normalise_lang( sanitize_text_field( $options['language'] ?? 'en' ) );
		$chunks = $this->split_text( $text, self::CHUNK_SIZE );

		if ( empty( $chunks ) ) {
			return new \WP_Error( 'empty_text', __( 'No text to convert.', 'flowread' ) );
		}

		$mp3_data = '';

		foreach ( $chunks as $i => $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}

			$url = add_query_arg( [
				'ie'       => 'UTF-8',
				'q'        => rawurlencode( $chunk ),
				'tl'       => $lang,
				'total'    => count( $chunks ),
				'idx'      => $i,
				'client'   => 'tw-ob',
				'ttsspeed' => '1',
			], self::ENDPOINT );

			$response = wp_remote_get( $url, [
				'timeout'    => 30,
				'user-agent' => 'Mozilla/5.0 (compatible; WordPress/' . get_bloginfo( 'version' ) . ')',
				'headers'    => [ 'Referer' => 'https://translate.google.com/' ],
			] );

			if ( is_wp_error( $response ) ) {
				return new \WP_Error(
					'fetch_failed',
					sprintf(
						/* translators: %s: error message */
						__( 'Could not reach Google TTS: %s', 'flowread' ),
						$response->get_error_message()
					)
				);
			}

			$code = wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				return new \WP_Error(
					'http_error',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'Google TTS returned HTTP %d. Please try again later.', 'flowread' ),
						$code
					)
				);
			}

			$content_type = wp_remote_retrieve_header( $response, 'content-type' );
			if ( false === strpos( $content_type, 'audio' ) ) {
				return new \WP_Error(
					'not_audio',
					__( 'Unexpected response from Google TTS. The service may be temporarily unavailable.', 'flowread' )
				);
			}

			$mp3_data .= wp_remote_retrieve_body( $response );

			// Small polite delay between chunks
			if ( count( $chunks ) > 1 && $i < count( $chunks ) - 1 ) {
				usleep( 300000 ); // 0.3 s
			}
		}

		if ( empty( $mp3_data ) ) {
			return new \WP_Error( 'no_data', __( 'No audio data received. Please try again.', 'flowread' ) );
		}

		$tmp     = wp_tempnam( 'flowread_vn_' ) . '.mp3';
		$written = file_put_contents( $tmp, $mp3_data ); // phpcs:ignore

		if ( false === $written || 0 === $written ) {
			return new \WP_Error( 'write_failed', __( 'Could not write temporary audio file.', 'flowread' ) );
		}

		return $tmp;
	}

	public function get_voices(): array {
		return [
			[ 'id' => 'default', 'name' => __( 'Default', 'flowread' ), 'gender' => 'neutral', 'language' => 'en' ],
		];
	}

	// ── Private helpers ───────────────────────────────────────────────────────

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

	private function normalise_lang( string $lang ): string {
		$map = [
			'en'    => 'en',    'en-us' => 'en',    'en-gb' => 'en-gb',
			'es'    => 'es',    'fr'    => 'fr',     'de'    => 'de',
			'pt'    => 'pt',    'pt-br' => 'pt-br',  'ar'    => 'ar',
			'zh-cn' => 'zh-CN', 'zh-tw' => 'zh-TW', 'hi'    => 'hi',
			'ja'    => 'ja',    'ko'    => 'ko',     'ru'    => 'ru',
			'tr'    => 'tr',    'it'    => 'it',     'nl'    => 'nl',
			'pl'    => 'pl',    'sv'    => 'sv',     'da'    => 'da',
			'fi'    => 'fi',    'id'    => 'id',     'ms'    => 'ms',
			'th'    => 'th',    'vi'    => 'vi',
		];

		$lower = strtolower( $lang );
		return $map[ $lower ] ?? substr( $lower, 0, 2 );
	}
}
