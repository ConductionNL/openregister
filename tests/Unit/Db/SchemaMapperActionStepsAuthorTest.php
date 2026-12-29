<?php

/**
 * A schema save judges the author of new or changed inline action steps.
 *
 * A declared action's `steps` are stored and published as a flow the first
 * time anyone runs the action, so the right a step needs (send-email needs
 * flow.node.send-email) is asked of whoever saves the schema. A step that is
 * unchanged from the stored row does not block a later save by someone who
 * lacks the right.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Listener\SchemaDeclarationChecksListener;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionValidatorInterface;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Db\SchemaMapper
 * @covers \OCA\OpenRegister\Listener\SchemaDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\PartyAnnotationRule
 * @uses \OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck
 * @uses \OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks
 * @uses \OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks
 * @covers \OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard
 * @uses \OCA\OpenRegister\Db\EntityChangeDetector
 * @uses \OCA\OpenRegister\Db\RequestIdentityMap
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AdministeredValidationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields
 * @uses \OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration
 * @uses \OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ProcessDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser
 * @uses \OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaComposition
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationCheck
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Db\Schema\PropertySourceConfigShape
 * @uses \OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold
 * @uses \OCA\OpenRegister\Db\Tenancy\TenancyServices
 * @uses \OCA\OpenRegister\Event\SchemaUpdatedEvent
 * @uses \OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidator
 * @uses \OCA\OpenRegister\Service\Calculation\PropertyCalculations
 * @uses \OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator
 * @uses \OCA\OpenRegister\Service\Flow\FlowNodeRightRefused
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition
 * @uses \OCA\OpenRegister\Service\Rbac\AuthorizationEdit
 * @uses \OCA\OpenRegister\Service\Rbac\MetadataConditionFindings
 * @uses \OCA\OpenRegister\Service\Rbac\RbacChecks
 * @uses \OCA\OpenRegister\Service\Rbac\RecordMetadataConditions
 * @uses \OCA\OpenRegister\Service\Rbac\RuleColumns
 * @uses \OCA\OpenRegister\Service\Rbac\SchemaSave
 * @uses \OCA\OpenRegister\Service\Rbac\StoredRuleBlocks
 * @uses \OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings
 * @uses \OCA\OpenRegister\Service\Relation\DeclaredProperty
 * @uses \OCA\OpenRegister\Service\Relation\RelationAnnotationValidator
 * @uses \OCA\OpenRegister\Service\Relation\RelationPropertyShape
 * @uses \OCA\OpenRegister\Service\Relation\RelationTypeResolver
 * @uses \OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors
 * @uses \OCA\OpenRegister\Service\Rules\DependentValueValidator
 * @uses \OCA\OpenRegister\Service\Rules\ExpressionDefaultDeclarations
 * @uses \OCA\OpenRegister\Service\Rules\NamedConditionGraph
 * @uses \OCA\OpenRegister\Service\Rules\NamedConditionLibrary
 * @uses \OCA\OpenRegister\Service\Rules\NamedConditionScope
 * @uses \OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration
 * @uses \OCA\OpenRegister\Service\Schemas\ProcessDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance
 * @uses \OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator
 * @uses \OCA\OpenRegister\Service\Search\SearchResultDeclaration
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValueRules
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schemas\ProcessReviewValidators::class)]
final class SchemaMapperActionStepsAuthorTest extends TestCase {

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
			'id' => '30',
			'uuid' => 'a0b1c2d3-0000-4000-8000-000000000030',
			'slug' => 'lead',
			'title' => 'Lead',
			'version' => '1.4.0',
			'properties' => '{"title":{"type":"string"}}',
			'required' => '[]',
			'source' => 'internal',
			'owner' => 'pipelinq',
			'updated' => '2026-10-06 11:38:31',
			'created' => '2026-10-06 11:38:31',
			'configuration' => json_encode(self::$storedConfiguration),
		];
	}//end storedRow()

	/**
	 * The container the declaration checks resolve from: a real guard over a signed-in user.
	 */
	private function container(bool $holdsSendEmail, bool $withGuard=true): ContainerInterface {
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

		$validator = $this->createMock(ObjectActionValidatorInterface::class);
		$validator->method('refusals')->willReturn([]);

		$services = [
			ObjectActionValidatorInterface::class => $validator,
			FlowNodeRightsGuardInterface::class => new FlowNodeRightsGuard(nodes: $nodes, access: $access, appConfig: $appConfig),
		];
		if ($withGuard === false) {
			unset($services[FlowNodeRightsGuardInterface::class]);
		}
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new \RuntimeException('not available: '.$id);
				}

				return $services[$id];
			}
		);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));

		return $container;
	}//end container()

	private function mapper(bool $holdsSendEmail, bool $withGuard=true): SchemaMapper {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('id = :id');

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'update', 'set', 'andWhere', 'insert', 'setValue', 'values'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeStatement')->willReturn(1);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$listener   = new SchemaDeclarationChecksListener(logger: new NullLogger(), container: $this->container(holdsSendEmail: $holdsSendEmail, withGuard: $withGuard));
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatch')->willReturnCallback(
			static function (string $eventName, object $event) use ($listener): void {
				if ($eventName === SchemaDeclarationChecksInterface::class && $event instanceof SchemaDeclarationChecksEvent) {
					$listener->handle($event);
				}
			}
		);

		return new class(
			$db,
			new TenancyServices(
				$this->createMock(OrganisationMapper::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class)
			),
			$this->createMock(IAppConfig::class),
			new SchemaMapperServices(
				$dispatcher,
				$this->createMock(PropertyValidatorHandler::class),
				$this->createMock(LoggerInterface::class)
			)
		) extends SchemaMapper {
			/**
			 * The stored row.
			 *
			 * @param IQueryBuilder $query Ignored.
			 *
			 * @return Entity The stored schema.
			 */
			protected function findEntity(IQueryBuilder $query): Entity {
				return Schema::fromRow(SchemaMapperActionStepsAuthorTest::storedRow());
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

	private function edited(array $configuration): Schema {
		$schema = Schema::fromRow(self::storedRow());
		$schema->setConfiguration($configuration);

		return $schema;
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

		$schema = $this->edited(self::withSteps('a@example.org'));
		$schema->setTitle('Lead (renamed)');
		$saved = $this->mapper(holdsSendEmail: false)->update($schema);

		$this->assertSame('Lead (renamed)', $saved->getTitle());
	}//end testAnUnchangedStoredStepDoesNotBlockALaterSave()

	public function testASaverWhoHoldsTheRightMayAddIt(): void {
		self::$storedConfiguration = [];

		$saved = $this->mapper(holdsSendEmail: true)->update($this->edited(self::withSteps('a@example.org')));

		$this->assertSame(self::withSteps('a@example.org')['x-openregister-action'], $saved->getConfiguration()['x-openregister-action']);
	}//end testASaverWhoHoldsTheRightMayAddIt()

	public function testCreatingASchemaWithTheStepIsRefused(): void {
		self::$storedConfiguration = [];

		$this->expectException(FlowNodeRightRefused::class);
		$this->mapper(holdsSendEmail: false)->createFromArray(['title' => 'Lead', 'configuration' => self::withSteps('a@example.org')]);
	}//end testCreatingASchemaWithTheStepIsRefused()

	public function testWithoutABuildableGuardACliSaveKeepsItsSteps(): void {
		// The container cannot build the node-rights guard: on the CLI (occ, repair steps) the save goes through.
		self::$storedConfiguration = [];

		$saved = $this->mapper(holdsSendEmail: false, withGuard: false)->update($this->edited(self::withSteps('a@example.org')));

		$this->assertSame(self::withSteps('a@example.org')['x-openregister-action'], $saved->getConfiguration()['x-openregister-action']);
	}//end testWithoutABuildableGuardACliSaveKeepsItsSteps()
}//end class
