<?php

/**
 * The import's defaults fill the properties a source row does not map, and a
 * mapped column overrides its default.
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
 * Tests for the default values of an import configuration.
 */
#[CoversClass(MappingEngine::class)]
class MappingEngineDefaultsTest extends TestCase {
	use PassThroughL10nTrait;

	/**
	 * A configuration that maps the title column and defaults the status to "nieuw".
	 *
	 * @return array<string, mixed>
	 */
	private function configuration(): array {
		return [
			'fieldMappings' => [['source' => 'titel', 'target' => 'title']],
			'idStrategy'    => ['type' => 'generate'],
			'defaults'      => ['status' => 'nieuw'],
		];
	}//end configuration()

	/**
	 * Every object of a file without a status column gets the default status.
	 *
	 * @return void
	 */
	public function testObjectsOfAFileWithoutTheColumnGetTheDefault(): void {
		$engine = new MappingEngine(l10n: $this->passThroughL10n());

		$first  = $engine->mapRow(pack: $this->configuration(), sourceRow: ['titel' => 'Eerste'], rowNumber: 1);
		$second = $engine->mapRow(pack: $this->configuration(), sourceRow: ['titel' => 'Tweede'], rowNumber: 2);

		self::assertSame(expected: ['status' => 'nieuw', 'title' => 'Eerste'], actual: $first['data']);
		self::assertSame(expected: ['status' => 'nieuw', 'title' => 'Tweede'], actual: $second['data']);
	}//end testObjectsOfAFileWithoutTheColumnGetTheDefault()

	/**
	 * A status column that exists overrides the default for its rows.
	 *
	 * @return void
	 */
	public function testAColumnThatExistsOverridesTheDefault(): void {
		$configuration                    = $this->configuration();
		$configuration['fieldMappings'][] = ['source' => 'status', 'target' => 'status'];
		$engine                           = new MappingEngine(l10n: $this->passThroughL10n());

		$row = $engine->mapRow(pack: $configuration, sourceRow: ['titel' => 'Derde', 'status' => 'afgehandeld'], rowNumber: 3);

		self::assertSame(expected: 'afgehandeld', actual: $row['data']['status']);
	}//end testAColumnThatExistsOverridesTheDefault()
}//end class
