<?php

/**
 * No logger call in lib/ carries an object's data.
 *
 * A log line may name an object by its id, uuid, register and schema, never by its content: a BSN or a name
 * in a debug line ends up in every log shipper and backup the instance has. This scans every PSR logger call
 * in lib/ and refuses the shapes that put object content into the message or the context: a bare object or
 * payload variable as a context value, an object entity's getObject() or jsonSerialize(), and the personal
 * data a GDPR match found.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#scenario-sensitive-data-exclusion-from-logs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @coversNothing
 */
final class LogContextCarriesNoObjectDataTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * PSR-3 methods a logger call goes through.
	 *
	 * @var list<string>
	 */
	private const LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'];

	/**
	 * Argument shapes that carry object content, keyed by why.
	 *
	 * @var array<string, string>
	 */
	private const FORBIDDEN = [
		'an object or payload variable as a context value' =>
			'/=>\s*\$(object|objectData|data|mappedData|sourceData|properties|payload|body|entry|arguments)\s*[,\])]/',
		'an object entity\'s data' => '/\$(object|entity|objectEntity|existingObject|savedObject)->(getObject|jsonSerialize)\(\)/',
		'the personal data a GDPR match found' => '/gdprEntities/',
	];

	/**
	 * Every logger call in lib/ is free of the forbidden shapes.
	 *
	 * @return void
	 */
	public function testNoLoggerCallCarriesObjectData(): void {
		$calls = self::loggerCalls();
		$this->assertGreaterThan(
			expected: 1000,
			actual: count($calls),
			message: 'The scan found too few logger calls; it no longer reads lib/.'
		);

		$found = [];
		foreach ($calls as $where => $arguments) {
			foreach (self::FORBIDDEN as $why => $pattern) {
				if (preg_match($pattern, $arguments) === 1) {
					$found[] = $where . ' logs ' . $why . ': ' . substr($arguments, 0, 200);
				}
			}
		}

		$this->assertSame(
			expected: [],
			actual: $found,
			message: "Log the object's id, uuid, register and schema instead:\n" . implode(separator: "\n", array: $found)
		);
	}//end testNoLoggerCallCarriesObjectData()

	/**
	 * The scan sees a forbidden shape when one is there.
	 *
	 * @return void
	 */
	public function testTheScanRefusesAnObjectInTheContext(): void {
		$calls = self::callsIn(source: "<?php \$this->logger->debug(message: 'x', context: ['object' => \$object]);", file: 'probe.php');

		$this->assertCount(expectedCount: 1, haystack: $calls);
		$this->assertMatchesRegularExpression(
			pattern: self::FORBIDDEN['an object or payload variable as a context value'],
			string: (string)reset($calls)
		);
	}//end testTheScanRefusesAnObjectInTheContext()

	/**
	 * Every logger call in lib/, keyed by file and line, with its argument list on one line.
	 *
	 * @return array<string, string>
	 */
	private static function loggerCalls(): array {
		$lib = realpath(self::LIB);
		$calls = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$relative = substr($file->getPathname(), strlen($lib) + 1);
			$calls += self::callsIn(source: (string)file_get_contents($file->getPathname()), file: $relative);
		}

		return $calls;
	}//end loggerCalls()

	/**
	 * The logger calls in one file's source.
	 *
	 * @param string $source The PHP source.
	 * @param string $file   The name to key the calls by.
	 *
	 * @return array<string, string>
	 */
	private static function callsIn(string $source, string $file): array {
		$tokens = token_get_all($source);
		$calls = [];
		foreach (array_keys($tokens) as $index) {
			$method = self::loggerMethodAt(tokens: $tokens, index: $index);
			if ($method === null) {
				continue;
			}

			$open = $index + 2;
			while (is_array($tokens[$open] ?? null) === true && $tokens[$open][0] === T_WHITESPACE) {
				$open++;
			}

			if (($tokens[$open] ?? null) !== '(') {
				continue;
			}

			$calls[$file . ':' . $method] = self::balanced(tokens: $tokens, open: $open);
		}

		return $calls;
	}//end callsIn()

	/**
	 * The line of a logger method call starting at this `->`, or null when there is none.
	 *
	 * @param array<int, mixed> $tokens The file's tokens.
	 * @param int               $index  The token to look at.
	 *
	 * @return int|null
	 */
	private static function loggerMethodAt(array $tokens, int $index): ?int {
		$arrow = $tokens[$index];
		$name = ($tokens[$index + 1] ?? null);
		if (is_array($arrow) === false || in_array($arrow[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) === false
			|| is_array($name) === false || $name[0] !== T_STRING || in_array($name[1], self::LEVELS, true) === false
		) {
			return null;
		}

		$receiver = '';
		for ($back = $index - 1; $back >= 0; $back--) {
			$token = $tokens[$back];
			if (is_array($token) === false || in_array($token[0], [T_VARIABLE, T_STRING, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) === false) {
				break;
			}

			$receiver = $token[1] . $receiver;
		}

		if (stripos($receiver, 'log') === false) {
			return null;
		}

		return $name[2];
	}//end loggerMethodAt()

	/**
	 * The text of a bracketed argument list, whitespace folded to single spaces.
	 *
	 * @param array<int, mixed> $tokens The file's tokens.
	 * @param int               $open   The index of the opening parenthesis.
	 *
	 * @return string
	 */
	private static function balanced(array $tokens, int $open): string {
		$depth = 0;
		$text = '';
		$count = count($tokens);
		for ($at = $open; $at < $count; $at++) {
			$piece = $tokens[$at];
			if (is_array($piece) === true) {
				$piece = $piece[1];
			}

			if ($piece === '(' || $piece === '[') {
				$depth++;
			}

			if ($piece === ')' || $piece === ']') {
				$depth--;
			}

			$text .= $piece;
			if ($depth === 0) {
				break;
			}
		}

		return (string)preg_replace('/\s+/', ' ', $text);
	}//end balanced()
}//end class
