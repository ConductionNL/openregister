<?php

/**
 * A register save judges the author of new or changed inline action steps.
 *
 * A register's declared actions are inherited by its schemas and their steps
 * become a flow the first time the action runs, so the right a step needs is
 * asked of whoever saves the register. An unchanged stored step does not block
 * a later save by someone who lacks the right.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityChangeDetector::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\ExactKeyHydration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RegisterMapperActionStepsAuthorTest extends TestCase {

	/**
	 * The configuration of the stored row the mapper reads back.
	 *
	 * @var array<string, mixed>
	 */
	public static array $storedConfiguration = [];

	private static function withSteps(string $to): array {
		return [
			'x-openregister-action' => [
				'notify' => [
					'label' => 'Notify',
					'steps' => [['type' => 'openregister.send-email', 'config' => ['to' => $to]]],
				],
			],
		];
	}//end withSteps()

	public static function storedRow(): array {
		return [
			'id' => '20',
			'uuid' => '56700377-32ae-4fb2-bd20-346c68a51364',
			'slug' => 'pipelinq',
			'title' => 'Pipelinq',
			'version' => '1.0.0',
			'schemas' => '[28]',
			'source' => 'internal',
			'updated' => '2026-10-06 11:38:31',
			'created' => '2026-10-06 11:38:31',
			'configuration' => json_encode(self::$storedConfiguration),
		];
	}//end storedRow()

	private function container(bool $holdsSendEmail): ContainerInterface {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('manager');
		$access = $this->createMock(FlowAccessInterface::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('may')->willReturn($holdsSendEmail);

		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRequiresRight::class]);
		$node->method('requiredRight')->willReturn('flow.node.send-email');
		$nodes = $this->createMock(FlowNodeRegistryInterface::class);
		$nodes->method('get')->willReturn($node);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('{}');
		$guard = new FlowNodeRightsGuard(nodes: $nodes, access: $access, appConfig: $appConfig);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => ($id === NodeRightsMapInterface::class ? $guard : throw new \RuntimeException('not available: '.$id))
		);

		return $container;
	}//end container()

	private function mapper(bool $holdsSendEmail): RegisterMapper {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('id = :id');

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'update', 'set', 'andWhere'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeStatement')->willReturn(1);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new class(
			$db,
			new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			$this->createMock(IAppConfig::class),
			new RegisterMapperServices(
				$this->createMock(SchemaMapper::class),
				$this->container(holdsSendEmail: $holdsSendEmail),
				$this->createMock(IEventDispatcher::class),
				$this->createMock(LoggerInterface::class)
			)
		) extends RegisterMapper {
			/**
			 * The stored row.
			 *
			 * @param IQueryBuilder $query Ignored.
			 *
			 * @return Entity The stored register.
			 */
			protected function findEntity(IQueryBuilder $query): Entity {
				return Register::fromRow(RegisterMapperActionStepsAuthorTest::storedRow());
			}

			/**
			 * Access is not under test.
			 *
			 * @param string $action     Ignored.
			 * @param string $entityType Ignored.
			 *
			 * @return void
			 */
			protected function verifyRbacPermission(string $action, string $entityType): void {
			}

			/**
			 * Access is not under test.
			 *
			 * @param Entity $entity Ignored.
			 *
			 * @return void
			 */
			protected function verifyOrganisationAccess(Entity $entity): void {
			}
		};
	}//end mapper()

	private function edited(array $configuration): Register {
		$register = Register::fromRow(self::storedRow());
		$register->setConfiguration($configuration);

		return $register;
	}//end edited()

	public function testAddingAStepTheSaverMayNotAuthorIsRefused(): void {
		self::$storedConfiguration = [];

		$this->expectException(FlowNodeRightRefused::class);
		$this->mapper(holdsSendEmail: false)->update($this->edited(self::withSteps('a@example.org')));
	}//end testAddingAStepTheSaverMayNotAuthorIsRefused()

	public function testChangingAStoredStepIsRefused(): void {
		self::$storedConfiguration = self::withSteps('a@example.org');

		$this->expectException(FlowNodeRightRefused::class);
		$this->mapper(holdsSendEmail: false)->update($this->edited(self::withSteps('b@example.org')));
	}//end testChangingAStoredStepIsRefused()

	public function testAnUnchangedStoredStepDoesNotBlockALaterSave(): void {
		self::$storedConfiguration = self::withSteps('a@example.org');

		$register = $this->edited(self::withSteps('a@example.org'));
		$register->setTitle('Pipelinq (renamed)');
		$saved = $this->mapper(holdsSendEmail: false)->update($register);

		$this->assertSame('Pipelinq (renamed)', $saved->getTitle());
	}//end testAnUnchangedStoredStepDoesNotBlockALaterSave()

	public function testASaverWhoHoldsTheRightMayAddIt(): void {
		self::$storedConfiguration = [];

		$saved = $this->mapper(holdsSendEmail: true)->update($this->edited(self::withSteps('a@example.org')));

		$this->assertArrayHasKey('x-openregister-action', $saved->getConfiguration());
	}//end testASaverWhoHoldsTheRightMayAddIt()

	public function testCreatingARegisterWithTheStepIsRefused(): void {
		self::$storedConfiguration = [];

		$this->expectException(FlowNodeRightRefused::class);
		$this->mapper(holdsSendEmail: false)->createFromArray(['title' => 'Pipelinq', 'configuration' => self::withSteps('a@example.org')]);
	}//end testCreatingARegisterWithTheStepIsRefused()
}//end class
