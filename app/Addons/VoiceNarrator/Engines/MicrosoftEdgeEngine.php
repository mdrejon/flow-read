<?php
/**
 * Microsoft Edge TTS Engine — Free, no API key required.
 *
 * Uses the same WebSocket endpoint that powers Edge browser's Read Aloud feature.
 * Backed by Azure Neural TTS voices — genuine male and female across 18+ languages.
 *
 * Female examples : en-US-AriaNeural, de-DE-KatjaNeural, fr-FR-DeniseNeural
 * Male examples   : en-US-GuyNeural,  de-DE-ConradNeural, fr-FR-HenriNeural
 *
 * @package FlowRead\Addons\VoiceNarrator\Engines
 */

namespace FlowRead\Addons\VoiceNarrator\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MicrosoftEdgeEngine implements EngineInterface {

	const TOKEN      = '6A5AA1D4EAFF4E9FB37E23D68491D6F4';
	const HOST       = 'speech.platform.bing.com';
	const WS_PATH    = '/consumer/speech/synthesize/readaloud/edge/v1';
	const CHUNK_SIZE = 500;

	// ── Public interface ──────────────────────────────────────────────────────

	public function get_label(): string {
		return __( 'Microsoft Edge TTS (Free — Neural voices, no API key)', 'flowread' );
	}

	public function synthesize( string $text, array $options = [] ) {
		$language = strtolower( sanitize_text_field( $options['language'] ?? 'en' ) );
		$gender   = sanitize_text_field( $options['voice'] ?? 'female' );
		$voice    = $this->resolve_voice( $language, $gender );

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

			$result = $this->fetch_audio( $chunk, $voice );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$mp3_data .= $result;

			if ( count( $chunks ) > 1 && $i < count( $chunks ) - 1 ) {
				usleep( 200000 ); // 0.2 s between chunks
			}
		}

		if ( empty( $mp3_data ) ) {
			return new \WP_Error( 'no_data', __( 'No audio received from Microsoft Edge TTS.', 'flowread' ) );
		}

		$tmp     = wp_tempnam( 'flowread_vn_' ) . '.mp3';
		$written = file_put_contents( $tmp, $mp3_data ); // phpcs:ignore

		if ( false === $written || 0 === $written ) {
			return new \WP_Error( 'write_failed', __( 'Could not write temporary audio file.', 'flowread' ) );
		}

		return $tmp;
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

	// ── Edge TTS over WebSocket ───────────────────────────────────────────────

