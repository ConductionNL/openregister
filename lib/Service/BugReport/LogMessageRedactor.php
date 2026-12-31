<?php

/**
 * OpenRegister log message redactor
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

/**
 * Removes personal data and secrets from a log message before it leaves the server.
 *
 * In order: credentials (`Authorization` headers, `Bearer`/`Basic` values, and the
 * value after any key ending in password, passwd, pwd, passphrase, token, secret
 * or api key), paths under the data directory, email addresses, IPv4 and IPv6
 * addresses, the given user ids and display names, hex strings of 32 or more
 * characters, and base64-like strings of 40 or more characters that mix digits,
 * upper and lower case. Each is replaced by a bracketed placeholder. A message
 * that is not valid UTF-8 is scrubbed first; a failing pattern empties the message
 * rather than return it unredacted.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
class LogMessageRedactor {

	private const SECRET_KEY = '([A-Za-z_-]*(?:password|passwd|pwd|passphrase|token|secret|api[_-]?key|apikey))';

	private const SECRET_VALUE = '(?:"[^"]*"|\'[^\']*\'|[^\s"\'&,;]+)';

	private const SECRET_PATTERNS = [
		'/Authorization["\']?\s*[:=]\s*["\']?(?:(?:Bearer|Basic|Digest|Token)\s+)?[^\s"\',;]+/i' => 'Authorization: [redacted]',
		'/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/' => '$1 [redacted]',
		'/'.self::SECRET_KEY.'(["\']?\s*[:=]\s*)'.self::SECRET_VALUE.'/i' => '$1$2[redacted]',
	];

	private const ADDRESS_PATTERNS = [
		'/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/' => '[email]',
		'/(?<![\d.])(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)(?!\d|\.\d)/' => '[ip]',
	];

	private const IPV6_CANDIDATE = '/(?<![\w:])(?:[0-9A-Fa-f]{0,4}:){2,7}[0-9A-Fa-f]{0,4}(?![\w:])/';

	private const HEX = '/\b[0-9A-Fa-f]{32,}\b/';

	private const BASE64_CANDIDATE = '/[A-Za-z0-9+\/_-]{40,}={0,2}/';

	/**
	 * Redact one log message.
	 *
	 * @param string         $message The raw message
	 * @param RedactionTerms $terms   The user names and data directory of this server
	 *
	 * @return string The message with every match replaced
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function redact(string $message, RedactionTerms $terms): string {
		$text = mb_scrub($message, 'UTF-8');
		$text = $this->replaceAll(text: $text, patterns: self::SECRET_PATTERNS);
		$text = $this->replaceDataPaths(text: $text, dataDirectory: $terms->dataDirectory);
		$text = $this->replaceAll(text: $text, patterns: self::ADDRESS_PATTERNS);
		$text = $this->replaceIpv6(text: $text);
		$text = $this->replaceNames(text: $text, names: $terms->names);

		return $this->replaceOpaqueStrings(text: $text);
	}//end redact()

	/**
	 * Apply a pattern => replacement map.
	 *
	 * @param string                $text     The text
	 * @param array<string, string> $patterns Regex => replacement
	 *
	 * @return string The text, or '' when a pattern fails
	 */
	private function replaceAll(string $text, array $patterns): string {
		return preg_replace(array_keys($patterns), array_values($patterns), $text) ?? '';
	}//end replaceAll()

	/**
	 * Replace absolute paths under the data directory.
	 *
	 * @param string $text          The text
	 * @param string $dataDirectory The data directory, '' when unknown
	 *
	 * @return string The text
	 */
	private function replaceDataPaths(string $text, string $dataDirectory): string {
		$root = rtrim($dataDirectory, '/');
		if ($root === '') {
			return $text;
		}

		$pattern = '#'.preg_quote($root, '#').'(?:/[^\s"\'<>,;]*)?#';

		return $this->replaceAll(text: $text, patterns: [$pattern => '[datadir]']);
	}//end replaceDataPaths()

	/**
	 * Replace IPv6 addresses; a colon run that is not a valid address (a time) stays.
	 *
	 * @param string $text The text
	 *
	 * @return string The text
	 */
	private function replaceIpv6(string $text): string {
		$replace = static function (array $match): string {
			if (filter_var($match[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
				return '[ip]';
			}

			return $match[0];
		};

		return preg_replace_callback(self::IPV6_CANDIDATE, $replace, $text) ?? '';
	}//end replaceIpv6()

	/**
	 * Replace user ids and display names as whole words, case-insensitively.
	 *
	 * @param string       $text  The text
	 * @param list<string> $names The names, longest replaced first
	 *
	 * @return string The text
	 */
	private function replaceNames(string $text, array $names): string {
		$names = array_unique(array_filter($names, static fn (string $name): bool => mb_strlen(trim($name)) >= 2));
		usort($names, static fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));
		$patterns = [];
		foreach ($names as $name) {
			$patterns['/(?<![\p{L}\p{N}_\[])'.preg_quote(trim($name), '/').'(?![\p{L}\p{N}_\]])/iu'] = '[user]';
		}

		return $this->replaceAll(text: $text, patterns: $patterns);
	}//end replaceNames()

	/**
	 * Replace long hex strings and base64-like strings that mix digits and both cases.
	 *
	 * @param string $text The text
	 *
	 * @return string The text
	 */
	private function replaceOpaqueStrings(string $text): string {
		$text    = $this->replaceAll(text: $text, patterns: [self::HEX => '[hex]']);
		$replace = static function (array $match): string {
			$mixed = preg_match('/\d/', $match[0]) === 1 && preg_match('/[a-z]/', $match[0]) === 1 && preg_match('/[A-Z]/', $match[0]) === 1;
			if ($mixed === true) {
				return '[token]';
			}

			return $match[0];
		};

		return preg_replace_callback(self::BASE64_CANDIDATE, $replace, $text) ?? '';
	}//end replaceOpaqueStrings()
}//end class
