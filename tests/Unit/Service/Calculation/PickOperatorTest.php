<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pick operator, through the real evaluator.
 *
 * The fixture is a tender case whose procedure facts are answered properties,
 * a list of {name, value}, and the values its contract notice published.
 *
 * @spec openspec/changes/calculation-pick-operator/specs/computed-fields/spec.md
 */
class PickOperatorTest extends TestCase {

	private const CASE = [
		'properties' => [
			['name' => 'procedureSoort', 'value' => 'Europees openbaar, diensten'],
			['name' => 'geraamdeWaarde', 'value' => '€ 1.840.000 over 4 jaar'],
			['name' => 'cpv', 'value' => '77310000'],
			['name' => 'leeg'],
		],
		'published' => [
			['name' => 'geraamdeWaarde', 'value' => '€ 1.500.000 over 4 jaar'],
			['name' => 'cpv', 'value' => '77310000'],
		],
	];

	private CalculationEvaluator $eval;

	protected function setUp(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->eval = new CalculationEvaluator(new PlaceholderResolver($session));
	}

	/**
	 * Pick the value of an answered property by name from a list property.
	 *
	 * @param string $list The list property.
	 * @param mixed  $name The name to match.
	 *
	 * @return array<string, mixed>
	 */
	private function answer(string $list, mixed $name): array {
		return ['pick' => ['from' => ['prop' => $list], 'where' => 'name', 'equals' => $name, 'take' => 'value']];
	}

	public function testAnAnsweredPropertyIsReadByName(): void {
		$this->assertSame('€ 1.840.000 over 4 jaar', $this->eval->evaluate(self::CASE, $this->answer('properties', 'geraamdeWaarde')));
		$this->assertSame('Europees openbaar, diensten', $this->eval->evaluate(self::CASE, $this->answer('properties', 'procedureSoort')));
	}

	public function testWithoutTakeTheWholeItemIsReturned(): void {
		$this->assertSame(
			['name' => 'cpv', 'value' => '77310000'],
			$this->eval->evaluate(self::CASE, ['pick' => ['from' => ['prop' => 'properties'], 'where' => 'name', 'equals' => 'cpv']])
		);
	}

	public function testTheLiveValueComparesWithThePublishedOne(): void {
		$changed = fn (string $name): bool => $this->eval->evaluate(self::CASE, ['ne' => [$this->answer('properties', $name), $this->answer('published', $name)]]);
		$this->assertTrue($changed('geraamdeWaarde'));
		$this->assertFalse($changed('cpv'));
	}

	public function testTheValueToMatchIsAnExpression(): void {
		$object = self::CASE + ['field' => 'cpv'];
		$this->assertSame('77310000', $this->eval->evaluate($object, $this->answer('properties', ['prop' => 'field'])));
	}

	public function testTheFirstMatchWins(): void {
		$object = ['rows' => [['k' => 'a', 'v' => 1], ['k' => 'a', 'v' => 2]]];
		$this->assertSame(1, $this->eval->evaluate($object, ['pick' => ['from' => ['prop' => 'rows'], 'where' => 'k', 'equals' => 'a', 'take' => 'v']]));
	}

	public function testNothingMatchingYieldsNull(): void {
		$this->assertNull($this->eval->evaluate(self::CASE, $this->answer('properties', 'drempel')));
		$this->assertNull($this->eval->evaluate(self::CASE, $this->answer('properties', 'leeg')));
		$this->assertNull($this->eval->evaluate(['rows' => []], $this->answer('rows', 'x')));
	}

	public function testANullListYieldsNull(): void {
		$this->assertNull($this->eval->evaluate([], $this->answer('properties', 'cpv')));
	}

	public function testItemsThatAreNotObjectsAreSkipped(): void {
		$object = ['rows' => ['cpv', null, 7, ['name' => 'cpv', 'value' => 'x']]];
		$this->assertSame('x', $this->eval->evaluate($object, $this->answer('rows', 'cpv')));
	}

	public function testDatesMatchAsEqDoes(): void {
		$object = ['rows' => [['on' => '2026-12-03T00:00:00+00:00', 'v' => 'hit']]];
		$this->assertSame('hit', $this->eval->evaluate($object, ['pick' => ['from' => ['prop' => 'rows'], 'where' => 'on', 'equals' => '2026-12-03', 'take' => 'v']]));
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformed(): array {
		return [
			'a list operand' => [[['prop' => 'properties'], 'name', 'cpv']],
			'a scalar operand' => ['properties'],
			'no from' => [['where' => 'name', 'equals' => 'cpv']],
			'no equals' => [['from' => ['prop' => 'properties'], 'where' => 'name']],
			'no where' => [['from' => ['prop' => 'properties'], 'equals' => 'cpv']],
			'an empty where' => [['from' => ['prop' => 'properties'], 'where' => '', 'equals' => 'cpv']],
			'a where that is an expression' => [['from' => ['prop' => 'properties'], 'where' => ['prop' => 'x'], 'equals' => 'cpv']],
			'an empty take' => [['from' => ['prop' => 'properties'], 'where' => 'name', 'equals' => 'cpv', 'take' => '']],
			'an unknown key' => [['from' => ['prop' => 'properties'], 'where' => 'name', 'equals' => 'cpv', 'default' => 1]],
		];
	}

	#[DataProvider('malformed')]
	public function testAMalformedOperandIsRefused(mixed $args): void {
		$this->expectException(EvaluationException::class);
		$this->eval->evaluate(self::CASE, ['pick' => $args]);
	}

	public function testAFromThatIsNotAListIsRefused(): void {
		$this->expectException(EvaluationException::class);
		$this->eval->evaluate(['one' => ['name' => 'cpv', 'value' => 'x']], $this->answer('one', 'cpv'));
	}

	public function testTheEvaluatorDerivesTheListAsADependency(): void {
		$this->assertSame(['properties', 'field'], $this->eval->referencedProperties($this->answer('properties', ['prop' => 'field'])));
	}

	public function testTheValidatorAcceptsAPick(): void {
		$errors = (new CalculationAnnotationValidator())->validate([
			'x-openregister-calculations' => [
				'geraamdeWaardeGewijzigd' => [
					'type' => 'boolean',
					'expression' => ['ne' => [$this->answer('properties', 'geraamdeWaarde'), $this->answer('published', 'geraamdeWaarde')]],
				],
			],
			'properties' => ['properties' => ['type' => 'array'], 'published' => ['type' => 'array']],
		]);
		$this->assertSame([], $errors);
	}

	public function testTheOperatorIsInTheCatalogue(): void {
		$this->assertSame('dict', CalculationEvaluator::operators()['pick']['arity']);
		$this->assertSame(['from', 'where', 'equals', 'take'], CalculationEvaluator::operators()['pick']['operands']);
	}
}
