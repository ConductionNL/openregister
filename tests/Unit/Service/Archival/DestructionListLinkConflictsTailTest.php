<?php

/**
 * Tail tests for DestructionListLinkConflicts::referencingSchemas(): properties that name nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use OCA\OpenRegister\Service\Archival\LinkedRetentionConflictFinder;
use OCA\OpenRegister\Service\Archival\ReferencingSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Only a property whose reference names the entry's schema counts.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DestructionListLinkConflicts::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ReferencingSchema::class)]
final class DestructionListLinkConflictsTailTest extends TestCase {

	/**
	 * A bare-string property and a query-only reference are skipped; the real reference is kept.
	 *
	 * @return void
	 */
	public function testPropertiesThatNameNothingAreSkipped(): void {
		$target = new Schema();
		$target->setId(5);
		$target->setSlug('zaak');
		$referencing = new Schema();
		$referencing->setId(6);
		$referencing->setSlug('besluit');
		$referencing->setProperties(
			[
				'plain'   => 'string',
				'query'   => ['$ref' => '?only=query'],
				'slashes' => ['$ref' => '/'],
				'zaak'    => ['$ref' => '#/components/schemas/zaak'],
			]
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([$target, $referencing]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnCallback(static fn (int $id): array => ($id === 6 ? [1] : []));
		$entry = new ObjectEntity();
		$entry->setUuid('e-1');
		$entry->setSchema('5');

		$found = (new DestructionListLinkConflicts(
			$this->createMock(LinkedRetentionConflictFinder::class),
			$schemas,
			$registers,
			$this->createMock(LoggerInterface::class)
		))->referencingSchemas([$entry]);

		$this->assertCount(1, $found);
		$this->assertSame('zaak', $found[0]->fieldName);
		$this->assertSame([], $found[0]->additionalFieldNames);
		$this->assertSame(1, $found[0]->registerId);
	}//end testPropertiesThatNameNothingAreSkipped()
}//end class
