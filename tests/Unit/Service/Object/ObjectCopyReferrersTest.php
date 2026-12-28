<?php

/**
 * ObjectCopyReferrers: the referrer read (its id, its table, the lookup frame, a refusal) and the referrer save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\ObjectCopyReferrers;
use OCA\OpenRegister\Service\WriteCause;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Object\ObjectCopyReferrers
 * @uses   \OCA\OpenRegister\Service\WriteCause
 * @uses   \OCA\OpenRegister\Service\CauseFrame
 * @uses   \OCA\OpenRegister\Contract\ObjectFindOptions
 * @uses   \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ObjectCopyReferrersTest extends TestCase {

	/**
	 * Reset the ambient write cause between tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
	}//end setUp()

	/**
	 * The read takes the id, register and schema from the referrer's metadata, keeps the caller's rights, and runs as a lookup.
	 *
	 * @return void
	 */
	public function testReadUsesTheMetadataUnderTheCallersRightsAsALookup(): void {
		$found   = new ObjectEntity();
		$seen    = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			function ($id, $options, $rbac, $tenancy) use (&$seen, $found): ObjectEntity {
				$seen = ['id' => $id, 'options' => $options, '_rbac' => $rbac, '_multitenancy' => $tenancy, 'cause' => (new WriteCause())->current()['cause']];
				return $found;
			}
		);

		$result = (new ObjectCopyReferrers(objects: $objects))->read(
			meta: ['id' => 'meta-id', 'register' => 'zaken', 'schema' => 'zaak'],
			referrer: ['id' => 'row-id']
		);

		$this->assertSame($found, $result);
		$this->assertSame('meta-id', $seen['id']);
		$this->assertInstanceOf(ObjectFindOptions::class, $seen['options']);
		$this->assertSame('zaken', $seen['options']->register);
		$this->assertSame('zaak', $seen['options']->schema);
		$this->assertTrue($seen['_rbac']);
		$this->assertTrue($seen['_multitenancy']);
		$this->assertSame(WriteCause::LOOKUP, $seen['cause']);
		$this->assertSame(WriteCause::PERSON, (new WriteCause())->current()['cause'], 'the lookup frame closes after the read');
	}//end testReadUsesTheMetadataUnderTheCallersRightsAsALookup()

	/**
	 * Without metadata the referrer's own id is read, with no register or schema.
	 *
	 * @return void
	 */
	public function testReadFallsBackToTheReferrersId(): void {
		$seen    = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			function ($id, $options) use (&$seen): ObjectEntity {
				$seen = ['id' => $id, 'options' => $options];
				return new ObjectEntity();
			}
		);

		(new ObjectCopyReferrers(objects: $objects))->read(meta: [], referrer: ['id' => 'row-id']);

		$this->assertSame('row-id', $seen['id']);
		$this->assertNull($seen['options']->register);
		$this->assertNull($seen['options']->schema);
	}//end testReadFallsBackToTheReferrersId()

	/**
	 * A referrer the caller may not read, or that fails to load, is null.
	 *
	 * @return void
	 */
	public function testAReadThatFailsIsNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('not yours'));

		$this->assertNull((new ObjectCopyReferrers(objects: $objects))->read(meta: ['id' => 'x'], referrer: ['id' => 'x']));
	}//end testAReadThatFailsIsNull()

	/**
	 * The save writes the data back to the referrer's own table and uuid, under the caller's rights.
	 *
	 * @return void
	 */
	public function testSaveWritesToTheReferrersTableAndUuid(): void {
		$entity = new ObjectEntity();
		$entity->setRegister('7');
		$entity->setSchema('9');
		$entity->setUuid('ref-uuid');

		$seen    = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function ($object, $options, $rbac, $tenancy) use (&$seen): ObjectEntity {
				$seen = ['object' => $object, 'options' => $options, '_rbac' => $rbac, '_multitenancy' => $tenancy];
				return new ObjectEntity();
			}
		);

		(new ObjectCopyReferrers(objects: $objects))->save(entity: $entity, data: ['link' => 'copy-uuid']);

		$this->assertSame(['link' => 'copy-uuid'], $seen['object']);
		$this->assertInstanceOf(ObjectSaveOptions::class, $seen['options']);
		$this->assertSame('ref-uuid', $seen['options']->uuid);
		$this->assertSame('7', (string) $seen['options']->target->register);
		$this->assertSame('9', (string) $seen['options']->target->schema);
		$this->assertTrue($seen['_rbac']);
		$this->assertTrue($seen['_multitenancy']);
	}//end testSaveWritesToTheReferrersTableAndUuid()
}//end class
