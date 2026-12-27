<?php

/**
 * A calculation tried on a stored object reads the references the save path resolves.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\AggregateReferenceResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\ReferenceResolver;
use OCA\OpenRegister\Service\Calculation\ReferringObject;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use OCA\OpenRegister\Service\Rules\ConditionOperandReader;
use OCA\OpenRegister\Service\Rules\ConditionTracer;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleEffect;
use OCA\OpenRegister\Service\Rules\RuleInventoryServiceInterface;
use OCA\OpenRegister\Service\Rules\RuleOrigin;
use OCA\OpenRegister\Service\Rules\RuleTargets;
use OCA\OpenRegister\Service\Rules\RuleTrialRequest;
use OCA\OpenRegister\Service\Rules\RuleTrialService;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use OCA\OpenRegister\Service\Rules\Support\RuleTrialEngine;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleTrialService::class)]
#[UsesClass(RuleTrialEngine::class)]
#[UsesClass(CalculationPayloadBuilder::class)]
#[UsesClass(CalculationEvaluator::class)]
#[UsesClass(ConditionDialect::class)]
#[UsesClass(ConditionTracer::class)]
#[UsesClass(ConditionOperandReader::class)]
#[UsesClass(RuleDescriptor::class)]
#[UsesClass(RuleEffect::class)]
#[UsesClass(RuleOrigin::class)]
#[UsesClass(RuleTargets::class)]
#[UsesClass(RuleTrialRequest::class)]
#[UsesClass(SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\PayloadBuildRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\ReferringObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionJudgement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleInventoryOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleTrace::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleTrialRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\AbsentOperand::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionOperators::class)]
class RuleTrialReferencesTest extends TestCase {

	/**
	 * The schema the case lives in: one reference to its case type, one calculation over it.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setSlug('case');
		$schema->setProperties(['caseType' => ['type' => 'string'], 'statutoryTerm' => ['type' => 'string']]);
		$schema->setConfiguration(
			[
				'x-openregister-references' => [
					'caseType' => ['mode' => 'relatedObject', 'schema' => 'caseType', 'field' => 'caseType'],
				],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * The calculation rule, declared on the schema, that reads the case type's term.
	 *
	 * @return RuleDescriptor
	 */
	private function rule(): RuleDescriptor {
		return new RuleDescriptor(
			origin: new RuleOrigin(kind: RuleVocabulary::KIND_CALCULATION, schemaSlug: 'case', key: 'statutoryTerm', source: 'schema'),
			label: 'statutoryTerm',
			effect: new RuleEffect(actions: [RuleVocabulary::ACTION_SET_VALUE], condition: ['prop' => '@ref.caseType.term'])
		);
	}//end rule()

	/**
	 * A trial service over a stored case and a reference resolver answering the given outcome.
	 *
	 * @param array{refs: array<string, mixed>, unresolved: list<string>} $outcome What the resolver answers.
	 * @param RuleDescriptor $rule The rule the schema declares.
	 *
	 * @return RuleTrialService
	 */
	private function trials(array $outcome, RuleDescriptor $rule): RuleTrialService {
		$references = $this->createMock(ReferenceResolver::class);
		$references->expects($this->once())->method('resolveReferences')->willReturnCallback(
			function (ReferringObject $referrer, array $declared) use ($outcome): array {
				$this->assertSame('ct-1', $referrer->payload['caseType']);
				$this->assertSame('5', (string)$referrer->register);
				$this->assertArrayHasKey('caseType', $declared);
				return $outcome;
			}
		);
		$payloads = new CalculationPayloadBuilder(
			references: $references,
			aggregates: $this->createMock(AggregateReferenceResolver::class)
		);

		$tables = $this->createMock(MagicMapperInterface::class);
		$tables->method('findInRegisterSchemaTable')->willReturnCallback(
			static function (): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid('case-1');
				$object->setRegister('5');
				$object->setObject(['caseType' => 'ct-1', 'statutoryTerm' => 'P8W']);
				return $object;
			}
		);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$inventory = $this->createMock(RuleInventoryServiceInterface::class);
		$inventory->method('find')->willReturn($rule);

		$evaluator = new CalculationEvaluator(placeholders: new PlaceholderResolver(userSession: $this->createMock(IUserSession::class)));
		$dialect = new ConditionDialect(ast: $evaluator);

		return new RuleTrialService(
			targets: new RuleTargets(
				rules: $inventory,
				catalog: new SchemaCatalog(registers: $registers, schemas: $this->createMock(SchemaMapperInterface::class), tables: $tables),
				objects: $this->createMock(ObjectOperationsInterface::class)
			),
			engine: new RuleTrialEngine(
				evaluator: $evaluator,
				tracer: new ConditionTracer(dialect: $dialect),
				dialect: $dialect,
				payloads: $payloads
			)
		);
	}//end trials()

	public function testACalculationOnAStoredObjectReadsTheResolvedReference(): void {
		$trials = $this->trials(outcome: ['refs' => ['caseType' => ['term' => 'P6W']], 'unresolved' => []], rule: $this->rule());

		$result = $trials->tryObject(new RuleTrialRequest($this->schema(), 'calculation:case:statutoryTerm'), new ObjectRef('dossiq', '3', 'case-1'));

		$this->assertTrue($result['ok']);
		$this->assertFalse($result['committed']);
		$this->assertSame('case-1', $result['objectUuid']);
		$this->assertSame(RuleVocabulary::VERDICT_FIRED, $result['trace']['verdict']);
		$this->assertSame(['statutoryTerm' => 'P6W'], $result['writes']);
	}//end testACalculationOnAStoredObjectReadsTheResolvedReference()

	public function testAnUnresolvedReferenceTheCalculationReadsKeepsTheStoredValue(): void {
		$trials = $this->trials(outcome: ['refs' => ['caseType' => null], 'unresolved' => ['caseType']], rule: $this->rule());

		$result = $trials->tryObject(new RuleTrialRequest($this->schema(), 'calculation:case:statutoryTerm'), new ObjectRef('dossiq', '3', 'case-1'));

		$this->assertFalse($result['ok']);
		$this->assertFalse($result['committed']);
		$this->assertSame([], $result['writes']);
		$this->assertSame(RuleVocabulary::VERDICT_ERROR, $result['trace']['verdict']);
		$this->assertSame('Reference caseType could not be resolved; the stored value was kept.', $result['trace']['message']);
	}//end testAnUnresolvedReferenceTheCalculationReadsKeepsTheStoredValue()

	public function testACalculationOverAnAbsentPropertyPromisesNoWrite(): void {
		$rule = new RuleDescriptor(
			origin: new RuleOrigin(kind: RuleVocabulary::KIND_CALCULATION, schemaSlug: 'case', key: 'statutoryTerm', source: 'schema'),
			label: 'statutoryTerm',
			effect: new RuleEffect(actions: [RuleVocabulary::ACTION_SET_VALUE], condition: ['prop' => 'extendedTerm'])
		);
		$trials = $this->trials(outcome: ['refs' => ['caseType' => ['term' => 'P6W']], 'unresolved' => []], rule: $rule);

		$result = $trials->tryObject(new RuleTrialRequest($this->schema(), 'calculation:case:statutoryTerm'), new ObjectRef('dossiq', '3', 'case-1'));

		$this->assertSame(RuleVocabulary::VERDICT_NO_MATCH, $result['trace']['verdict']);
		$this->assertSame('extendedTerm', $result['trace']['operand']);
		$this->assertSame('null', $result['trace']['operandValue']);
		$this->assertSame([], $result['writes']);
	}//end testACalculationOverAnAbsentPropertyPromisesNoWrite()

	public function testAConditionOnAStoredObjectReadsTheObjectAsStored(): void {
		$references = $this->createMock(ReferenceResolver::class);
		$references->expects($this->never())->method('resolveReferences');
		$condition = new RuleDescriptor(
			origin: new RuleOrigin(kind: RuleVocabulary::KIND_LIFECYCLE_CONDITION, schemaSlug: 'case', key: 'close', source: 'schema'),
			label: 'close',
			effect: new RuleEffect(condition: ['==' => [['var' => 'object.statutoryTerm'], 'P8W']])
		);
		$trials = $this->conditionTrials(references: $references, rule: $condition);

		$result = $trials->tryObject(new RuleTrialRequest($this->schema(), 'lifecycleCondition:case:close'), new ObjectRef('dossiq', '3', 'case-1'));

		$this->assertSame(RuleVocabulary::VERDICT_FIRED, $result['trace']['verdict']);
		$this->assertSame([], $result['writes']);
	}//end testAConditionOnAStoredObjectReadsTheObjectAsStored()

	/**
	 * A trial service whose payload builder must not be asked for references.
	 *
	 * @param ReferenceResolver $references The resolver, expecting no call.
	 * @param RuleDescriptor $rule The rule the schema declares.
	 *
	 * @return RuleTrialService
	 */
	private function conditionTrials(ReferenceResolver $references, RuleDescriptor $rule): RuleTrialService {
		$tables = $this->createMock(MagicMapperInterface::class);
		$tables->method('findInRegisterSchemaTable')->willReturnCallback(
			static function (): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid('case-1');
				$object->setObject(['caseType' => 'ct-1', 'statutoryTerm' => 'P8W']);
				return $object;
			}
		);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$inventory = $this->createMock(RuleInventoryServiceInterface::class);
		$inventory->method('find')->willReturn($rule);
		$evaluator = new CalculationEvaluator(placeholders: new PlaceholderResolver(userSession: $this->createMock(IUserSession::class)));
		$dialect = new ConditionDialect(ast: $evaluator);

		return new RuleTrialService(
			targets: new RuleTargets(
				rules: $inventory,
				catalog: new SchemaCatalog(registers: $registers, schemas: $this->createMock(SchemaMapperInterface::class), tables: $tables),
				objects: $this->createMock(ObjectOperationsInterface::class)
			),
			engine: new RuleTrialEngine(
				evaluator: $evaluator,
				tracer: new ConditionTracer(dialect: $dialect),
				dialect: $dialect,
				payloads: new CalculationPayloadBuilder(references: $references, aggregates: $this->createMock(AggregateReferenceResolver::class))
			)
		);
	}//end conditionTrials()
}//end class
