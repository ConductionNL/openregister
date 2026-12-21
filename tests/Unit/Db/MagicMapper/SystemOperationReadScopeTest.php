<?php

/**
 * A read made inside ObjectService::runAsSystem() without a user is a system read.
 *
 * The bug (Woo round 3, 2026-10-02): dossiq's WooRequestIntake writes the case of
 * a portal Woo request inside runAsSystem(), in a web request with no user. The
 * case's calculations resolve `x-openregister-references` (caseType, statusType)
 * through ReferenceResolver with RBAC on. MagicRbacHandler and
 * MagicOrganizationHandler only trusted a userless caller on the command line,
 * so in the web request every reference read clamped to nothing, and the case
 * got no deadline and no status label. nextcloud.log: "Reference resolution
 * failed for schema "caseType": ... not found in any magic table".
 *
 * The fix trusts a userless caller inside the system-operation scope the way the
 * command line already is (PermissionHandler::hasPermission() already did), and
 * opens nothing else: a logged-in user inside the scope is still filtered as that
 * user, a forced-anonymous evaluation is still anonymous, and a userless web
 * caller outside the scope is still filtered.
 *
 * PHPUnit runs on the command line, so each handler is built with
 * isCommandLine() answering false: these tests read as a web request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\AnonymousEvaluationContext;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;

#[CoversClass(MagicRbacHandler::class)]
#[CoversClass(MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SharedMasterDataHolders::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MultitenancySettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DefaultOrganisationLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
class SystemOperationReadScopeTest extends TestCase {

	/**
	 * A userless session, or one holding a plain non-admin user.
	 *
	 * @param bool $withUser Whether a non-admin user is logged in.
	 *
	 * @return IUserSession
	 */
	private function session(bool $withUser): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($withUser === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('resident');
		}

		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * A MagicRbacHandler that reads as a web request.
	 *
	 * @param bool $withUser Whether a non-admin user is logged in.
	 *
	 * @return MagicRbacHandler
	 */
	private function webRbacHandler(bool $withUser = false): MagicRbacHandler {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['ambtenaar']);

		return new class(
			new MagicMapperIdentity(
				$this->session($withUser),
				$groupManager,
				$this->createMock(IUserManager::class)
			),
			new MagicRbacSettings(
				$this->createMock(IAppConfig::class)
			),
			new MagicRbacSupport(
				$this->createMock(ConditionMatcher::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(LoggerInterface::class)
			)
		) extends MagicRbacHandler {
			/**
			 * A web request, not the command line.
			 *
			 * @return bool
			 */
			protected function isCommandLine(): bool {
				return false;
			}//end isCommandLine()
		};
	}//end webRbacHandler()

	/**
	 * A MagicOrganizationHandler that reads as a web request.
	 *
	 * @return MagicOrganizationHandler
	 */
	private function webOrganizationHandler(): MagicOrganizationHandler {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$organisationService = new class {
			/**
			 * No organisations for a userless caller.
			 *
			 * @return array<int, string>
			 */
			public function getUserActiveOrganisations(): array {
				return [];
			}

			/**
			 * No active organisation for a userless caller.
			 *
			 * @return object|null
			 */
			public function getActiveOrganisation(): ?object {
				return null;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($organisationService);

		return new class(
			new MagicMapperIdentity($this->session(false), $this->createMock(IGroupManager::class), $this->createMock(IUserManager::class)),
			$appConfig,
			$container,
			$this->createMock(LoggerInterface::class)
		) extends MagicOrganizationHandler {
			/**
			 * A web request, not the command line.
			 *
			 * @return bool
			 */
			protected function isCommandLine(): bool {
				return false;
			}//end isCommandLine()
		};
	}//end webOrganizationHandler()

	/**
	 * The caseType schema of the bug: readable by staff only.
	 *
	 * @return Schema
	 */
	private function staffOnlySchema(): Schema {
		$schema = new Schema();
		$schema->setId(165);
		$schema->setTitle('Case type');
		$schema->setAuthorization(['read' => ['behandelaars']]);
		return $schema;
	}//end staffOnlySchema()

	/**
	 * A query builder double.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('createFunction')->willReturnArgument(0);
		return $qb;
	}//end queryBuilder()

	/**
	 * THE BUG. A userless read inside runAsSystem() is not filtered.
	 */
	public function testAUserlessReadInsideTheSystemScopeIsNotFiltered(): void {
		$qb = $this->queryBuilder();
		$qb->expects($this->never())->method('andWhere');
		$handler = $this->webRbacHandler();

		(new SystemOperationContext())->run(
			fn () => $handler->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $this->staffOnlySchema()))->forAction('read'))
		);
	}//end testAUserlessReadInsideTheSystemScopeIsNotFiltered()

	/**
	 * The raw-SQL path (UNION reads) agrees with the query-builder path.
	 */
	public function testTheSqlPathAgreesInsideTheSystemScope(): void {
		$handler = $this->webRbacHandler();

		$inside = (new SystemOperationContext())->run(
			fn (): array => $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->staffOnlySchema()))->forAction('read'))
		);
		$outside = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->staffOnlySchema()))->forAction('read'));

		$this->assertTrue($inside['bypass']);
		$this->assertFalse($outside['bypass'], 'Outside the scope a userless web caller is not bypassed.');
	}//end testTheSqlPathAgreesInsideTheSystemScope()

	/**
	 * CONTROL. A userless web read outside the scope is still filtered.
	 */
	public function testAUserlessWebReadOutsideTheScopeIsStillFiltered(): void {
		$qb = $this->queryBuilder();
		$qb->expects($this->atLeastOnce())->method('andWhere');

		$this->webRbacHandler()->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $this->staffOnlySchema()))->forAction('read'));
	}//end testAUserlessWebReadOutsideTheScopeIsStillFiltered()

	/**
	 * CONTROL. A logged-in user inside the scope is still filtered as that user:
	 * the scope does not open user-facing reads.
	 */
	public function testALoggedInUserInsideTheScopeIsStillFiltered(): void {
		$qb = $this->queryBuilder();
		$qb->expects($this->atLeastOnce())->method('andWhere');
		$handler = $this->webRbacHandler(withUser: true);

		(new SystemOperationContext())->run(
			fn () => $handler->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $this->staffOnlySchema()))->forAction('read'))
		);
	}//end testALoggedInUserInsideTheScopeIsStillFiltered()

	/**
	 * CONTROL. A forced-anonymous evaluation stays anonymous inside the scope.
	 */
	public function testAForcedAnonymousEvaluationStaysAnonymous(): void {
		$qb = $this->queryBuilder();
		$qb->expects($this->atLeastOnce())->method('andWhere');
		$handler = $this->webRbacHandler();

		(new SystemOperationContext())->run(
			fn () => (new AnonymousEvaluationContext())->run(
				fn () => $handler->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $this->staffOnlySchema()))->forAction('read'))
			)
		);
	}//end testAForcedAnonymousEvaluationStaysAnonymous()

	/**
	 * The organisation boundary follows the same rule.
	 */
	public function testTheOrganisationScopeFollowsTheSameRule(): void {
		$handler = $this->webOrganizationHandler();

		$inside = (new SystemOperationContext())->run(fn (): array => $handler->resolveOrganizationScope());
		$outside = $handler->resolveOrganizationScope();
		$anonymous = (new SystemOperationContext())->run(
			fn (): array => (new AnonymousEvaluationContext())->run(fn (): array => $handler->resolveOrganizationScope())
		);

		$this->assertSame(MagicOrganizationHandler::SCOPE_ALL, $inside['mode']);
		$this->assertNotSame(MagicOrganizationHandler::SCOPE_ALL, $outside['mode']);
		$this->assertNotSame(MagicOrganizationHandler::SCOPE_ALL, $anonymous['mode']);
	}//end testTheOrganisationScopeFollowsTheSameRule()
}//end class
