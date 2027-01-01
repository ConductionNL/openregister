<?php

/**
 * Golden tests for ComputedFieldHandler expression evaluation (sandbox, modes, casting).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Twig\MappingExtension;
use OCA\OpenRegister\Twig\MappingRuntimeLoader;
use OCA\OpenRegister\Twig\MappingTwigInstallerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * Pins rendered and cast values, evaluation-mode selection and the sandbox.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldCycleWalk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingExtension::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ComputedFieldEvaluationGoldenTest extends TestCase {

	/**
	 * Evaluate one computed property `out` against the input.
	 *
	 * @param string $expression The expression.
	 * @param array $input The object data.
	 *
	 * @return mixed The value of `out`.
	 */
	private function evaluate(string $expression, array $input = []): mixed {
		$schema = new Schema();
		$schema->setProperties(['out' => ['type' => 'string', 'computed' => ['expression' => $expression]]]);

		$result = $this->handler()->evaluateComputedFields($input, new ComputedPass(schema: $schema));
		$this->assertArrayHasKey('out', $result);

		return $result['out'];
	}//end evaluate()

	/**
	 * Build the handler.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return ComputedFieldHandler
	 */
	private function handler(?LoggerInterface $logger = null): ComputedFieldHandler {
		return new ComputedFieldHandler(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			mappingTwig: $this->mappingTwig(),
			logger: $logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end handler()

	/**
	 * Expressions and the value they yield.
	 *
	 * @return array<string, array{0: string, 1: array, 2: mixed}>
	 */
	public static function expressions(): array {
		return [
			'integer' => ['{{ a + 1 }}', ['a' => 41], 42],
			'negative integer' => ['{{ 0 - 3 }}', [], -3],
			'float' => ['{{ a / 2 }}', ['a' => 3], 1.5],
			'trimmed integer' => [' {{ a }} ', ['a' => '7'], 7],
			'exponent counts as integer' => ['1e3', [], 1000],
			'empty' => ['{{ missing }}', [], ''],
			'text' => ['{{ a }}-{{ b }}', ['a' => 'x', 'b' => 'y'], 'x-y'],
			'no autoescape' => ['{{ a }}', ['a' => '<b>&</b>'], '<b>&</b>'],
			'allowed filter' => ['{{ a|upper }}', ['a' => 'abc'], 'ABC'],
			'allowed function' => ['{{ max(a, 9) }}', ['a' => 3], 9],
			'allowed round filter' => ['{{ a|round }}', ['a' => 2.6], 3],
			'allowed date filter' => ["{{ '2020-01-02'|date('Y') }}", [], 2020],
			'disallowed filter' => ['{{ a|capitalize }}', ['a' => 'abc'], null],
			'disallowed tag' => ['{% set x = 1 %}{{ x }}', [], null],
			'disallowed function' => ['{{ cycle([1, 2], 0) }}', [], null],
			'syntax error' => ['{{ a ', ['a' => 1], null],
		];
	}//end expressions()

	/**
	 * Evaluate an expression.
	 *
	 * @param string $expression The expression.
	 * @param array $input The object data.
	 * @param mixed $expected The value.
	 *
	 * @return void
	 */
	#[DataProvider('expressions')]
	public function testExpression(string $expression, array $input, mixed $expected): void {
		$this->assertSame($expected, $this->evaluate($expression, $input));
	}//end testExpression()

	public function testAFailingExpressionIsLoggedAndNull(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringStartsWith('Computed field evaluation error: '),
			$this->callback(
				static fn (array $c): bool => $c['app'] === 'openregister' && $c['propertyName'] === 'out'
					&& $c['expression'] === '{{ a|capitalize }}' && is_string($c['error']) === true
			)
		);
		$schema = new Schema();
		$schema->setProperties(['out' => ['computed' => ['expression' => '{{ a|capitalize }}']]]);

		$this->assertSame(['a' => 'x', 'out' => null], $this->handler($logger)->evaluateComputedFields(
			['a' => 'x'],
			new ComputedPass(schema: $schema)
		));
	}//end testAFailingExpressionIsLoggedAndNull()

	/**
	 * A logger that expects one evaluation warning naming the property and the expression.
	 *
	 * @param string $property   The computed property.
	 * @param string $expression The expression that failed.
	 *
	 * @return LoggerInterface
	 */
	private function expectOneWarning(string $property, string $expression): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringStartsWith('Computed field evaluation error: '),
			$this->callback(
				static fn (array $c): bool => $c['propertyName'] === $property && $c['expression'] === $expression
					&& is_string($c['error']) === true && $c['error'] !== ''
			)
		);
		return $logger;
	}//end expectOneWarning()

	/**
	 * Dividing by zero gives null and a warning; the rest of the object is returned.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-division-by-zero
	 * @e2e computed-fields::division-by-zero
	 *
	 * @return void
	 */
	public function testDivisionByZeroIsNullAndLogged(): void {
		$schema = new Schema();
		$schema->setProperties(['gemiddelde' => ['computed' => ['expression' => '{{ total / count }}']]]);

		$this->assertSame(
			['total' => 10, 'count' => 0, 'gemiddelde' => null],
			$this->handler($this->expectOneWarning('gemiddelde', '{{ total / count }}'))->evaluateComputedFields(
				['total' => 10, 'count' => 0],
				new ComputedPass(schema: $schema)
			)
		);
	}//end testDivisionByZeroIsNullAndLogged()

	/**
	 * A Twig syntax error is caught: the value is null and the error is logged.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-syntax-error-in-twig-expression
	 * @e2e computed-fields::syntax-error-in-twig-expression
	 *
	 * @return void
	 */
	public function testASyntaxErrorIsNullAndLogged(): void {
		$schema = new Schema();
		$schema->setProperties(['dubbel' => ['computed' => ['expression' => '{{ bedrag * }}']]]);

		$this->assertSame(
			['bedrag' => 5, 'dubbel' => null],
			$this->handler($this->expectOneWarning('dubbel', '{{ bedrag * }}'))->evaluateComputedFields(
				['bedrag' => 5],
				new ComputedPass(schema: $schema)
			)
		);
	}//end testASyntaxErrorIsNullAndLogged()

	/**
	 * One failing computed field is null; a valid one beside it still computes.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-error-in-one-computed-field-does-not-affect-others
	 * @e2e computed-fields::error-in-one-computed-field-does-not-affect-others
	 *
	 * @return void
	 */
	public function testAFailingFieldDoesNotAffectAValidOne(): void {
		$schema = new Schema();
		$schema->setProperties([
			'a' => ['computed' => ['expression' => '{{ bedrag * 2 }}']],
			'b' => ['computed' => ['expression' => '{{ bedrag * }}']],
		]);

		$this->assertSame(
			['bedrag' => 4, 'a' => 8, 'b' => null],
			$this->handler($this->expectOneWarning('b', '{{ bedrag * }}'))->evaluateComputedFields(
				['bedrag' => 4],
				new ComputedPass(schema: $schema)
			)
		);
	}//end testAFailingFieldDoesNotAffectAValidOne()

	/**
	 * A computed field that references computed fields declared after it is evaluated after them,
	 * along the whole chain, and the object keeps its declared key order.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-valid-dependency-chain-is-not-flagged
	 *
	 * @return void
	 */
	public function testAFieldIsEvaluatedAfterTheComputedFieldsItReferences(): void {
		$schema = new Schema();
		$schema->setProperties([
			'total' => ['computed' => ['expression' => '{{ net + tax }}']],
			'tax' => ['computed' => ['expression' => '{{ net / 4 }}']],
			'net' => ['computed' => ['expression' => '{{ bedrag * 2 }}']],
			'label' => ['computed' => ['expression' => '{{ bedrag }}-x']],
		]);

		$result = $this->handler()->evaluateComputedFields(['bedrag' => 4], new ComputedPass(schema: $schema));

		$this->assertSame(['bedrag' => 4, 'total' => 10, 'tax' => 2, 'net' => 8, 'label' => '4-x'], $result);
		$this->assertSame(['bedrag', 'total', 'tax', 'net', 'label'], array_keys($result));
	}//end testAFieldIsEvaluatedAfterTheComputedFieldsItReferences()

	/**
	 * The default filter supplies a missing source property and the expression evaluates without error.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-missing-source-property-defaults-to-null
	 * @e2e computed-fields::missing-source-property-defaults-to-null
	 *
	 * @return void
	 */
	public function testTheDefaultFilterFillsAMissingSourceProperty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$schema = new Schema();
		$schema->setProperties(['totaal' => ['computed' => ['expression' => '{{ optionele_toeslag|default(0) + bedrag }}']]]);

		$this->assertSame(
			['bedrag' => 7, 'totaal' => 7],
			$this->handler($logger)->evaluateComputedFields(['bedrag' => 7], new ComputedPass(schema: $schema))
		);
	}//end testTheDefaultFilterFillsAMissingSourceProperty()

	/**
	 * The upper string filter is allowed in the sandbox.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-string-operations
	 * @e2e computed-fields::string-operations
	 *
	 * @return void
	 */
	public function testAnUpperFilterEvaluatesInTheSandbox(): void {
		$this->assertSame('JAN', $this->evaluate('{{ voornaam|upper }}', ['voornaam' => 'jan']));
	}//end testAnUpperFilterEvaluatesInTheSandbox()

	/**
	 * date_modify and date add six months to a date.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-date-operations
	 * @e2e computed-fields::date-operations
	 *
	 * @return void
	 */
	public function testDateModifyAndDateComputeADate(): void {
		$this->assertSame('2026-07-15', $this->evaluate("{{ ingangsdatum|date_modify('+6 months')|date('Y-m-d') }}", ['ingangsdatum' => '2026-01-15']));
	}//end testDateModifyAndDateComputeADate()

	/**
	 * round(2) rounds a product to two decimals.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-math-operations
	 * @e2e computed-fields::math-operations
	 *
	 * @return void
	 */
	public function testRoundRoundsToTwoDecimals(): void {
		$this->assertSame(120.99, $this->evaluate('{{ (bedrag * 1.21)|round(2) }}', ['bedrag' => 99.99]));
	}//end testRoundRoundsToTwoDecimals()

	/**
	 * A ternary on status answers Ja for actief.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-conditional-logic-using-twig-ternary
	 * @e2e computed-fields::conditional-logic-using-twig-ternary
	 *
	 * @return void
	 */
	public function testATernaryAnswersJaForActief(): void {
		$this->assertSame('Ja', $this->evaluate("{{ status == 'actief' ? 'Ja' : 'Nee' }}", ['status' => 'actief']));
	}//end testATernaryAnswersJaForActief()

	/**
	 * The raw filter is outside the security policy: the sandbox refuses it, the handler logs and returns null.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-disallowed-filter-is-blocked-by-sandbox
	 * @e2e computed-fields::disallowed-filter-is-blocked-by-sandbox
	 *
	 * @return void
	 */
	public function testTheRawFilterIsRefusedLoggedAndNull(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Filter "raw" is not allowed'),
			$this->callback(static fn (array $c): bool => $c['propertyName'] === 'out' && $c['expression'] === '{{ data|raw }}')
		);
		$schema = new Schema();
		$schema->setProperties(['out' => ['computed' => ['expression' => '{{ data|raw }}']]]);

		$this->assertSame(
			['data' => '<b>', 'out' => null],
			$this->handler($logger)->evaluateComputedFields(['data' => '<b>'], new ComputedPass(schema: $schema))
		);
	}//end testTheRawFilterIsRefusedLoggedAndNull()

	/**
	 * Multiplying a text by a number is a type mismatch: null and a logged error.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-type-mismatch-in-expression
	 * @e2e computed-fields::type-mismatch-in-expression
	 *
	 * @return void
	 */
	public function testATypeMismatchIsNullAndLogged(): void {
		$schema = new Schema();
		$schema->setProperties(['dubbel' => ['computed' => ['expression' => '{{ naam * 2 }}']]]);

		$this->assertSame(
			['naam' => 'jan', 'dubbel' => null],
			$this->handler($this->expectOneWarning('dubbel', '{{ naam * 2 }}'))->evaluateComputedFields(
				['naam' => 'jan'],
				new ComputedPass(schema: $schema)
			)
		);
	}//end testATypeMismatchIsNullAndLogged()

	public function testModesSelectionAndOrder(): void {
		$schema = new Schema();
		$schema->setProperties([
			'base' => ['type' => 'integer'],
			'first' => ['computed' => ['expression' => '{{ base * 2 }}']],
			'second' => ['computed' => ['expression' => '{{ first + 1 }}', 'evaluateOn' => 'save']],
			'onRead' => ['computed' => ['expression' => '{{ base }}r', 'evaluateOn' => 'read']],
			'blank' => ['computed' => ['expression' => '']],
			'zero' => ['computed' => ['expression' => '0']],
			'noExpression' => ['computed' => []],
			'notArray' => ['computed' => '{{ base }}'],
		]);
		$handler = $this->handler();

		$this->assertSame(
			['base' => 5, 'first' => 10, 'second' => 11],
			$handler->evaluateComputedFields(['base' => 5], new ComputedPass(schema: $schema))
		);
		$this->assertSame(['base' => 5, 'onRead' => '5r'], $handler->evaluateComputedFields(
			['base' => 5],
			new ComputedPass(schema: $schema, evaluateOn: 'read')
		));
		$this->assertSame(['first', 'second', 'blank', 'zero', 'noExpression'], $handler->getComputedPropertyNames($schema));
		$this->assertSame(['onRead'], $handler->getComputedPropertyNames($schema, 'read'));
		$this->assertSame([], $handler->getComputedPropertyNames($schema, 'other'));
		$this->assertTrue($handler->hasComputedProperties($schema));
	}//end testModesSelectionAndOrder()

	public function testWithoutComputedProperties(): void {
		$schema = new Schema();
		$schema->setProperties(['a' => ['type' => 'string'], 'b' => ['computed' => 'x'], 'c' => 'scalar']);
		$handler = $this->handler();

		$this->assertFalse($handler->hasComputedProperties($schema));
		$this->assertSame([], $handler->getComputedPropertyNames($schema));
		$this->assertSame(['a' => 1], $handler->evaluateComputedFields(['a' => 1], new ComputedPass(schema: $schema)));
		$this->assertFalse($handler->hasComputedProperties(new Schema()));
	}//end testWithoutComputedProperties()

	/**
	 * The mapping extension and a stand-in runtime loader, installed as before.
	 *
	 * @return MappingTwigInstallerInterface The installer.
	 */
	private function mappingTwig(): MappingTwigInstallerInterface {
		$installer = $this->createMock(MappingTwigInstallerInterface::class);
		$loader    = $this->createMock(MappingRuntimeLoader::class);
		$installer->method('installOn')->willReturnCallback(
			static function (Environment $twig) use ($loader): void {
				$twig->addExtension(new MappingExtension());
				$twig->addRuntimeLoader($loader);
			}
		);

		return $installer;
	}//end mappingTwig()
}//end class
