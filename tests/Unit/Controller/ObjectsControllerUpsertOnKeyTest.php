<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Listener\UniqueConstraintListener;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Import\MatchResolver;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\UpsertOnKeyHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator;
use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Service\WriteCause;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * `POST /api/objects/{register}/{schema}?_upsertOn=<constraint>` through the real controller.
 *
 * The controller, the UpsertOnKeyHandler, the UniqueConstraintEvaluator and
 * the MatchResolver are real; the object store and the lock provider are doubles.
 *
 * @spec openspec/changes/api-upsert-on-a-declared-key/specs/objects-crud/spec.md
 */
class ObjectsControllerUpsertOnKeyTest extends TestCase {

	private ObjectsController $controller;

	private IRequest&MockObject $request;

	private ObjectService&MockObject $objectService;

	private IUserSession&MockObject $userSession;

	private ILockingProvider&MockObject $locks;

	/** @var array<string, mixed> Raw request parameters by name. */
	private array $params = [];

	/** @var array<int, string|null> The uuid each saveObject() call was given. */
	private array $savedUuids = [];

	/** @var array<int, array<string, mixed>> The object each saveObject() call was given. */
	private array $savedObjects = [];

	/** @var array<int, string> What the store finds for the key. */
	private array $found = [];

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->locks = $this->createMock(ILockingProvider::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn([]);

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setConfiguration(
			['uniqueConstraints' => ['zaaksleutel' => ['properties' => ['gemeentecode', 'zaaknummer'], 'action' => 'refuse']]]
		);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('getRegister')->willReturn(1);
		$this->objectService->method('getSchema')->willReturn(2);
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);
		$this->objectService->method('findAll')->willReturnCallback(
			fn (): array => array_map(static fn (string $uuid): array => ['@self' => ['id' => $uuid]], $this->found)
		);

