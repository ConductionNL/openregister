<?php

/**
 * An update finds the object it writes once, in the permission check, and the
 * later checks of the same save read that row instead of finding it again.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectDeletion;
use OCA\OpenRegister\Contract\ObjectFindTarget;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Service\Object\ObjectSaveRun;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveAccessRequest;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @covers \OCA\OpenRegister\Service\ObjectService
 * @uses   \OCA\OpenRegister\Service\Object\ObjectSaveRun
 * @uses   \OCA\OpenRegister\Service\Object\ObjectDeleteRequest
 * @uses   \OCA\OpenRegister\Contract\ObjectDeletion
 * @uses   \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Service\Object\SaveAccessRequest
 * @uses   \OCA\OpenRegister\Service\Object\AccessFlags
 * @uses   \OCA\OpenRegister\Service\Object\DeleteRowRules
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheckOptions
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Exception\AppendOnlyException
 */
class ObjectServiceSaveFindsOnceTest extends TestCase {

	/**
	 * The service, built without its constructor.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $service;

	/**
	 * How often the object mapper's find() was called.
	 *
	 * @var integer
	 */
	private int $finds = 0;

	/**
	 * The row the mapper answers with.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $stored;

	/**
	 * Whether the mapper answers that no such object exists.
	 *
	 * @var boolean
	 */
	private bool $missing = false;

	/**
	 * Wire a counting object mapper and a permission handler that allows.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->service = $this->getMockBuilder(ObjectService::class)
			->disableOriginalConstructor()
			->onlyMethods([])
			->getMock();

		$this->stored = new ObjectEntity();
		$this->stored->setUuid('3f2c1d7e-0b8a-4c1e-9f6d-2a5b7c9e1d40');

		$objectMapper = $this->createMock(MagicMapperInterface::class);
		$objectMapper->method('find')->willReturnCallback(
			function (): ObjectEntity {
				$this->finds++;
				if ($this->missing === true) {
					throw new DoesNotExistException('No such object.');
				}

				return $this->stored;
			}
		);
		$this->setProperty(name: 'objectMapper', value: $objectMapper);
		$this->setProperty(name: 'permissionHandler', value: $this->createMock(PermissionHandlerInterface::class));
		$schema = new Schema();
		$schema->setSlug('notes');
		$this->setProperty(name: 'currentSchema', value: $schema);
		$this->setProperty(name: 'currentRegister', value: null);

	}//end setUp()

	/**
	 * The permission check, the transfer check and the folder check of one update find the row once.
	 *
	 * @return void
	 */
	public function testAnUpdateFindsTheObjectOnce(): void {
		$run = $this->checkedRun();

		$this->assertSame(1, $this->finds);
		$this->assertSame($this->stored, $run->stored);
		$this->assertSame($this->stored->getUuid(), $run->uuid);

		$failIfExists = $this->call('guardWriteTarget', $run->uuid, false, $run->stored);
		$this->call('ensureObjectFolder', $run->uuid, null, $run->stored);

		$this->assertFalse($failIfExists);
		$this->assertSame(1, $this->finds, 'The later checks of the same save must not find the row again.');

	}//end testAnUpdateFindsTheObjectOnce()

	/**
	 * A row the permission check found that was transferred to the e-Depot is still refused.
	 *
	 * @return void
	 */
	public function testATransferredRowIsRefusedFromTheRowAlreadyFound(): void {
		$this->stored->setRetention(['archiefstatus' => 'overgebracht']);
		$run = $this->checkedRun();

		try {
			$this->call('guardWriteTarget', $run->uuid, false, $run->stored);
			$this->fail('A transferred row must be refused.');
		} catch (DoesNotExistException $exception) {
			$this->assertStringStartsWith('OBJECT_TRANSFERRED:', $exception->getMessage());
		}

		$this->assertSame(1, $this->finds);

	}//end testATransferredRowIsRefusedFromTheRowAlreadyFound()

	/**
	 * An update on an append-only schema is refused from the row already found.
	 *
	 * @return void
	 */
	public function testAnAppendOnlyUpdateIsRefusedFromTheRowAlreadyFound(): void {
		$run = $this->checkedRun();

		$schema = new Schema();
		$schema->setSlug('ledger');
		$schema->setAppendOnly(true);
		$this->setProperty(name: 'currentSchema', value: $schema);

		$this->expectException(AppendOnlyException::class);
		try {
			$this->call('guardWriteTarget', $run->uuid, false, $run->stored);
		} finally {
			$this->assertSame(1, $this->finds);
		}

	}//end testAnAppendOnlyUpdateIsRefusedFromTheRowAlreadyFound()

	/**
	 * Without a row from the permission check, each check still looks the identifier up itself.
	 *
	 * @return void
	 */
	public function testWithoutAFoundRowTheChecksLookItUp(): void {
		$uuid = $this->stored->getUuid();

		$this->call('guardWriteTarget', $uuid, false, null);
		$this->call('ensureObjectFolder', $uuid, null, null);

		$this->assertSame(2, $this->finds);

	}//end testWithoutAFoundRowTheChecksLookItUp()

	/**
	 * A row found for another identifier is not taken for this one.
	 *
	 * @return void
	 */
	public function testARowOfAnotherIdentifierIsNotReused(): void {
		$other = new ObjectEntity();
		$other->setUuid('9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d');

		$this->call('guardWriteTarget', $this->stored->getUuid(), false, $other);

		$this->assertSame(1, $this->finds);

	}//end testARowOfAnotherIdentifierIsNotReused()

