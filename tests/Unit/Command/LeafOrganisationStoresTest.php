<?php

/**
 * LeafOrganisationStores hands the adoption command the mapper and the reader it was given.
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
 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\LeafOrganisationStores;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use PHPUnit\Framework\TestCase;

/**
 * The bundle keeps each service in its own slot.
 */
class LeafOrganisationStoresTest extends TestCase {
	public function testItKeepsTheMapperAndTheReader(): void {
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$reader = $this->createMock(ObjectOperationsInterface::class);

		$stores = new LeafOrganisationStores(organisationMapper: $mapper, objectService: $reader);

		self::assertSame($mapper, $stores->organisationMapper);
		self::assertSame($reader, $stores->objectService);
	}
}//end class
