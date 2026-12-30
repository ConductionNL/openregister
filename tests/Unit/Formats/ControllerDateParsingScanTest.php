<?php

/**
 * Controllers read request dates through DateTimeNormalizer, never by constructing a date themselves.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/format-validators/spec.md#requirement-user-datetime-input-is-normalised-centrally
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;

use PHPUnit\Framework\TestCase;

/**
 * Scans lib/Controller for a date built straight from a value.
 */
final class ControllerDateParsingScanTest extends TestCase {
	/**
	 * A date built from a variable: `new DateTime($x)`, `new DateTimeImmutable($x)` or `date_create($x)`.
	 * A literal such as `new DateTime('now')` or `new DateTime()` names no request value and is allowed.
	 */
	private const DIRECT_PARSE = '/new\s+\\\\?DateTime(?:Immutable)?\s*\(\s*\$|\bdate_create(?:_immutable)?\s*\(\s*\$/';

	/**
	 * The pattern finds each form it is meant to find, and leaves the literal forms alone.
	 *
	 * @return void
	 */
	public function testThePatternFindsADirectParseAndNotALiteral(): void {
		foreach (['new DateTime($value)', 'new \\DateTimeImmutable( $raw )', 'date_create($value)', 'date_create_immutable($v)'] as $direct) {
			$this->assertSame(expected: 1, actual: preg_match(self::DIRECT_PARSE, $direct), message: $direct);
		}

		foreach (['new DateTime()', "new DateTime('now')", "new DateTimeImmutable('@' . \$ts)", '$this->dates->normalize(value: $value)'] as $allowed) {
			$this->assertSame(expected: 0, actual: preg_match(self::DIRECT_PARSE, $allowed), message: $allowed);
		}
	}//end testThePatternFindsADirectParseAndNotALiteral()

	/**
	 * Scenario "Controller date param uses the normaliser" of the format-validators spec:
	 * no file under lib/Controller builds a date straight from a value.
	 *
	 * @return void
	 */
	public function testNoControllerBuildsADateStraightFromAValue(): void {
		$controllers = dirname(__DIR__, 3) . '/lib/Controller/';
		$found       = [];
		$files       = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($controllers, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$lines = (array) file($file->getPathname());
			foreach ($lines as $number => $line) {
				if (preg_match(self::DIRECT_PARSE, $line) === 1) {
					$found[] = substr($file->getPathname(), strlen($controllers)) . ':' . ($number + 1);
				}
			}
		}

		$this->assertSame(
			expected: [],
			actual: $found,
			message: 'A controller builds a date from a value: ask DateTimeNormalizerInterface::normalize() instead'
		);
	}//end testNoControllerBuildsADateStraightFromAValue()
}//end class
