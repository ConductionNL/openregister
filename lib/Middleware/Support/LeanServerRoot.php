<?php

/**
 * Writes `OC::$SERVERROOT` out in a config file's source, for the lean entry's preflight (ADR-015).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

/**
 * Reads a config file that uses `OC::$SERVERROOT` before `OC` exists, from a copy with the root written out.
 *
 * The official image's `apps.config.php` sets `apps_paths` from `OC::$SERVERROOT`; read as is before boot it
 * throws, and every read took the normal boot. The copy has each `OC::$SERVERROOT` replaced, token by token,
 * by the value `OC::initPaths()` gives it (the real path of the Nextcloud root) and is cached beside LeanBaseCopy's
 * copy of `base.php`. A file that still needs Nextcloud after that stays unreadable. The boot itself reads the
 * config again through `OC\Config` with the real `OC` class; the copy only serves the preflight. This runs
 * before any autoloader, so it uses plain PHP only.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PhpToken::tokenize() is PHP's own static tokenizer.
 */
final class LeanServerRoot {

	/**
	 * The root as `OC::$SERVERROOT` holds it: the real path, with forward slashes.
	 *
	 * @var string
	 */
	private readonly string $serverRoot;

	/**
	 * Constructor.
	 *
	 * @param string $root The Nextcloud root, as the lean entry found it.
	 */
	public function __construct(private readonly string $root) {
		$real = realpath($root);
		if ($real === false) {
			$real = $root;
		}

		$this->serverRoot = str_replace('\\', '/', $real);
	}//end __construct()

	/**
	 * A config file's values, read from a copy with `OC::$SERVERROOT` written out.
	 *
	 * @param string               $file   The config file the plain read failed on.
	 * @param array<string, mixed> $config The config read so far, for the data directory.
	 *
	 * @return array<string, mixed>|null The file's `$CONFIG`, or null when the copy cannot help or be written.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function read(string $file, array $config): ?array {
		$source   = (string)file_get_contents($file);
		$rendered = self::writeOut(source: $source, root: $this->serverRoot);
		if ($rendered === null) {
			return null;
		}

		$dataDir = rtrim((string)($config['datadirectory'] ?? ($this->root . '/data')), '/');
		$copy    = $dataDir . '/openregister_lean/config-' . sha1($this->root . "\0" . $file . "\0" . $source) . '.php';
		if (is_file($copy) === false && LeanBaseCopy::writeCopy(file: $copy, content: $rendered) === false) {
			return null;
		}

		return LeanPreflight::configFile(file: $copy);
	}//end read()

	/**
	 * The source with every `OC::$SERVERROOT` (also `\OC::$SERVERROOT`) replaced by the root as a string literal.
	 *
	 * @param string $source The PHP source.
	 * @param string $root   The value to write in.
	 *
	 * @return string|null The new source, or null when the source has no `OC::$SERVERROOT`.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function writeOut(string $source, string $root): ?string {
		$out = self::replaced(tokens: \PhpToken::tokenize($source), root: $root);

		// The tokens join back to the source exactly, and the literal written in starts with a quote, so an
		// unchanged result means there was nothing to replace.
		if ($out === $source) {
			return null;
		}

		return $out;
	}//end writeOut()

	/**
	 * The tokens joined back together, with every `OC::$SERVERROOT` written as the root's string literal.
	 *
	 * @param list<\PhpToken> $tokens The tokens of the source.
	 * @param string          $root   The value to write in.
	 *
	 * @return string The joined source.
	 */
	private static function replaced(array $tokens, string $root): string {
		$count = count($tokens);
		$out   = '';
		for ($index = 0; $index < $count; $index++) {
			$end = self::serverRootEnd(tokens: $tokens, start: $index);
			if ($end === null) {
				$out .= $tokens[$index]->text;
				continue;
			}

			$out  .= var_export($root, true);
			$index = $end;
		}

		return $out;
	}//end replaced()

	/**
	 * Where an `OC::$SERVERROOT` that starts at a token ends.
	 *
	 * @param list<\PhpToken> $tokens The tokens.
	 * @param int             $start  The token to look at.
	 *
	 * @return int|null The index of its `$SERVERROOT` token, or null when none starts here.
	 */
	private static function serverRootEnd(array $tokens, int $start): ?int {
		if (self::isOcClass(token: $tokens[$start]) === false) {
			return null;
		}

		$next = self::doubleColonAfter(tokens: $tokens, start: $start);
		if ($next === null) {
			return null;
		}

		$variable = self::nextSignificant(tokens: $tokens, from: ($next + 1));

		if (self::isServerRootAt(tokens: $tokens, index: $variable) === true) {
			return $variable;
		}

		return null;
	}//end serverRootEnd()

	/**
	 * The `::` that follows a token, skipping whitespace and comments.
	 *
	 * @param list<\PhpToken> $tokens The tokens.
	 * @param int             $start  The token it should follow.
	 *
	 * @return int|null The index of the `::`, or null when the next significant token is something else.
	 */
	private static function doubleColonAfter(array $tokens, int $start): ?int {
		$next = self::nextSignificant(tokens: $tokens, from: ($start + 1));
		if ($next !== null && $tokens[$next]->is(T_DOUBLE_COLON) === true) {
			return $next;
		}

		return null;
	}//end doubleColonAfter()

	/**
	 * Whether a token names the `OC` class, with or without a leading backslash.
	 *
	 * @param \PhpToken $token The token.
	 *
	 * @return bool
	 */
	private static function isOcClass(\PhpToken $token): bool {
		return $token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) === true && ltrim($token->text, '\\') === 'OC';
	}//end isOcClass()

	/**
	 * Whether the token at an index is the `$SERVERROOT` variable.
	 *
	 * @param list<\PhpToken> $tokens The tokens.
	 * @param int|null        $index  The token to look at, if there is one.
	 *
	 * @return bool
	 */
	private static function isServerRootAt(array $tokens, ?int $index): bool {
		return $index !== null && $tokens[$index]->is(T_VARIABLE) === true && $tokens[$index]->text === '$SERVERROOT';
	}//end isServerRootAt()

	/**
	 * The next token that is not whitespace or a comment.
	 *
	 * @param list<\PhpToken> $tokens The tokens.
	 * @param int             $from   Where to start.
	 *
	 * @return int|null Its index, or null at the end.
	 */
	private static function nextSignificant(array $tokens, int $from): ?int {
		$count = count($tokens);
		for ($index = $from; $index < $count; $index++) {
			if ($tokens[$index]->isIgnorable() === false) {
				return $index;
			}
		}

		return null;
	}//end nextSignificant()
}//end class
