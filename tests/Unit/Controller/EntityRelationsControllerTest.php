<?php

/**
 * Unit tests for the entity-relations decision-metadata PATCH endpoint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests\Unit\Controller
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Db\DecisionMetadataEdit;
use OCA\OpenRegister\Tests\Unit\Controller\Support\EntityRelationsControllerFactory;
use OCA\OpenRegister\Controller\EntityRelationsController;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Db\Decision;
use OCA\OpenRegister\Db\DecisionMapper;
use OCA\OpenRegister\Service\Decision\DecisionOwnership;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityPlatform;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\Decision\DecisionService;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\Decision\RelationDecisionService;
use OCA\OpenRegister\Service\Decision\RelationDecisionStores;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for `EntityRelationsController::update` (PATCH /api/entity-relations/{id}).
 *
 * Verifies the HTTP-side contract: auth (401/403), 404 on missing,
 * 400 propagation from the mapper's validation exceptions, 200 happy
 * path. The mapper itself is mocked; mapper-internal contract is
 * covered by `EntityRelationMapperUpdateDecisionMetadataTest`.
 *
 * HTTP-side task-4.2 shape-validation traceability for the `bases` field,
 * relocated here from the retired FileTextControllerAnonymizeTest (the dev
 * anonymise endpoint no longer accepts `bases`).
 *
 * @spec openspec/changes/entity-relation-grondslagen/specs/entity-relation-grondslagen/spec.md
 * @spec openspec/changes/entity-relation-grondslagen/tasks.md#task-4.2
 */
class EntityRelationsControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private EntityRelationMapper&MockObject $mapper;

	private IUserSession&MockObject $userSession;

	private IRootFolder&MockObject $rootFolder;

	private PermissionHandler&MockObject $permissionHandler;

	private MagicMapper&MockObject $magicMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private RegisterMapper&MockObject $registerMapper;

	private EmailLinkMapper&MockObject $emailLinkMapper;

	private LoggerInterface&MockObject $logger;

	private IUser&MockObject $user;

	private RelationDecisionService $relationDecisions;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->mapper = $this->createMock(EntityRelationMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->emailLinkMapper = $this->createMock(EmailLinkMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->user = $this->createMock(IUser::class);

		$this->user->method('getUID')->willReturn('alice');

		// The real decision path over the mocked relation mapper: an undecided
		// relation records its first decision and links it.
		$decisionMapper = $this->createMock(DecisionMapper::class);
		$decisionMapper->method('insert')->willReturnCallback(
			static function (Decision $decision): Decision {
				$decision->setUuid('d-1');
				return $decision;
			}
		);
		$this->mapper->method('linkDecision')->willReturnCallback(
			static function (EntityRelation $relation, string $decisionUuid): EntityRelation {
				$relation->setDecisionUuid($decisionUuid);
				return $relation;
			}
		);
		$this->relationDecisions = new RelationDecisionService(
			stores: new RelationDecisionStores(relationMapper: $this->mapper, decisions: new DecisionService(decisionMapper: $decisionMapper), db: $this->createMock(IDBConnection::class)),
			ownership: new DecisionOwnership(
				groupManager: $this->createMock(IGroupManager::class),
				platform: new DecisionVisibilityPlatform($this->createMock(IEventDispatcher::class), $this->logger)
			),
			policies: new ReviewPolicyResolver(
				schemaMapper: $this->schemaMapper,
				fileSettings: new FileSettingsHandler(appConfig: $this->createMock(IAppConfig::class)),
				fileOwners: new ReviewPolicyFileOwners($this->rootFolder, $this->createMock(ManagedFileOwnerLookup::class)),
				logger: $this->logger
			)
		);
	}//end setUp()

	private function makeController(): EntityRelationsController {
		return EntityRelationsControllerFactory::create(
			'openregister',
			$this->request,
			$this->mapper,
			$this->userSession,
			$this->rootFolder,
			$this->permissionHandler,
			$this->magicMapper,
			$this->schemaMapper,
			$this->registerMapper,
			$this->emailLinkMapper,
			$this->logger,
			$this->relationDecisions,
			$this->visibleAsIs(),
			$this->createMock(IGroupManager::class)
		);
	}//end makeController()

	/**
	 * A visibility filter that hides nothing: these tests are about the PATCH, HiddenDecisionTest about the mask.
	 *
	 * @return DecisionVisibility
	 */
	private function visibleAsIs(): DecisionVisibility {
		$visibility = $this->createMock(DecisionVisibility::class);
		$visibility->method('present')->willReturnCallback(
			static fn (EntityRelation $relation, string $userId, ?array $serialised = null): array => ($serialised ?? $relation->jsonSerialize())
		);

		return $visibility;
	}//end visibleAsIs()

	public function testReturns401WhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testReturns401WhenNotAuthenticated()

	public function testReturns404WhenRelationNotFound(): void {
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('not found'));

		$controller = $this->makeController();
		$response = $controller->update(999);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testReturns404WhenRelationNotFound()

	public function testReturns403WhenFileNotWritable(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(false);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$file]);

		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testReturns403WhenFileNotWritable()

	public function testReturns403WhenFileNotPresentInUserFolder(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testReturns403WhenFileNotPresentInUserFolder()

	/**
	 * A file of an object follows the object's update rule: the reviewer finds no copy in their own home.
	 *
	 * Every object file lives in the openregister account's home, so the
	 * user-folder check alone refused every reviewer of an object's file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function testAnObjectsFileIsDecidedByWhoMayUpdateTheObject(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setFileId(7);
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);
		$this->mapper->method('updateDecisionMetadata')->willReturn($relation);
		$this->request->method('getParams')->willReturn(['bases' => ['5.1.2e']]);

		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$object->setOwner('bob');
		$object->setSchema('12');
		$schema = new \OCA\OpenRegister\Db\Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->permissionHandler->expects($this->once())->method('hasPermission')->willReturn(true);

		$controller = $this->controllerOverAnObjectsFile(object: $object);
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testAnObjectsFileIsDecidedByWhoMayUpdateTheObject()

	/**
	 * A file that belongs to no object is still refused when the reviewer has no copy of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function testAFileOfNoObjectIsStillRefused(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);
		$this->permissionHandler->expects($this->never())->method('hasPermission');

		$response = $this->controllerOverAnObjectsFile(object: null)->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAFileOfNoObjectIsStillRefused()

	/**
	 * A file whose owning object cannot be looked up is refused, and the failure is logged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function testAFileWhoseOwnerCannotBeLookedUpIsRefused(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);
		$this->mapper->expects($this->never())->method('updateDecisionMetadata');
		$this->permissionHandler->expects($this->never())->method('hasPermission');
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$response = $this->controllerOverAnObjectsFile(object: null, lookupFails: true)->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAFileWhoseOwnerCannotBeLookedUpIsRefused()

	/**
	 * A controller whose reviewer has no copy of file 7, which sits in the openregister home and belongs to `$object`.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity|null $object The owning object, or null for none.
	 *
	 * @return EntityRelationsController
	 */
	private function controllerOverAnObjectsFile(?\OCA\OpenRegister\Db\ObjectEntity $object, bool $lookupFails=false): EntityRelationsController {
		$own = $this->createMock(Folder::class);
		$own->method('getById')->willReturn([]);
		$managedFile = $this->createMock(File::class);
		$openRegisterHome = $this->createMock(Folder::class);
		$openRegisterHome->method('getFirstNodeById')->with(7)->willReturn($managedFile);
		$this->rootFolder->method('getUserFolder')->willReturnCallback(
			static fn (string $uid): Folder => ($uid === 'openregister' ? $openRegisterHome : $own)
		);
		$lookup = $this->createMock(ManagedFileOwnerLookup::class);
		if ($lookupFails === true) {
			$lookup->method('find')->willThrowException(new \RuntimeException('owner table unreadable'));
		} else {
			$lookup->method('find')->with($managedFile)->willReturn($object);
		}
		$owners = new \OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners(rootFolder: $this->rootFolder, owners: $lookup);

		return EntityRelationsControllerFactory::create(
			'openregister',
			$this->request,
			$this->mapper,
			$this->userSession,
			$this->rootFolder,
			$this->permissionHandler,
			$this->magicMapper,
			$this->schemaMapper,
			$this->registerMapper,
			$this->emailLinkMapper,
			$this->logger,
			$this->relationDecisions,
			$this->visibleAsIs(),
			$this->createMock(IGroupManager::class),
			$owners
		);
	}//end controllerOverAnObjectsFile()

	public function testReturns400WhenMapperRaisesValidationException(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$file]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->request->method('getParams')->willReturn(['anonymized' => true]);

		$this->mapper
			->method('updateDecisionMetadata')
			->willThrowException(
				new CustomValidationException(
					'Field not editable: anonymized',
					['field' => 'anonymized']
				)
			);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$body = $response->getData();
		$this->assertSame('Field not editable: anonymized', $body['error']);
		$this->assertSame('anonymized', $body['details']['field']);
	}//end testReturns400WhenMapperRaisesValidationException()

	public function testReturns200OnSuccessfulPatch(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);

		$updatedRelation = new EntityRelation();
		$updatedRelation->setId(42);
		$updatedRelation->setFileId(7);
		$updatedRelation->setBases(['uuid-a']);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$file]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->request->method('getParams')->willReturn(
			[
				'id' => 42,
				// injected by the routing framework — controller strips it
				'_route' => 'openregister.entityRelations.update',
				// ditto
				'bases' => ['uuid-a'],
			]
		);

		$this->mapper
			->expects($this->once())
			->method('updateDecisionMetadata')
			->with(
				$this->callback(
					fn (DecisionMetadataEdit $edit): bool => $edit->relation === $relation
						&& $edit->fields === ['bases' => ['uuid-a']]
						&& $edit->actingUser === $this->user
				)
			)
			->willReturn($updatedRelation);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$body = $response->getData();
		$this->assertSame(['uuid-a'], $body['bases']);
		// The decision is its own object, linked from the relation (decision 197).
		$this->assertSame('d-1', $body['decision']);
		$this->assertSame('alice', $body['decisionRecord']['decidedBy']);
		$this->assertSame('redact', $body['decisionRecord']['verdict']);
	}//end testReturns200OnSuccessfulPatch()

	public function testReturns403WhenObjectBoundButHasPermissionDeniesUpdate(): void {
		$relation = new EntityRelation();
		$relation->setObjectId(99);
		$relation->setRegisterId('register-uuid');
		$relation->setSchemaId('schema-uuid');

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		// Lookup object + schema succeed.
		$register = new \OCA\OpenRegister\Db\Register();
		$this->registerMapper->method('find')->willReturn($register);

		$schema = new \OCA\OpenRegister\Db\Schema();
		$this->schemaMapper->method('find')->willReturn($schema);

		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$object->setOwner('bob');
		$object->setSchema('schema-uuid');
		$this->magicMapper->method('find')->willReturn($object);

		// PermissionHandler refuses.
		$this->permissionHandler
			->method('hasPermission')
			->willReturn(false);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testReturns403WhenObjectBoundButHasPermissionDeniesUpdate()

	public function testReturns200WhenObjectBoundAndHasPermissionGrantsUpdate(): void {
		$relation = new EntityRelation();
		$relation->setObjectId(99);
		$relation->setRegisterId('register-uuid');
		$relation->setSchemaId('schema-uuid');

		$updatedRelation = new EntityRelation();
		$updatedRelation->setId(42);
		$updatedRelation->setObjectId(99);
		$updatedRelation->setBases(['uuid-a']);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$register = new \OCA\OpenRegister\Db\Register();
		$this->registerMapper->method('find')->willReturn($register);

		$schema = new \OCA\OpenRegister\Db\Schema();
		$this->schemaMapper->method('find')->willReturn($schema);

		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$object->setOwner('alice');
		$object->setSchema('schema-uuid');
		$this->magicMapper->method('find')->willReturn($object);

		$this->permissionHandler
			->method('hasPermission')
			->willReturn(true);

		$this->request->method('getParams')->willReturn(['bases' => ['uuid-a']]);
		$this->mapper
			->method('updateDecisionMetadata')
			->willReturn($updatedRelation);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testReturns200WhenObjectBoundAndHasPermissionGrantsUpdate()

	public function testReturns403WhenEmailBoundButEmailLinkHasNoParentObject(): void {
		$relation = new EntityRelation();
		$relation->setEmailId(7);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$emailLink = new \OCA\OpenRegister\Db\EmailLink();
		// EmailLink::objectUuid defaults to null — no setter call needed.
		$this->emailLinkMapper->method('find')->willReturn($emailLink);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testReturns403WhenEmailBoundButEmailLinkHasNoParentObject()

	public function testReturns403WhenRelationHasNoSubject(): void {
		$relation = new EntityRelation();
		// no fileId, objectId, or emailId
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testReturns403WhenRelationHasNoSubject()

	public function testReturns500OnUnexpectedException(): void {
		$relation = new EntityRelation();
		$relation->setFileId(7);

		$this->userSession->method('getUser')->willReturn($this->user);
		$this->mapper->method('find')->willReturn($relation);

		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$file]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->request->method('getParams')->willReturn(['bases' => ['uuid-a']]);
		$this->mapper
			->method('updateDecisionMetadata')
			->willThrowException(new \RuntimeException('boom'));

		$controller = $this->makeController();
		$response = $controller->update(42);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}//end testReturns500OnUnexpectedException()
}//end class
