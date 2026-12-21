<?php

/**
 * Unit tests for ExportRightService — exporting is a right, not a consequence
 * of reading.
 *
 * The case that used to pass is the one that matters: a principal holding
 * `read` could take the whole schema off the instance as a file, because the
 * endpoint asked for nothing at all. It now asks for `export`, and the refusal
 * names the verb.
 *
 * The second case that matters is the upgrade. A schema that has never heard of
 * the verb must keep exporting for whoever could export yesterday, or the
 * control lands as an outage and gets turned off in a hurry.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use OCA\OpenRegister\Tests\Unit\Service\Object\PermissionAskArgs;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ExportRightServiceTest extends TestCase {
	/**
	 * The verbs the permission handler was asked about, in order.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	private function service(
		?string $uid,
		bool $isAdmin,
		?array $authorization,
		array $holds,
	): ExportRightService {
		$this->asked = [];

		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('resolveAuthorization')->willReturn($authorization);
		$permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			function (...$args) use ($holds): bool {
				// PHPUnit invokes the callback with the declared parameters in
				// order, so the verb is the second one whether the caller used
				// named arguments or not.
				$action = (string)($args[1] ?? '');
				$this->asked[] = $action;

				return (bool)($holds[$action] ?? false);
			}
		));

		return new ExportRightService($permissions, $session, $groups, new NullLogger());
	}//end service()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('zaken');

		return $schema;
	}//end schema()

	/**
	 * The exports area's scope is answered here: an administrator sees every
	 * run, anybody else only their own.
	 */
	public function testOnlyAnAdministratorSeesEveryExportRun(): void {
		$this->assertTrue($this->service(uid: 'admin', isAdmin: true, authorization: null, holds: [])->seesEveryExportRun(userId: 'admin'));
		$this->assertFalse($this->service(uid: 'alice', isAdmin: false, authorization: null, holds: [])->seesEveryExportRun(userId: 'alice'));
	}//end testOnlyAnAdministratorSeesEveryExportRun()

	/**
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-export-is-its-own-permission-verb-req-exp-001
	 */
	public function testAReaderWhoMayNotTakeTheDataIsRefused(): void {
		$refusal = $this->service(
			'behandelaar-1',
			false,
			['read' => ['behandelaars'], 'export' => ['recordmanagers']],
			['read' => true, 'export' => false]
		)->refusalFor($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
		self::assertSame(403, $refusal->getStatusCode());
		self::assertSame('export', $refusal->toResponseBody()['verb']);
		self::assertSame('export', $refusal->toResponseBody()['evaluated']);
		self::assertStringContainsString('separate grants', $refusal->getMessage());
	}//end testAReaderWhoMayNotTakeTheDataIsRefused()

	public function testTheDeclaredExportGrantIsWhatIsEvaluated(): void {
		$this->service(
			'behandelaar-1',
			false,
			['read' => ['behandelaars'], 'export' => ['recordmanagers']],
			['read' => true, 'export' => false]
		)->refusalFor($this->schema());

		// The read grant must not be consulted once export is declared. If it
		// were, an administrator could never take export away from a reader.
		self::assertSame(['export'], $this->asked);
	}//end testTheDeclaredExportGrantIsWhatIsEvaluated()

	public function testTheHolderOfTheExportGrantMay(): void {
		self::assertNull(
			$this->service(
				'recordmanager-1',
				false,
				['read' => ['behandelaars'], 'export' => ['recordmanagers']],
				['export' => true]
			)->refusalFor($this->schema())
		);
	}//end testTheHolderOfTheExportGrantMay()

	public function testAnUpgradedInstanceKeepsExportingThroughTheReadGrant(): void {
		// The schema has never heard of the verb. Whoever could export before
		// the upgrade still can, and the read grant is what is evaluated.
		self::assertNull(
			$this->service(
				'behandelaar-1',
				false,
				['read' => ['behandelaars']],
				['read' => true, 'export' => false]
			)->refusalFor($this->schema())
		);

		self::assertSame(['read'], $this->asked);
	}//end testAnUpgradedInstanceKeepsExportingThroughTheReadGrant()

	public function testTheFallbackNarrowsWithReadRatherThanOpeningUp(): void {
		$refusal = $this->service(
			'buitenstaander',
			false,
			['read' => ['behandelaars']],
			['read' => false]
		)->refusalFor($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('read', $refusal->toResponseBody()['evaluated']);
	}//end testTheFallbackNarrowsWithReadRatherThanOpeningUp()

	public function testAnUnresolvableSchemaRefuses(): void {
		$refusal = $this->service('behandelaar-1', false, ['export' => ['x']], ['export' => true])
			->refusalFor(null);

		self::assertNotNull($refusal);
		self::assertSame('schema-unresolvable', $refusal->getRule());
	}//end testAnUnresolvableSchemaRefuses()

	public function testAnAnonymousCallerRefusesWith401(): void {
		$refusal = $this->service(null, false, ['export' => ['x']], ['export' => true])
			->refusalFor($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('not-authenticated', $refusal->getRule());
		self::assertSame(401, $refusal->getStatusCode());
	}//end testAnAnonymousCallerRefusesWith401()

	public function testAnAdministratorStillBypassesSoNoInstanceLocksItselfOut(): void {
		self::assertNull(
			$this->service('admin', true, null, [])->refusalFor($this->schema())
		);
	}//end testAnAdministratorStillBypassesSoNoInstanceLocksItselfOut()

	public function testTheScheduledRunnerIsCheckedAgainstItsOwnerNotTheSession(): void {
		// The session is empty, as it is inside a background job. The owner is
		// handed in, and the verb still holds.
		$refusal = $this->service(
			null,
			false,
			['export' => ['recordmanagers']],
			['export' => false]
		)->refusalForUid($this->schema(), 'eigenaar-1');

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
		self::assertStringContainsString('eigenaar-1', $refusal->getMessage());
	}//end testTheScheduledRunnerIsCheckedAgainstItsOwnerNotTheSession()

	public function testExportIsACanonicalActionSoASchemaCanDeclareIt(): void {
		$reflection = new \ReflectionClass(PermissionHandler::class);
		$canonical = $reflection->getConstant('CANONICAL_ACTIONS');

		self::assertIsArray($canonical);
		self::assertContains(ExportRightService::ACTION, $canonical);
	}//end testExportIsACanonicalActionSoASchemaCanDeclareIt()

	public function testExportIsInTheCatalogueSoAnAdministratorCanGrantIt(): void {
		self::assertArrayHasKey(ExportRightService::ACTION, PermissionCatalogue::CANONICAL);
		self::assertNotSame('', PermissionCatalogue::CANONICAL[ExportRightService::ACTION]);
	}//end testExportIsInTheCatalogueSoAnAdministratorCanGrantIt()
	/**
	 * A permission check that throws refuses, with the verb it evaluated; an
	 * authorization block that cannot be resolved falls back to read.
	 */
	public function testAThrowingPermissionCheckRefusesAndAnUnresolvableBlockFallsBackToRead(): void {
		$session = $this->createMock(IUserSession::class);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('resolveAuthorization')->willThrowException(new \RuntimeException('unreadable'));
		$permissions->method('hasPermission')->willThrowException(new \RuntimeException('down'));

		$refusal = (new ExportRightService($permissions, $session, $groups, new NullLogger()))
			->refusalForUid($this->schema(), 'alice');

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
		self::assertSame(403, $refusal->getStatusCode());
		self::assertSame('read', $refusal->toResponseBody()['evaluated']);
	}//end testAThrowingPermissionCheckRefusesAndAnUnresolvableBlockFallsBackToRead()
	/**
	 * A row grant ("managers contains me") is evaluated against the object the
	 * export names, and the object's owner is passed with it. A schema-level ask
	 * still names no object, so nothing widens for an export of every row.
	 *
	 * @spec openspec/changes/archive/2026-12-07-export-row-grants-for-a-named-object/specs/authorization-rbac/spec.md
	 */
	public function testARowGrantIsEvaluatedAgainstTheNamedObject(): void {
		$seen = [];
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('resolveAuthorization')->willReturn(
			['read' => [['group' => 'authenticated', 'match' => ['managers' => ['$contains' => '$userId']]]]]
		);
		$permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			static function (...$args) use (&$seen): bool {
				$seen[] = ['owner' => $args[3], 'object' => $args[5]];

				// The handler decides a row grant only when it has the row.
				return $args[5] !== null;
			}
		));

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('manager-1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		$service = new ExportRightService($permissions, $session, $groups, new NullLogger());

		$project = new ObjectEntity();
		$project->setUuid('11111111-1111-4111-8111-111111111111');
		$project->setOwner('creator-1');
		$project->setObject(['managers' => ['manager-1']]);

		self::assertNull($service->refusalFor($this->schema(), $project));
		self::assertSame($project, $seen[0]['object']);
		self::assertSame('creator-1', $seen[0]['owner']);

		$refusal = $service->refusalFor($this->schema());
		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
		self::assertNull($seen[1]['object']);
		self::assertNull($seen[1]['owner']);
	}//end testARowGrantIsEvaluatedAgainstTheNamedObject()
}//end class
