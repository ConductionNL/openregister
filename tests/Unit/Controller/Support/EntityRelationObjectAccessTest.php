<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AuthDenialWarning;
use OCA\OpenRegister\Controller\Support\EntityRelationObjectAccess;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The object half of the entity-relation write check: loading and the update verdict.
 */
final class EntityRelationObjectAccessTest extends TestCase {

	private MagicMapper&MockObject $magicMapper;

	private SchemaMapper&MockObject $schemas;

	private RegisterMapper&MockObject $registers;

	private PermissionHandler&MockObject $permissions;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function access(): EntityRelationObjectAccess {
		return new EntityRelationObjectAccess(
			permissionHandler: $this->permissions,
			catalog: new SchemaCatalog(registers: $this->registers, schemas: $this->schemas, tables: $this->magicMapper),
			logger: $this->logger,
		);
	}//end access()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('5');
		$object->setOwner('bob');
		return $object;
	}//end object()

	public function testFindInRegisterWithoutARegisterLooksUpWithoutOne(): void {
		$object = $this->object();
		$this->registers->expects($this->never())->method('find');
		$this->magicMapper->expects($this->once())->method('find')
			->with('uuid-1', null)
			->willReturn($object);

		$this->assertSame($object, $this->access()->findInRegister(identifier: 'uuid-1', registerId: 0));
	}//end testFindInRegisterWithoutARegisterLooksUpWithoutOne()

	public function testFindInRegisterLooksUpInTheNamedRegister(): void {
		$object = $this->object();
		$register = new Register();
		$this->registers->expects($this->once())->method('find')->with('7')->willReturn($register);
		$this->magicMapper->expects($this->once())->method('find')
			->with('uuid-1', $register)
			->willReturn($object);

		$this->assertSame($object, $this->access()->findInRegister(identifier: 'uuid-1', registerId: 7));
	}//end testFindInRegisterLooksUpInTheNamedRegister()

	public function testMayUpdateUnderAsksTheVerdictOnTheObjectsSchema(): void {
		$this->schemas->expects($this->once())->method('find')->with('5')->willReturn(new Schema());
		$this->permissions->expects($this->once())->method('hasPermission')->willReturn(true);

		$this->assertTrue(
			$this->access()->mayUpdateUnder(object: $this->object(), userId: 'alice', warning: new AuthDenialWarning(message: 'm', context: []))
		);
	}//end testMayUpdateUnderAsksTheVerdictOnTheObjectsSchema()

	public function testMayUpdateUnderDeniesAndWarnsWhenTheSchemaDoesNotLoad(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->logger->expects($this->once())->method('warning')
			->with('schema missing', $this->callback(static fn (array $context): bool => $context['email_id'] === 3 && $context['error'] === 'gone'));

		$this->assertFalse(
			$this->access()->mayUpdateUnder(
				object: $this->object(),
				userId: 'alice',
				warning: new AuthDenialWarning(message: 'schema missing', context: ['email_id' => 3])
			)
		);
	}//end testMayUpdateUnderDeniesAndWarnsWhenTheSchemaDoesNotLoad()

	public function testARelationObjectThatDoesNotResolveIsDenied(): void {
		$relation = new EntityRelation();
		$relation->setObjectId(99);
		$this->magicMapper->method('find')->willThrowException(new RuntimeException('no table'));
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->logger->expects($this->once())->method('warning')
			->with('[EntityRelationsController] Object-bound auth check could not resolve object, denying');

		$this->assertFalse($this->access()->canUpdateRelationObject(relation: $relation, userId: 'alice'));
	}//end testARelationObjectThatDoesNotResolveIsDenied()

	public function testARelationObjectTheUserMayUpdateIsAllowed(): void {
		$relation = new EntityRelation();
		$relation->setObjectId(99);
		$this->magicMapper->method('find')->willReturn($this->object());
		$this->schemas->method('find')->willReturn(new Schema());
		$this->permissions->expects($this->once())->method('hasPermission')->willReturn(true);

		$this->assertTrue($this->access()->canUpdateRelationObject(relation: $relation, userId: 'alice'));
	}//end testARelationObjectTheUserMayUpdateIsAllowed()
}//end class
