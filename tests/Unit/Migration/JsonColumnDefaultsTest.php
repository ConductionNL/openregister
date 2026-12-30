<?php

/**
 * No migration gives a JSON column a literal default.
 *
 * MySQL refuses a literal default on a JSON (or TEXT/BLOB) column, so a single
 * `'default' => '[]'` or `->setDefault('{}')` on one stops a fresh MySQL
 * install at `occ app:enable` (#2727, #4311). The entities default these
 * fields in PHP; the column carries no default.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class JsonColumnDefaultsTest extends TestCase {

	/**
	 * Every addColumn() of a JSON or TEXT column, with the default it is given.
	 *
	 * @return void
	 */
	public function testNoMigrationGivesAJsonColumnALiteralDefault(): void {
		$offenders = [];
		foreach (glob(__DIR__ . '/../../../lib/Migration/*.php') as $file) {
			$source = (string)file_get_contents($file);
			$pattern = '/addColumn\(\s*(?:name:\s*)?[\'"][^\'"]+[\'"]\s*,\s*(?:typeName:\s*)?(?:Types::(?:JSON|TEXT)|[\'"](?:json|text)[\'"])\s*,(?<options>[^;]*?)\)(?<chain>\s*->setDefault\([^)]*\))?\s*;/s';
			preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				$literalOption = preg_match('/[\'"]default[\'"]\s*=>\s*[\'"]/', $match['options']) === 1;
				$literalChain = isset($match['chain']) === true && preg_match('/setDefault\(\s*(?:default:\s*)?[\'"]/', $match['chain']) === 1;
				if ($literalOption === true || $literalChain === true) {
					$offenders[] = basename($file) . ': ' . trim(preg_replace('/\s+/', ' ', $match[0]));
				}
			}
		}

		$this->assertSame([], $offenders);
	}//end testNoMigrationGivesAJsonColumnALiteralDefault()
}//end class
