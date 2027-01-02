<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A manual entity reuses the catalogue entry with its value and type in its
 * organisation, and otherwise inserts a new one with the server-derived category.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogueEntry;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ManualEntityCatalogueEntryTest extends TestCase
{
    private function request(): ManualEntityRequest
    {
        return new ManualEntityRequest(fileId: 42, value: 'Maria Bakker', type: 'PERSON', actor: $this->createMock(IUser::class));
    }

    public function testAnExistingEntryInTheOrganisationIsReused(): void
    {
        $existing = new GdprEntity();
        $mapper   = $this->createMock(GdprEntityMapperInterface::class);
        $mapper->expects($this->once())
            ->method('findOneInOrganisation')
            ->with('Maria Bakker', 'PERSON', 'org-1')
            ->willReturn($existing);
        $mapper->expects($this->never())->method('insert');

        $entry = new ManualEntityCatalogueEntry(gdprEntityMapper: $mapper);

        $this->assertSame([$existing, false], $entry->lookupOrCreate($this->request(), 'org-1'));
    }

    public function testAMissingEntryIsInsertedWithTheDerivedCategory(): void
    {
        $mapper = $this->createMock(GdprEntityMapperInterface::class);
        $mapper->method('findOneInOrganisation')->willReturn(null);
        $mapper->expects($this->once())
            ->method('insert')
            ->willReturnCallback(static fn (GdprEntity $entity): GdprEntity => $entity);

        [$entity, $wasNew] = (new ManualEntityCatalogueEntry(gdprEntityMapper: $mapper))->lookupOrCreate($this->request(), 'org-1');

        $this->assertTrue($wasNew);
        $this->assertSame('Maria Bakker', $entity->getValue());
        $this->assertSame('PERSON', $entity->getType());
        $this->assertSame('org-1', $entity->getOrganisation());
        $this->assertSame(EntityCategory::forType(type: 'PERSON'), $entity->getCategory());
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string)$entity->getUuid());
        $this->assertNotNull($entity->getDetectedAt());
        $this->assertNotNull($entity->getUpdatedAt());
    }
}
