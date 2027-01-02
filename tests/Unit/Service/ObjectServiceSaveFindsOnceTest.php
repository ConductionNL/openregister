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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use OCA\OpenRegister\Service\Object\SaveTarget;
use OCA\OpenRegister\Service\Object\ResolvedDelete;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectSaveRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectDeleteRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\AccessFlags::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeleteRowRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ResolvedDelete::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AppendOnlyException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DeletionOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DeletionRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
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

		$this->service = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->onlyMethods([])
			->getMock();

		$this->stored = new ObjectEntity();
		$this->stored->setUuid('3f2c1d7e-0b8a-4c1e-9f6d-2a5b7c9e1d40');

		$objectMapper = $this->createMock(originalClassName: MagicMapperInterface::class);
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
		$this->setProperty(name: 'permissionHandler', value: $this->createMock(originalClassName: PermissionHandlerInterface::class));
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

		$this->assertSame(expected: 1, actual: $this->finds);
		$this->assertSame(expected: $this->stored, actual: $run->stored);
		$this->assertSame(expected: $this->stored->getUuid(), actual: $run->uuid);

		$failIfExists = $this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $run->uuid, stored: $run->stored), false]);
		$this->call(method: 'ensureObjectFolder', arguments: [$run->uuid, null, $run->stored]);

		$this->assertFalse(condition: $failIfExists);
		$this->assertSame(expected: 1, actual: $this->finds, message: 'The later checks of the same save must not find the row again.');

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
			$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $run->uuid, stored: $run->stored), false]);
			$this->fail(message: 'A transferred row must be refused.');
		} catch (DoesNotExistException $exception) {
			$this->assertStringStartsWith(prefix: 'OBJECT_TRANSFERRED:', string: $exception->getMessage());
		}

		$this->assertSame(expected: 1, actual: $this->finds);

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

		$this->expectException(exception: AppendOnlyException::class);
		try {
			$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $run->uuid, stored: $run->stored), false]);
		} finally {
			$this->assertSame(expected: 1, actual: $this->finds);
		}

	}//end testAnAppendOnlyUpdateIsRefusedFromTheRowAlreadyFound()

	/**
	 * Without a row from the permission check, each check still looks the identifier up itself.
	 *
	 * @return void
	 */
	public function testWithoutAFoundRowTheChecksLookItUp(): void {
		$uuid = $this->stored->getUuid();

		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $uuid, stored: null), false]);
		$this->call(method: 'ensureObjectFolder', arguments: [$uuid, null, null]);

		$this->assertSame(expected: 2, actual: $this->finds);

	}//end testWithoutAFoundRowTheChecksLookItUp()

	/**
	 * A row found for another identifier is not taken for this one.
	 *
	 * @return void
	 */
	public function testARowOfAnotherIdentifierIsNotReused(): void {
		$other = new ObjectEntity();
		$other->setUuid('9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d');

		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: $other), false]);

		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testARowOfAnotherIdentifierIsNotReused()

	/**
	 * A row of the same identifier found in another schema is not taken: the check looks it up in this one.
	 *
	 * @return void
	 */
	public function testARowOfAnotherSchemaIsNotReused(): void {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('notes');
		$this->setProperty(name: 'currentSchema', value: $schema);

		$sameSchema = new ObjectEntity();
		$sameSchema->setUuid($this->stored->getUuid());
		$sameSchema->setSchema('7');
		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: $sameSchema), false]);
		$this->assertSame(expected: 0, actual: $this->finds);

		$otherSchema = new ObjectEntity();
		$otherSchema->setUuid($this->stored->getUuid());
		$otherSchema->setSchema('9');
		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: $otherSchema), false]);
		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testARowOfAnotherSchemaIsNotReused()

	/**
	 * A row of the same identifier found in another register is not taken: the check looks it up in this one.
	 *
	 * @return void
	 */
	public function testARowOfAnotherRegisterIsNotReused(): void {
		$register = new Register();
		$register->setId(3);
		$register->setSlug('archive');
		$this->setProperty(name: 'currentRegister', value: $register);

		$sameRegister = new ObjectEntity();
		$sameRegister->setUuid($this->stored->getUuid());
		$sameRegister->setRegister('3');
		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: $sameRegister), false]);
		$this->assertSame(expected: 0, actual: $this->finds);

		$otherRegister = new ObjectEntity();
		$otherRegister->setUuid($this->stored->getUuid());
		$otherRegister->setRegister('4');
		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: $otherRegister), false]);
		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testARowOfAnotherRegisterIsNotReused()

	/**
	 * Without a row from the permission check, a transferred object the lookup finds is refused.
	 *
	 * @return void
	 */
	public function testATransferredObjectTheLookupFindsIsRefused(): void {
		$this->stored->setRetention(['archiefstatus' => 'overgebracht']);

		try {
			$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: null), false]);
			$this->fail(message: 'A transferred object must be refused.');
		} catch (DoesNotExistException $exception) {
			$this->assertStringStartsWith(prefix: 'OBJECT_TRANSFERRED:', string: $exception->getMessage());
		}

		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testATransferredObjectTheLookupFindsIsRefused()

	/**
	 * Without a row from the permission check, a new identifier the lookup cannot find passes the transfer check.
	 *
	 * @return void
	 */
	public function testANewIdentifierPassesTheTransferCheck(): void {
		$this->missing = true;

		$this->call(method: 'guardWriteTarget', arguments: [new SaveTarget(uuid: $this->stored->getUuid(), stored: null), false]);

		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testANewIdentifierPassesTheTransferCheck()

	/**
	 * The write-rule baseline and the draft check of the same save read the row already found.
	 *
	 * @return void
	 */
	public function testTheWriteRulesReadTheRowAlreadyFound(): void {
		$this->stored->setObject(['title' => 'Oud']);
		$run = $this->checkedRun();

		$baseline = $this->call(method: 'storedDataForWriteRules', arguments: [['title' => 'Nieuw'], $run->uuid, $run->stored]);
		$existing = $this->call(method: 'storedInContextOrNull', arguments: [$run->uuid, $run->stored]);

		$this->assertSame(expected: 'Oud', actual: $baseline['title']);
		$this->assertSame(expected: $this->stored, actual: $existing);
		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testTheWriteRulesReadTheRowAlreadyFound()

	/**
	 * Without a row from the permission check, the write-rule baseline is still looked up.
	 *
	 * @return void
	 */
	public function testTheWriteRulesLookTheRowUpWithoutOne(): void {
		$this->stored->setObject(['title' => 'Oud']);

		$baseline = $this->call(method: 'storedDataForWriteRules', arguments: [['title' => 'Nieuw'], $this->stored->getUuid(), null]);

		$this->assertSame(expected: 'Oud', actual: $baseline['title']);
		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testTheWriteRulesLookTheRowUpWithoutOne()

	/**
	 * The transfer check, the draft check and the target lookup of one scoped delete find the row once.
	 *
	 * @return void
	 */
	public function testAScopedDeleteFindsTheObjectOnce(): void {
		$request = $this->deleteRequest();

		$this->call(method: 'rejectTransferredDelete', arguments: [$request]);
		$this->call(method: 'deleteRowInContext', arguments: [$request]);
		$target = $this->call(method: 'findDeleteTarget', arguments: [$request]);

		$this->assertSame(expected: $this->stored, actual: $target);
		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testAScopedDeleteFindsTheObjectOnce()

	/**
	 * A transferred row is still refused from the row the delete found.
	 *
	 * @return void
	 */
	public function testATransferredRowIsNotDeleted(): void {
		$this->stored->setRetention(['archiefstatus' => 'overgebracht']);

		$this->expectException(exception: DoesNotExistException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/^OBJECT_TRANSFERRED:/');
		$this->call(method: 'rejectTransferredDelete', arguments: [$this->deleteRequest()]);

	}//end testATransferredRowIsNotDeleted()

	/**
	 * A miss is remembered: the next check of the same delete does not look again.
	 *
	 * @return void
	 */
	public function testAMissIsLookedUpOnce(): void {
		$this->missing = true;
		$request = $this->deleteRequest();

		$this->call(method: 'rejectTransferredDelete', arguments: [$request]);
		$this->assertNull(actual: $this->call(method: 'deleteRowInContext', arguments: [$request]));
		$this->assertSame(expected: 1, actual: $this->finds);

	}//end testAMissIsLookedUpOnce()

	/**
	 * The handler is handed the row, so it does not find it again.
	 *
	 * @return void
	 */
	public function testTheDeleteHandlerIsHandedTheRow(): void {
		$resolved = new ResolvedDelete(row: $this->stored, permanent: false);
		$deletion = $this->call(method: 'deletionRequest', arguments: [$this->deleteRequest(), $resolved]);

		$this->assertSame(expected: $this->stored, actual: $deletion->options->preResolved);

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
			method: 'authoriseSave',
			arguments: [
				new SaveAccessRequest(uuid: $run->uuid, rbac: false, incoming: new ObjectEntity(), multitenancy: false),
				$run,
			]
		);

		return $run;

	}//end checkedRun()

	/**
	 * Call a private method of the service.
	 *
	 * @param string            $method    The method.
	 * @param array<int, mixed> $arguments Its arguments, in order.
	 *
	 * @return mixed What it returns.
	 */
	private function call(string $method, array $arguments=[]): mixed {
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
