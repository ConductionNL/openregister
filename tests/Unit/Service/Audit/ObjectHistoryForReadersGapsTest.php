<?php

/**
 * ObjectHistoryForReaders: an object without a reachable register, and the
 * route-level purpose check over a register's schema list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\HistoryEntryRedactor;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose;
use OCA\OpenRegister\Service\Audit\ObjectHistoryServices;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\ReadEventVisibility;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ObjectHistoryForReadersGapsTest extends TestCase {

	private ObjectReadAccessInterface&MockObject $access;

	private RegisterMapper&MockObject $registers;

	private PurposeGuard&MockObject $guard;

	private HistoryEntryRedactor&MockObject $redactor;

	private AuditTrailMapper&MockObject $trail;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->access    = $this->createMock(ObjectReadAccessInterface::class);
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->guard     = $this->createMock(PurposeGuard::class);
		$this->redactor  = $this->createMock(HistoryEntryRedactor::class);
		$this->trail     = $this->createMock(AuditTrailMapper::class);
		$this->access->method('schemaOf')->willReturn($this->schema(id: 7, slug: 'person'));
	}//end setUp()

	/**
	 * The reader path under test.
	 *
	 * @return ObjectHistoryForReaders The reader path.
	 */
	private function history(): ObjectHistoryForReaders {
		return new ObjectHistoryForReaders(
			$this->access,
			new ObjectHistoryServices($this->trail, $this->redactor, new ObjectHistoryPurpose($this->registers, $this->guard)),
			$this->createMock(ReadEventVisibility::class)
		);
	}//end history()

	/**
	 * A schema.
	 *
	 * @param int    $id   Its id.
	 * @param string $slug Its slug.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);

		return $schema;
	}//end schema()

	/**
	 * An object in a register.
	 *
	 * @param string $register Its register.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $register): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister($register);
		$object->setSchema('7');

		return $object;
	}//end object()

	/**
	 * An object that names no register has no history for the reader.
	 *
	 * @return void
	 */
	public function testAPageForAnObjectWithoutRegisterIsNull(): void {
		$this->access->method('readableOrAmbiguous')->willReturn($this->object(register: ''));
		$this->registers->expects($this->never())->method('find');
		$this->trail->expects($this->never())->method('findTrail');
		$this->guard->expects($this->never())->method('enforce');

		$this->assertNull($this->history()->page(new ObjectRef(register: '5', schema: '7', id: 'u-1'), []));
	}//end testAPageForAnObjectWithoutRegisterIsNull()

	/**
	 * An object whose register cannot be found gives the reader no entries.
	 *
	 * @return void
	 */
	public function testEntriesForAnObjectWhoseRegisterIsGoneAreNull(): void {
		$object = $this->object(register: '5');
		$this->access->method('readableUnlogged')->willReturn($object);
		$this->registers->expects($this->once())->method('find')
			->with('5', false, false)
			->willThrowException(new DoesNotExistException('gone'));
		$this->redactor->expects($this->never())->method('redact');
		$this->guard->expects($this->never())->method('enforce');

		$this->assertNull($this->history()->readerEntries($object, [['id' => 1]]));
	}//end testEntriesForAnObjectWhoseRegisterIsGoneAreNull()

	/**
	 * A route naming a register that cannot be found is not purpose-checked.
	 *
	 * @return void
	 */
	public function testARouteToAnUnknownRegisterIsNotChecked(): void {
		$this->registers->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->guard->expects($this->never())->method('enforce');

		$this->history()->enforcePurposeOnRoute('missing', 'person');
	}//end testARouteToAnUnknownRegisterIsNotChecked()

	/**
	 * The route's schema is found past non-scalar ids and ids that name no schema, then checked.
	 *
	 * @return void
	 */
	public function testARouteSchemaIsFoundPastUnusableIdsAndChecked(): void {
		$register = $this->getMockBuilder(Register::class)->onlyMethods(['getSchemas'])->getMock();
		$register->setId(5);
		$register->method('getSchemas')->willReturn([['nested'], 6, 9]);
		$this->registers->method('find')->willReturn($register);

		$asked = [];
		$this->access->method('schemaById')->willReturnCallback(
			function (string|int|null $schemaId) use (&$asked): ?Schema {
				$asked[] = $schemaId;
				return $schemaId === 9 ? $this->schema(id: 9, slug: 'person') : null;
			}
		);
		$this->guard->expects($this->once())->method('enforce')->with(
			$register,
			$this->callback(static fn (Schema $schema): bool => $schema->getId() === 9)
		);

		$this->history()->enforcePurposeOnRoute('5', 'person');

		$this->assertSame([6, 9], $asked);
	}//end testARouteSchemaIsFoundPastUnusableIdsAndChecked()
}//end class
