<?php

/**
 * MachineCredentialsController: an administrator provisions, lists and revokes machine credentials.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\MachineCredentialsController;
use OCA\OpenRegister\Controller\Support\MachineCredentialGrantServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialPlatformServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialsServices;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Authorization\AppPasswordIssuerInterface;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Authorization\ServiceAccountRequest;
use OCA\OpenRegister\Service\Rbac\AuditEntryRecorder;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(MachineCredentialsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MachineCredentialAudit::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MachineCredentialTokens::class)]
#[UsesClass(MachineCredentialsServices::class)]
#[UsesClass(MachineCredentialGrantServices::class)]
#[UsesClass(MachineCredentialPlatformServices::class)]
#[UsesClass(MachineCredentialService::class)]
#[UsesClass(ServiceAccountRequest::class)]
#[UsesClass(PersonalTokenGrantStore::class)]
#[UsesClass(TokenGrant::class)]
#[UsesClass(TokenGrantIssue::class)]
#[UsesClass(TokenGrantValidator::class)]
#[UsesClass(AuditEntryRecorder::class)]
#[UsesClass(AuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditChange::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\PersonalTokenRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantWrite::class)]
class MachineCredentialsControllerTest extends TestCase {

	/** @var array<string, string> User config, keyed "uid/key". */
	private array $userValues = [];

	/** @var array<string, string> App config, keyed by key. */
	private array $appValues = [];

	/** @var array<string, IUser> Users that exist. */
	private array $users = [];

	/** @var list<AuditEntry> Audit rows written. */
	private array $audit = [];

	/** @var array<string, string> Live app passwords: token => uid. */
	private array $live = [];

	/** @var list<string> Uids the marker lookup lists although their marker is gone (removed between the two reads). */
	private array $staleListed = [];

	/** @var bool Whether the audit trail refuses every write. */
	private bool $trailFails = false;

	/** @var LoggerInterface|null The logger the services get; a fresh mock when null. */
	private ?LoggerInterface $logger = null;

	private function controller(string $uid, bool $admin, array $params = []): MachineCredentialsController {
		$caller = $this->createMock(IUser::class);
		$caller->method('getUID')->willReturn($uid);
		$caller->method('getDisplayName')->willReturn(ucfirst($uid));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($caller);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $u, string $app, string $key, $default = ''): string => ($this->userValues["$u/$key"] ?? $default)
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $u, string $app, string $key, $value): void {
				$this->userValues["$u/$key"] = (string) $value;
			}
		);
		$config->method('deleteUserValue')->willReturnCallback(
			function (string $u, string $app, string $key): void {
				unset($this->userValues["$u/$key"]);
			}
		);
		$config->method('getAppValue')->willReturnCallback(
			fn (string $app, string $key, $default = ''): string => ($this->appValues[$key] ?? $default)
		);
		$config->method('setAppValue')->willReturnCallback(
			function (string $app, string $key, $value): void {
				$this->appValues[$key] = (string) $value;
			}
		);
		$config->method('getUsersForUserValue')->willReturnCallback(
			function (string $app, string $key, string $value): array {
				$uids = [];
				foreach ($this->userValues as $k => $v) {
					[$u, $name] = explode('/', $k, 2);
					if ($name === $key && $v === $value) {
						$uids[] = $u;
					}
				}

				return array_merge($uids, $this->staleListed);
			}
		);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturnCallback(fn (string $u): bool => isset($this->users[$u]));
		$userManager->method('get')->willReturnCallback(fn (string $u): ?IUser => ($this->users[$u] ?? null));
		$userManager->method('createUser')->willReturnCallback(
			function (string $u): IUser {
				$user    = $this->createMock(IUser::class);
				$enabled = true;
				$user->method('getUID')->willReturn($u);
				$user->method('getDisplayName')->willReturnCallback(fn (): string => ($this->userValues["$u/__display"] ?? $u));
				$user->method('setDisplayName')->willReturnCallback(
					function (string $name) use ($u): bool {
						$this->userValues["$u/__display"] = $name;
						return true;
					}
				);
				$user->method('isEnabled')->willReturnCallback(static function () use (&$enabled): bool {
					return $enabled;
				});
				$user->method('setEnabled')->willReturnCallback(static function (bool $state) use (&$enabled): void {
					$enabled = $state;
				});
				$this->users[$u] = $user;

				return $user;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);
		$groups->method('groupExists')->willReturnCallback(static fn (string $g): bool => $g === 'team-dip');

		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('not-a-password-anyone-learns');

		$passwords = $this->createMock(AppPasswordIssuerInterface::class);
		$passwords->method('issue')->willReturnCallback(
			function (string $u): array {
				$token              = 'tok-'.count($this->live).'-'.$u;
				$this->live[$token] = $u;

				return ['token' => $token, 'tokenId' => (string) (100 + count($this->live))];
			}
		);
		$passwords->method('lastUsed')->willReturn(1764900000);
		$passwords->method('revokeAll')->willReturnCallback(
			function (string $u): void {
				$this->live = array_filter($this->live, static fn (string $owner): bool => $owner !== $u);
			}
		);

		$trail = $this->createMock(AuditEntryWriterInterface::class);
		$trail->method('writeAuditEntries')->willReturnCallback(
			function (array $entries): void {
				if ($this->trailFails === true) {
					throw new \RuntimeException('trail down');
				}

				array_push($this->audit, ...$entries);
			}
		);

		$catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$catalogue->method('verbs')->willReturn(['read', 'create', 'update', 'delete', 'share', 'manage']);

		$services = new MachineCredentialsServices(
			new MachineCredentialService($userManager, $groups, $config, $random),
			$passwords,
			new MachineCredentialGrantServices(new PersonalTokenGrantStore($config), new TokenGrantValidator($catalogue), $catalogue),
			new MachineCredentialPlatformServices(
				$groups,
				$userManager,
				$trail,
				($this->logger ?? $this->createMock(LoggerInterface::class))
			)
		);

		return new MachineCredentialsController($request, $session, $services);
	}//end controller()

	private static function supplier(): array {
		return [
			'name'         => 'leverancier-scan',
			'ownerGroup'   => 'team-dip',
			'contactName'  => 'Servicedesk Leverancier',
			'contactEmail' => 'servicedesk@leverancier.nl',
			'purpose'      => 'Scanned documents into the document register',
			'grant'        => [
				'verbs'     => ['read', 'create'],
				'schemas'   => ['document'],
				'expiresAt' => (new \DateTimeImmutable('+30 days'))->format(DATE_ATOM),
			],
		];
	}//end supplier()

	public function testANonAdministratorGets403(): void {
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller('bob', false, self::supplier())->create()->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller('bob', false)->index()->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller('bob', false)->destroy('svc-leverancier-scan')->getStatus());
		$this->assertSame([], $this->users);

		foreach (['index', 'create', 'destroy'] as $method) {
			$attributes = (new ReflectionMethod(MachineCredentialsController::class, $method))->getAttributes(NoAdminRequired::class);
			$this->assertSame([], $attributes, "$method must stay administrator only");
		}
	}//end testANonAdministratorGets403()

	public function testTheTokenIsReturnedOnce(): void {
		$created = $this->controller('admin', true, self::supplier())->create();

		$this->assertSame(Http::STATUS_CREATED, $created->getStatus());
		$token = $created->getData()['token'];
		$this->assertSame('svc-leverancier-scan', $created->getData()['account']['uid']);
		$this->assertArrayHasKey($token, $this->live);

		$listed = json_encode($this->controller('admin', true)->index()->getData());
		$this->assertStringNotContainsString($token, (string) $listed);
		$this->assertSame(MachineCredentialsController::ACTION_ISSUED, $this->audit[0]->change->action);
		$this->assertStringNotContainsString($token, (string) json_encode($this->audit[0]->change->changed));
	}//end testTheTokenIsReturnedOnce()

	public function testTheListShowsOwnerContactAndExpiry(): void {
		$params = self::supplier();
		$this->controller('admin', true, $params)->create();

		$results = $this->controller('admin', true)->index()->getData()['results'];

		$this->assertCount(1, $results);
		$this->assertSame('team-dip', $results[0]['ownerGroup']);
		$this->assertSame('servicedesk@leverancier.nl', $results[0]['contactEmail']);
		$this->assertSame('Servicedesk Leverancier', $results[0]['contactName']);
		$this->assertSame('admin', $results[0]['createdBy']);
		$this->assertTrue($results[0]['enabled']);
		$this->assertCount(1, $results[0]['tokens']);
		$this->assertSame($params['grant']['expiresAt'], $results[0]['tokens'][0]['expiresAt']);
		$this->assertSame(['read', 'create'], $results[0]['tokens'][0]['grant']['verbs']);
		$this->assertSame(1764900000, $results[0]['tokens'][0]['lastUsed']);
	}//end testTheListShowsOwnerContactAndExpiry()

	public function testRevokeTakesEffectImmediately(): void {
		$token = $this->controller('admin', true, self::supplier())->create()->getData()['token'];

		$revoked = $this->controller('admin', true)->destroy('svc-leverancier-scan');

		$this->assertSame(Http::STATUS_OK, $revoked->getStatus());
		$this->assertArrayNotHasKey($token, $this->live);
		$this->assertFalse($this->users['svc-leverancier-scan']->isEnabled());
		$this->assertSame('[]', $this->appValues[PersonalTokenGrantStore::INDEX_KEY]);
		$this->assertSame(MachineCredentialsController::ACTION_REVOKED, end($this->audit)->change->action);
	}//end testRevokeTakesEffectImmediately()

	public function testAGrantWithoutAnEndDateCreatesNothing(): void {
		$params = self::supplier();
		unset($params['grant']['expiresAt']);

		$response = $this->controller('admin', true, $params)->create();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame([], $this->users);
		$this->assertSame([], $this->live);
	}//end testAGrantWithoutAnEndDateCreatesNothing()

	public function testAnAccountWithoutAnOwnerIsRefused(): void {
		$params               = self::supplier();
		$params['ownerGroup'] = 'nobody-owns-this';

		$response = $this->controller('admin', true, $params)->create();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertStringContainsString('owner group', $response->getData()['error']);
		$this->assertSame([], $this->live);
	}//end testAnAccountWithoutAnOwnerIsRefused()

	public function testACredentialWithoutAGrantCreatesNothing(): void {
		$params = self::supplier();
		$params['grant'] = 'read everything';

		$response = $this->controller('admin', true, $params)->create();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('A machine credential needs a grant', $response->getData()['error']);
		$this->assertSame([], $this->users);
		$this->assertSame([], $this->live);
	}//end testACredentialWithoutAGrantCreatesNothing()

	public function testANameThatIsNotTextIsNoNameAndIsRefused(): void {
		$params = self::supplier();
		$params['name'] = ['leverancier-scan'];

		$response = $this->controller('admin', true, $params)->create();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame([], $this->users);
		$this->assertSame([], $this->live);
	}//end testANameThatIsNotTextIsNoNameAndIsRefused()

	public function testRevokingAnOrdinaryUserIs404(): void {
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller('admin', true)->destroy('alice')->getStatus());
		$this->assertSame([], $this->audit);
	}//end testRevokingAnOrdinaryUserIs404()

	public function testAnAccountWhoseMarkerIsGoneBetweenTheTwoReadsIsLeftOut(): void {
		$this->controller('admin', true, self::supplier())->create();
		$this->staleListed = ['svc-removed-meanwhile'];

		$results = $this->controller('admin', true)->index()->getData()['results'];

		$this->assertCount(1, $results);
		$this->assertSame('svc-leverancier-scan', $results[0]['uid']);
	}//end testAnAccountWhoseMarkerIsGoneBetweenTheTwoReadsIsLeftOut()

	public function testATokenInTheIndexWithoutAStoredGrantIsLeftOut(): void {
		$this->controller('admin', true, self::supplier())->create();
		$index   = json_decode($this->appValues[PersonalTokenGrantStore::INDEX_KEY], true);
		$index[] = ['uid' => 'svc-leverancier-scan', 'tokenId' => '999'];
		$this->appValues[PersonalTokenGrantStore::INDEX_KEY] = json_encode($index);

		$results = $this->controller('admin', true)->index()->getData()['results'];

		$this->assertCount(1, $results[0]['tokens']);
		$this->assertNotSame('999', $results[0]['tokens'][0]['tokenId']);
	}//end testATokenInTheIndexWithoutAStoredGrantIsLeftOut()

	public function testATokenWhoseStoredGrantIsUnreadableIsListedWithoutAnExpiry(): void {
		$this->controller('admin', true, self::supplier())->create();
		$index   = json_decode($this->appValues[PersonalTokenGrantStore::INDEX_KEY], true);
		$tokenId = (string) $index[0]['tokenId'];
		$this->userValues['svc-leverancier-scan/'.PersonalTokenGrantStore::KEY_PREFIX.$tokenId] = '{not json';

		$tokens = $this->controller('admin', true)->index()->getData()['results'][0]['tokens'];

		$this->assertCount(1, $tokens);
		$this->assertSame([$tokenId, false, null], [$tokens[0]['tokenId'], $tokens[0]['grant'], $tokens[0]['expiresAt']]);
	}//end testATokenWhoseStoredGrantIsUnreadableIsListedWithoutAnExpiry()

	public function testAnAuditFailureThatEscapesTheRecorderIsLoggedAndTheChangeStands(): void {
		$messages = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
				if (count($messages) === 1) {
					throw new \LogicException('log sink down');
				}
			}
		);
		$this->logger     = $logger;
		$this->trailFails = true;

		$created = $this->controller('admin', true, self::supplier())->create();

		$this->assertSame(Http::STATUS_CREATED, $created->getStatus());
		$this->assertArrayHasKey($created->getData()['token'], $this->live);
		$this->assertSame('log sink down', $messages[1]);
		$this->assertSame([], $this->audit);
	}//end testAnAuditFailureThatEscapesTheRecorderIsLoggedAndTheChangeStands()
}//end class
