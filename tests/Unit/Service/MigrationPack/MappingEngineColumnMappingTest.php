<?php

/**
 * The import's column mapping renames source columns onto schema properties and
 * ignores the columns it does not name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\MigrationPack
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\MigrationPack;

use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the column-to-property mapping of an import configuration.
 */
#[CoversClass(MappingEngine::class)]
class MappingEngineColumnMappingTest extends TestCase {
	use PassThroughL10nTrait;

	/**
	 * A file with Dutch column names is mapped onto the English properties, and a column the mapping does not name is ignored.
	 *
	 * @return void
	 */
	public function testDutchColumnsBecomeEnglishPropertiesAndUnmappedColumnsAreIgnored(): void {
		$configuration = [
			'fieldMappings' => [
				['source' => 'Titel', 'target' => 'title'],
				['source' => 'Omschrijving', 'target' => 'description'],
				['source' => 'Locatie', 'target' => 'location'],
			],
			'idStrategy'    => ['type' => 'generate'],
		];
		$row           = [
			'Titel'        => 'Kapotte lantaarn',
			'Omschrijving' => 'Geen licht in de straat',
			'Locatie'      => 'Dorpsstraat 1',
			'Notitie'      => 'Niet in de mapping',
		];

		$mapped = (new MappingEngine(l10n: $this->passThroughL10n()))->mapRow(pack: $configuration, sourceRow: $row, rowNumber: 1);

		self::assertSame(
			expected: ['title' => 'Kapotte lantaarn', 'description' => 'Geen licht in de straat', 'location' => 'Dorpsstraat 1'],
			actual: $mapped['data']
		);
		self::assertArrayNotHasKey(key: 'Notitie', array: $mapped['data']);
		self::assertArrayNotHasKey(key: 'Titel', array: $mapped['data']);
	}//end testDutchColumnsBecomeEnglishPropertiesAndUnmappedColumnsAreIgnored()
}//end class
