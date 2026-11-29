<?php

/**
 * The magic-table plane under the authenticated absent-authorization default.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\MagicMapper\RbacPermissionAsk;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\AnonymousEvaluationContext;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler
 */
class MagicRbacHandlerAbsentDefaultTest extends TestCase {

	/**
	 * The info lines the handler logged.
	 *
	 * @var list<string>
	 */
	private array $lines = [];

	/**
	 * A new request.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		$this->lines = [];
	}//end setUp()

	/**
	 * A handler for a caller, with the cascade resolving to the given block.
	 *
	 * @param string|null $userId   The caller; null for anonymous.
	 * @param array|null  $resolved What schema -> register resolves to.
	 *
	 * @return MagicRbacHandler
	 */
	private function handler(?string $userId, ?array $resolved): MagicRbacHandler {
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$groups->method('isAdmin')->willReturn(false);

		$cascade = $this->createMock(PermissionHandlerInterface::class);
		$cascade->method('resolveAuthorization')->willReturn($resolved);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => ($id === PermissionHandlerInterface::class ? $cascade : throw new \RuntimeException('not wired: ' . $id))
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string|\Stringable $message): void {
			$this->lines[] = (string)$message;
		});

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(userSession: $session, groupManager: $groups, userManager: $this->createMock(IUserManager::class)),
			settings: new MagicRbacSettings(appConfig: $this->createMock(IAppConfig::class)),
			support: new MagicRbacSupport(conditionMatcher: $this->createMock(ConditionMatcher::class), container: $container, logger: $logger)
		);
	}//end handler()

	/**
	 * A schema that declares no authorization of its own.
	 *
	 * @return Schema
	 */
	private static function unmarked(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('payslip');
		$schema->setAuthorization(null);
		return $schema;
	}//end unmarked()

	/**
	 * Whether the caller may read the schema.
	 *
	 * @param string|null $userId   The caller.
	 * @param array|null  $resolved The cascaded block.
	 *
	 * @return bool
	 */
	private function mayRead(?string $userId, ?array $resolved): bool {
		return $this->handler(userId: $userId, resolved: $resolved)->hasPermission(ask: new RbacPermissionAsk(schema: self::unmarked(), action: 'read'));
	}//end mayRead()

	/**
	 * Absent authorization: anonymous gets nothing, signed-in gets the rows. Both halves, on one schema.
	 *
	 * @return void
	 */
	public function testOnAnUnmarkedSchemaAnonymousIsRefusedAndSignedInAdmitted(): void {
		$this->assertFalse($this->mayRead(userId: null, resolved: null), 'anonymous gets nothing');
		$this->assertTrue($this->mayRead(userId: 'alice', resolved: null), 'a signed-in caller still reads: refusing everybody is not the change');
		$this->assertTrue($this->handler(userId: 'alice', resolved: null)->callerQualifiesForAction(schema: self::unmarked()));
		$this->assertFalse($this->handler(userId: null, resolved: null)->callerQualifiesForAction(schema: self::unmarked()));
	}//end testOnAnUnmarkedSchemaAnonymousIsRefusedAndSignedInAdmitted()

	/**
	 * Schema -> register -> default: a register rule still wins over the default.
	 *
	 * @return void
	 */
	public function testARegisterRuleStillWinsOverTheDefault(): void {
		$this->assertTrue($this->mayRead(userId: null, resolved: ['read' => ['public']]), 'the register opens it to anonymous readers');
		$this->assertFalse($this->mayRead(userId: 'alice', resolved: ['read' => ['behandelaars']]), 'the register closes it to a signed-in outsider');
	}//end testARegisterRuleStillWinsOverTheDefault()

	/**
	 * The three explicit shapes answer as they always did.
	 *
	 * @return void
	 */
	public function testTheExplicitShapesAreUnchanged(): void {
		$this->assertTrue($this->mayRead(userId: null, resolved: ['read' => ['public']]));
		$this->assertFalse($this->mayRead(userId: 'alice', resolved: ['read' => ['public']]), 'a signed-in caller inherits `public` only under inheritFromPublic, as before');
		$this->assertFalse($this->mayRead(userId: null, resolved: ['read' => ['authenticated']]));
		$this->assertTrue($this->mayRead(userId: 'alice', resolved: ['read' => ['authenticated']]));
		$this->assertFalse($this->mayRead(userId: null, resolved: ['read' => ['behandelaars']]));
	}//end testTheExplicitShapesAreUnchanged()

	/**
	 * A list of an unmarked schema is clamped to no rows for an anonymous caller, and not for a signed-in one.
	 *
	 * @return void
	 */
	public function testAnAnonymousListOfAnUnmarkedSchemaIsClampedToNoRows(): void {
		$anonymous = $this->handler(userId: null, resolved: null);
		$this->assertSame([], $anonymous->buildRbacConditionsSql(new RbacAccessCall(schema: self::unmarked()))['conditions'], 'no condition means deny all');

		$signedIn = $this->handler(userId: 'alice', resolved: null)->buildRbacConditionsSql(new RbacAccessCall(schema: self::unmarked()));
		$this->assertNotSame([], $signedIn['conditions']);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => ':v' . (string)$value);
		$clauses = [];
		$qb->method('andWhere')->willReturnCallback(function (...$where) use (&$clauses, $qb) {
			$clauses = array_merge($clauses, $where);
			return $qb;
		});
		AnonymousEvaluationContext::run(
			static function () use ($anonymous, $qb): void {
				$anonymous->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: self::unmarked()))->forAction('read'));
			}
		);
		$this->assertNotSame([], $clauses, 'the anonymous list is narrowed');
	}//end testAnAnonymousListOfAnUnmarkedSchemaIsClampedToNoRows()

	/**
	 * A refusal on the default is logged once per schema; one from a declared rule is never logged as the default's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-a-refusal-on-the-default-must-be-observable
	 */
	public function testOnlyADefaultRefusalIsLoggedAndOnlyOnce(): void {
		$declared = $this->handler(userId: null, resolved: ['read' => ['behandelaars']]);
		$declared->hasPermission(ask: new RbacPermissionAsk(schema: self::unmarked(), action: 'read'));
		$this->assertSame([], array_filter($this->lines, static fn (string $line): bool => str_contains($line, 'declares no authorization')), 'a declared refusal is not the default\'s');

		$absent = $this->handler(userId: null, resolved: null);
		for ($row = 0; $row < 25; $row++) {
			$absent->hasPermission(ask: new RbacPermissionAsk(schema: self::unmarked(), action: 'read'));
			$absent->buildRbacConditionsSql(new RbacAccessCall(schema: self::unmarked()));
		}

		$defaultLines = array_values(array_filter($this->lines, static fn (string $line): bool => str_contains($line, 'declares no authorization')));
		$this->assertCount(1, $defaultLines, 'once per schema per request, not once per row');
		$this->assertStringContainsString('"payslip"', $defaultLines[0]);
	}//end testOnlyADefaultRefusalIsLoggedAndOnlyOnce()
}//end class