	private function fetch_audio( string $text, string $voice ) {
		$conn_id = $this->generate_uuid();
		$path    = self::WS_PATH . '?TrustedClientToken=' . self::TOKEN . '&ConnectionId=' . $conn_id;

		$socket = @stream_socket_client( // phpcs:ignore
			'ssl://' . self::HOST . ':443',
			$errno, $errstr, 15,
			STREAM_CLIENT_CONNECT,
			stream_context_create( [ 'ssl' => [ 'verify_peer' => true, 'allow_self_signed' => false ] ] )
		);

		if ( ! $socket ) {
			return new \WP_Error(
				'connect_failed',
				sprintf(
					/* translators: %s: error detail */
					__( 'Cannot connect to Microsoft Edge TTS: %s', 'flowread' ),
					$errstr ?: (string) $errno
				)
			);
		}

		stream_set_timeout( $socket, 20 );

		// ── WebSocket handshake ───────────────────────────────────────────────
		$ws_key = base64_encode( random_bytes( 16 ) );

		fwrite( $socket, implode( "\r\n", [
			"GET {$path} HTTP/1.1",
			'Host: ' . self::HOST,
			'Upgrade: websocket',
			'Connection: Upgrade',
			"Sec-WebSocket-Key: {$ws_key}",
			'Sec-WebSocket-Version: 13',
			'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36 Edg/91.0.864.59',
			'Origin: chrome-extension://jdiccldimpdaibmpdkjnbmckianbfold',
			'', '',
		] ) );

		// Read HTTP 101 response
		$upgrade  = '';
		$deadline = time() + 10;
		while ( ! feof( $socket ) && time() < $deadline ) {
			$line     = fgets( $socket, 1024 );
			$upgrade .= $line;
			if ( "\r\n" === $line ) {
				break;
			}
		}

		if ( false === strpos( $upgrade, '101' ) ) {
			fclose( $socket );
			return new \WP_Error( 'ws_upgrade_failed', __( 'Microsoft Edge TTS: WebSocket upgrade failed.', 'flowread' ) );
		}

		// ── Send speech.config ────────────────────────────────────────────────
		$timestamp = gmdate( 'D, d M Y H:i:s' ) . ' GMT';

		$config_json = json_encode( [
			'context' => [
				'synthesis' => [
					'audio' => [
						'metadataoptions' => [
							'sentenceBoundaryEnabled' => 'false',
							'wordBoundaryEnabled'     => 'false',
						],
						'outputFormat' => 'audio-24khz-48kbitrate-mono-mp3',
					],
				],
			],
		] );

		$this->ws_send(
			$socket,
			"X-Timestamp:{$timestamp}\r\nContent-Type:application/json; charset=utf-8\r\nPath:speech.config\r\n\r\n" . $config_json
		);

		// ── Send SSML ─────────────────────────────────────────────────────────
		$req_id = $this->generate_uuid();
		$ssml   = "<speak version='1.0' xmlns='http://www.w3.org/2001/10/synthesis' xml:lang='en-US'>"
			. "<voice name='{$voice}'>"
			. "<prosody rate='+0%' pitch='+0Hz'>"
			. esc_html( $text )
			. '</prosody></voice></speak>';

		$this->ws_send(
			$socket,
			"X-RequestId:{$req_id}\r\nContent-Type:application/ssml+xml\r\nX-Timestamp:{$timestamp}Z\r\nPath:ssml\r\n\r\n" . $ssml
		);

		// ── Read audio frames ─────────────────────────────────────────────────
		$audio    = '';
		$deadline = time() + 30;

		while ( ! feof( $socket ) && time() < $deadline ) {
			$frame = $this->ws_read_frame( $socket );
			if ( null === $frame ) {
				break;
			}

			if ( 'binary' === $frame['type'] ) {
				// Each binary frame starts with text headers, then "Path:audio\r\n", then raw MP3 bytes
				$sep = "Path:audio\r\n";
				$pos = strpos( $frame['data'], $sep );
				$audio .= ( false !== $pos )
					? substr( $frame['data'], $pos + strlen( $sep ) )
					: $frame['data'];

			} elseif ( 'text' === $frame['type'] && false !== strpos( $frame['data'], 'Path:turn.end' ) ) {
				break;
			}
		}

		fclose( $socket );

		if ( empty( $audio ) ) {
			return new \WP_Error( 'no_audio', __( 'No audio data received from Microsoft Edge TTS.', 'flowread' ) );
		}

		return $audio;
	}

	// ── WebSocket framing helpers ─────────────────────────────────────────────

	private function ws_send( $socket, string $data ): void {
		$len  = strlen( $data );
		$mask = random_bytes( 4 );

		// Build frame header (FIN=1, opcode=text=0x01, MASK=1)
		$header  = chr( 0x81 );
		if ( $len <= 125 ) {
			$header .= chr( 0x80 | $len );
		} elseif ( $len <= 65535 ) {
			$header .= chr( 0x80 | 126 ) . pack( 'n', $len );
		} else {
			$header .= chr( 0x80 | 127 ) . pack( 'J', $len );
		}
		$header .= $mask;

		// XOR-mask the payload
		$masked = '';
		for ( $i = 0; $i < $len; $i++ ) {
			$masked .= $data[ $i ] ^ $mask[ $i % 4 ];
		}

		fwrite( $socket, $header . $masked );
	}

	private function ws_read_frame( $socket ): ?array {
		$header = $this->safe_fread( $socket, 2 );
		if ( null === $header ) {
			return null;
		}

		$opcode = ord( $header[0] ) & 0x0F;
		$masked = ( ord( $header[1] ) & 0x80 ) !== 0;
		$length = ord( $header[1] ) & 0x7F;

		if ( 126 === $length ) {
			$ext = $this->safe_fread( $socket, 2 );
			if ( null === $ext ) return null;
			$length = unpack( 'n', $ext )[1];
		} elseif ( 127 === $length ) {
			$ext = $this->safe_fread( $socket, 8 );
			if ( null === $ext ) return null;
			$length = unpack( 'J', $ext )[1];
		}

		$mask_bytes = $masked ? $this->safe_fread( $socket, 4 ) : null;
		if ( $masked && null === $mask_bytes ) return null;

		$data = '';
		$rem  = (int) $length;
		while ( $rem > 0 ) {
			$chunk = $this->safe_fread( $socket, min( $rem, 8192 ) );
			if ( null === $chunk ) break;
			$data .= $chunk;
			$rem  -= strlen( $chunk );
		}

		if ( $masked && $mask_bytes ) {
			$unmasked = '';
			for ( $i = 0, $l = strlen( $data ); $i < $l; $i++ ) {
				$unmasked .= $data[ $i ] ^ $mask_bytes[ $i % 4 ];
			}
			$data = $unmasked;
		}

		return [
			'type' => ( 2 === $opcode ) ? 'binary' : 'text',
			'data' => $data,
		];
	}

