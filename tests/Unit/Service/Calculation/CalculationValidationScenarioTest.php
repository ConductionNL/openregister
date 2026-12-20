<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator;
use PHPUnit\Framework\TestCase;

/**
 * The calculation-annotation validation scenarios, each built from the spec's own Given and asserting its Then.
 */
class CalculationValidationScenarioTest extends TestCase {

	private CalculationAnnotationValidator $validator;

	protected function setUp(): void {
		$this->validator = new CalculationAnnotationValidator();
	}//end setUp()

	/**
	 * Error codes the validator returns for a schema.
	 *
	 * @param array<string, mixed> $schema The schema.
	 *
	 * @return array<int, string>
	 */
	private function codes(array $schema): array {
		return array_column($this->validator->validate($schema), 'code');
	}//end codes()

	/**
	 * A schema without the annotation key gives an empty error list.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-absent-annotation-produces-no-errors
	 * @e2e computed-fields::absent-annotation-produces-no-errors
	 *
	 * @return void
	 */
	public function testAbsentAnnotationProducesNoErrors(): void {
		$this->assertSame([], $this->validator->validate(['properties' => ['name' => ['type' => 'string']]]));
	}//end testAbsentAnnotationProducesNoErrors()

	/**
	 * A present but empty annotation is refused with calculations-empty.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-empty-annotation-is-rejected
	 * @e2e computed-fields::empty-annotation-is-rejected
	 *
	 * @return void
	 */
	public function testEmptyAnnotationIsRejected(): void {
		$this->assertContains('calculations-empty', $this->codes(['x-openregister-calculations' => [], 'properties' => []]));
	}//end testEmptyAnnotationIsRejected()

	/**
	 * A type outside the allowed set and a missing expression are each reported for their calculation.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-bad-type-or-missing-expression-is-reported-per-calculation
	 * @e2e computed-fields::bad-type-or-missing-expression-is-reported-per-calculation
	 *
	 * @return void
	 */
	public function testBadTypeOrMissingExpressionIsReportedPerCalculation(): void {
		$badType = $this->validator->validate(['x-openregister-calculations' => ['a' => ['type' => 'object', 'expression' => 1]], 'properties' => []]);
		$this->assertSame(['calculation-bad-type'], array_column($badType, 'code'));
		$this->assertStringContainsString('"a"', $badType[0]['message']);

		$noExpression = $this->validator->validate(['x-openregister-calculations' => ['b' => ['type' => 'integer']], 'properties' => []]);
		$this->assertSame(['calculation-no-expression'], array_column($noExpression, 'code'));
		$this->assertStringContainsString('"b"', $noExpression[0]['message']);
	}//end testBadTypeOrMissingExpressionIsReportedPerCalculation()

	/**
	 * An unknown property is reported; a sibling calculation name is accepted.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-unknown-property-reference-is-reported
	 * @e2e computed-fields::unknown-property-reference-is-reported
	 *
	 * @return void
	 */
	public function testUnknownPropertyReferenceIsReported(): void {
		$unknown = ['x-openregister-calculations' => ['x' => ['type' => 'integer', 'expression' => ['prop' => 'doesNotExist']]], 'properties' => []];
		$this->assertSame(['calculation-prop-unknown'], $this->codes($unknown));

		$sibling = ['x-openregister-calculations' => [
			'base' => ['type' => 'integer', 'expression' => 1],
			'x'    => ['type' => 'integer', 'expression' => ['prop' => 'base']],
		], 'properties' => []];
		$this->assertSame([], $this->codes($sibling));
	}//end testUnknownPropertyReferenceIsReported()

	/**
	 * A dotted reference is checked on its first segment only.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-dotted-property-reference-is-checked-on-its-first-segment
	 * @e2e computed-fields::a-dotted-property-reference-is-checked-on-its-first-segment
	 *
	 * @return void
	 */
	public function testADottedPropertyReferenceIsCheckedOnItsFirstSegment(): void {
		$properties = ['publishedValues' => ['type' => 'object']];
		$known      = ['x-openregister-calculations' => ['x' => ['type' => 'string', 'expression' => ['prop' => 'publishedValues.cpvCodes.label']]], 'properties' => $properties];
		$this->assertSame([], $this->codes($known));

		$unknown = ['x-openregister-calculations' => ['x' => ['type' => 'string', 'expression' => ['prop' => 'nope.value']]], 'properties' => $properties];
		$this->assertSame(['calculation-prop-unknown'], $this->codes($unknown));
	}//end testADottedPropertyReferenceIsCheckedOnItsFirstSegment()

