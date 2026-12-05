<?php
/**
 * LanguageDetector – works out which language a post is written in.
 *
 * Order: per-post override → Polylang/WPML → text detection → site locale → settings default.
 * Text detection uses the Unicode script first, then a stop-word score for Latin and
 * Cyrillic languages. It is deliberately simple and fast (runs on save and in the editor).
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LanguageDetector {

	/**
	 * Common words per Latin/Cyrillic language (lower-case).
	 */
	const STOPWORDS = [
		'en' => [ 'the', 'and', 'of', 'to', 'is', 'in', 'that', 'it', 'for', 'you', 'with', 'this', 'are', 'was', 'on', 'be', 'have', 'not', 'your', 'can' ],
		'es' => [ 'el', 'la', 'de', 'que', 'y', 'en', 'los', 'las', 'por', 'con', 'para', 'una', 'del', 'es', 'se', 'no', 'más', 'como', 'pero', 'su' ],
		'fr' => [ 'le', 'la', 'les', 'de', 'des', 'et', 'est', 'un', 'une', 'du', 'que', 'qui', 'dans', 'pour', 'pas', 'sur', 'avec', 'ce', 'vous', 'nous' ],
		'de' => [ 'der', 'die', 'das', 'und', 'ist', 'nicht', 'ein', 'eine', 'zu', 'den', 'mit', 'sich', 'auf', 'für', 'ich', 'sie', 'es', 'dem', 'auch', 'wir' ],
		'pl' => [ 'i', 'w', 'nie', 'się', 'na', 'to', 'że', 'z', 'jest', 'do', 'jak', 'ale', 'co', 'tak', 'za', 'od', 'czy', 'jego', 'oraz', 'być' ],
		'nl' => [ 'de', 'het', 'een', 'en', 'van', 'is', 'dat', 'op', 'te', 'zijn', 'niet', 'met', 'voor', 'ook', 'je', 'maar', 'aan', 'om', 'wordt', 'deze' ],
		'pt' => [ 'o', 'a', 'de', 'que', 'e', 'do', 'da', 'em', 'um', 'uma', 'para', 'com', 'não', 'os', 'as', 'no', 'na', 'por', 'mais', 'você' ],
		'it' => [ 'il', 'di', 'che', 'e', 'la', 'per', 'un', 'una', 'non', 'sono', 'del', 'della', 'con', 'si', 'gli', 'le', 'anche', 'questo', 'come', 'più' ],
		'tr' => [ 've', 'bir', 'bu', 'için', 'ile', 'de', 'da', 'çok', 'gibi', 'daha', 'ama', 'olan', 'en', 'ne', 'var', 'mı', 'kadar', 'sonra', 'her', 'olarak' ],
		'id' => [ 'dan', 'yang', 'di', 'ini', 'itu', 'dengan', 'untuk', 'tidak', 'dari', 'dalam', 'akan', 'pada', 'juga', 'saya', 'ada', 'adalah', 'kami', 'atau', 'bisa', 'oleh' ],
		'sv' => [ 'och', 'att', 'det', 'som', 'en', 'är', 'på', 'för', 'med', 'har', 'inte', 'av', 'till', 'den', 'jag', 'om', 'ett', 'men', 'kan', 'vi' ],
		'ru' => [ 'и', 'в', 'не', 'на', 'что', 'с', 'как', 'это', 'по', 'но', 'он', 'к', 'из', 'за', 'для', 'от', 'так', 'же', 'все', 'его' ],
		'uk' => [ 'і', 'в', 'не', 'на', 'що', 'з', 'як', 'це', 'та', 'до', 'для', 'від', 'за', 'але', 'його', 'про', 'також', 'вона', 'ми', 'їх' ],
	];

	/**
	 * Resolve the narration language for a post.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $text Extracted text (optional; extracted if empty).
	 * @return array{code:string,source:string}
	 */
	public static function for_post( \WP_Post $post, string $text = '' ): array {
		$prefs = get_post_meta( $post->ID, VoiceNarrator::META_PREFS, true );
		if ( is_array( $prefs ) && ! empty( $prefs['lang'] ) && LanguageRegistry::exists( $prefs['lang'] ) ) {
			return [ 'code' => $prefs['lang'], 'source' => 'override' ];
		}

		$settings = VoiceNarrator::get_option();
		if ( 'fixed' === $settings['language_mode'] && LanguageRegistry::exists( $settings['language'] ) ) {
			return [ 'code' => $settings['language'], 'source' => 'settings' ];
		}

		$plugin_lang = self::from_multilingual_plugin( $post->ID );
		if ( $plugin_lang ) {
			return [ 'code' => $plugin_lang, 'source' => 'multilingual' ];
		}

		if ( '' === $text ) {
			$text = TextExtractor::from_post( $post );
		}
		$detected = self::detect( $text );
		if ( $detected ) {
			return [ 'code' => $detected, 'source' => 'detected' ];
		}

		$site = self::from_locale( get_locale() );
		if ( $site ) {
			return [ 'code' => $site, 'source' => 'site' ];
		}

		return [ 'code' => LanguageRegistry::exists( $settings['language'] ) ? $settings['language'] : 'en', 'source' => 'settings' ];
	}

	/**
	 * Polylang / WPML post language, if known and supported.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function from_multilingual_plugin( int $post_id ): string {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$slug = pll_get_post_language( $post_id, 'locale' );
			$code = $slug ? self::from_locale( (string) $slug ) : '';
			if ( $code ) {
				return $code;
			}
		}

		$details = apply_filters( 'wpml_post_language_details', null, $post_id );
		if ( is_array( $details ) && ! empty( $details['locale'] ) ) {
			return self::from_locale( (string) $details['locale'] );
		}

		return '';
	}

	/**
	 * Map a WP locale (bn_BD, pt_BR…) to a supported language code.
	 *
	 * @param string $locale Locale.
	 */
	public static function from_locale( string $locale ): string {
		$code = strtolower( substr( $locale, 0, 2 ) );
		return LanguageRegistry::exists( $code ) ? $code : '';
	}

	/**
	 * Detect the language of a text.
	 *
	 * @param string $text Text.
	 * @return string Language code or '' when unsure.
	 */
	public static function detect( string $text ): string {
		$sample = mb_substr( $text, 0, 6000 );
		if ( '' === trim( $sample ) ) {
			return '';
		}

		$scripts = [
			'bn' => '/[\x{0980}-\x{09FF}]/u',
			'hi' => '/[\x{0900}-\x{097F}]/u',
			'ar' => '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}]/u',
			'he' => '/[\x{0590}-\x{05FF}]/u',
			'el' => '/[\x{0370}-\x{03FF}]/u',
			'th' => '/[\x{0E00}-\x{0E7F}]/u',
			'ko' => '/[\x{AC00}-\x{D7AF}]/u',
			'ja' => '/[\x{3040}-\x{30FF}]/u',
			'zh' => '/[\x{4E00}-\x{9FFF}]/u',
			'cy' => '/[\x{0400}-\x{04FF}]/u',
			'la' => '/[A-Za-z\x{00C0}-\x{024F}]/u',
		];

		$counts = [];
		foreach ( $scripts as $key => $pattern ) {
			$counts[ $key ] = (int) preg_match_all( $pattern, $sample );
		}

		// Japanese uses Han too: any kana means Japanese.
		if ( $counts['ja'] > 10 ) {
			$counts['zh'] = 0;
		}

		arsort( $counts );
		$top = (string) key( $counts );

		if ( 0 === reset( $counts ) ) {
			return '';
		}

		if ( 'ar' === $top ) {
			// Urdu and Persian share the Arabic script; their extra letters decide.
			$urdu    = (int) preg_match_all( '/[\x{0679}\x{0688}\x{0691}\x{06BA}\x{06BE}\x{06C1}\x{06D2}]/u', $sample );
			$persian = (int) preg_match_all( '/[\x{067E}\x{0686}\x{0698}\x{06AF}\x{06CC}]/u', $sample );
			if ( $urdu > 5 && $urdu >= $persian / 2 ) {
				return 'ur';
			}
			return $persian > 5 ? 'fa' : 'ar';
		}

		if ( 'cy' === $top ) {
			return self::by_stopwords( $sample, [ 'ru', 'uk' ] ) ?: 'ru';
		}

		if ( 'la' === $top ) {
			// Vietnamese has many unique diacritics.
			if ( preg_match_all( '/[ăâđêôơưạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]/u', mb_strtolower( $sample ) ) > 10 ) {
				return 'vi';
			}
			return self::by_stopwords( $sample, [ 'en', 'es', 'fr', 'de', 'pl', 'nl', 'pt', 'it', 'tr', 'id', 'sv' ] );
		}

		return LanguageRegistry::exists( $top ) ? $top : '';
	}

	/**
	 * Pick the language whose stop-words appear most.
	 *
	 * @param string   $text      Text.
	 * @param string[] $languages Candidates.
	 */
	private static function by_stopwords( string $text, array $languages ): string {
		$words = preg_split( '/[^\p{L}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $words ) {
			return '';
		}

		$freq = array_count_values( array_slice( $words, 0, 1500 ) );
		$best = '';
		$high = 0;

		foreach ( $languages as $lang ) {
			$score = 0;
			foreach ( self::STOPWORDS[ $lang ] as $word ) {
				$score += $freq[ $word ] ?? 0;
			}
			if ( $score > $high ) {
				$high = $score;
				$best = $lang;
			}
		}

		// Require a minimum signal so random words don't decide.
		return $high >= 3 ? $best : '';
	}
}