		$this->request->method('getParams')->willReturnCallback(fn (): array => $this->params);
		$this->request->method('getHeader')->willReturn('application/json');
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, $default = null) => ($this->params[$key] ?? $default)
		);

		$handler = new UpsertOnKeyHandler(
			evaluator: new UniqueConstraintEvaluator(),
			matchResolver: new MatchResolver(objectService: $this->objectService, logger: new NullLogger()),
			lockingProvider: $this->locks
		);

		// With no interception webhook configured, the real service hands the
		// request's own parameters back unchanged.
		$webhooks = $this->createMock(IEventDispatcher::class);
		$webhooks->method('dispatchTyped')->willReturnCallback(fn (ObjectWriteRequestEvent $event) => $event->setBody($this->params));

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$this->userSession,
			$groupManager,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$webhooks,
			$this->createMock(LoggerInterface::class),
			upsertOnKeyHandler: $handler
		);
	}//end setUp()

	private function signedIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('integration');
		$this->userSession->method('getUser')->willReturn($user);
	}//end signedIn()

	private function savesEcho(): void {
		$this->objectService->method('saveObject')->willReturnCallback(
			// Positional, in ObjectService::saveObject()'s own order: object, extend, register, schema, uuid.
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$uuid = $options->uuid;
				$this->savedUuids[] = $uuid;
				$this->savedObjects[] = $object;
				$entity = new ObjectEntity();
				$entity->setUuid($uuid ?? 'new-uuid');
				$entity->setObject($object);
				return $entity;
			}
		);
	}//end savesEcho()

	private function post(array $params): \OCP\AppFramework\Http\JSONResponse {
		$this->params = $params;

		return $this->controller->create(register: '1', schema: '2', objectService: $this->objectService);
	}//end post()

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-an-integration-creates-then-updates-a-case-by-its-number
	 */
	public function testAKeyNobodyHoldsCreatesWith201(): void {
		$this->signedIn();
		$this->savesEcho();

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(201, $result->getStatus());
		$this->assertSame([null], $this->savedUuids);
	}//end testAKeyNobodyHoldsCreatesWith201()

	/**
	 * The attempt rides on the created object's own payload. The uuid stays
	 * null: a create must not become a write to a uuid the controller made up.
	 */
	public function testACreateCarryingACauseMarksItsOwnPayloadAndNamesNoUuid(): void {
		$this->signedIn();
		$this->savesEcho();

		$result = $this->post(['_cause' => 'migration', 'gemeentecode' => '0363']);

		$this->assertSame(201, $result->getStatus());
		$this->assertSame([null], $this->savedUuids);
		$this->assertSame(
			['gemeentecode' => '0363', '@self' => [WriteCause::CLIENT_ATTEMPT_KEY => true]],
			$this->savedObjects[0]
		);
	}//end testACreateCarryingACauseMarksItsOwnPayloadAndNamesNoUuid()

	public function testACreateWithoutACauseCarriesNoMark(): void {
		$this->signedIn();
		$this->savesEcho();

		$this->post(['gemeentecode' => '0363']);

		$this->assertSame(['gemeentecode' => '0363'], $this->savedObjects[0]);
	}//end testACreateWithoutACauseCarriesNoMark()

	public function testAClientCannotSetTheMarkItself(): void {
		$this->signedIn();
		$this->savesEcho();

		$this->post(['@self' => [WriteCause::CLIENT_ATTEMPT_KEY => true, 'slug' => 'x'], 'gemeentecode' => '0363']);

		$this->assertSame(['slug' => 'x'], $this->savedObjects[0]['@self']);
	}//end testAClientCannotSetTheMarkItself()

	public function testTheMarkKeepsWhatTheClientPutInSelf(): void {
		$this->signedIn();
		$this->savesEcho();

		$this->post(['_cause' => 'migration', '@self' => ['slug' => 'x'], 'gemeentecode' => '0363']);

		$this->assertSame(
			['slug' => 'x', WriteCause::CLIENT_ATTEMPT_KEY => true],
			$this->savedObjects[0]['@self']
		);
	}//end testTheMarkKeepsWhatTheClientPutInSelf()

	public function testAnUpsertCarryingACauseMarksTheSaveItMakes(): void {
		$this->signedIn();
		$this->savesEcho();
		$this->found = ['u-1'];

		$this->post(['_upsertOn' => 'zaaksleutel', '_cause' => 'import', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(['u-1'], $this->savedUuids);
		$this->assertTrue($this->savedObjects[0]['@self'][WriteCause::CLIENT_ATTEMPT_KEY]);
	}//end testAnUpsertCarryingACauseMarksTheSaveItMakes()

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-an-integration-creates-then-updates-a-case-by-its-number
	 */
	public function testAHeldKeyUpdatesThatRecordWith200(): void {
		$this->signedIn();
		$this->savesEcho();
		$this->found = ['u-1'];

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1', 'titel' => 'Nieuw']);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['u-1'], $this->savedUuids);
	}//end testAHeldKeyUpdatesThatRecordWith200()

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-a-key-that-matches-two-records-writes-nothing
	 */
	public function testADuplicatedKeyIs409WithItsMatches(): void {
		$this->signedIn();
		$this->savesEcho();
		$this->found = ['u-1', 'u-2'];

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(409, $result->getStatus());
		$this->assertSame(['u-1', 'u-2'], $result->getData()['matches']);
		$this->assertSame([], $this->savedUuids);
	}//end testADuplicatedKeyIs409WithItsMatches()

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-an-anonymous-form-cannot-overwrite-a-case-by-guessing-its-key
	 */
	public function testAnAnonymousUpsertIs401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->objectService->expects($this->never())->method('saveObject');

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(401, $result->getStatus());
	}//end testAnAnonymousUpsertIs401()

	public function testUpsertWithFailIfExistsIs400(): void {
		$this->signedIn();
		$this->objectService->expects($this->never())->method('saveObject');

		$result = $this->post(['_upsertOn' => 'zaaksleutel', '_failIfExists' => 'true', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(400, $result->getStatus());
	}//end testUpsertWithFailIfExistsIs400()

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-an-integration-names-a-field-instead-of-a-constraint
	 */
	public function testAnUnknownKeyIs400ListingTheKeys(): void {
		$this->signedIn();
		$this->objectService->expects($this->never())->method('saveObject');

		$result = $this->post(['_upsertOn' => 'status', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['zaaksleutel'], $result->getData()['refuseConstraints']);
	}//end testAnUnknownKeyIs400ListingTheKeys()

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-a-key-held-in-another-organisation-is-not-named
	 */
	public function testAnUnseenHolderIs409WithoutItsUuid(): void {
		$this->signedIn();
		$this->objectService->method('saveObject')->willThrowException(
			new HookStoppedException(
				'breach',
				['code' => UniqueConstraintListener::ERROR_CODE, 'constraint' => 'zaaksleutel', 'conflictingObject' => 'secret-uuid']
			)
		);

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(409, $result->getStatus());
		$this->assertStringNotContainsString('secret-uuid', (string)json_encode($result->getData()));
		$this->assertStringContainsString('zaaksleutel', (string)json_encode($result->getData()));
	}//end testAnUnseenHolderIs409WithoutItsUuid()

	/**
	 * A key another call keeps holding past the wait is 503 with Retry-After on
	 * the HTTP response itself, and nothing is written (task 2.2's expectation).
	 *
	 * @return void
	 * @spec openspec/specs/objects-crud/spec.md#scenario-a-worker-that-cannot-have-the-key-in-time-is-told-when-to-retry
	 */
	public function testAKeyAnotherCallHoldsIs503WithRetryAfter(): void {
		$this->signedIn();
		$this->savesEcho();
		$this->locks->method('acquireLock')->willThrowException(new LockedException('openregister/upsert/held'));

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-2026-0099']);

		$this->assertSame(503, $result->getStatus());
		$this->assertSame('5', ($result->getHeaders()['Retry-After'] ?? null));
		$this->assertSame([], $this->savedUuids);
	}//end testAKeyAnotherCallHoldsIs503WithRetryAfter()

	public function testAnUpdateTheCallerMayNotMakeIs403(): void {
		$this->signedIn();
		$this->found = ['u-1'];
		$this->objectService->method('saveObject')->willThrowException(
			new NotAuthorizedException(message: "User 'integration' does not have permission to 'update' objects in schema 'Zaak'")
		);

		$result = $this->post(['_upsertOn' => 'zaaksleutel', 'gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(403, $result->getStatus());
	}//end testAnUpdateTheCallerMayNotMakeIs403()

	public function testWithoutUpsertOnACreateIsUnchanged(): void {
		$this->signedIn();
		$this->savesEcho();
		$this->found = ['u-1'];

		$result = $this->post(['gemeentecode' => '0363', 'zaaknummer' => 'Z-1']);

		$this->assertSame(201, $result->getStatus());
		$this->assertSame([null], $this->savedUuids);
	}//end testWithoutUpsertOnACreateIsUnchanged()
}//end class