	/**
	 * An unknown @self field is refused and the message lists the allowed system fields.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-unknown-self-field-is-reported
	 * @e2e computed-fields::unknown-self-field-is-reported
	 *
	 * @return void
	 */
	public function testUnknownSelfFieldIsReported(): void {
		$schema = ['x-openregister-calculations' => ['x' => ['type' => 'string', 'expression' => ['prop' => '@self.secret']]], 'properties' => []];
		$errors = $this->validator->validate($schema);
		$this->assertSame(['calculation-self-unknown'], array_column($errors, 'code'));
		$this->assertStringContainsString('created', $errors[0]['message']);
	}//end testUnknownSelfFieldIsReported()

	/**
	 * Two calculations reading each other are refused with a cycle path naming both.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-calculation-cycle-is-detected
	 * @e2e computed-fields::calculation-cycle-is-detected
	 *
	 * @return void
	 */
	public function testCalculationCycleIsDetected(): void {
		$schema = ['x-openregister-calculations' => [
			'a' => ['type' => 'integer', 'expression' => ['prop' => 'b']],
			'b' => ['type' => 'integer', 'expression' => ['prop' => 'a']],
		], 'properties' => []];
		$errors = $this->validator->validate($schema);
		$this->assertSame(['calculation-cycle'], array_column($errors, 'code'));
		$this->assertMatchesRegularExpression('/a -> b -> a|b -> a -> b/', $errors[0]['message']);
	}//end testCalculationCycleIsDetected()

	/**
	 * dateDiff needs from, to and unit, and a literal unit must be a supported one.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-datediff-argument-dict-is-validated
	 * @e2e computed-fields::datediff-argument-dict-is-validated
	 *
	 * @return void
	 */
	public function testDateDiffArgumentDictIsValidated(): void {
		$properties = ['d' => ['type' => 'string']];
		$build      = static fn (mixed $args): array => ['x-openregister-calculations' => ['x' => ['type' => 'integer', 'expression' => ['dateDiff' => $args]]], 'properties' => $properties];

		$this->assertSame(['calculation-dateDiff-missing-keys'], $this->codes($build(['from' => ['prop' => 'd'], 'unit' => 'days'])));
		$this->assertSame(['calculation-dateDiff-invalid-unit'], $this->codes($build(['from' => ['prop' => 'd'], 'to' => ['prop' => 'd'], 'unit' => 'fortnights'])));
		$this->assertSame([], $this->codes($build(['from' => ['prop' => 'd'], 'to' => ['prop' => 'd'], 'unit' => 'days'])));
	}//end testDateDiffArgumentDictIsValidated()

	/**
	 * A materialised calculation without a property of its name is refused, and with one it validates.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-calculation-whose-name-has-no-matching-property-is-rejected
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-calculation-whose-name-matches-a-declared-property-validates
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-previously-silently-dropped-calculation-output-is-now-caught-at-save-time
	 * @e2e computed-fields::a-calculation-whose-name-has-no-matching-property-is-rejected
	 * @e2e computed-fields::a-calculation-whose-name-matches-a-declared-property-validates
	 * @e2e computed-fields::a-previously-silently-dropped-calculation-output-is-now-caught-at-save-time
	 *
	 * @return void
	 */
	public function testAMaterialisedCalculationNeedsAPropertyOfItsName(): void {
		$calculation = ['total' => ['type' => 'number', 'materialise' => true, 'expression' => ['+' => [1, 2]]]];

		$missing = $this->validator->validate(['x-openregister-calculations' => $calculation, 'properties' => []]);
		$this->assertSame(['calculation-output-not-in-properties'], array_column($missing, 'code'));
		$this->assertStringContainsString('"total"', $missing[0]['message']);

		$declared = ['x-openregister-calculations' => $calculation, 'properties' => ['total' => ['type' => 'number']]];
		$this->assertSame([], $this->validator->validate($declared));
	}//end testAMaterialisedCalculationNeedsAPropertyOfItsName()
}//end class
