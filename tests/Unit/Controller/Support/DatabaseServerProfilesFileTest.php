<?php

/**
 * The profile tables DatabaseServerProfile reads from database-server-profiles.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The file holds the five tables, `unknown` carries every field `describe()` reports, and each
 * platform table only overrides fields that `unknown` has.
 */
#[CoversNothing]
class DatabaseServerProfilesFileTest extends TestCase {
	private const FILE = __DIR__ . '/../../../../lib/Controller/Support/database-server-profiles.json';

	private function profiles(): array {
		return json_decode((string) file_get_contents(self::FILE), true, 4, JSON_THROW_ON_ERROR);
	}

	public function testTheFileHoldsTheFiveTables(): void {
		$this->assertSame(['unknown', 'sqlite', 'mysql', 'postgres', 'pgvector'], array_keys($this->profiles()));
	}

	public function testUnknownCarriesEveryReportedField(): void {
		$this->assertSame(
			[
				'type' => 'Unknown',
				'version' => 'Unknown',
				'vectorSupport' => false,
				'recommendedPlugin' => null,
				'performanceNote' => null,
				'extensions' => [],
			],
			$this->profiles()['unknown']
		);
	}

	public function testEachPlatformTableOnlyOverridesKnownFields(): void {
		$profiles = $this->profiles();
		foreach (['sqlite', 'mysql', 'postgres', 'pgvector'] as $name) {
			$this->assertSame([], array_diff_key($profiles[$name], $profiles['unknown']), $name);
			$this->assertNotEmpty($profiles[$name]['recommendedPlugin'], $name);
		}
	}

	public function testOnlyPgvectorTurnsVectorSupportOn(): void {
		$profiles = $this->profiles();
		$this->assertTrue($profiles['pgvector']['vectorSupport']);
		foreach (['sqlite', 'mysql', 'postgres'] as $name) {
			$this->assertArrayNotHasKey('vectorSupport', $profiles[$name], $name);
		}
	}
}
