<?php

/**
 * SchemaMapperAdministeredValidationTest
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Exception;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Tests\Unit\Support\ProcessDeclarationChecksDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The schema save path refuses an administered validation that cannot run as written (task 4.1).
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdministeredValidationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\HandoffDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\McpDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\PropertyCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\MacroActionBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\SchemaRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DeclaredProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\AdministeredValidations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DependentValueValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ExpressionDefaultDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ExpressionDefaultResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionLibrary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\TransitionDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ProcessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schemas\ProcessReviewValidators::class)]
class SchemaMapperAdministeredValidationTest extends TestCase {

	private function save(array $validations): void {
		$mapper = new SchemaMapper(
			db: $this->createMock(IDBConnection::class),
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new SchemaMapperServices(
				eventDispatcher: new ProcessDeclarationChecksDispatcher(),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		$schema = new Schema();
		$schema->setSlug('subsidies');
		$schema->setProperties(['bedrag' => ['type' => 'number'], 'mandaat' => ['type' => 'string']]);
		$schema->setConfiguration(['x-openregister-validations' => $validations]);

		(new ReflectionMethod(SchemaMapper::class, 'cleanObject'))->invoke($mapper, $schema);
	}//end save()

	private static function validation(array $overrides = []): array {
		return [
			'mandaat' => array_merge(
				[
					'condition'  => ['>' => [['var' => 'bedrag'], 50000]],
					'severity'   => 'refuse',
					'message'    => ['nl' => 'Boven 50.000 is een mandaat nodig.', 'en' => 'Above 50,000 a mandate is required.'],
					'properties' => ['bedrag', 'mandaat'],
				],
				$overrides
			),
		];
	}//end validation()

	public function testAWellFormedValidationSaves(): void {
		$this->save(self::validation());
		$this->save(self::validation(['severity' => 'warn', 'message' => 'Controleer het mandaat.']));

		$this->addToAssertionCount(1);
	}//end testAWellFormedValidationSaves()

	public function testAnUnknownSeverityRefusesTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-validations: validation "mandaat" declares severity "block": use one of refuse or warn');

		$this->save(self::validation(['severity' => 'block']));
	}//end testAnUnknownSeverityRefusesTheSave()

	public function testAMissingMessageRefusesTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessageMatches('/^x-openregister-validations: validation "mandaat" carries no message/');

		$this->save(self::validation(['message' => '  ']));
	}//end testAMissingMessageRefusesTheSave()

	public function testAnUndeclaredPropertyRefusesTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-validations: validation "mandaat" points at "budget", which this schema does not declare');

		$this->save(self::validation(['properties' => ['budget']]));
	}//end testAnUndeclaredPropertyRefusesTheSave()

	public function testANoConditionValidationRefusesTheSave(): void {
		$declaration = self::validation();
		unset($declaration['mandaat']['condition']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('validation "mandaat" declares no condition');

		$this->save($declaration);
	}//end testANoConditionValidationRefusesTheSave()
}//end class
