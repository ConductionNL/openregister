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
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[CoversClass(\OCA\OpenRegister\Listener\SchemaDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\PartyAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityChangeDetector::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdministeredValidationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ProcessDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\PropertyCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DeclaredProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DependentValueValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ExpressionDefaultDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionLibrary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ProcessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
