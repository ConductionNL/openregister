<?php

/**
 * Scenario tests for missing sources, cycles and self-reads in computed fields.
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

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Twig\MappingExtension;
use OCA\OpenRegister\Twig\MappingRuntimeLoader;
use OCA\OpenRegister\Twig\MappingTwigInstallerInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * Each scenario with the spec's own expressions, asserting values, null results and warnings.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingExtension::class)]
class ComputedFieldSafetyScenarioTest extends TestCase {

	/**
	 * Evaluate the save pass over a schema.
	 *
	 * @param array<string, mixed> $properties The schema properties.
	 * @param array<string, mixed> $data       The object data.
	 * @param LoggerInterface|null $logger     The logger to inject.
	 *
	 * @return array<string, mixed> The data after the pass.
	 */
	private function evaluate(array $properties, array $data, ?LoggerInterface $logger = null): array {
		$schema = new Schema();
		$schema->setProperties($properties);

		$handler = new ComputedFieldHandler(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			mappingTwig: $this->mappingTwig(),
			logger: $logger ?? $this->createMock(LoggerInterface::class)
		);

		return $handler->evaluateComputedFields($data, new ComputedPass(schema: $schema));
	}//end evaluate()

	/**
	 * A computed property definition.
	 *
	 * @param string $expression The Twig expression.
	 *
	 * @return array<string, mixed>
	 */
	private static function computed(string $expression): array {
		return ['type' => 'number', 'computed' => ['expression' => $expression]];
	}//end computed()

	/**
	 * A source that is not in the data reads as nothing, so the result is empty.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-reference-to-non-existent-property
	 * @e2e computed-fields::reference-to-non-existent-property
	 *
	 * @return void
	 */
	public function testReferenceToNonExistentProperty(): void {
		$stored = $this->evaluate(['x' => self::computed('{{ nonExistentField * 2 }}')], []);
		$this->assertContains($stored['x'], [null, '', 0]);
	}//end testReferenceToNonExistentProperty()

	/**
	 * A field reading itself ends as null with one circular-dependency warning.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-direct-self-reference
	 * @e2e computed-fields::direct-self-reference
	 *
	 * @return void
	 */
	public function testDirectSelfReference(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('Circular dependency detected'), $this->anything());

		$stored = $this->evaluate(['a' => self::computed('{{ a + 1 }}')], ['a' => 5], $logger);
		$this->assertNull($stored['a']);
	}//end testDirectSelfReference()

	/**
	 * Two fields reading each other both end as null and the warning names the cycle.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-indirect-circular-reference-a-depends-on-b-b-depends-on-a
	 * @e2e computed-fields::indirect-circular-reference-a-depends-on-b-b-depends-on-a
	 *
	 * @return void
	 */
	public function testIndirectCircularReference(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd($this->stringContains('a -> b -> a')),
			$this->callback(static fn (array $context): bool => $context['cycle'] === ['a', 'b', 'a'])
		);

		$stored = $this->evaluate(['a' => self::computed('{{ b * 2 }}'), 'b' => self::computed('{{ a + 1 }}')], [], $logger);
		$this->assertNull($stored['a']);
		$this->assertNull($stored['b']);
	}//end testIndirectCircularReference()

	/**
	 * A chain subtotaal then totaal is no cycle and evaluates in that order.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-valid-dependency-chain-is-not-flagged
	 * @e2e computed-fields::valid-dependency-chain-is-not-flagged
	 *
	 * @return void
	 */
	public function testValidDependencyChainIsNotFlagged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$properties = [
			'aantal'    => ['type' => 'integer'],
			'prijs'     => ['type' => 'number'],
			'subtotaal' => self::computed('{{ aantal * prijs }}'),
			'totaal'    => self::computed('{{ subtotaal + 1 }}'),
		];
		$schema = new Schema();
		$schema->setProperties($properties);
		$handler = new ComputedFieldHandler(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			mappingTwig: $this->mappingTwig(),
			logger: $logger
		);
		$this->assertSame([], $handler->detectCircularDependencies($schema));

		$stored = $this->evaluate($properties, ['aantal' => 2, 'prijs' => 10], $logger);
		$this->assertEquals(20, $stored['subtotaal']);
		$this->assertEquals(21, $stored['totaal']);
	}//end testValidDependencyChainIsNotFlagged()

	/**
	 * An import row without the last name computes "Piet " with the empty source.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-import-with-missing-source-fields-for-computed-expression
	 * @e2e computed-fields::import-with-missing-source-fields-for-computed-expression
	 *
	 * @return void
	 */
	public function testImportWithMissingSourceFieldsForComputedExpression(): void {
		$properties = [
			'voornaam'      => ['type' => 'string'],
			'achternaam'    => ['type' => 'string'],
			'volledigeNaam' => ['type' => 'string', 'computed' => ['expression' => '{{ voornaam }} {{ achternaam }}']],
		];
		$stored = $this->evaluate($properties, ['voornaam' => 'Piet']);
		$this->assertStringStartsWith('Piet', (string)$stored['volledigeNaam']);
		$this->assertSame('Piet', trim((string)$stored['volledigeNaam']));
	}//end testImportWithMissingSourceFieldsForComputedExpression()

	/**
	 * An imported value for a computed column is replaced by the computed one.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-import-ignores-computed-field-values
	 * @e2e computed-fields::import-ignores-computed-field-values
	 *
	 * @return void
	 */
	public function testImportIgnoresComputedFieldValues(): void {
		$properties = [
			'voornaam'      => ['type' => 'string'],
			'achternaam'    => ['type' => 'string'],
			'volledigeNaam' => ['type' => 'string', 'computed' => ['expression' => '{{ voornaam }} {{ achternaam }}']],
		];
		$row    = ['voornaam' => 'Piet', 'achternaam' => 'Jansen', 'volledigeNaam' => 'Imported Value'];
		$stored = $this->evaluate($properties, $row);
		$this->assertSame('Piet Jansen', $stored['volledigeNaam']);
	}//end testImportIgnoresComputedFieldValues()

	/**
	 * A materialised calculation may read its own stored value: no cycle, today filled in when absent, stored value kept.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-materialised-calculation-may-read-its-own-stored-value
	 * @e2e computed-fields::a-materialised-calculation-may-read-its-own-stored-value
	 *
	 * @return void
	 */
	public function testAMaterialisedCalculationMayReadItsOwnStoredValue(): void {
		$expression = ['coalesce' => [['prop' => 'startDate'], ['now' => []]]];
		$schema     = [
			'x-openregister-calculations' => ['startDate' => ['type' => 'date', 'materialise' => true, 'expression' => $expression]],
			'properties'                  => ['startDate' => ['type' => 'string']],
		];
		$this->assertSame([], (new CalculationAnnotationValidator())->validate($schema));

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$evaluator = new CalculationEvaluator(new PlaceholderResolver($session));
		$this->assertSame('2026-01-05', $evaluator->evaluate(['startDate' => '2026-01-05'], $expression));
		$this->assertNotNull($evaluator->evaluate([], $expression));
	}//end testAMaterialisedCalculationMayReadItsOwnStoredValue()

	/**
	 * A stored self-read inside a real cycle a to b to a is still refused.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-stored-self-read-inside-a-real-cycle-is-still-refused
	 * @e2e computed-fields::a-stored-self-read-inside-a-real-cycle-is-still-refused
	 *
	 * @return void
	 */
	public function testAStoredSelfReadInsideARealCycleIsStillRefused(): void {
		$schema = [
			'x-openregister-calculations' => [
				'a' => ['type' => 'string', 'materialise' => true, 'expression' => ['coalesce' => [['prop' => 'a'], ['prop' => 'b']]]],
				'b' => ['type' => 'string', 'materialise' => true, 'expression' => ['prop' => 'a']],
			],
			'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string']],
		];
		$errors = (new CalculationAnnotationValidator())->validate($schema);
		$this->assertSame(['calculation-cycle'], array_column($errors, 'code'));
		$this->assertStringContainsString('a -> b -> a', $errors[0]['message']);
	}//end testAStoredSelfReadInsideARealCycleIsStillRefused()

	/**
	 * The mapping extension and a stand-in runtime loader.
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
