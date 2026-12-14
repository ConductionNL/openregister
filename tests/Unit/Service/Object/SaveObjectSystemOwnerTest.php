<?php

/**
 * OpenRegister - SaveObject system-owner attribution test
 *
 * Pins the openregister#1617 contract on `SaveObject::applyOwnerAttribution()`:
 *   - Logged-in writes set `_owner` to the user UID (legacy behaviour).
 *   - Session-less writes attribute to the configured system identifier.
 *   - An explicit pre-existing owner is never overwritten.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveFlags;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\OpenRegister\Service\Object\PermissionHandler;

/**
 * Unit tests for {@see SaveObject::applyOwnerAttribution()}.
 *
 * The helper is exercised via reflection because the production call sites
 * (prepareObjectForCreation) carry many heavyweight dependencies that are not
 * relevant to this single contract.
 */
class SaveObjectSystemOwnerTest extends TestCase {

	/**
	 * IUserSession mock - controls whether a "session user" is active.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * OrganisationService mock - returns the configured system identifier.
	 *
	 * @var OrganisationService&MockObject
	 */
	private OrganisationService $organisationService;

	/**
	 * System under test.
	 *
	 * @var SaveObject
	 */
	private SaveObject $handler;

	/**
	 * Wire mocks + build a SaveObject instance with mostly-mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->userSession = $this->createMock(IUserSession::class);
		$this->organisationService = $this->createMock(OrganisationService::class);

		$this->handler = new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapper::class)),
						unifiedObjectMapper: $this->createMock(MagicMapper::class)
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->createMock(AuditTrailMapper::class),
						settingsService: $this->createMock(SettingsService::class),
						tmloService: $this->createMock(\OCA\OpenRegister\Service\TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $this->createMock(CacheHandler::class)
					)
				),
				handlers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers(
					properties: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers(
						metaHydrationHandler: $this->createMock(MetadataHydrationHandler::class),
						filePropertyHandler: $this->createMock(FilePropertyHandler::class),
						linkedEntityHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler::class),
						computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)
					),
					values: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers(
						translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
						sourceLanguages: $this->createMock(\OCA\OpenRegister\Service\TranslationProjectionService::class),
						translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class)
					)
				),
				platform: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform(
					userSession: $this->userSession,
					urlGenerator: $this->createMock(IURLGenerator::class),
					logger: $this->createMock(LoggerInterface::class)
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->organisationService
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $this->createMock(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)
		);
	}//end setUp()

	/**
	 * Invoke the private applyOwnerAttribution() helper on the entity.
	 *
	 * @param ObjectEntity $entity Entity to attribute.
	 *
	 * @return void
	 */
	private function invokeApply(ObjectEntity $entity): void {
		$method = new ReflectionMethod(SaveObject::class, 'applyOwnerAttribution');
		$method->setAccessible(true);
		$method->invoke($this->handler, $entity);
	}//end invokeApply()

	/**
	 * Logged-in writes attribute the user UID (regression - legacy behaviour).
	 *
	 * @return void
	 */
	public function testLoggedInWriteSetsUserUid(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		// OrganisationService MUST NOT be touched when a user is present.
		$this->organisationService
			->expects($this->never())
			->method('getSystemUserId');

		$entity = new ObjectEntity();
		$this->invokeApply($entity);

		$this->assertSame('alice', $entity->getOwner());
	}//end testLoggedInWriteSetsUserUid()

	/**
	 * Session-less write with empty owner falls back to the system identifier.
	 *
	 * @return void
	 */
	public function testSessionlessWriteFallsBackToSystemIdentifier(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->organisationService
			->expects($this->once())
			->method('getSystemUserId')
			->willReturn('__system__');

		$entity = new ObjectEntity();
		$this->invokeApply($entity);

		$this->assertSame('__system__', $entity->getOwner());
	}//end testSessionlessWriteFallsBackToSystemIdentifier()

	/**
	 * Session-less write honours an operator's configured override.
	 *
	 * @return void
	 */
	public function testSessionlessWriteHonoursConfiguredOverride(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->organisationService
			->method('getSystemUserId')
			->willReturn('cron-bot');

		$entity = new ObjectEntity();
		$this->invokeApply($entity);

		$this->assertSame('cron-bot', $entity->getOwner());
	}//end testSessionlessWriteHonoursConfiguredOverride()

