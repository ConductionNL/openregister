<?php

/**
 * Pins the BulkController outcomes the other bulk tests leave open.
 *
 * Written against the controller before its route actions were split into
 * small units, so the split can be shown to keep every refusal, status code
 * and message: the unique-constraint 422 on save, the not-found answers of the
 * id-only table deletes, the exact error prefixes of the generic failure
 * handlers, and the "a row" wording of an atomic rollback that names no index.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OCA\OpenRegister\Controller\BulkController;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\BulkControllerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Characterisation of BulkController's remaining branches.
 */
class BulkControllerCharacterisationTest extends TestCase {

	private IRequest&MockObject $request;

	private ObjectService&MockObject $objectService;

	private RegisterMapper&MockObject $registerMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	private IDBConnection&MockObject $db;

	private \Psr\Log\LoggerInterface&MockObject $logger;

	private BulkController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(\Psr\Log\LoggerInterface::class);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('getRegister')->willReturn(1);
		$this->objectService->method('getSchema')->willReturn(2);

		$this->controller = BulkControllerFactory::create(
			'openregister',
			$this->request,
			$this->objectService,
			$this->registerMapper,
			$this->schemaMapper,
			$this->userSession,
			$this->groupManager,
			$this->db,
			null,
			$this->logger
		);
	}

	/**
	 * Make the caller an administrator.
	 *
	 * @return void
	 */
	private function asAdmin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(true);
	}

	/**
	 * A schema with the given id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	public function testSaveMapsAUniqueConstraintViolationTo422(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->request->method('getParams')->willReturn(['objects' => [['name' => 'a']]]);
		$violation = $this->createMock(UniqueConstraintViolationException::class);
		$this->objectService->method('saveObjects')->willThrowException($violation);

		$response = $this->controller->save('1', '2');

		$this->assertSame(422, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('uuid_conflict', $data['error_code']);
		$this->assertSame(
			'One or more objects contain a UUID or unique field that conflicts with an existing record.',
			$data['error']
		);
		$this->assertArrayHasKey('detail', $data);
	}

	public function testSaveGenericFailureAnswersAGenericBody(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->request->method('getParams')->willReturn(['objects' => [['name' => 'a']]]);
		$this->objectService->method('saveObjects')->willThrowException(new \RuntimeException('boom'));

		$response = $this->controller->save('1', '2');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $response->getData());
	}

	public function testAnAtomicRollbackWithoutAnIndexNamesARow(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->request->method('getParams')->willReturn(['objects' => [['name' => 'a']], 'atomic' => 'true']);
		$this->objectService->method('saveObjects')->willReturn(
			['statistics' => ['saved' => 0, 'invalid' => 1], 'invalid' => [['error' => 'bad']]]
		);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$response = $this->controller->save('1', '2');

		$this->assertSame(422, $response->getStatus());
		$data = $response->getData();
		$this->assertTrue($data['atomic']);
		$this->assertSame(0, $data['saved_count']);
		$this->assertSame(1, $data['requested_count']);
		$this->assertStringStartsWith('Atomic batch rolled back: ', $data['message']);
		$this->assertStringEndsWith('No row was written.', $data['message']);
	}

	public function testDeleteSchemaAnswers404ForAnUnknownSchema(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->objectService->expects($this->never())->method($this->matchesRegularExpression('/^(hardD|d)eleteObjectsOfTable$/'));

		$response = $this->controller->deleteSchema('1', '9');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $response->getData());
	}

	/**
	 * @spec openspec/specs/data-import-export/spec.md#unresolvable-register-schema-returns-404
	 *
	 * @return void
	 */
	public function testDeleteSchemaObjectsAnswers404ForAnUnknownSchema(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->objectService->expects($this->never())->method($this->matchesRegularExpression('/^(hardD|d)eleteObjectsOfTable$/'));

		$response = $this->controller->deleteSchemaObjects('1', '9');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $response->getData());
	}

	public function testSaveTypedFailureKeepsItsStatusAndMessage(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->request->method('getParams')->willReturn(['objects' => [['name' => 'a']]]);
		$this->objectService->method('saveObjects')->willThrowException(new \InvalidArgumentException('objects must be a list'));

		$response = $this->controller->save('1', '2');

		$this->assertSame(
			[400, ['message' => 'objects must be a list', 'error' => 'invalid-argument']],
			[$response->getStatus(), $response->getData()]
		);
	}

	public function testDeleteRegisterAnswers404ForAnUnknownRegister(): void {
		$this->asAdmin();
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->objectService->expects($this->never())->method('deleteObjectsByRegister');

		$response = $this->controller->deleteRegister('7');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Register not found'], $response->getData());
	}

	public function testTheTableDeletesLogTheirContextAndAnswerAGenericBody(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->request->method('getParams')->willReturn([]);
		$this->objectService->method($this->matchesRegularExpression('/^(hardD|d)eleteObjectsOfTable$/'))->willThrowException(new \RuntimeException('x'));
		$this->objectService->method('deleteObjectsByRegister')->willThrowException(new \RuntimeException('y'));
		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			function (string $message) use (&$logged): void {
				$logged[] = $message;
			}
		);

		$schema = $this->controller->deleteSchema('1', '2');
		$objects = $this->controller->deleteSchemaObjects('1', '2');
		$register = $this->controller->deleteRegister('1');

		$generic = [500, ['error' => 'Internal server error']];
		$this->assertSame($generic, [$schema->getStatus(), $schema->getData()]);
		$this->assertSame($generic, [$objects->getStatus(), $objects->getData()]);
		$this->assertSame($generic, [$register->getStatus(), $register->getData()]);
		$this->assertSame(
			[
				'[OCA\\OpenRegister\\Controller\\BulkController] Schema objects deletion failed: x',
				'[OCA\\OpenRegister\\Controller\\BulkController] Objects deletion failed: x',
				'[OCA\\OpenRegister\\Controller\\BulkController] Register objects deletion failed: y',
			],
			$logged
		);
	}

	public function testAnArchivalRefusalIsA403OnEveryTableDelete(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->request->method('getParams')->willReturn([]);
		$refusal = new ArchivalImmutableException('kept');
		$this->objectService->method($this->matchesRegularExpression('/^(hardD|d)eleteObjectsOfTable$/'))->willThrowException($refusal);
		$this->objectService->method('deleteObjectsByRegister')->willThrowException($refusal);

		$this->assertSame(403, $this->controller->deleteSchema('1', '2')->getStatus());
		$this->assertSame(403, $this->controller->deleteSchemaObjects('1', '2')->getStatus());
		$this->assertSame(403, $this->controller->deleteRegister('1')->getStatus());
	}

	public function testANonAdministratorIsRefusedBeforeAnyLookup(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->schemaMapper->expects($this->never())->method('find');
		$this->registerMapper->expects($this->never())->method('find');

		$this->assertSame(403, $this->controller->deleteSchema('1', '2')->getStatus());
		$this->assertSame(403, $this->controller->deleteSchemaObjects('1', '2')->getStatus());
		$this->assertSame(403, $this->controller->deleteRegister('1')->getStatus());
	}

	/**
	 * Slugs resolve to numeric ids, the table delete runs for them, and the answer reports it all.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-bulk-delete-all-objects-for-a-register-schema
	 *
	 * @return void
	 */
	public function testDeletingASchemasObjectsResolvesTheSlugsAndReportsTheDelete(): void {
		$this->asAdmin();
		$this->schemaMapper->method('find')->willReturn($this->schema(2));
		$this->request->method('getParams')->willReturn(['hardDelete' => 'true']);
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($key === 'hardDelete') ? 'true' : $default);
		$this->objectService->expects($this->once())
			->method('hardDeleteObjectsOfTable')
			->with($this->callback(static fn ($table): bool => $table->register === 1 && $table->schema === 2))
			->willReturn(['deleted_count' => 2, 'deleted_uuids' => ['u1', 'u2'], 'schema_id' => 2]);

		$data = $this->controller->deleteSchemaObjects('meldingen-register', 'meldingen')->getData();

		$this->assertSame(
			['success' => true, 'deleted_count' => 2, 'deleted_uuids' => ['u1', 'u2'], 'register_id' => 1, 'schema_id' => 2, 'hard_delete' => true],
			array_intersect_key($data, array_flip(['success', 'deleted_count', 'deleted_uuids', 'register_id', 'schema_id', 'hard_delete']))
		);
	}

	/**
	 * A numeric register's objects are deleted through deleteObjectsByRegister, and the answer reports it.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-bulk-delete-all-objects-for-a-register
	 *
	 * @return void
	 */
	public function testDeletingARegistersObjectsReportsTheDelete(): void {
		$this->asAdmin();
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->request->method('getParams')->willReturn([]);
		$this->objectService->expects($this->once())
			->method('deleteObjectsByRegister')
			->with(7, false)
			->willReturn(['deleted_count' => 3, 'deleted_uuids' => ['a', 'b', 'c'], 'register_id' => 7]);

		$data = $this->controller->deleteRegister('7')->getData();

		$this->assertSame(3, $data['deleted_count']);
		$this->assertSame(['a', 'b', 'c'], $data['deleted_uuids']);
		$this->assertSame(7, $data['register_id']);
	}
}
