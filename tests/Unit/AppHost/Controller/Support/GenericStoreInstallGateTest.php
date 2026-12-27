<?php

/**
 * Unit tests for GenericStoreInstallGate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Controller\Support\GenericStoreControllerServices;
use OCA\OpenRegister\AppHost\Controller\Support\GenericStoreInstall;
use OCA\OpenRegister\AppHost\Controller\Support\GenericStoreInstallGate;
use OCA\OpenRegister\AppHost\Controller\Support\GenericStorePlatform;
use OCA\OpenRegister\AppHost\Controller\Support\GenericStoreSources;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use OCA\OpenRegister\AppHost\Store\FederatedStoreCatalog;
use OCA\OpenRegister\AppHost\Store\GenericStoreInstaller;
use OCA\OpenRegister\AppHost\Store\Source\GitHubStoreSource;
use OCA\OpenRegister\AppHost\Store\StoreActionAuthorizer;
use OCA\OpenRegister\AppHost\Store\StoreActionCheck;
use OCA\OpenRegister\AppHost\Store\StoreInstallLedger;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use OCA\OpenRegister\AppHost\Store\StoreManifestContent;
use OCA\OpenRegister\AppHost\Store\StoreManifestPermissions;
use OCA\OpenRegister\AppHost\Store\StoreManifestTarget;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The install gate decides store, posture and target, in that order.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(GenericStoreInstallGate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class GenericStoreInstallGateTest extends TestCase {

	/**
	 * The leaf app's action matrix.
	 *
	 * @var StoreActionAuthorizer&MockObject
	 */
	private $actionAuthorizer;

	/**
	 * The admin check.
	 *
	 * @var IGroupManager&MockObject
	 */
	private $groupManager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->actionAuthorizer = $this->getMockBuilder(StoreActionAuthorizer::class)
			->disableOriginalConstructor()->onlyMethods(['permits', 'canPublish'])->getMock();
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The gate for one app, over mocked services.
	 *
	 * @param string $appId The calling app id.
	 *
	 * @return GenericStoreInstallGate
	 */
	private function gate(string $appId='demo'): GenericStoreInstallGate {
		$mock = fn (string $class, array $methods): MockObject => $this->getMockBuilder($class)
			->disableOriginalConstructor()->onlyMethods($methods)->getMock();

		return new GenericStoreInstallGate(
			appId: $appId,
			services: new GenericStoreControllerServices(
				sources: new GenericStoreSources(
					manifestLoader: $mock(ManifestLoader::class, ['loadStore']),
					storeService: $mock(GenericStoreService::class, ['search']),
					gitHubSource: $mock(GitHubStoreSource::class, ['search']),
					catalog: $mock(FederatedStoreCatalog::class, ['search'])
				),
				install: new GenericStoreInstall(
					installer: $mock(GenericStoreInstaller::class, ['install']),
					actionAuthorizer: $this->actionAuthorizer,
					ledger: $mock(StoreInstallLedger::class, ['record'])
				),
				platform: new GenericStorePlatform(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->groupManager,
					logger: $this->logger
				)
			)
		);
	}//end gate()

	/**
	 * A signed-in user.
	 *
	 * @param bool $isAdmin Whether the group manager calls them an administrator.
	 *
	 * @return IUser
	 */
	private function user(bool $isAdmin=false): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->groupManager->method('isAdmin')->with('alice')->willReturn($isAdmin);
		return $user;
	}//end user()

	/**
	 * A store block with the given extra keys.
	 *
	 * @param array<string, mixed> $extra Extra store keys.
	 *
	 * @return StoreManifest
	 */
	private function store(array $extra=[]): StoreManifest {
		return StoreManifest::fromManifest(
			appId: 'demo',
			manifest: ['store' => array_merge(['schema' => 'template', 'installable' => ['caseType']], $extra)]
		);
	}//end store()

	/**
	 * Assert a refusal with its status and message.
	 *
	 * @param int               $status   The expected status.
	 * @param string            $message  The expected message.
	 * @param JSONResponse|null $response The gate's answer.
	 *
	 * @return void
	 */
	private function assertRefused(int $status, string $message, ?JSONResponse $response): void {
		$this->assertNotNull($response);
		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => $message], $response->getData());
	}//end assertRefused()

	/**
	 * An app without a store is a 404, whoever asks.
	 *
	 * @return void
	 */
	public function testAnAppWithoutAStoreIsNotFound(): void {
		$store = StoreManifest::fromManifest(appId: 'demo', manifest: []);

		$this->assertRefused(Http::STATUS_NOT_FOUND, 'This app declares no store.', $this->gate()->refusal(store: $store, user: $this->user(isAdmin: true), target: ''));
	}//end testAnAppWithoutAStoreIsNotFound()

	/**
	 * The default posture admits an administrator.
	 *
	 * @return void
	 */
	public function testAnAdministratorPassesTheDefaultPosture(): void {
		$this->assertNull($this->gate()->refusal(store: $this->store(), user: $this->user(isAdmin: true), target: ''));
	}//end testAnAdministratorPassesTheDefaultPosture()

	/**
	 * The default posture refuses a signed-in non-administrator and anonymous.
	 *
	 * @return void
	 */
	public function testTheDefaultPostureRefusesOthers(): void {
		$message = 'Installing a store item requires an administrator.';
		$this->assertRefused(Http::STATUS_FORBIDDEN, $message, $this->gate()->refusal(store: $this->store(), user: $this->user(), target: ''));
		$this->assertRefused(Http::STATUS_FORBIDDEN, $message, $this->gate()->refusal(store: $this->store(), user: null, target: ''));
	}//end testTheDefaultPostureRefusesOthers()

	/**
	 * An authenticated posture admits any signed-in user, never anonymous.
	 *
	 * @return void
	 */
	public function testAnAuthenticatedPostureAdmitsSignedInUsers(): void {
		$store = $this->store(extra: ['installAuth' => 'authenticated']);

		$this->assertNull($this->gate()->refusal(store: $store, user: $this->user(), target: ''));
		$this->assertRefused(
			Http::STATUS_FORBIDDEN,
			'Installing a store item requires an administrator.',
			$this->gate()->refusal(store: $store, user: null, target: '')
		);
	}//end testAnAuthenticatedPostureAdmitsSignedInUsers()

	/**
	 * An action posture asks the leaf app's matrix, with the app, action and user.
	 *
	 * @return void
	 */
	public function testAnActionPostureAsksTheLeafMatrix(): void {
		$store   = $this->store(extra: ['installAuth' => 'action:catalog.instantiate']);
		$user    = $this->user(isAdmin: true);
		$checks  = [];
		$answers = [true, false];
		$this->actionAuthorizer->expects($this->exactly(2))
			->method('permits')
			->willReturnCallback(
				static function (StoreActionCheck $check) use (&$checks, &$answers): bool {
					$checks[] = $check;
					return array_shift($answers);
				}
			);

		$this->assertNull($this->gate(appId: 'larpinq')->refusal(store: $store, user: $user, target: ''));
		$this->assertRefused(
			Http::STATUS_FORBIDDEN,
			'Installing a store item requires an administrator.',
			$this->gate(appId: 'larpinq')->refusal(store: $store, user: $user, target: '')
		);
		$this->assertSame('larpinq', $checks[0]->appId);
		$this->assertSame('catalog.instantiate', $checks[0]->action);
		$this->assertSame($user, $checks[0]->user);
	}//end testAnActionPostureAsksTheLeafMatrix()

	/**
	 * An action posture refuses anonymous without asking the matrix.
	 *
	 * @return void
	 */
	public function testAnActionPostureRefusesAnonymousWithoutAsking(): void {
		$this->actionAuthorizer->expects($this->never())->method('permits');

		$this->assertRefused(
			Http::STATUS_FORBIDDEN,
			'Installing a store item requires an administrator.',
			$this->gate()->refusal(store: $this->store(extra: ['installAuth' => 'action:catalog.instantiate']), user: null, target: '')
		);
	}//end testAnActionPostureRefusesAnonymousWithoutAsking()

	/**
	 * A posture the engine cannot enforce is refused and logged, never downgraded.
	 *
	 * @return void
	 */
	public function testAnUnenforceablePostureIsRefusedAndLogged(): void {
		// Built directly: fromManifest() never yields a posture outside the vocabulary.
		$owner = new StoreManifest(
			appId: 'demo',
			enabled: true,
			content: new StoreManifestContent(target: new StoreManifestTarget(schema: 's')),
			permissions: new StoreManifestPermissions(installAuth: 'owner')
		);
		$this->logger->expects($this->once())
			->method('error')
			->with($this->stringContains('demo declares an installAuth this engine cannot enforce: owner'));

		$this->assertRefused(
			Http::STATUS_FORBIDDEN,
			'This store declares an install posture this server cannot enforce.',
			$this->gate()->refusal(store: $owner, user: $this->user(isAdmin: true), target: '')
		);
	}//end testAnUnenforceablePostureIsRefusedAndLogged()

	/**
	 * A target is refused when the store declares none, or when it is malformed.
	 *
	 * @return void
	 */
	public function testATargetMustBeDeclaredAndWellFormed(): void {
		$admin = $this->user(isAdmin: true);
		$world = $this->store(extra: ['installTarget' => ['property' => 'setting', 'schemas' => ['larping_skill']]]);

		$this->assertRefused(
			Http::STATUS_BAD_REQUEST,
			'This store does not install into a target.',
			$this->gate()->refusal(store: $this->store(), user: $admin, target: 'world-1')
		);
		$this->assertRefused(Http::STATUS_BAD_REQUEST, 'Malformed install target.', $this->gate()->refusal(store: $world, user: $admin, target: '../other'));
		$this->assertNull($this->gate()->refusal(store: $world, user: $admin, target: 'world-1'));
	}//end testATargetMustBeDeclaredAndWellFormed()

	/**
	 * The posture is decided before the target, so a refused caller learns nothing about targets.
	 *
	 * @return void
	 */
	public function testThePostureIsDecidedBeforeTheTarget(): void {
		$this->assertRefused(
			Http::STATUS_FORBIDDEN,
			'Installing a store item requires an administrator.',
			$this->gate()->refusal(store: $this->store(), user: $this->user(), target: '../other')
		);
	}//end testThePostureIsDecidedBeforeTheTarget()
}//end class
