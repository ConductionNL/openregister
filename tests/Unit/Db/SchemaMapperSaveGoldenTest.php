<?php

/**
 * Golden test for what SchemaMapper does to a schema on its way to the database.
 *
 * Runs cleanObject() over every annotation with a set of broken and sound
 * shapes, and records what the save refuses, what it logs, in which order, and
 * how it leaves the schema. Re-record with UPDATE_GOLDEN=1.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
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
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Tests\Unit\Support\ProcessDeclarationChecksDispatcher;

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
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationReminderValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\CrossSchemaTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionLibrary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleEffect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdministeredValidationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\HandoffDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\McpDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ProcessDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\HandoffDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\PartyAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\SearchDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ArchivalDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\HandoffDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ProcessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierArms::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionAst::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schemas\ProcessReviewValidators::class)]
class SchemaMapperSaveGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/schema-mapper-save-golden.json';

	private const PROPERTIES = [
		'name' => ['type' => 'string', 'required' => true],
		'status' => ['type' => 'string', 'enum' => ['open', 'closed']],
		'startDate' => ['type' => 'string', 'format' => 'date'],
		'count' => ['type' => 'integer', 'facetable' => 'TRUE '],
		'link' => ['type' => 'string', '$ref' => 'far-schema', 'relation' => ['type' => 'owns', 'exposes' => ['nope']]],
	];

	private const BROKEN = [
		'scalar' => 'nonsense',
		'empty list' => [],
		'unknown key' => ['bogus' => true],
		'list of nothing' => [['bogus' => true]],
		'named nothing' => ['first' => ['bogus' => true]],
		'property that does not exist' => ['property' => 'nope', 'properties' => ['nope'], 'identity' => 'nope', 'owned' => ['nope']],
	];

	private const ANNOTATIONS = [
		'x-openregister-lifecycle',
		'x-openregister-mdto-mapping',
		'x-openregister-aggregations',
		'x-openregister-calculations',
		'x-openregister-relation-types',
		'x-openregister-quality',
		'x-openregister-dedup',
		'x-openregister-unique-hint',
		'x-openregister-lenses',
		'x-openregister-list',
		'x-openregister-geo-inheritance',
		'x-openregister-survivorship',
		'x-openregister-merge',
		'x-openregister-party',
		'x-openregister-notifications',
		'x-openregister-widgets',
		'x-openregister-archival',
		'x-openregister-handoff',
		'handoffContract',
		'x-openregister-mcp',
		'x-openregister-registry',
		'x-openregister-external-links',
		'x-openregister-extends-form',
		'x-openregister-hierarchy',
		'x-openregister-action',
		'x-openregister-review',
		'x-openregister-no-such-key',
	];

	private array $logs = [];

	private static function cases(): array {
		$cases = [
			'nothing declared' => [[], []],
			'properties only' => [[], self::PROPERTIES],
			'name and description found' => [[], ['titel' => ['type' => 'string'], 'summary' => ['type' => 'string']]],
			'name field given' => [['objectNameField' => 'name', 'objectDescriptionField' => 'status'], self::PROPERTIES],
			'name field missing' => [['objectNameField' => 'nope'], self::PROPERTIES],
			'description field missing' => [['objectDescriptionField' => 'nope'], self::PROPERTIES],
			'name template' => [['objectNameField' => '{{ name }} {{ status }}'], self::PROPERTIES],
			'name template unknown' => [['objectNameField' => '{{ name }} {{ nope }}'], self::PROPERTIES],
			'name template empty' => [['objectNameField' => '{{ }}'], self::PROPERTIES],
			'name fallback' => [['objectNameField' => 'nope | name'], self::PROPERTIES],
			'name fallback unknown' => [['objectNameField' => 'nope | gone'], self::PROPERTIES],
			'name dotted' => [['objectNameField' => 'name.nl.long'], self::PROPERTIES],
			'name dotted from nothing' => [['objectNameField' => '.nl'], ['' => ['type' => 'string']]],
			'name dotted unknown' => [['objectNameField' => 'nope.nl'], self::PROPERTIES],
			'ref as array' => [[], ['a' => ['$ref' => ['id' => 'x']]]],
			'ref as object' => [[], ['a' => ['$ref' => (object) ['id' => 'x']]]],
			'ref as int' => [[], ['a' => ['$ref' => 5]]],
			'ref as float' => [[], ['a' => ['$ref' => 1.5]]],
			'ref in items' => [[], ['a' => ['items' => ['b' => ['$ref' => ['id' => 'y']]]]]],
			'ref in nested' => [[], ['a' => ['properties' => ['b' => ['$ref' => ['id' => 'y']]]]]],
			'ref bad in nested' => [[], ['a' => ['properties' => ['b' => ['$ref' => ['x' => 1]]]]]],
			'required flags' => [[], ['a' => ['required' => 'true'], 'b' => ['required' => ' TRUE '], 'c' => ['required' => false], 'd' => ['required' => true]]],
			'consent clean' => [[], ['a' => ['type' => 'string']]],
			'consent broken' => [[], ['a' => ['type' => 'string', 'x-openregister-consent' => 'nonsense']]],
			'dependent broken' => [[], ['a' => ['type' => 'string', 'x-openregister-dependent-values' => ['on' => 'nope']]]],
			'default expression broken' => [[], ['a' => ['type' => 'string', 'x-openregister-default-expression' => ['nope' => 1]]]],
			'audit without read' => [[], ['a' => ['type' => 'string', 'authorization' => ['audit' => true]]]],
			'audit with read' => [[], ['a' => ['type' => 'string', 'authorization' => ['audit' => true, 'read' => ['admin']]]]],
			'forwarded calculation broken' => [[], ['a' => ['type' => 'number', 'calculation' => ['nope' => 1]]]],
			'calculation on both' => [
				['x-openregister-calculations' => ['a' => ['expression' => ['+' => [1, 2]]]]],
				['a' => ['type' => 'number', 'calculation' => ['+' => [1, 2]]]],
			],
			'two broken annotations in order' => [
				['x-openregister-quality' => ['bogus' => true], 'x-openregister-dedup' => ['bogus' => true], 'x-openregister-merge' => ['bogus' => true], 'x-openregister-widgets' => 'x'],
				self::PROPERTIES,
			],
			'merge window' => [['x-openregister-merge' => ['reversalWindowDays' => 0]], self::PROPERTIES],
			'party kind' => [['x-openregister-party' => ['kind' => '']], self::PROPERTIES],
			'list column' => [['x-openregister-list' => ['columns' => [['property' => 'nope'], []]]], self::PROPERTIES],
			'lifecycle provider' => [['x-openregister-lifecycle' => ['provider' => '']], self::PROPERTIES],
			'lifecycle condition' => [
				['x-openregister-lifecycle' => ['property' => 'status', 'transitions' => [['from' => 'open', 'to' => 'closed', 'condition' => 'x']]]],
				self::PROPERTIES,
			],
			'archival unknown key' => [['x-openregister-archival' => ['retention' => [['condition' => 'x', 'retention' => 'P1Y', 'reason' => 'x']], 'bogus' => 1]], self::PROPERTIES],
			'action kind' => [['x-openregister-action' => ['close' => ['name' => 'Close', 'kind' => 'nonsense']]], self::PROPERTIES],
			'action destroy reversible' => [['x-openregister-action' => ['purge' => ['name' => 'Purge', 'kind' => 'destroy', 'reversible' => true]]], self::PROPERTIES],
			'action flow' => [['x-openregister-action' => ['run' => ['name' => 'Run', 'flow' => 'a-flow']]], self::PROPERTIES],
			'action macro' => [['x-openregister-action' => ['run' => ['name' => 'Run', 'macro' => ['flow' => 'a-flow']]]], self::PROPERTIES],
			'mdto property' => [['x-openregister-mdto-mapping' => ['naam' => ['property' => 'name']]], self::PROPERTIES],
			'mdto unknown property' => [['x-openregister-mdto-mapping' => ['naam' => ['property' => 'nope']]], self::PROPERTIES],
			'handoff lifecycle state' => [
				[
					'x-openregister-handoff' => [['id' => 'send', 'trigger' => 'lifecycle:nope']],
					'x-openregister-lifecycle' => ['field' => 'status', 'property' => 'status'],
				],
				self::PROPERTIES,
			],
			'contract implements' => [['implements' => ['https://openregister.app/ns#Case'], 'handoffContract' => ['https://openregister.app/ns#Case' => []]], self::PROPERTIES],
			'contract jsonld' => [['jsonld' => ['type' => 'https://openregister.app/ns#Case'], 'handoffContract' => ['https://openregister.app/ns#Case' => []]], self::PROPERTIES],
			'contract schema org' => [['x-schema-org' => 'https://openregister.app/ns#Case', 'handoffContract' => ['https://openregister.app/ns#Case' => []]], self::PROPERTIES],
			'extends form on schema and property' => [
				['x-openregister-extends-form' => ['forwards' => ['nope-a']]],
				['a' => ['type' => 'string', 'x-openregister-extends-form' => ['forwards' => ['nope-b']]]],
			],
			'extends form on property' => [[], ['a' => ['type' => 'string', 'x-openregister-extends-form' => ['forwards' => ['nope-b']]]]],
			'calculation references broken' => [
				[
					'x-openregister-calculations' => ['t' => ['expression' => ['+' => [1, 2]]]],
					'x-openregister-references' => ['r' => 'nonsense'],
				],
				self::PROPERTIES,
			],
			'calculation aggregate refs broken' => [
				[
					'x-openregister-calculations' => ['t' => ['expression' => ['+' => [1, 2]]]],
					'x-openregister-aggregate-refs' => ['r' => 'nonsense'],
				],
				self::PROPERTIES,
			],
			'action two bodies' => [['x-openregister-action' => ['run' => ['name' => 'Run', 'flow' => 'a-flow', 'steps' => [['id' => 'x']]]]], self::PROPERTIES],
			'action inputs scalar' => [['x-openregister-action' => ['run' => ['name' => 'Run', 'flow' => 'a-flow', 'inputs' => 'x']]], self::PROPERTIES],
			'name field integer' => [['objectNameField' => 5], ['5' => ['type' => 'string']]],
			'name field true' => [['objectNameField' => true], self::PROPERTIES],
			'name field list' => [['objectNameField' => ['name']], self::PROPERTIES],
			'property not an array' => [[], ['a' => 'nonsense']],
			'hinge with two keys' => [['x-openregister-lenses' => ['bogus' => true], 'x-openregister-list' => 'x'], self::PROPERTIES],
		];
		foreach (self::ANNOTATIONS as $key) {
			foreach (self::BROKEN as $shape => $value) {
				$cases[$key . ' ' . $shape] = [[$key => $value], self::PROPERTIES];
			}
		}

		return $cases;
	}//end cases()

	public function testSaveMatchesGolden(): void {
		$actual = [];
		foreach (self::cases() as $name => [$configuration, $properties]) {
			$this->logs = [];
			$this->queuedRows = [];
			$schema = new Schema();
			$schema->setTitle('Golden Schema');
			$schema->setConfiguration($configuration);
			CheckedSchema::settled($schema);
			$schema->setProperties($properties);
			$actual[$name] = $this->saved($schema);
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name] ?? null, $name);
		}

		$this->assertSame(array_keys($expected), array_keys($actual));
	}//end testSaveMatchesGolden()

	/**
	 * The exposure check reads the far schema through the mapper's own lookup.
	 */
	public function testFarSchemaLookupMatchesGolden(): void {
		$far = ['id' => 9, 'uuid' => 'far-uuid', 'slug' => 'besluit', 'title' => 'Besluit', 'properties' => '{"zaaknummer":{"type":"string"}}'];
		$link = ['type' => 'string', 'x-openregister-relation' => ['type' => 'gerelateerd']];
		$exposing = ['key' => 'gerelateerd', 'label' => 'related to', 'exposes' => ['zaaknummer', 'zaknummer']];
		$silent = ['key' => 'gerelateerd', 'label' => 'related to'];
		$cases = [
			'ref path' => [$exposing, $link + ['$ref' => '#/components/schemas/besluit'], [[$far]]],
			'ref bare' => [$exposing, $link + ['$ref' => ' besluit '], [[$far]]],
			'ref items' => [$exposing, $link + ['items' => ['$ref' => 'schemas/besluit']], [[$far]]],
			'ref items object' => [$exposing, $link + ['items' => (object) ['$ref' => 'schemas/besluit']], [[$far]]],
			'ref trailing slash' => [$exposing, $link + ['$ref' => 'schemas/'], [[$far]]],
			'ref not a string' => [$exposing, $link + ['$ref' => 5], [[$far]]],
			'ref empty' => [$exposing, $link + ['$ref' => '  '], [[$far]]],
			'far missing' => [$exposing, $link + ['$ref' => 'besluit'], [[]]],
			'exposes nothing' => [$silent, $link + ['$ref' => 'besluit'], [[$far]]],
			'exposes known only' => [['exposes' => ['zaaknummer']] + $silent, $link + ['$ref' => 'besluit'], [[$far]]],
		];
		$actual = [];
		foreach ($cases as $name => [$type, $property, $rows]) {
			$this->logs = [];
			$this->queryLog = [];
			$this->queuedRows = $rows;
			$schema = new Schema();
			$schema->setId(7);
			$schema->setTitle('Golden Schema');
			$schema->setProperties(['link' => $property]);
			$schema->setConfiguration(['x-openregister-relation-types' => [$type]]);
			CheckedSchema::settled($schema);
			$outcome = $this->saved($schema);
			$actual[$name] = ['thrown' => ($outcome['thrown'] ?? null), 'errors' => ($outcome['errors'] ?? null), 'rowsLeft' => count($this->queuedRows)];
		}

		$fixture = __DIR__ . '/fixtures/schema-mapper-save-far-golden.json';
		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$this->assertSame(json_decode((string) file_get_contents($fixture), true), $actual);
	}//end testFarSchemaLookupMatchesGolden()

	/**
	 * The authorization block, the reveal audit and a hierarchy over the schema's own identities.
	 */
	public function testAccessDeclarationsMatchGolden(): void {
		$self = ['type' => 'string', '$ref' => 'uuid-1'];
		$cases = [
			'grant' => [['read' => ['team']], [], []],
			'unknown verb' => [['bogus' => ['team']], [], []],
			'grant and deny the same' => [['read' => ['team'], 'deny' => ['read' => ['team']]], [], []],
			'matrix on a missing field' => [['read' => ['team'], 'matrix' => ['field' => 'afdeling', 'userSource' => ['groups' => true], 'rows' => [['group' => 'team', 'value' => 'x']]]], [], []],
			'matrix with no rows' => [['matrix' => []], [], []],
			'read rule without audit' => [[], [], ['a' => ['authorization' => ['read' => []]]]],
			'audit with an empty read' => [[], [], ['a' => ['authorization' => ['audit' => true, 'read' => []]]]],
			'audit false' => [[], [], ['a' => ['authorization' => ['audit' => false]]]],
			'hierarchy on itself by uuid' => [[], ['x-openregister-hierarchy' => ['parent' => 'up', 'property' => 'up']], ['up' => $self]],
			'hierarchy on another schema' => [[], ['x-openregister-hierarchy' => ['parent' => 'up', 'property' => 'up']], ['up' => ['type' => 'string', '$ref' => 'other']]],
		];
		$actual = [];
		foreach ($cases as $name => [$authorization, $configuration, $properties]) {
			$this->logs = [];
			$this->queuedRows = [];
			$schema = new Schema();
			$schema->setId(1);
			$schema->setUuid('uuid-1');
			$schema->setSlug('golden');
			$schema->setTitle('Golden Schema');
			$schema->setConfiguration($configuration);
			CheckedSchema::settled($schema);
			$schema->setProperties($properties);
			$schema->setAuthorization($authorization);
			$outcome = $this->saved($schema);
			$actual[$name] = ['thrown' => ($outcome['thrown'] ?? null), 'logs' => $outcome['logs']];
		}

		$this->assertGolden($actual, 'schema-mapper-save-access-golden.json');
	}//end testAccessDeclarationsMatchGolden()

	/**
	 * What the save fills in depends on what the schema already carries.
	 */
	public function testDefaultsMatchGolden(): void {
		$cases = [
			'all given' => ['setUuid' => 'u-1', 'setSlug' => 'given', 'setVersion' => '2.0.0', 'setSource' => 'external', 'setRequired' => ['a']],
			'empty source' => ['setSource' => ''],
			'empty slug' => ['setSlug' => '', 'setTitle' => '  Één  Titel!! -- 2 '],
			'no title' => ['setTitle' => null],
		];
		$actual = [];
		foreach ($cases as $name => $setters) {
			$this->logs = [];
			$schema = new Schema();
			$schema->setTitle('Golden Schema');
			$schema->setProperties(['a' => ['required' => true], 'b' => ['required' => true]]);
			foreach ($setters as $setter => $value) {
				$schema->$setter($value);
			}

			$actual[$name] = $this->saved($schema)['schema'];
			unset($actual[$name]['properties'], $actual[$name]['configuration']);
		}

		$this->assertGolden($actual, 'schema-mapper-save-defaults-golden.json');
	}//end testDefaultsMatchGolden()

	/**
	 * The facet block is derived on update, after the save checks.
	 */
	public function testFacetsMatchGolden(): void {
		$cases = [
			'off wins over name' => ['status' => ['type' => 'string', 'facetable' => false]],
			'off as word' => ['status' => ['facetable' => ' FALSE ']],
			'off as string' => ['status' => ['facetable' => 'false']],
			'on' => ['x' => ['facetable' => true], 'y' => ['facetable' => 'true'], 'z' => ['facetable' => ' True ']],
			'on date type' => ['x' => ['facetable' => true, 'type' => 'date'], 'y' => ['facetable' => true, 'type' => 'datetime'], 'z' => ['facetable' => true, 'type' => 'date-time']],
			'on date format' => ['x' => ['facetable' => true, 'format' => 'date'], 'y' => ['facetable' => true, 'format' => 'date-time'], 'z' => ['facetable' => true, 'format' => 'datetime']],
			'on enum and number' => ['x' => ['facetable' => true, 'enum' => ['a']], 'y' => ['facetable' => true, 'type' => 'integer']],
			'unknown flag' => ['x' => ['facetable' => 'yes'], 'y' => ['facetable' => 1], 'status' => ['facetable' => 'maybe']],
			'common names' => ['Status' => [], 'TAGS' => [], 'language' => ['format' => 'date'], 'version' => ['type' => 'date']],
			'enum' => ['x' => ['enum' => ['a']], 'y' => ['enum' => []], 'z' => ['enum' => 'a']],
			'detected date' => ['x' => ['type' => 'date'], 'y' => ['type' => 'datetime'], 'z' => ['type' => 'date-time'], 'w' => ['format' => 'date']],
			'date words' => ['createdAt' => [], 'UPDATED' => [], 'lastModified' => [], 'birthdate' => [], 'runtime' => [], 'timestamp' => [], 'other' => []],
			'integer name' => ['0' => ['enum' => ['a']]],
		];
		$actual = [];
		foreach ($cases as $name => $properties) {
			$this->queuedRows = [['id' => 7, 'uuid' => 'u-7', 'title' => 'Old', 'version' => '1.0.0']];
			$this->queuedRows = [[$this->queuedRows[0]]];
			$schema = new Schema();
			$schema->setId(7);
			$schema->setTitle('Golden Schema');
			$schema->setProperties($properties);
			try {
				$this->makeMapper()->update($schema);
			} catch (\Throwable $e) {
				$actual[$name] = ['thrown' => get_class($e) . ': ' . $e->getMessage()];
			}

			$actual[$name] = ($actual[$name] ?? []) + ['facets' => $schema->getFacets()];
		}

		$this->assertGolden($actual, 'schema-mapper-save-facets-golden.json');
	}//end testFacetsMatchGolden()

	private function assertGolden(array $actual, string $file): void {
		$fixture = __DIR__ . '/fixtures/' . $file;
		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$this->assertSame(json_decode((string) file_get_contents($fixture), true), $actual);
	}//end assertGolden()

	private function saved(Schema $schema): array {
		$outcome = [];
		try {
			(new ReflectionMethod(SchemaMapper::class, 'cleanObject'))->invoke($this->makeMapper(), $schema);
		} catch (\Throwable $e) {
			$outcome['thrown'] = get_class($e);
			if ($e instanceof \TypeError === false) {
				$outcome['thrown'] .= ': ' . $e->getMessage();
			}

			if (method_exists($e, 'getErrors') === true) {
				$outcome['errors'] = $e->getErrors();
			}
		}

		$outcome['logs'] = $this->logs;
		$outcome['schema'] = [
			'hasUuid' => $schema->getUuid() !== null,
			'slug' => $schema->getSlug(),
			'version' => $schema->getVersion(),
			'source' => $schema->getSource(),
			'required' => $schema->getRequired(),
			'properties' => $schema->getProperties(),
			'configuration' => $schema->getConfiguration(),
		];

		return $outcome;
	}//end saved()

	private function makeMapper(): SchemaMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'notice', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context = []) use ($level): void {
					unset($context['file'], $context['line']);
					$this->logs[] = [$level, (string) $message, $context];
				}
			);
		}

		return new SchemaMapper(
			db: $db,
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new SchemaMapperServices(
				eventDispatcher: new ProcessDeclarationChecksDispatcher(logger: $logger),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $logger
			)
		);
	}//end makeMapper()
}//end class
