<?php

/**
 * Unit tests for SharesProvider (post-pivot, OCP\Share\IManager).
 *
 * Covers the contract surfaces required by the
 * `openspec/changes/integration-shares/tasks.md` change:
 *
 *  - metadata matches the leaf spec (id / label / icon / group /
 *    requiredApp / storage strategy)
 *  - `isEnabled()` returns `true` unconditionally (NC core)
 *  - `list()` happy-path: walks the object's folder, calls
 *    `IManager::getSharesBy()` per child × per share type, normalises
 *    rows and dedupes by share id
 *  - `list()` no-folder: when the FolderManagementHandler resolves to
 *    null, returns `[]` cleanly
 *  - `list()` unreachable-IManager: container can't resolve the share
 *    manager, returns `[]` and `health()` reports degraded
 *  - `health()` reports `'ok'` when the share manager resolves
 *  - `delete()` delegates to `IManager::deleteShare()` and falls back
 *    to NotImplementedException when the share manager is unreachable
 *
 * NC's `OCP\Share\IManager`, `OCP\Share\IShare`, and the OR
 * `FolderManagementHandler` are pulled lazily through a `ContainerInterface`
 * the test injects, so the provider's runtime path is exercisable
 * without spinning up the full NC server container.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/integration-shares/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\CaseTokenTarget;
use OCA\OpenRegister\Service\Integration\Providers\SharesProvider;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

/**
 * Unit tests for SharesProvider.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SharesProviderTest extends TestCase {
	/**
	 * Build an IL10N mock that passes strings through.
	 *
	 * @return IL10N
	 */
	private function buildL10n(): IL10N {
		$mock = $this->createMock(IL10N::class);
		$mock->method('t')->willReturnArgument(0);
		return $mock;
	}//end buildL10n()

	/**
	 * Build an IUserSession that returns a user with the given UID.
	 *
	 * @param string|null $uid Uid to return (null = no user).
	 *
	 * @return IUserSession
	 */
	private function buildUserSession(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end buildUserSession()

	/**
	 * Build a Node mock with the given id + name.
	 *
	 * @param int $id Node id.
	 * @param string $name Node basename.
	 *
	 * @return Node
	 */
	private function buildNode(int $id, string $name): Node {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn($id);
		$node->method('getName')->willReturn($name);
		return $node;
	}//end buildNode()

	/**
	 * Build a Folder mock containing the given child nodes.
	 *
	 * @param array<int,Node> $children Children to return.
	 *
	 * @return Folder
	 */
	private function buildFolder(array $children): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn($children);
		return $folder;
	}//end buildFolder()

	/**
	 * Build an IShare mock with the given fields.
	 *
	 * @param string $id Share id.
	 * @param int $type IShare::TYPE_*.
	 * @param string $with shareWith.
	 * @param string $displayName shareWithDisplayName.
	 * @param int $perms Permission bitmask.
	 * @param string $owner Share owner uid.
	 * @param Node $node Backing node.
	 * @param bool $hasPassword Whether the share is password-protected.
	 *
	 * @return IShare
	 */
	private function buildShare(
		string $id,
		int $type,
		string $with,
		string $displayName,
		int $perms,
		string $owner,
		Node $node,
		bool $hasPassword = false,
	): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn($id);
		$share->method('getShareType')->willReturn($type);
		$share->method('getSharedWith')->willReturn($with);
		$share->method('getSharedWithDisplayName')->willReturn($displayName);
		$share->method('getPermissions')->willReturn($perms);
		$share->method('getSharedBy')->willReturn($owner);
		$share->method('getNode')->willReturn($node);
		$share->method('getPassword')->willReturn($hasPassword === true ? 'secret' : null);
		$share->method('getExpirationDate')->willReturn(null);
		$share->method('getShareTime')->willReturn(null);
		$share->method('getToken')->willReturn(null);
		return $share;
	}//end buildShare()

	/**
	 * Build a mock FolderManagementHandler returning the given folder.
	 *
	 * Accepts `ObjectEntity|string` to mirror the production signature —
	 * the resolveObjectFolder() fix passes the ObjectEntity instance
	 * when ObjectEntityMapper::find() succeeds.
	 *
	 * @param Folder|null $folder Folder to return from getObjectFolder.
	 *
	 * @return object
	 */
	private function buildFolderHandler(?Folder $folder): object {
		return new class($folder) {
			/**
			 * Last argument observed by getObjectFolder — tests can read
			 * this to assert that the entity (not the raw uuid string)
			 * was passed.
			 *
			 * @var mixed
			 */
			public mixed $lastArg = null;

			public function __construct(
				private ?Folder $folder,
			) {
			}//end __construct()

			public function getObjectFolder(mixed $objectEntityOrId): ?Folder {
				$this->lastArg = $objectEntityOrId;
				return $this->folder;
			}//end getObjectFolder()

		};
	}//end buildFolderHandler()

	/**
	 * Build a mock ObjectEntityMapper whose `find()` returns the given
	 * entity stand-in for the requested uuid.
	 *
	 * @param object|null $entity Object stand-in to return.
	 *
	 * @return object
	 */
	private function buildObjectMapper(?object $entity): object {
		return new class($entity) {
			public function __construct(
				private ?object $entity,
			) {
			}//end __construct()

			public function find(string $objectId): ?object {
				return $this->entity;
			}//end find()

		};
	}//end buildObjectMapper()

	/**
	 * Build a container that yields the given service-id → instance
	 * mapping; unknown ids throw a NotFoundExceptionInterface.
	 *
	 * @param array<string,object> $services Service map.
	 *
	 * @return ContainerInterface
	 */
	private function buildContainer(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services) {
				if (array_key_exists($id, $services) === true) {
					return $services[$id];
				}

				throw new class extends RuntimeException implements NotFoundExceptionInterface {
				};
			}
		);
		return $container;
	}//end buildContainer()

	/**
	 * Provider exposes the metadata declared in the leaf spec.
	 *
	 * @return void
	 */
	public function testMetadataMatchesLeafSpec(): void {
		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
		);

		$this->assertSame('shares', $provider->getId());
		$this->assertSame('Shares', $provider->getLabel());
		$this->assertSame('Share', $provider->getIcon());
		$this->assertSame('core', $provider->getGroup());
		$this->assertNull($provider->getRequiredApp());
		$this->assertSame('query-time', $provider->getStorageStrategy());
		$this->assertNull($provider->getOpenConnectorSource());
		$this->assertNull($provider->requiresPermission());
		$this->assertTrue($provider->isEnabled());
	}//end testMetadataMatchesLeafSpec()

	/**
	 * `list()` happy-path: walks the object folder, queries IManager
	 * per child × per share type, normalises rows and dedupes.
	 *
	 * @return void
	 */
	public function testListSurfacesSharesFromManager(): void {
		$node = $this->buildNode(42, 'case-letter.pdf');

		$userShare = $this->buildShare(
			id: 's-user',
			type: IShare::TYPE_USER,
			with: 'alice',
			displayName: 'Alice',
			perms: 19,
			owner: 'bob',
			node: $node
		);
		$linkShare = $this->buildShare(
			id: 's-link',
			type: IShare::TYPE_LINK,
			with: '',
			displayName: '',
			perms: 1,
			owner: 'bob',
			node: $node,
			hasPassword: true
		);

		$shareManager = $this->createMock(IManager::class);
		$shareManager->method('getSharesBy')->willReturnCallback(
			static function ($userId, int $type, $path) use ($userShare, $linkShare) {
				if ($type === IShare::TYPE_USER) {
					return [$userShare];
				}

				if ($type === IShare::TYPE_LINK) {
					return [$linkShare];
				}

				return [];
			}
		);

		$folder = $this->buildFolder([$node]);
		$folderHandler = $this->buildFolderHandler($folder);
		$userSession = $this->buildUserSession('bob');
		$entity = new \stdClass();
		$objectMapper = $this->buildObjectMapper($entity);

		$container = $this->buildContainer([
			'OCP\\Share\\IManager' => $shareManager,
			'OCA\\OpenRegister\\Service\\FileService' => $folderHandler,
			'OCP\\IUserSession' => $userSession,
			'OCA\\OpenRegister\\Db\\MagicMapper' => $objectMapper,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$rows = $provider->list(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'));

		$this->assertCount(2, $rows, 'one user share + one link share expected');

		$byId = [];
		foreach ($rows as $row) {
			$byId[$row['id']] = $row;
		}

		$this->assertArrayHasKey('s-user', $byId);
		$this->assertSame(IShare::TYPE_USER, $byId['s-user']['shareType']);
		$this->assertSame('alice', $byId['s-user']['shareWith']);
		$this->assertSame('Alice', $byId['s-user']['shareWithDisplayname']);
		$this->assertSame(19, $byId['s-user']['permissions']);
		$this->assertTrue($byId['s-user']['canRevoke'], 'owner=bob, viewer=bob → can revoke');
		$this->assertFalse($byId['s-user']['passwordProtected']);

		$this->assertArrayHasKey('s-link', $byId);
		$this->assertSame(IShare::TYPE_LINK, $byId['s-link']['shareType']);
		$this->assertTrue($byId['s-link']['passwordProtected']);
		$this->assertStringContainsString('fileid=42', $byId['s-link']['url']);
	}//end testListSurfacesSharesFromManager()

	/**
	 * Scenario "Per-user visibility honored": a share only alice made is listed for alice and not for carol, and the provider asks no extra permission.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#scenario-per-user-visibility-honored
	 */
	public function testAShareVisibleOnlyToOneUserIsNotListedForAnother(): void {
		$node  = $this->buildNode(42, 'case-letter.pdf');
		$share = $this->buildShare(
			id: 's-alice',
			type: IShare::TYPE_USER,
			with: 'dewi',
			displayName: 'Dewi',
			perms: 1,
			owner: 'alice',
			node: $node
		);

		$shareManager = $this->createMock(IManager::class);
		$shareManager->method('getSharesBy')->willReturnCallback(
			static function ($userId, int $type, $path) use ($share): array {
				if ($userId === 'alice' && $type === IShare::TYPE_USER) {
					return [$share];
				}

				return [];
			}
		);

		$providerFor = function (string $viewer) use ($shareManager, $node): SharesProvider {
			$container = $this->buildContainer(
				[
					'OCP\\Share\\IManager'                    => $shareManager,
					'OCA\\OpenRegister\\Service\\FileService' => $this->buildFolderHandler($this->buildFolder([$node])),
					'OCP\\IUserSession'                        => $this->buildUserSession($viewer),
					'OCA\\OpenRegister\\Db\\MagicMapper'     => $this->buildObjectMapper(new \stdClass()),
				]
			);

			return new SharesProvider(l10n: $this->buildL10n(), container: $container);
		};

		$ref = new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid');

		$this->assertSame(expected: [], actual: $providerFor('carol')->list(ref: $ref));
		$this->assertSame(expected: ['s-alice'], actual: array_column($providerFor('alice')->list(ref: $ref), 'id'));
		$this->assertNull(actual: $providerFor('carol')->requiresPermission());
	}//end testAShareVisibleOnlyToOneUserIsNotListedForAnother()

	/**
	 * List returns shares pulled from IManager: an object with two linked
	 * files, each carrying a user share, asks IManager for the shares of EACH
	 * file, and the rows are the union across the files, deduplicated by share
	 * id (s-both reaches both files and is listed once).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-shares/spec.md#scenario-list-returns-shares-pulled-from-imanager
	 */
	public function testListUnionsTheSharesOfEveryLinkedFileOncePerShareId(): void {
		$letter = $this->buildNode(42, 'case-letter.pdf');
		$decision = $this->buildNode(43, 'decision.pdf');

		$onLetter = $this->buildShare(id: 's-letter', type: IShare::TYPE_USER, with: 'alice', displayName: 'Alice', perms: 19, owner: 'bob', node: $letter);
		$onDecision = $this->buildShare(id: 's-decision', type: IShare::TYPE_USER, with: 'carol', displayName: 'Carol', perms: 1, owner: 'bob', node: $decision);
		$onBoth = $this->buildShare(id: 's-both', type: IShare::TYPE_USER, with: 'dave', displayName: 'Dave', perms: 1, owner: 'bob', node: $letter);

		$askedFor = [];
		$shareManager = $this->createMock(IManager::class);
		$shareManager->method('getSharesBy')->willReturnCallback(
			static function ($userId, int $type, $path) use (&$askedFor, $letter, $onLetter, $onDecision, $onBoth): array {
				if ($type !== IShare::TYPE_USER) {
					return [];
				}

				$askedFor[] = $path->getId();
				if ($path === $letter) {
					return [$onLetter, $onBoth];
				}

				return [$onDecision, $onBoth];
			}
		);

		$container = $this->buildContainer([
			'OCP\\Share\\IManager' => $shareManager,
			'OCA\\OpenRegister\\Service\\FileService' => $this->buildFolderHandler($this->buildFolder([$letter, $decision])),
			'OCP\\IUserSession' => $this->buildUserSession('bob'),
			'OCA\\OpenRegister\\Db\\MagicMapper' => $this->buildObjectMapper(new \stdClass()),
		]);
		$provider = new SharesProvider(l10n: $this->buildL10n(), container: $container);

		$rows = $provider->list(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'));

		$this->assertEqualsCanonicalizing([42, 43], array_values(array_unique($askedFor)));
		$ids = array_column($rows, 'id');
		sort($ids);
		$this->assertSame(['s-both', 's-decision', 's-letter'], $ids);
	}//end testListUnionsTheSharesOfEveryLinkedFileOncePerShareId()

	/**
	 * `list()` returns `[]` cleanly when the object's folder can't be
	 * resolved (handler returns null).
	 *
	 * @return void
	 */
	public function testListReturnsEmptyWhenFolderMissing(): void {
		$shareManager = $this->createMock(IManager::class);
		// IManager MUST NOT be queried when the folder is unresolved.
		$shareManager->expects($this->never())->method('getSharesBy');

		$folderHandler = $this->buildFolderHandler(null);
		$userSession = $this->buildUserSession('alice');

		$container = $this->buildContainer([
			'OCP\\Share\\IManager' => $shareManager,
			'OCA\\OpenRegister\\Service\\FileService' => $folderHandler,
			'OCP\\IUserSession' => $userSession,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$this->assertSame([], $provider->list(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid')));
	}//end testListReturnsEmptyWhenFolderMissing()

	/**
	 * `list()` returns `[]` when the share subsystem is unreachable
	 * (container can't resolve IManager).
	 *
	 * @return void
	 */
	public function testListReturnsEmptyWhenShareManagerUnreachable(): void {
		// Container throws NotFoundExceptionInterface for every lookup.
		$container = $this->buildContainer([]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$this->assertSame([], $provider->list(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid')));
	}//end testListReturnsEmptyWhenShareManagerUnreachable()

	/**
	 * `health()` reports `'ok'` when the share manager resolves.
	 *
	 * @return void
	 */
	public function testHealthReportsOkWhenShareManagerAvailable(): void {
		$container = $this->buildContainer([
			'OCP\\Share\\IManager' => $this->createMock(IManager::class),
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$health = $provider->health();
		$this->assertSame('ok', $health['status']);
		$this->assertSame('configured', $health['authStatus']);
		$this->assertNull($health['message']);
	}//end testHealthReportsOkWhenShareManagerAvailable()

	/**
	 * `health()` reports `'degraded'` when the share manager can't be
	 * resolved — and never throws.
	 *
	 * @return void
	 */
	public function testHealthReportsDegradedWhenShareManagerUnreachable(): void {
		$container = $this->buildContainer([]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$health = $provider->health();
		$this->assertSame('degraded', $health['status']);
		$this->assertSame('configured', $health['authStatus']);
		$this->assertSame('NC share manager is unreachable', $health['message']);
	}//end testHealthReportsDegradedWhenShareManagerUnreachable()

	/**
	 * `delete()` delegates to `IManager::deleteShare()` happy path.
	 *
	 * @return void
	 */
	public function testDeleteGoesThroughTheObjectScopedRevoke(): void {
		$service = new class {

			public ?array $revoked = null;

			public function revokeShare(string $objectUuid, string $shareId): void {
				$this->revoked = [$objectUuid, $shareId];
			}//end revokeShare()
		};

		$shareManager = $this->createMock(IManager::class);
		$shareManager->expects($this->never())->method('deleteShare');

		$container = $this->buildContainer([
			'OCA\\OpenRegister\\Service\\ShareLinkService' => $service,
			'OCP\\Share\\IManager' => $shareManager,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$provider->delete(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'), 's-1');
		$this->assertSame(['obj-uuid', 's-1'], $service->revoked);
	}//end testDeleteGoesThroughTheObjectScopedRevoke()

	/**
	 * `delete()` falls back to the abstract base's
	 * `NotImplementedException` when the share manager can't be
	 * resolved — the controller layer maps that to the right HTTP code.
	 *
	 * @return void
	 */
	public function testDeleteThrowsNotImplementedWhenShareManagerUnreachable(): void {
		$container = $this->buildContainer([]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$this->expectException(NotImplementedException::class);
		$provider->delete(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'), 's-1');
	}//end testDeleteThrowsNotImplementedWhenShareManagerUnreachable()

	/**
	 * Regression: resolveObjectFolder() must look up the ObjectEntity
	 * via ObjectEntityMapper::find() first and pass the entity (not
	 * the raw uuid) to FolderManagementHandler::getObjectFolder().
	 *
	 * Before the fix, the provider passed the uuid string directly,
	 * which routed to the handler's string-input branch and threw
	 * "Failed to create file because no objectEntity or registerId
	 * given". The Throwable was swallowed in resolveObjectFolder and
	 * list() returned [] regardless of real shares.
	 *
	 * @return void
	 */
	public function testListPassesObjectEntityToFolderHandler(): void {
		$node = $this->buildNode(42, 'doc.pdf');

		$share = $this->buildShare(
			id: 's-real',
			type: IShare::TYPE_USER,
			with: 'alice',
			displayName: 'Alice',
			perms: 17,
			owner: 'bob',
			node: $node
		);

		$shareManager = $this->createMock(IManager::class);
		$shareManager->method('getSharesBy')->willReturnCallback(
			static function ($userId, int $type, $path) use ($share) {
				if ($type === IShare::TYPE_USER) {
					return [$share];
				}

				return [];
			}
		);

		$folder = $this->buildFolder([$node]);
		$folderHandler = $this->buildFolderHandler($folder);
		$entity = new \stdClass();
		$objectMapper = $this->buildObjectMapper($entity);
		$userSession = $this->buildUserSession('bob');

		$container = $this->buildContainer([
			'OCP\\Share\\IManager' => $shareManager,
			'OCA\\OpenRegister\\Service\\FileService' => $folderHandler,
			'OCP\\IUserSession' => $userSession,
			'OCA\\OpenRegister\\Db\\MagicMapper' => $objectMapper,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$rows = $provider->list(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'));

		$this->assertCount(1, $rows, 'real share row expected when entity resolves');
		$this->assertSame('s-real', $rows[0]['id']);

		// The handler must have been invoked with the entity instance,
		// not the raw uuid string — that's the load-bearing assertion
		// for this fix.
		$this->assertSame($entity, $folderHandler->lastArg);
	}//end testListPassesObjectEntityToFolderHandler()

	/**
	 * `create()` with `type: 'public-token'` mints a case token via the
	 * lazily-resolved CaseTokenService and returns its result.
	 *
	 * @return void
	 */
	public function testCreateMintsPublicCaseToken(): void {
		$tokenService = new class {

			/**
			 * @var array<string,mixed>
			 */
			public array $lastArgs = [];

			public function mintFor(CaseTokenTarget $target, ?int $ttlSeconds = null): array {
				$this->lastArgs = [
					'objectUuid' => $target->objectUuid,
					'registerId' => $target->registerId,
					'schemaId' => $target->schemaId,
					'label' => $target->label,
					'ttlSeconds' => $ttlSeconds,
				];
				return ['token' => 'MINTED', 'url' => 'https://nc/x/MINTED'];
			}//end mintFor()
		};

		$container = $this->buildContainer([
			'OCA\\OpenRegister\\Service\\CaseTokenService' => $tokenService,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$result = $provider->create(new ObjectRef(register: '3', schema: '9', id: 'obj-uuid'), [
			'type' => 'public-token',
			'label' => 'Track your case',
			'ttlSeconds' => 7200,
		]);

		$this->assertSame('MINTED', $result['token']);
		$this->assertSame('obj-uuid', $tokenService->lastArgs['objectUuid']);
		$this->assertSame(3, $tokenService->lastArgs['registerId'], 'numeric register coerced to int');
		$this->assertSame(9, $tokenService->lastArgs['schemaId']);
		$this->assertSame('Track your case', $tokenService->lastArgs['label']);
		$this->assertSame(7200, $tokenService->lastArgs['ttlSeconds']);
	}//end testCreateMintsPublicCaseToken()

	/**
	 * `create()` falls back to NotImplementedException (501 contract)
	 * when the CaseTokenService can't be resolved — preserving backward
	 * compatibility on builds without the token service.
	 *
	 * @return void
	 */
	public function testCreateFallsBackToNotImplementedWhenServiceMissing(): void {
		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $this->buildContainer([]),
		);

		$this->expectException(NotImplementedException::class);
		$provider->create(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'), ['type' => 'public-token']);
	}//end testCreateFallsBackToNotImplementedWhenServiceMissing()

	/**
	 * `delete()` with a `token:` prefix revokes a case token via the
	 * CaseTokenService rather than deleting an NC file share.
	 *
	 * @return void
	 */
	public function testDeleteRevokesCaseToken(): void {
		$tokenService = new class {

			public ?array $revoked = null;

			public function revoke(string $objectUuid, string $tokenOrId): bool {
				$this->revoked = [$objectUuid, $tokenOrId];
				return true;
			}//end revoke()
		};

		// The NC share manager MUST NOT be touched for a token: revoke.
		$shareManager = $this->createMock(IManager::class);
		$shareManager->expects($this->never())->method('deleteShare');

		$container = $this->buildContainer([
			'OCA\\OpenRegister\\Service\\CaseTokenService' => $tokenService,
			'OCP\\Share\\IManager' => $shareManager,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$provider->delete(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid'), 'token:abc123');
		$this->assertSame(['obj-uuid', 'abc123'], $tokenService->revoked);
	}//end testDeleteRevokesCaseToken()

	/**
	 * When the ObjectEntityMapper can't resolve the uuid (entity
	 * deleted etc.), the provider must still fall back to the uuid
	 * string — preserving the pre-fix degraded path so behaviour is
	 * forwards-compatible with the existing graceful-degrade contract.
	 *
	 * @return void
	 */
	public function testListFallsBackToUuidWhenEntityMissing(): void {
		$folderHandler = $this->buildFolderHandler(null);
		// mapper returns null → entity not resolved
		$objectMapper = $this->buildObjectMapper(null);
		$userSession = $this->buildUserSession('bob');

		$container = $this->buildContainer([
			'OCP\\Share\\IManager' => $this->createMock(IManager::class),
			'OCA\\OpenRegister\\Service\\FileService' => $folderHandler,
			'OCP\\IUserSession' => $userSession,
			'OCA\\OpenRegister\\Db\\MagicMapper' => $objectMapper,
		]);

		$provider = new SharesProvider(
			l10n: $this->buildL10n(),
			container: $container,
		);

		$this->assertSame([], $provider->list(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-uuid')));
		$this->assertSame('obj-uuid', $folderHandler->lastArg, 'falls back to uuid string when entity null');
	}//end testListFallsBackToUuidWhenEntityMissing()

}//end class
