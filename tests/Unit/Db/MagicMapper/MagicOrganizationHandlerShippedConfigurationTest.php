<?php

/**
 * MagicOrganizationHandlerShippedConfigurationTest
 *
 * The read scope admits the Default Organisation's rows (app-shipped
 * configuration) from any organisation; the write scope does not.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\OrganisationContext;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\SharedMasterDataHolders
 * @uses \OCA\OpenRegister\Db\MagicMapper\MultitenancySettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\DefaultOrganisationLookup
 * @uses   \OCA\OpenRegister\Service\OrganisationContext
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity
 * @uses   \OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable
 * @uses   \OCA\OpenRegister\Service\TenancyCollaborators
 * @uses \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 */
class MagicOrganizationHandlerShippedConfigurationTest extends TestCase {

	/**
	 * How often the Default Organisation was looked up.
	 *
	 * @var int
	 */
	private int $lookups = 0;

	/**
	 * A handler for a non-admin caller with the given active organisations and Default Organisation.
	 *
	 * @param array<int, string> $orgUuids What the organisation service answers.
	 * @param string|null|false  $default  The configured Default Organisation; false makes the lookup throw.
	 * @param bool               $admin    Whether the caller is an admin.
	 *
	 * @return MagicOrganizationHandler
	 */
	private function handler(array $orgUuids, string|null|false $default, bool $admin = false): MagicOrganizationHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);
		$groups->method('isInGroup')->willReturn($admin);
		$groupIds = ['users'];
		if ($admin === true) {
			$groupIds = ['admin'];
		}

		$groups->method('getUserGroupIds')->willReturn($groupIds);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$organisations = $this->createMock(OrganisationMapperInterface::class);
		$organisations->method('getDefaultOrganisationFromConfig')->willReturnCallback(
			function () use ($default): ?string {
				$this->lookups++;
				if ($default === false) {
					throw new \RuntimeException('config unreadable');
				}

				return $default;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($organisations) {
				if ($id === OrganisationMapperInterface::class) {
					return $organisations;
				}

				throw new \RuntimeException('no service ' . $id);
			}
		);

		$identity = new MagicMapperIdentity($session, $groups, $this->createMock(IUserManager::class));
		$handler  = $this->getMockBuilder(MagicOrganizationHandler::class)
			->setConstructorArgs([$identity, $appConfig, $container, $this->createMock(LoggerInterface::class)])
			->onlyMethods(['getActiveOrganizationUuids', 'isCommandLine'])
			->getMock();
		$handler->method('getActiveOrganizationUuids')->willReturn($orgUuids);
		$handler->method('isCommandLine')->willReturn(false);

		return $handler;
	}//end handler()

	public function testACallerOfAnotherOrganisationReadsTheDefaultOrganisationsRows(): void {
		$scope = $this->handler(['org-a', 'org-parent'], 'org-default')->resolveOrganizationScope();

		$this->assertSame(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a', 'org-parent', 'org-default']], $scope);
	}

	public function testCodeActingForAnOrganisationReadsTheDefaultOrganisationsRows(): void {
		$scope = (new OrganisationContext())->run(
			'org-a',
			fn (): array => $this->handler(['org-a'], 'org-default')->resolveOrganizationScope()
		);

		$this->assertSame(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a', 'org-default']], $scope);
	}

	public function testTheWriteScopeKeepsToTheCallersOwnOrganisations(): void {
		$scope = $this->handler(['org-a'], 'org-default')->resolveWriteScope();

		$this->assertSame(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']], $scope);
	}

	public function testAMemberOfTheDefaultOrganisationGetsNoDuplicate(): void {
		$scope = $this->handler(['org-default'], 'org-default')->resolveOrganizationScope();

		$this->assertSame(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-default']], $scope);
	}

	public function testWithoutADefaultOrganisationNothingExtraIsAdmitted(): void {
		$expected = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$this->assertSame($expected, $this->handler(['org-a'], null)->resolveOrganizationScope());
		$this->assertSame($expected, $this->handler(['org-a'], '')->resolveOrganizationScope());
	}

	public function testAnUnreadableConfigurationAdmitsNothingExtra(): void {
		$expected = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$this->assertSame($expected, $this->handler(['org-a'], false)->resolveOrganizationScope());
	}

	public function testACallerWithoutAnOrganisationIsNotWidened(): void {
		$this->assertSame(['mode' => MagicOrganizationHandler::SCOPE_NONE, 'uuids' => []], $this->handler([], 'org-default')->resolveOrganizationScope());
	}

	public function testAnAdminsOrganisationLessScopeIsWidenedOnlyWhenItNamesOrganisations(): void {
		$expected = ['mode' => MagicOrganizationHandler::SCOPE_NULL_ONLY, 'uuids' => []];
		$this->assertSame($expected, $this->handler([], 'org-default', admin: true)->resolveOrganizationScope());
		$this->assertSame(
			['mode' => MagicOrganizationHandler::SCOPE_IN_OR_NULL, 'uuids' => ['org-a', 'org-default']],
			$this->handler(['org-a'], 'org-default', admin: true)->resolveOrganizationScope()
		);
	}

	public function testTheDefaultOrganisationIsLookedUpOncePerHandler(): void {
		$handler = $this->handler(['org-a'], 'org-default');
		$handler->resolveOrganizationScope();
		$handler->resolveOrganizationScope(registerId: 1, schemaId: 2);

		$this->assertSame(1, $this->lookups);
		$this->assertSame('org-default', $handler->defaultOrganisation());
	}
}//end class
