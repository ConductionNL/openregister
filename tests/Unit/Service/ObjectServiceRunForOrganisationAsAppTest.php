<?php

/**
 * Unit tests for ObjectService::runForOrganisationAsApp().
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\AppPrincipalContext;
use OCA\OpenRegister\Service\AnonymousEvaluationContext;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * runForOrganisationAsApp() refuses an invalid app or an unknown organisation,
 * then runs the callable as an anonymous caller acting for the organisation,
 * with the app named as the acting app.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\AppPrincipalContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices::class)]
class ObjectServiceRunForOrganisationAsAppTest extends TestCase {

	private ObjectService $service;

	private ?IUser $current = null;

	/**
	 * The organisations that exist, by uuid.
	 *
	 * @var string[]
	 */
	private array $known = ['org-a', 'org-b'];

	protected function setUp(): void {
		parent::setUp();

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->current);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->current = $user;
			}
		);

		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('findContextOrganisation')->willReturnCallback(
			fn (string $uuid): ?Organisation => in_array($uuid, $this->known, true) ? new Organisation() : null
		);

		$reflection = new ReflectionClass(ObjectService::class);
		$this->service = $reflection->newInstanceWithoutConstructor();
		foreach (['caller' => new ObjectCallerServices(userSession: $session, userManager: $this->createMock(IUserManager::class), groupManager: $this->createMock(IGroupManager::class)), 'organisationService' => $organisations] as $name => $value) {
			$property = $reflection->getProperty($name);
			$property->setAccessible(true);
			$property->setValue($this->service, $value);
		}
	}//end setUp()

	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	public function testTheCallableActsForTheOrganisationAsTheAppWithoutAUser(): void {
		$this->current = $this->user('admin');

		$seen = $this->service->runForOrganisationAsApp(
			'portaliq',
			'org-a',
			fn (): array => [
				AppPrincipalContext::principal(),
				(new OrganisationContext())->current(),
				(new AnonymousEvaluationContext())->isActive(),
				(new SystemOperationContext())->isActive(),
				$this->current,
			]
		);

		$this->assertSame(['app:portaliq', 'org-a', true, false, null], $seen);
		$this->assertNull(AppPrincipalContext::current());
		$this->assertFalse((new OrganisationContext())->isActive());
		$this->assertFalse((new AnonymousEvaluationContext())->isActive());
		$this->assertSame('admin', $this->current?->getUID(), 'the session user is back afterwards');
	}//end testTheCallableActsForTheOrganisationAsTheAppWithoutAUser()

	public function testTheSystemScopeYieldsInsideTheContext(): void {
		$inside = (new SystemOperationContext())->run(
			fn (): bool => $this->service->runForOrganisationAsApp('portaliq', 'org-a', static fn (): bool => (new SystemOperationContext())->isActive())
		);

		$this->assertFalse($inside);
	}//end testTheSystemScopeYieldsInsideTheContext()

	public function testAnInvalidAppIsRefusedBeforeTheOrganisationIsLookedUp(): void {
		$ran = false;
		try {
			$this->service->runForOrganisationAsApp(
				'app:portaliq',
				'org-a',
				static function () use (&$ran): void {
					$ran = true;
				}
			);
			$this->fail('Expected the app id to be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('"app:portaliq"', $e->getMessage());
		}

		$this->assertFalse($ran);
		$this->assertFalse((new OrganisationContext())->isActive());
	}//end testAnInvalidAppIsRefusedBeforeTheOrganisationIsLookedUp()

	public function testAnUnknownOrganisationIsRefusedBeforeTheCallableRuns(): void {
		$ran = false;
		try {
			$this->service->runForOrganisationAsApp(
				'portaliq',
				'org-x',
				static function () use (&$ran): void {
					$ran = true;
				}
			);
			$this->fail('Expected the organisation to be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('"org-x"', $e->getMessage());
		}

		$this->assertFalse($ran);
		$this->assertNull(AppPrincipalContext::current());
	}//end testAnUnknownOrganisationIsRefusedBeforeTheCallableRuns()

	public function testAThrowRestoresEveryScopeAndTheUser(): void {
		$this->current = $this->user('bob');

		try {
			$this->service->runForOrganisationAsApp(
				'portaliq',
				'org-a',
				static function (): void {
					throw new RuntimeException('write failed');
				}
			);
			$this->fail('Expected the exception to propagate.');
		} catch (RuntimeException $e) {
			$this->assertSame('write failed', $e->getMessage());
		}

		$this->assertNull(AppPrincipalContext::current());
		$this->assertFalse((new OrganisationContext())->isActive());
		$this->assertSame('bob', $this->current?->getUID());
	}//end testAThrowRestoresEveryScopeAndTheUser()

	public function testPlainRunForOrganisationNamesNoApp(): void {
		$this->assertNull($this->service->runForOrganisation('org-a', static fn (): ?string => AppPrincipalContext::current()));
	}//end testPlainRunForOrganisationNamesNoApp()
}//end class
