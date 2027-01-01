<?php

/**
 * No logger call in lib/ hands a whole object's data to the log.
 *
 * production-observability, scenario "Sensitive data exclusion from logs": an
 * object may carry a BSN or other personal data, so a log entry names the
 * object by UUID, register and schema and never carries its data. This test
 * scans every logger call in lib/ for the ways object data reaches a context
 * (`getObject()`, the object array, `jsonSerialize()` of an entity) so a new
 * call that does so fails here instead of in a log aggregator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversNothing]
final class LogContextPiiTest extends TestCase {

	/**
	 * The app's lib directory.
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * A logger call's opening: the receiver, the level and the parenthesis.
	 */
	private const CALL = '/(?:\$this->logger|\$logger|->logger)\s*->\s*(?:debug|info|notice|warning|error|critical|alert|emergency|log)\s*\(/';

	/**
	 * Ways an object's data reaches a log context.
	 */
	private const LEAKS = [
		'/->getObject\(\)/',
		'/->getObjectArray\(/',
		'/\$(?:object|entity|objectEntity)->jsonSerialize\(\)/',
		'/json_encode\(\s*\$(?:object|entity|objectData|data)\b/',
		'/=>\s*\$(?:objectData|object|entity)\s*[,\]]/',
	];

	/**
	 * Every logger call in lib/ is free of object data.
	 *
	 * @return void
	 */
	public function testNoLoggerCallCarriesObjectData(): void {
		$calls     = 0;
		$offenders = [];
		$files     = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::LIB));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			foreach (self::callsIn(source: $source) as $offset => $arguments) {
				$calls++;
				foreach (self::LEAKS as $leak) {
					if (preg_match($leak, $arguments) === 1) {
						$offenders[] = substr($file->getPathname(), strlen(self::LIB) + 1).':'.(substr_count(substr($source, 0, $offset), "\n") + 1);
						break;
					}
				}
			}
		}

		$this->assertGreaterThan(1000, $calls, 'The scan found too few logger calls; the pattern no longer matches.');
		$this->assertSame([], $offenders, 'These logger calls put object data in the log; log the UUID, register and schema instead.');
	}//end testNoLoggerCallCarriesObjectData()

	/**
	 * The argument text of every logger call in the source, by the call's offset.
	 *
	 * @param string $source The PHP source.
	 *
	 * @return array<int, string>
	 */
	private static function callsIn(string $source): array {
		preg_match_all(self::CALL, $source, $matches, PREG_OFFSET_CAPTURE);
		$calls = [];
		foreach ($matches[0] as [$opening, $offset]) {
			$start = $offset + strlen($opening);
			$depth = 1;
			$end   = $start;
			$size  = strlen($source);
			while ($end < $size && $depth > 0) {
				$depth += match ($source[$end]) {
					'(' => 1,
					')' => -1,
					default => 0,
				};
				$end++;
			}

			$calls[$offset] = substr($source, $start, $end - $start - 1);
		}

		return $calls;
	}//end callsIn()
}//end class
