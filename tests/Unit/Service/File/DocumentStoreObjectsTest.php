<?php

/**
 * The object half of the reference rewrite: folders and file properties, one audit entry per object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\File\DocumentReferenceMap;
use OCA\OpenRegister\Service\File\DocumentStoreObjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One register, one schema with a file property, three objects.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DocumentStoreObjects::class)]
#[UsesClass(DocumentReferenceMap::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
class DocumentStoreObjectsTest extends TestCase {

	private static function object(string $uuid, ?string $folder, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setFolder($folder);
		$object->setObject($data);
		return $object;
	}//end object()

	public function testEachChangedObjectGetsOneAuditEntry(): void {
		$register = new Register();
		$register->setId(5);
		$register->setSchemas([8]);
		$schema = new Schema();
		$schema->setId(8);
		$schema->setProperties([
			'besluit' => ['type' => 'file'],
			'bijlagen' => ['type' => 'array', 'items' => ['type' => 'file']],
			'titel' => ['type' => 'string'],
		]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with(8, [], false, false)->willReturn($schema);

		$withFile = self::object(uuid: 'a', folder: '11', data: ['besluit' => 101, 'bijlagen' => ['102', 999], 'titel' => '101']);
		$folderOnly = self::object(uuid: 'b', folder: '12', data: ['besluit' => null, 'titel' => 'x']);
		$untouched = self::object(uuid: 'c', folder: '77', data: ['besluit' => 555, 'titel' => 'y']);
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('findAllInRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $table, ListQuery $listing) use ($withFile, $folderOnly, $untouched): array {
				$this->assertFalse($listing->filters['_rbac'], 'Every row is read, in system context.');
				return [$withFile, $folderOnly, $untouched];
			}
		);
		$stored = [];
		$mapper->method('update')->willReturnCallback(function (ObjectEntity $entity, $reg, $sch, $old) use (&$stored, $register, $schema): ObjectEntity {
			$this->assertSame($register, $reg);
			$this->assertSame($schema, $sch);
			$stored[] = [$entity->getUuid(), $old->getFolder(), $old->getObject()];
			return $entity;
		});
		$audits = $this->createMock(AuditTrailMapperInterface::class);
		$entries = [];
		$audits->method('createAuditTrail')->willReturnCallback(function ($old, $new, $action, $context) use (&$entries): AuditTrail {
			$entries[] = [$new->getUuid(), $action, $context];
			return new AuditTrail();
		});

		$objects = new DocumentStoreObjects(
			schemaMapper: $schemas,
			objects: $mapper,
			auditTrails: $audits,
			map: new DocumentReferenceMap(),
		);
		$changed = $objects->rewrite(register: $register, moved: [11 => 911, 12 => 912, 101 => 9101, 102 => 9102], withoutVersions: [102 => 102]);

		$this->assertSame(2, $changed);
		$this->assertSame('911', $withFile->getFolder());
		$this->assertSame(['id' => 'a', 'besluit' => 9101, 'bijlagen' => ['9102', 999], 'titel' => '101'], $withFile->getObject());
		$this->assertSame('912', $folderOnly->getFolder());
		$this->assertSame('77', $untouched->getFolder());
		$this->assertSame(['id' => 'c', 'besluit' => 555, 'titel' => 'y'], $untouched->getObject());
		$this->assertSame(
			[
				['a', '11', ['id' => 'a', 'besluit' => 101, 'bijlagen' => ['102', 999], 'titel' => '101']],
				['b', '12', ['id' => 'b', 'besluit' => null, 'titel' => 'x']],
			],
			$stored,
			'The old state is passed with each update.'
		);
		$this->assertSame(
			[
				['a', 'document-store-move', ['documentStoreMove' => ['withoutEarlierVersions' => [102]]]],
				['b', 'document-store-move', null],
			],
			$entries
		);
	}//end testEachChangedObjectGetsOneAuditEntry()

	public function testEveryRowIsReadPageByPageIncludingDeletedOnes(): void {
		$register = new Register();
		$register->setId(5);
		$register->setSchemas([8]);
		$schema = new Schema();
		$schema->setId(8);
		$schema->setProperties(['besluit' => ['type' => 'file']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$fullPage = [];
		for ($i = 0; $i < 500; $i++) {
			$fullPage[] = self::object(uuid: 'p'.$i, folder: '1', data: ['besluit' => null]);
		}
		$last = self::object(uuid: 'last', folder: '11', data: ['besluit' => null]);
		$reads = [];
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('findAllInRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $table, ListQuery $listing) use (&$reads, $fullPage, $last, $register, $schema): array {
				$this->assertSame($register, $table->register);
				$this->assertSame($schema, $table->schema);
				$reads[] = [$listing->limit, $listing->offset, $listing->filters];
				return $listing->offset === 0 ? $fullPage : [$last];
			}
		);
		$mapper->expects($this->once())->method('update')->willReturnArgument(0);
		$audits = $this->createMock(AuditTrailMapperInterface::class);
		$audits->expects($this->once())->method('createAuditTrail')->willReturn(new AuditTrail());

		$objects = new DocumentStoreObjects(
			schemaMapper: $schemas,
			objects: $mapper,
			auditTrails: $audits,
			map: new DocumentReferenceMap(),
		);

		$this->assertSame(1, $objects->rewrite(register: $register, moved: [11 => 911]));
		$filters = ['_includeDeleted' => true, '_rbac' => false, '_multitenancy' => false];
		$this->assertSame([[500, 0, $filters], [500, 500, $filters]], $reads, 'A full page asks for the next one; a short page ends the read.');
		$this->assertSame('911', $last->getFolder());
	}//end testEveryRowIsReadPageByPageIncludingDeletedOnes()
	public function testOnlyFileTypedPropertiesAndNumericMovedFoldersAreRewritten(): void {
		$register = new Register();
		$register->setId(5);
		$register->setSchemas([8]);
		$schema = new Schema();
		$schema->setId(8);
		$schema->setProperties([
			'besluit' => ['type' => 'file'],
			'losse' => 'file',
			'lijst' => ['type' => 'array', 'items' => ['type' => 'string']],
			'tekst' => ['type' => 'array', 'items' => 'file'],
			'zonder' => ['format' => 'file'],
		]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$notFiles = self::object(uuid: 'x', folder: null, data: ['losse' => 101, 'lijst' => [101], 'tekst' => [101], 'zonder' => 101]);
		$named = self::object(uuid: 'y', folder: 'abc', data: ['besluit' => 101]);
		$notMoved = self::object(uuid: 'z', folder: '13', data: ['besluit' => 555]);
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('findAllInRegisterSchemaTable')->willReturn([$notFiles, $named, $notMoved]);
		$updated = [];
		$mapper->method('update')->willReturnCallback(function (ObjectEntity $entity) use (&$updated): ObjectEntity {
			$updated[] = $entity->getUuid();
			return $entity;
		});
		$audits = $this->createMock(AuditTrailMapperInterface::class);
		$contexts = [];
		$audits->method('createAuditTrail')->willReturnCallback(function ($old, $new, $action, $context) use (&$contexts): AuditTrail {
			$contexts[] = $context;
			return new AuditTrail();
		});

		$objects = new DocumentStoreObjects(
			schemaMapper: $schemas,
			objects: $mapper,
			auditTrails: $audits,
			map: new DocumentReferenceMap(),
		);

		$this->assertSame(2, $objects->rewrite(register: $register, moved: [13 => 913, 101 => 9101], withoutVersions: [555 => 555]));
		$this->assertSame(['y', 'z'], $updated);
		$this->assertSame(
			[null, ['documentStoreMove' => ['withoutEarlierVersions' => [555]]]],
			$contexts,
			'Only an object holding a file copied without its versions records it.'
		);
		$this->assertNull($notFiles->getFolder());
		$this->assertSame(['id' => 'x', 'losse' => 101, 'lijst' => [101], 'tekst' => [101], 'zonder' => 101], $notFiles->getObject());
		$this->assertSame('abc', $named->getFolder());
		$this->assertSame(['id' => 'y', 'besluit' => 9101], $named->getObject());
		$this->assertSame('913', $notMoved->getFolder());
	}//end testOnlyFileTypedPropertiesAndNumericMovedFoldersAreRewritten()
}//end class
