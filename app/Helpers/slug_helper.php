<?php

/**
 * Slug helpers.
 *
 * Slugs end up in public URLs, and App::$permittedURIChars only allows
 * ASCII letters, digits and a few symbols. CodeIgniter's url_title() keeps
 * Unicode letters (e.g. "ż"), which then fail with "The URI you submitted
 * has disallowed characters". make_slug() transliterates to ASCII first.
 */

if (! function_exists('make_slug')) {

	/**
	 * Turn any text into a lowercase ASCII slug: a-z, 0-9 and "-".
	 * Returns an empty string when nothing usable is left.
	 */
	function make_slug(string $text, string $separator = '-'): string
	{
		$text = trim($text);

		if ($text === '') {
			return '';
		}

		// Transliterate to ASCII: "ż" => "z", "ß" => "ss", "Ж" => "Zh".
		if (function_exists('transliterator_transliterate')) {
			$ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);

			if (is_string($ascii)) {
				$text = $ascii;
			}
		} else {
			helper('text');
			$text = convert_accented_characters($text);
		}

		$slug = url_title($text, $separator, true);

		// Drop anything still outside ASCII (e.g. untransliterable symbols).
		$quoted = preg_quote($separator, '/');
		$slug   = preg_replace('/[^a-z0-9' . $quoted . ']+/', '', $slug) ?? '';
		$slug   = preg_replace('/' . $quoted . '{2,}/', $separator, $slug) ?? '';

		return trim($slug, $separator);
	}
}
