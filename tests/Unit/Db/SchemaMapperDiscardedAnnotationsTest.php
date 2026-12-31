<?php

/**
 * OpenRegister SchemaMapperDiscardedAnnotationsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;


/**
 * A schema save that ignores advisory annotations lists them, one entry per family,
 * still logs each one, and still saves (aggregation-dialect-repair, Fix 4).
 *
 * @spec openspec/specs/annotation-validation-surfacing/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesTrait(\OCA\OpenRegister\Db\MultiTenancyTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Exception\UniqueHintException::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ForcedChannelPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleContext::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationSchemaFacts::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationSpecEntry::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\UniqueHintAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalFactsValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ElementMappingValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\MdtoElementCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\ReversibilityDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationWalk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\DependencyCycleFinder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\PropertyCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consent\ConsentDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\MacroActionBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffContractBindingValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffKindContracts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hinge\HingeAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Lifecycle\LifecycleFieldCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleStateValidator::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Mcp\McpVerbAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\MergeAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionInputSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\DedupAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\HierarchyAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DependentValueDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DependentValueValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ExpressionDefaultResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityChangeDetector::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaPropertyInheritance::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyMerge::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDelta::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck::class)]
#[UsesClass(\OCA\OpenRegister\Event\PermissionsDeclaringEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixRowWhere::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionOptionsValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\SchemaRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DeclaredProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DescribeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ExposureDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationValueReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ExpressionDefaultDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\EntityRbacTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\DeclaredActions::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\SearchAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\MdtoMappingEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\MdtoMappingRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffAnnotationEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffKindBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffKindContract::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffMappingChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffSuccessUpdateChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hinge\DeclaredLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateDeclarationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionBody::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionOffer::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionPresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionRunPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyPropertyFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\MasterDataAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyCollision::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixRowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DependentValueDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\MdmAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionLibrary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SchemaMapperDiscardedAnnotationsTest extends TestCase {

	/**
	 * The warnings logged, in order.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * Two invalid families on one save are two entries, each still logged, and the save stands.
	 *
	 * @return void
	 */
	public function testEachDiscardedFamilyIsListedAndStillLogged(): void {
		$mapper = $this->mapper();

		$this->save(mapper: $mapper, configuration: [
			'x-openregister-quality' => ['bogus' => ['nested' => true], 7 => 'x'],
			'x-openregister-merge' => ['reversalWindowDays' => -1],
		]);

		$entries = $mapper->discardedAnnotations();
		self::assertSame(['quality', 'merge'], array_column($entries, 'family'));
		self::assertSame(['meeting', 'meeting'], array_column($entries, 'schema'));
		self::assertNotEmpty($entries[0]['messages']);
		self::assertNotEmpty($entries[1]['messages']);
		$annotationWarnings = array_values(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'is invalid and was ignored')));
		self::assertCount(2, $annotationWarnings);
		self::assertStringStartsWith('x-openregister-quality annotation on schema "meeting"', $annotationWarnings[0]);
		self::assertStringStartsWith('x-openregister-merge annotation on schema "meeting"', $annotationWarnings[1]);
	}//end testEachDiscardedFamilyIsListedAndStillLogged()

	/**
	 * A clean save lists nothing, and replaces what an earlier save listed.
	 *
	 * @return void
	 */
	public function testACleanSaveListsNothing(): void {
		$mapper = $this->mapper();
		self::assertSame([], $mapper->discardedAnnotations(), 'nothing before any save');

		$this->save(mapper: $mapper, configuration: ['x-openregister-merge' => ['reversalWindowDays' => -1]]);
		self::assertCount(1, $mapper->discardedAnnotations());

		$this->save(mapper: $mapper, configuration: []);
		self::assertSame([], $mapper->discardedAnnotations());
	}//end testACleanSaveListsNothing()

	/**
	 * Run the save-time checks on a schema slugged `meeting`.
	 *
	 * @param SchemaMapper         $mapper        The mapper.
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return void
	 */
	private function save(SchemaMapper $mapper, array $configuration): void {
		$schema = new Schema();
		$schema->setSlug('meeting');
		$schema->setTitle('Meeting');
		$schema->setProperties(['title' => ['type' => 'string']]);
		$schema->setConfiguration($configuration);

		(new ReflectionMethod(SchemaMapper::class, 'cleanObject'))->invoke($mapper, $schema);
	}//end save()

	/**
	 * A mapper whose logger keeps the warnings.
	 *
	 * @return SchemaMapper The mapper.
	 */
	private function mapper(): SchemaMapper {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);

		return new SchemaMapper(
			db: $this->createMock(IDBConnection::class),
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new SchemaMapperServices(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $logger
			)
		);
	}//end mapper()
}//end class