	/**
	 * The write-rule baseline and the draft check of the same save read the row already found.
	 *
	 * @return void
	 */
	public function testTheWriteRulesReadTheRowAlreadyFound(): void {
		$this->stored->setObject(['title' => 'Oud']);
		$run = $this->checkedRun();

		$baseline = $this->call('storedDataForWriteRules', ['title' => 'Nieuw'], $run->uuid, $run->stored);
		$existing = $this->call('storedInContextOrNull', $run->uuid, $run->stored);

		$this->assertSame('Oud', $baseline['title']);
		$this->assertSame($this->stored, $existing);
		$this->assertSame(1, $this->finds);

	}//end testTheWriteRulesReadTheRowAlreadyFound()

	/**
	 * Without a row from the permission check, the write-rule baseline is still looked up.
	 *
	 * @return void
	 */
	public function testTheWriteRulesLookTheRowUpWithoutOne(): void {
		$this->stored->setObject(['title' => 'Oud']);

		$baseline = $this->call('storedDataForWriteRules', ['title' => 'Nieuw'], $this->stored->getUuid(), null);

		$this->assertSame('Oud', $baseline['title']);
		$this->assertSame(1, $this->finds);

	}//end testTheWriteRulesLookTheRowUpWithoutOne()

	/**
	 * The transfer check, the draft check and the target lookup of one scoped delete find the row once.
	 *
	 * @return void
	 */
	public function testAScopedDeleteFindsTheObjectOnce(): void {
		$request = $this->deleteRequest();

		$this->call('rejectTransferredDelete', $request);
		$this->call('deleteRowInContext', $request);
		$target = $this->call('findDeleteTarget', $request);

		$this->assertSame($this->stored, $target);
		$this->assertSame(1, $this->finds);

	}//end testAScopedDeleteFindsTheObjectOnce()

	/**
	 * A transferred row is still refused from the row the delete found.
	 *
	 * @return void
	 */
	public function testATransferredRowIsNotDeleted(): void {
		$this->stored->setRetention(['archiefstatus' => 'overgebracht']);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessageMatches('/^OBJECT_TRANSFERRED:/');
		$this->call('rejectTransferredDelete', $this->deleteRequest());

	}//end testATransferredRowIsNotDeleted()

	/**
	 * A miss is remembered: the next check of the same delete does not look again.
	 *
	 * @return void
	 */
	public function testAMissIsLookedUpOnce(): void {
		$this->missing = true;
		$request = $this->deleteRequest();

		$this->call('rejectTransferredDelete', $request);
		$this->assertNull($this->call('deleteRowInContext', $request));
		$this->assertSame(1, $this->finds);

	}//end testAMissIsLookedUpOnce()

	/**
	 * The handler is handed the row, so it does not find it again.
	 *
	 * @return void
	 */
	public function testTheDeleteHandlerIsHandedTheRow(): void {
		$deletion = $this->call('deletionRequest', $this->deleteRequest(), false, $this->stored);

		$this->assertSame($this->stored, $deletion->options->preResolved);

	}//end testTheDeleteHandlerIsHandedTheRow()

	/**
	 * A delete scoped to the register and schema in context.
	 *
	 * @return ObjectDeleteRequest The delete call.
	 */
	private function deleteRequest(): ObjectDeleteRequest {
		$register = new Register();
		$register->setId(4);
		$this->setProperty(name: 'currentRegister', value: $register);

		return new ObjectDeleteRequest(
			deletion: new ObjectDeletion(
				uuid: $this->stored->getUuid(),
				target: new ObjectFindTarget(register: $register, schema: (new ReflectionProperty(ObjectService::class, 'currentSchema'))->getValue($this->service))
			),
			access: new AccessFlags(rbac: true, multitenancy: true),
			retentionSweep: false
		);

	}//end deleteRequest()

	/**
	 * Run the permission check of an update, with RBAC and multitenancy off.
	 *
	 * @return ObjectSaveRun The save, with the row the check found.
	 */
	private function checkedRun(): ObjectSaveRun {
		$run = new ObjectSaveRun(
			object: ['title' => 'Nieuw'],
			uuid: $this->stored->getUuid(),
			options: ['_rbac' => false, '_multitenancy' => false]
		);

		$run->uuid = $this->call(
			'authoriseSave',
			new SaveAccessRequest(uuid: $run->uuid, rbac: false, incoming: new ObjectEntity(), multitenancy: false),
			$run
		);

		return $run;

	}//end checkedRun()

	/**
	 * Call a private method of the service.
	 *
	 * @param string $method       The method.
	 * @param mixed  ...$arguments Its arguments, in order.
	 *
	 * @return mixed What it returns.
	 */
	private function call(string $method, mixed ...$arguments): mixed {
		return (new ReflectionMethod(ObjectService::class, $method))->invoke($this->service, ...$arguments);

	}//end call()

	/**
	 * Set a private property of the service.
	 *
	 * @param string $name  The property.
	 * @param mixed  $value Its value.
	 *
	 * @return void
	 */
	private function setProperty(string $name, mixed $value): void {
		(new ReflectionProperty(ObjectService::class, $name))->setValue($this->service, $value);

	}//end setProperty()
}//end class
