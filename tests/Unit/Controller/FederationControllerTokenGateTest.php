<?php

/**
 * The federation token gate and the error answers of the public endpoints.
 *
 * Every federation endpoint is a public page whose only credential is the
 * share token. A token that is empty, unknown, unreadable, incoming, revoked
 * or declined must be refused AND counted with the brute-force throttler,
 * and a failing throttler must not turn that refusal into a 500. A share its
 * creator no longer backs is refused without counting a failed guess. When a
 * read or write behind a valid token fails, the endpoint answers 500 with a
 * fixed message that does not leak the underlying error.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FederationControllerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Token refusals, throttling and the 500 answers of FederationController.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FederationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionAnalysis::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ReferentialIntegrityException::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\ShareCrosses::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionEffects::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedObjectChanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedObjectCreates::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedSharePage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareReach::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareVisibility::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedWriteTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareLimits::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationSharePrincipals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShares::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Federation\RecipientAct::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Federation\ShareFields::class)]
class FederationControllerTokenGateTest extends TestCase {

	/**
	 * The share store, mocked.
	 *
	 * @var FederatedShareMapper&MockObject
	 */
	private FederatedShareMapper&MockObject $shareMapper;

	/**
	 * The object read/write surface, mocked.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The share service, mocked (servingRefusal answers null unless a test says otherwise).
	 *
	 * @var FederationShareService&MockObject
	 */
	private FederationShareService&MockObject $shareService;

	/**
	 * The brute-force throttler, mocked.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler&MockObject $throttler;

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->shareMapper   = $this->createMock(FederatedShareMapper::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->shareService  = $this->createMock(FederationShareService::class);
		$this->throttler     = $this->createMock(IThrottler::class);
		$this->request       = $this->createMock(IRequest::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->request->method('getRemoteAddress')->willReturn('203.0.113.7');
	}//end setUp()

	/**
	 * The controller over the mocks, with an optional recipient gate.
	 *
	 * @param RemoteRecipientGate|null $gate The recipient gate; null refuses nobody.
	 *
	 * @return FederationController
	 */
	private function controller(?RemoteRecipientGate $gate = null): FederationController {
		return FederationControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			shareMapper: $this->shareMapper,
			objectService: $this->objectService,
			shareService: $this->shareService,
			throttler: $this->throttler,
			logger: $this->logger,
			remoteRecipients: $gate
		);
	}//end controller()

	/**
	 * An accepted, outgoing schema-scope share for org-a.
	 *
	 * @param string $permissions `read` or `read-write`.
	 *
	 * @return FederatedShare
	 */
	private function share(string $permissions = 'read'): FederatedShare {
		$share = new FederatedShare();
		$share->setDirection('outgoing');
		$share->setStatus('accepted');
		$share->setScope('schema');
		$share->setRegister('zaken');
		$share->setSchema('zaak');
		$share->setOrganisation('org-a');
		$share->setPermissions($permissions);

		return $share;
	}//end share()

	/**
	 * A stored object the schema share reaches.
	 *
	 * @return ObjectEntity
	 */
	private function reachable(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setOrganisation('org-a');
		$entity->setObject(['confidentiality' => 'openbaar']);

		return $entity;
	}//end reachable()

	/**
	 * Expect exactly one failed-guess registration for the caller's address.
	 *
	 * @return void
	 */
	private function expectOneFailedAttempt(): void {
		$this->throttler->expects($this->once())
			->method('registerAttempt')
			->with(FederationController::THROTTLE_ACTION, '203.0.113.7');
	}//end expectOneFailedAttempt()

	/**
	 * An empty token is refused and counted, without a lookup.
	 *
	 * @return void
	 */
	public function testAnEmptyTokenIsRefusedAndCounted(): void {
		$this->expectOneFailedAttempt();
		$this->shareMapper->expects($this->never())->method('findByToken');

		$response = $this->controller()->meta(shareToken: '');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Invalid, unaccepted or revoked share'], $response->getData());
	}//end testAnEmptyTokenIsRefusedAndCounted()

	/**
	 * An unknown token is refused and counted.
	 *
	 * @return void
	 */
	public function testAnUnknownTokenIsRefusedAndCounted(): void {
		$this->expectOneFailedAttempt();
		$this->shareMapper->method('findByToken')->willThrowException(new DoesNotExistException('none'));

		$this->assertSame(403, $this->controller()->objects(shareToken: 'guess')->getStatus());
	}//end testAnUnknownTokenIsRefusedAndCounted()

	/**
	 * A failing lookup is refused, logged as a warning and counted; it is not a 500.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsRefusedNotAnError(): void {
		$this->expectOneFailedAttempt();
		$this->shareMapper->method('findByToken')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('token lookup failed: db down'));

		$this->assertSame(403, $this->controller()->object(shareToken: 'tok', id: 'obj-1')->getStatus());
	}//end testAFailingLookupIsRefusedNotAnError()

	/**
	 * Incoming, revoked and declined shares are not served here, and each counts as a failed guess.
	 *
	 * @return void
	 */
	public function testIncomingRevokedAndDeclinedSharesAreRefusedAndCounted(): void {
		$incoming = $this->share();
		$incoming->setDirection('incoming');
		$revoked = $this->share();
		$revoked->setStatus('revoked');
		$declined = $this->share();
		$declined->setStatus('declined');

		$this->shareMapper->method('findByToken')->willReturnOnConsecutiveCalls($incoming, $revoked, $declined);
		$this->throttler->expects($this->exactly(3))->method('registerAttempt');
		$this->objectService->expects($this->never())->method('findAll');

		$controller = $this->controller();
		$this->assertSame(403, $controller->objects(shareToken: 'a')->getStatus());
		$this->assertSame(403, $controller->objects(shareToken: 'b')->getStatus());
		$this->assertSame(403, $controller->objects(shareToken: 'c')->getStatus());
	}//end testIncomingRevokedAndDeclinedSharesAreRefusedAndCounted()

	/**
	 * A throttler that fails does not turn the refusal into a 500.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerKeepsTheRefusal(): void {
		$this->throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache gone'));
		$this->shareMapper->method('findByToken')->willThrowException(new DoesNotExistException('none'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('throttler registerAttempt failed: cache gone'));

		$this->assertSame(403, $this->controller()->meta(shareToken: 'guess')->getStatus());
	}//end testAFailingThrottlerKeepsTheRefusal()

	/**
	 * A share its creator no longer backs is refused, but not counted as a guess: the token was real.
	 *
	 * @return void
	 */
	public function testAShareTheCreatorNoLongerBacksIsRefusedWithoutCounting(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share());
		$this->shareService->method('servingRefusal')->willReturn('creator lost access');
		$this->throttler->expects($this->never())->method('registerAttempt');
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('share not served: creator lost access'));

		$this->assertSame(403, $this->controller()->meta(shareToken: 'tok')->getStatus());
	}//end testAShareTheCreatorNoLongerBacksIsRefusedWithoutCounting()

	/**
	 * Meta describes the share's scope, target and permissions, and nothing more.
	 *
	 * @return void
	 */
	public function testMetaDescribesTheShare(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->throttler->expects($this->never())->method('registerAttempt');

		$response = $this->controller()->meta(shareToken: 'tok');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['scope' => 'schema', 'register' => 'zaken', 'schema' => 'zaak', 'permissions' => 'read-write'],
			$response->getData()
		);
	}//end testMetaDescribesTheShare()

	/**
	 * A search term reaches the read, paging is taken from the request.
	 *
	 * @return void
	 */
	public function testObjectsPassesSearchAndPaging(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share());
		$this->request->method('getParam')->willReturnMap(
			[
				['_limit', 50, '5'],
				['_offset', 0, '10'],
				['_search', null, 'parkeren'],
			]
		);
		$this->objectService->expects($this->once())->method('findAll')
			->with($this->callback(static fn (array $config): bool => $config['search'] === 'parkeren' && $config['limit'] === 5 && $config['offset'] === 10))
			->willReturn([]);

		$response = $this->controller()->objects(shareToken: 'tok');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}//end testObjectsPassesSearchAndPaging()

	/**
	 * An empty search term is not passed on as a search.
	 *
	 * @return void
	 */
	public function testObjectsDropsAnEmptySearch(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share());
		$this->request->method('getParam')->willReturnMap(
			[
				['_limit', 50, 50],
				['_offset', 0, 0],
				['_search', null, ''],
			]
		);
		$this->objectService->expects($this->once())->method('findAll')
			->with($this->callback(static fn (array $config): bool => array_key_exists('search', $config) === false))
			->willReturn([]);

		$this->assertSame(200, $this->controller()->objects(shareToken: 'tok')->getStatus());
	}//end testObjectsDropsAnEmptySearch()

	/**
	 * A failing collection read answers 500 with a fixed message, not the error text.
	 *
	 * @return void
	 */
	public function testAFailingCollectionReadAnswersAFixed500(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share());
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('secret table name'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('serve objects failed: RuntimeException: secret table name'));

		$response = $this->controller()->objects(shareToken: 'tok');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not read shared objects'], $response->getData());
	}//end testAFailingCollectionReadAnswersAFixed500()

	/**
	 * A failing single read answers 500 with a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingSingleReadAnswersAFixed500(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share());
		$this->objectService->method('find')->willThrowException(new RuntimeException('secret'));

		$response = $this->controller()->object(shareToken: 'tok', id: 'obj-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not read shared object'], $response->getData());
	}//end testAFailingSingleReadAnswersAFixed500()

	/**
	 * A failing create answers 500 with a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingCreateAnswersAFixed500(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->request->method('getParams')->willReturn(['title' => 'x']);
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('secret'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('create object failed: secret'));

		$response = $this->controller()->createObject(shareToken: 'tok');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not create object'], $response->getData());
	}//end testAFailingCreateAnswersAFixed500()

	/**
	 * A failing update answers 500 with a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingUpdateAnswersAFixed500(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->objectService->method('find')->willReturn($this->reachable());
		$this->request->method('getParams')->willReturn(['title' => 'x']);
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('secret'));

		$response = $this->controller()->updateObject(shareToken: 'tok', id: 'obj-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not update object'], $response->getData());
	}//end testAFailingUpdateAnswersAFixed500()

	/**
	 * A failing delete answers 500 with a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingDeleteAnswersAFixed500(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->objectService->method('find')->willReturn($this->reachable());
		$this->objectService->method('deleteObject')->willThrowException(new RuntimeException('secret'));

		$response = $this->controller()->deleteObject(shareToken: 'tok', id: 'obj-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not delete object'], $response->getData());
	}//end testAFailingDeleteAnswersAFixed500()

	/**
	 * A delete blocked by objects inside the share explains that others refer to it.
	 *
	 * @return void
	 */
	public function testADeleteBlockedByReferencesSaysOthersReferToIt(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->objectService->method('find')->willReturn($this->reachable());
		$this->objectService->method('deleteObject')->willThrowException(
			new ReferentialIntegrityException(new DeletionAnalysis(deletable: false, blockers: [['reason' => 'restrict', 'property' => 'zaak']]))
		);

		$response = $this->controller()->deleteObject(shareToken: 'tok', id: 'obj-1');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'Other objects refer to this object, so it was not deleted.'], $response->getData());
	}//end testADeleteBlockedByReferencesSaysOthersReferToIt()

	/**
	 * A failing lookup of the write target answers 500 and writes nothing.
	 *
	 * @return void
	 */
	public function testAFailingWriteTargetLookupAnswersA500(): void {
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->objectService->method('find')->willThrowException(new RuntimeException('secret'));
		$this->objectService->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('write target lookup failed: secret'));

		$response = $this->controller()->updateObject(shareToken: 'tok', id: 'obj-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not read shared object'], $response->getData());
	}//end testAFailingWriteTargetLookupAnswersA500()

	/**
	 * A recipient the gate refuses to write for cannot write, even through a read-write share.
	 *
	 * The gate still lets it read, so the refusal is the 403 of the write check, not the 404 of the read.
	 *
	 * @return void
	 */
	public function testARefusedRecipientCannotWrite(): void {
		$gate = new class extends RemoteRecipientGate {
			/** @var list<string> */
			public array $asked = [];

			public function __construct() {
			}

			public function refuses(FederatedShare $share, RecipientAct $act): bool {
				$object = $act->object;
				$verb   = $act->verb;
				if ($verb === 'read') {
					return false;
				}

				$this->asked[] = $verb;
				return true;
			}
		};
		$this->shareMapper->method('findByToken')->willReturn($this->share('read-write'));
		$this->objectService->method('find')->willReturn($this->reachable());
		$this->objectService->expects($this->never())->method('saveObject');
		$this->objectService->expects($this->never())->method('deleteObject');

		$controller = $this->controller(gate: $gate);
		$update     = $controller->updateObject(shareToken: 'tok', id: 'obj-1');
		$delete     = $controller->deleteObject(shareToken: 'tok', id: 'obj-1');

		$this->assertSame(403, $update->getStatus());
		$this->assertSame(['error' => 'Not permitted for this recipient'], $update->getData());
		$this->assertSame(403, $delete->getStatus());
		$this->assertSame(['update', 'delete'], $gate->asked);
	}//end testARefusedRecipientCannotWrite()

	/**
	 * A read-write share bound to no organisation is not writable.
	 *
	 * @return void
	 */
	public function testAShareWithoutOrganisationIsNotWritable(): void {
		$share = $this->share('read-write');
		$share->setOrganisation('');
		$this->shareMapper->method('findByToken')->willReturn($share);
		$this->objectService->expects($this->never())->method('saveObject');

		$response = $this->controller()->createObject(shareToken: 'tok');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Invalid share or read-only'], $response->getData());
	}//end testAShareWithoutOrganisationIsNotWritable()
}//end class
