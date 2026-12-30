<?php

/**
 * Unit tests for RetentionRowHydrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\RetentionRowHydrator;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A legacy blob row is hydrated in place; a magic-table row is looked up by its id column in its own table.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\RetentionRowHydrator::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class RetentionRowHydratorTest extends TestCase {

	public function testALegacyRowIsHydratedInPlaceWithoutALookup(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->never())->method('findUnscoped');

		$object = (new RetentionRowHydrator(objectReader: $reader))->hydrate(
			source: ['legacy' => true, 'idColumn' => 'id'],
			row: ['id' => 7, 'uuid' => 'legacy-uuid']
		);

		$this->assertInstanceOf(ObjectEntity::class, $object);
		$this->assertSame('legacy-uuid', $object->getUuid());
	}

	public function testAMagicRowIsLookedUpByItsIdColumnInItsOwnTable(): void {
		$register = new Register();
		$schema   = new Schema();
		$found    = new ObjectEntity();
		$reader   = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->once())->method('findUnscoped')->with(
			'row-uuid',
			$this->callback(
				static fn (RegisterSchema $table): bool => $table->register === $register && $table->schema === $schema
			)
		)->willReturn($found);

		$object = (new RetentionRowHydrator(objectReader: $reader))->hydrate(
			source: ['legacy' => false, 'idColumn' => '_uuid', 'register' => $register, 'schema' => $schema],
			row: ['id' => 7, '_uuid' => 'row-uuid']
		);

		$this->assertSame($found, $object);
	}

	public function testARowThatCannotBeReadGivesNull(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->method('findUnscoped')->willThrowException(new DoesNotExistException('gone'));

		$object = (new RetentionRowHydrator(objectReader: $reader))->hydrate(
			source: ['legacy' => false, 'idColumn' => '_uuid', 'register' => new Register(), 'schema' => new Schema()],
			row: ['_uuid' => 'row-uuid']
		);

		$this->assertNull($object);
	}
}//end class
