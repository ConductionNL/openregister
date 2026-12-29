<?php

/**
 * Unit tests for ManualEntityCatalogueEntry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogueEntry;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ManualEntityCatalogueEntryTest extends TestCase {
	private function request(): ManualEntityRequest {
		return new ManualEntityRequest(fileId: 7, value: 'Jan', type: 'PERSON', actor: $this->createMock(IUser::class));
	}

	public function testAnExistingEntryIsReusedWithoutInsert(): void {
		$existing = new GdprEntity();
		$mapper   = $this->createMock(GdprEntityMapperInterface::class);
		$mapper->method('findOneInOrganisation')->with('Jan', 'PERSON', 'org-a')->willReturn($existing);
		$mapper->expects($this->never())->method('insert');

		[$entity, $new] = (new ManualEntityCatalogueEntry(gdprEntityMapper: $mapper))->lookupOrCreate(request: $this->request(), organisation: 'org-a');

		$this->assertSame($existing, $entity);
		$this->assertFalse($new);
	}

	public function testAMissingEntryIsCreatedWithItsCategoryAndOrganisation(): void {
		$mapper = $this->createMock(GdprEntityMapperInterface::class);
		$mapper->method('findOneInOrganisation')->willReturn(null);
		$mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		[$entity, $new] = (new ManualEntityCatalogueEntry(gdprEntityMapper: $mapper))->lookupOrCreate(request: $this->request(), organisation: 'org-a');

		$this->assertTrue($new);
		$this->assertSame('Jan', $entity->getValue());
		$this->assertSame('PERSON', $entity->getType());
		$this->assertSame('org-a', $entity->getOrganisation());
		$this->assertSame(EntityCategory::forType(type: 'PERSON'), $entity->getCategory());
		$this->assertNotEmpty($entity->getUuid());
		$this->assertNotNull($entity->getDetectedAt());
	}
}
