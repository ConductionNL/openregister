<?php

/**
 * PurgeCandidates finds an object even when soft-deleted, and its schema when the schema still exists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use Exception;
use OCA\OpenRegister\Command\PurgeCandidate;
use OCA\OpenRegister\Command\PurgeCandidates;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(PurgeCandidates::class)]
#[UsesClass(Schema::class)]
#[UsesClass(PurgeCandidate::class)]
#[UsesClass(ObjectEntity::class)]
class PurgeCandidatesTest extends TestCase {

	private MagicMapperInterface&MockObject $objects;

	private SchemaMapperInterface&MockObject $schemas;

	private function candidates(): PurgeCandidates {
		$this->objects = $this->createMock(MagicMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('tables')->willReturn($this->objects);
		$catalog->method('schemas')->willReturn($this->schemas);

		return new PurgeCandidates($catalog);
	}

	private function object(?string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setSchema($schema);

		return $object;
	}

	public function testASoftDeletedObjectIsFoundWithoutRbacOrTenancyAndCarriesItsSchema(): void {
		$candidates = $this->candidates();
		$object = $this->object('12');
		$schema = new Schema();
		$this->objects->expects($this->once())->method('find')->with('uuid-1', null, null, true, false, false)->willReturn($object);
		$this->schemas->expects($this->once())->method('find')->with(12)->willReturn($schema);

		$candidate = $candidates->find('uuid-1');

		$this->assertSame('uuid-1', $candidate->uuid);
		$this->assertSame($object, $candidate->object);
		$this->assertSame($schema, $candidate->schema);
	}

	public function testAnObjectWithoutASchemaOrWithAVanishedOneHasNoSchema(): void {
		$candidates = $this->candidates();
		$this->objects->method('find')->willReturnOnConsecutiveCalls($this->object(null), $this->object(''), $this->object('12'));
		$this->schemas->expects($this->once())->method('find')->willThrowException(new Exception('schema gone'));

		$this->assertNull($candidates->find('a')->schema);
		$this->assertNull($candidates->find('b')->schema);
		$this->assertNull($candidates->find('c')->schema, 'a schema that no longer loads does not stop the purge from being weighed');
	}

	public function testAnObjectThatDoesNotExistIsNotSwallowed(): void {
		$candidates = $this->candidates();
		$this->objects->method('find')->willThrowException(new Exception('no such object'));

		$this->expectExceptionMessage('no such object');

		$candidates->find('missing');
	}
}