	private function safe_fread( $socket, int $length ): ?string {
		$buf = '';
		$rem = $length;

		while ( $rem > 0 && ! feof( $socket ) ) {
			$chunk = fread( $socket, $rem );
			if ( false === $chunk || '' === $chunk ) {
				$meta = stream_get_meta_data( $socket );
				if ( $meta['timed_out'] ) {
					return null;
				}
				break;
			}
			$buf .= $chunk;
			$rem -= strlen( $chunk );
		}

		return ( strlen( $buf ) === $length ) ? $buf : null;
	}

	// ── Voice map & helpers ───────────────────────────────────────────────────

	private function resolve_voice( string $lang, string $gender ): string {
		$map = $this->voice_map();

		if ( isset( $map[ $lang ] ) ) {
			return $map[ $lang ][ $gender ] ?? $map[ $lang ]['female'];
		}

		$base = substr( $lang, 0, 2 );
		if ( isset( $map[ $base ] ) ) {
			return $map[ $base ][ $gender ] ?? $map[ $base ]['female'];
		}

		return 'female' === $gender ? 'en-US-AriaNeural' : 'en-US-GuyNeural';
	}

	private function voice_map(): array {
		return [
			'en'    => [ 'female' => 'en-US-AriaNeural',      'male' => 'en-US-GuyNeural'       ],
			'en-gb' => [ 'female' => 'en-GB-SoniaNeural',     'male' => 'en-GB-RyanNeural'      ],
			'en-au' => [ 'female' => 'en-AU-NatashaNeural',   'male' => 'en-AU-WilliamNeural'   ],
			'de'    => [ 'female' => 'de-DE-KatjaNeural',     'male' => 'de-DE-ConradNeural'    ],
			'fr'    => [ 'female' => 'fr-FR-DeniseNeural',    'male' => 'fr-FR-HenriNeural'     ],
			'es'    => [ 'female' => 'es-ES-ElviraNeural',    'male' => 'es-ES-AlvaroNeural'    ],
			'pt'    => [ 'female' => 'pt-PT-RaquelNeural',    'male' => 'pt-PT-DuarteNeural'    ],
			'pt-br' => [ 'female' => 'pt-BR-FranciscaNeural', 'male' => 'pt-BR-AntonioNeural'   ],
			'it'    => [ 'female' => 'it-IT-ElsaNeural',      'male' => 'it-IT-DiegoNeural'     ],
			'nl'    => [ 'female' => 'nl-NL-ColetteNeural',   'male' => 'nl-NL-MaartenNeural'   ],
			'pl'    => [ 'female' => 'pl-PL-ZofiaNeural',     'male' => 'pl-PL-MarekNeural'     ],
			'ru'    => [ 'female' => 'ru-RU-SvetlanaNeural',  'male' => 'ru-RU-DmitryNeural'    ],
			'ja'    => [ 'female' => 'ja-JP-NanamiNeural',    'male' => 'ja-JP-KeitaNeural'     ],
			'ko'    => [ 'female' => 'ko-KR-SunHiNeural',     'male' => 'ko-KR-InJoonNeural'    ],
			'zh-cn' => [ 'female' => 'zh-CN-XiaoxiaoNeural',  'male' => 'zh-CN-YunxiNeural'     ],
			'ar'    => [ 'female' => 'ar-EG-SalmaNeural',     'male' => 'ar-EG-ShakirNeural'    ],
			'hi'    => [ 'female' => 'hi-IN-SwaraNeural',     'male' => 'hi-IN-MadhurNeural'    ],
			'tr'    => [ 'female' => 'tr-TR-EmelNeural',      'male' => 'tr-TR-AhmetNeural'     ],
			'sv'    => [ 'female' => 'sv-SE-SofieNeural',     'male' => 'sv-SE-MattiasNeural'   ],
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

	private function generate_uuid(): string {
		return sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ),
			mt_rand( 0, 0xffff ),
			mt_rand( 0, 0x0fff ) | 0x4000,
			mt_rand( 0, 0x3fff ) | 0x8000,
			mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff )
		);
	}
}
