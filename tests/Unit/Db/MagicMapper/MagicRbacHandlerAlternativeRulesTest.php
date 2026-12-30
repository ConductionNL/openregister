<?php

/**
 * Alternative read rules: a caller is admitted by the rules of the groups it belongs to.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Schema `zaken` reads through two rules: the group `behandelaars` sees its own organisation's rows, the group
 * `managers` sees escalated rows. Each caller gets the rules of its own groups and no others.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#scenario-multiple-authorization-rules-evaluated-with-or-logic
 */
#[CoversClass(MagicRbacHandler::class)]
class MagicRbacHandlerAlternativeRulesTest extends TestCase {
	use AdminFollowsGroups;

	private function readConditions(string $uid, array $groups, ?string $organisation): array {
		$userSession = $this->createStub(IUserSession::class);
		$groupManager = $this->createStub(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groupManager);
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$userSession->method('getUser')->willReturn($user);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				if ($key === 'deny_enforcement') {
					return 'staging';
				}

				return $default;
			}
		);
		$appConfig->method('getValueBool')->willReturn(false);

		$matcher = $this->createStub(ConditionMatcher::class);
		$matcher->method('resolveDynamicValue')->willReturnCallback(
			static fn (mixed $value): mixed => match ($value) {
				'$userId' => $uid,
				'$organisation' => $organisation,
				default => $value,
			}
		);
		$matcher->method('namesUnknownMetadata')->willReturn(false);

		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$organisations = $this->createStub(OrganisationServiceInterface::class);
		$organisations->method('getSystemReaderGroups')->willReturn([]);
		$organisations->method('getSystemUserId')->willReturn('system');
		$grants = $this->createStub(ObjectGrantResolver::class);
		$grants->method('grantedObjectUuidsFor')->willReturn([]);
		$grants->method('hasAnyGrant')->willReturn(false);
		$permissions = $this->createStub(PermissionHandlerInterface::class);
		$permissions->method('resolveAuthorization')->willReturnCallback(
			static fn (Schema $schema): ?array => $schema->getAuthorization()
		);
		$permissions->method('resolveInheritFromPublic')->willReturn(false);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): mixed => match ($id) {
				PermissionHandlerInterface::class => $permissions,
				IDBConnection::class => $db,
				OrganisationServiceInterface::class => $organisations,
				ObjectGrantResolver::class => $grants,
				default => throw new RuntimeException('no ' . $id),
			}
		);

		$handler = new class(
			new MagicMapperIdentity($userSession, $groupManager, $this->createStub(IUserManager::class)),
			new MagicRbacSettings($appConfig),
			new MagicRbacSupport($matcher, $container, $this->createStub(LoggerInterface::class)),
		) extends MagicRbacHandler {
			protected function isCommandLine(): bool {
				return false;
			}
		};

		$schema = new Schema();
		$schema->setId(1);
		$schema->setTitle('zaken');
		$schema->setProperties(['status' => ['type' => 'string']]);
		$schema->setAuthorization([
			'read' => [
				['group' => 'behandelaars', 'match' => ['_organisation' => '$organisation']],
				['group' => 'managers', 'match' => ['status' => 'escalated']],
			],
		]);

		$call = (new RbacAccessCall(schema: $schema, columnPrefix: ''))->forAction('read')->onTable('openregister_table_1_2');
		$answer = $handler->buildRbacConditionsSql($call);
		$this->assertFalse($answer['bypass']);

		return $answer['conditions'];
	}//end readConditions()

	private function everything(array $conditions): string {
		return implode(' ', $conditions);
	}//end everything()

	public function testACaseHandlerIsFilteredOnItsOrganisationAndNotAdmittedToEscalatedRows(): void {
		$sql = $this->everything($this->readConditions('jan', ['behandelaars'], 'org-1'));

		$this->assertStringContainsString("`_organisation` = 'org-1'", $sql);
		$this->assertStringNotContainsString('escalated', $sql);
	}//end testACaseHandlerIsFilteredOnItsOrganisationAndNotAdmittedToEscalatedRows()

	public function testAManagerIsAdmittedToEscalatedRowsOfAnyOrganisation(): void {
		$sql = $this->everything($this->readConditions('kees', ['managers'], 'org-2'));

		$this->assertStringContainsString("'escalated'", $sql);
		$this->assertStringNotContainsString("`_organisation` = 'org-2'", $sql);
	}//end testAManagerIsAdmittedToEscalatedRowsOfAnyOrganisation()

	public function testACallerInBothGroupsIsAdmittedByEitherRule(): void {
		$sql = $this->everything($this->readConditions('lies', ['behandelaars', 'managers'], 'org-3'));

		$this->assertStringContainsString("`_organisation` = 'org-3'", $sql);
		$this->assertStringContainsString("'escalated'", $sql);
	}//end testACallerInBothGroupsIsAdmittedByEitherRule()
}//end class