	/**
	 * A pre-existing non-empty owner is preserved on session-less writes
	 * (e.g. an explicit `@self.owner` set by the caller).
	 *
	 * @return void
	 */
	public function testSessionlessWritePreservesExplicitOwner(): void {
		$this->userSession->method('getUser')->willReturn(null);

		// OrganisationService MUST NOT be touched - owner is already set.
		$this->organisationService
			->expects($this->never())
			->method('getSystemUserId');

		$entity = new ObjectEntity();
		$entity->setOwner('explicit-owner');
		$this->invokeApply($entity);

		$this->assertSame('explicit-owner', $entity->getOwner());
	}//end testSessionlessWritePreservesExplicitOwner()

	/**
	 * Empty-string owner triggers the system-context fallback
	 * (defends against callers passing `''` explicitly).
	 *
	 * @return void
	 */
	public function testSessionlessWriteOverwritesEmptyStringOwner(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->organisationService
			->method('getSystemUserId')
			->willReturn('__system__');

		$entity = new ObjectEntity();
		$entity->setOwner('');
		$this->invokeApply($entity);

		$this->assertSame('__system__', $entity->getOwner());
	}//end testSessionlessWriteOverwritesEmptyStringOwner()

	/**
	 * An explicit owner from the service caller wins over the session and the system identity (decision 195).
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	public function testAnExplicitOwnerWinsOverTheSession(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->organisationService->expects($this->never())->method('getSystemUserId');

		$entity = new ObjectEntity();
		$method = new ReflectionMethod(SaveObject::class, 'applyOwnerAttribution');
		$method->setAccessible(true);
		$flags        = new ObjectSaveFlags();
		$flags->owner = 'portal:subject-1';
		$method->invoke($this->handler, $entity, $flags);

		$this->assertSame('portal:subject-1', $entity->getOwner());
	}//end testAnExplicitOwnerWinsOverTheSession()

	/**
	 * Prepare a new object as a sessionless (federation token) create does.
	 *
	 * @param array<string, mixed> $selfData The `@self` the payload carries.
	 * @param ObjectSaveFlags      $flags    The save flags.
	 *
	 * @return ObjectEntity The prepared object.
	 */
	private function prepareSessionlessCreate(array $selfData, ObjectSaveFlags $flags): ObjectEntity {
		$this->userSession->method('getUser')->willReturn(null);
		$this->organisationService->method('getSystemUserId')->willReturn('__system__');

		$entity = new ObjectEntity();
		$entity->setRegister('1');
		$entity->setSchema('2');
		$method = new ReflectionMethod(SaveObject::class, 'prepareObjectForCreation');
		$method->setAccessible(true);

		return $method->invoke(
			$this->handler,
			$entity,
			new \OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation(
				schema: new Schema(),
				payload: new ObjectPayload(data: ['title' => 'Federated addition'], selfData: $selfData),
				flags: $flags
			)
		);
	}//end prepareSessionlessCreate()

	/**
	 * A trusted organisation lands a sessionless create in that organisation.
	 *
	 * A federation token request has no user, so the payload's
	 * `@self.organisation` cannot be verified and is dropped; the default
	 * organisation is not consulted when trusted server code names one.
	 *
	 * @return void
	 */
	public function testATrustedOrganisationIsStampedOnASessionlessCreate(): void {
		$this->organisationService->expects($this->never())->method('getOrganisationForNewEntity');
		$flags = new ObjectSaveFlags();
		$flags->organisation = 'org-share';

		$entity = $this->prepareSessionlessCreate(selfData: ['organisation' => 'org-attacker'], flags: $flags);

		$this->assertSame('org-share', $entity->getOrganisation());
	}//end testATrustedOrganisationIsStampedOnASessionlessCreate()

	/**
	 * Without a trusted organisation a sessionless create still gets the default one.
	 *
	 * @return void
	 */
	public function testASessionlessCreateWithoutATrustedOrganisationGetsTheDefault(): void {
		$this->organisationService->method('getOrganisationForNewEntity')->willReturn('org-default');

		$entity = $this->prepareSessionlessCreate(selfData: ['organisation' => 'org-share'], flags: new ObjectSaveFlags());

		$this->assertSame('org-default', $entity->getOrganisation());
	}//end testASessionlessCreateWithoutATrustedOrganisationGetsTheDefault()
}//end class
