<?php

/**
 * ExampleSetListSources hands the list command the catalogue and the install record it was given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-list-the-sets-req-exs-008
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\ExampleSetListSources;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordInterface;
use PHPUnit\Framework\TestCase;

/**
 * The bundle keeps each source in its own slot.
 */

class ExampleSetListSourcesTest extends TestCase {
	public function testItKeepsTheCatalogueAndTheRecord(): void {
		$catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$record    = $this->createMock(ExampleSetRecordInterface::class);

		$sources = new ExampleSetListSources(catalogue: $catalogue, record: $record);

		self::assertSame($catalogue, $sources->catalogue);
		self::assertSame($record, $sources->record);
	}
}//end class
