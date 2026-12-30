<?php

/**
 * Scenario tests for the save, read and demand passes of the computed-field handler.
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
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Twig\MappingExtension;
use OCA\OpenRegister\Twig\MappingRuntimeLoader;
use OCA\OpenRegister\Twig\MappingTwigInstallerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * Each pass scenario with the spec's own field names and values.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingExtension::class)]
class ComputedFieldPassScenarioTest extends TestCase {

	/**
	 * Run one pass over a schema.
	 *
	 * @param array<string, mixed> $properties The schema properties.
	 * @param array<string, mixed> $data       The object data.
	 * @param string               $evaluateOn The pass: save, read or demand.
	 *
	 * @return array<string, mixed> The data after the pass.
	 */
	private function pass(array $properties, array $data, string $evaluateOn = 'save'): array {
		$schema = new Schema();
		$schema->setProperties($properties);

		$handler = new ComputedFieldHandler(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			mappingTwig: $this->mappingTwig(),
			logger: $this->createMock(LoggerInterface::class)
		);

		return $handler->evaluateComputedFields($data, new ComputedPass(schema: $schema, evaluateOn: $evaluateOn));
	}//end pass()

	/**
	 * Properties of the personen schema with a computed full name.
	 *
	 * @return array<string, mixed>
	 */
	private static function personen(): array {
		return [
			'voornaam'      => ['type' => 'string'],
			'achternaam'    => ['type' => 'string'],
			'volledigeNaam' => ['type' => 'string', 'computed' => ['expression' => '{{ voornaam }} {{ achternaam }}', 'evaluateOn' => 'save']],
		];
	}//end personen()

	/**
	 * Creating an object stores the computed full name next to its sources.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-compute-and-persist-value-on-object-creation
	 * @e2e computed-fields::compute-and-persist-value-on-object-creation
	 *
	 * @return void
	 */
	public function testComputeAndPersistValueOnObjectCreation(): void {
		$stored = $this->pass(self::personen(), ['voornaam' => 'Jan', 'achternaam' => 'de Vries']);
		$this->assertSame('Jan de Vries', $stored['volledigeNaam']);
		$this->assertSame('Jan', $stored['voornaam']);
	}//end testComputeAndPersistValueOnObjectCreation()

	/**
	 * Changing the last name on an existing object re-evaluates the full name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-recompute-value-on-object-update
	 * @e2e computed-fields::recompute-value-on-object-update
	 *
	 * @return void
	 */
	public function testRecomputeValueOnObjectUpdate(): void {
		$existing = ['voornaam' => 'Jan', 'achternaam' => 'de Vries', 'volledigeNaam' => 'Jan de Vries'];
		$updated  = $this->pass(self::personen(), ['achternaam' => 'van Dijk'] + $existing);
		$this->assertSame('Jan van Dijk', $updated['volledigeNaam']);
	}//end testRecomputeValueOnObjectUpdate()

	/**
	 * A value sent for a save-time computed field is replaced by the computed result.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-user-provided-value-for-save-time-computed-field-is-overwritten
	 * @e2e computed-fields::user-provided-value-for-save-time-computed-field-is-overwritten
	 *
	 * @return void
	 */
	public function testUserProvidedValueForSaveTimeComputedFieldIsOverwritten(): void {
		$properties = [
			'bedrag'          => ['type' => 'number'],
			'btw_percentage'  => ['type' => 'number'],
			'bedrag_incl_btw' => ['type' => 'number', 'computed' => ['expression' => '{{ bedrag * (1 + btw_percentage / 100) }}', 'evaluateOn' => 'save']],
		];
		$stored = $this->pass($properties, ['bedrag' => 10000, 'btw_percentage' => 21, 'bedrag_incl_btw' => 99999]);
		$this->assertEquals(12100, $stored['bedrag_incl_btw']);
		$this->assertIsNumeric($stored['bedrag_incl_btw']);
	}//end testUserProvidedValueForSaveTimeComputedFieldIsOverwritten()

	/**
	 * A read-time field is computed fresh on the read pass.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-compute-value-at-read-time
	 * @e2e computed-fields::compute-value-at-read-time
	 *
	 * @return void
	 */
	public function testComputeValueAtReadTime(): void {
		$properties = [
			'aantal' => ['type' => 'integer'],
			'dubbel' => ['type' => 'integer', 'computed' => ['expression' => '{{ aantal * 2 }}', 'evaluateOn' => 'read']],
		];
		$this->assertSame(8, $this->pass($properties, ['aantal' => 4], 'read')['dubbel']);
		$this->assertSame(10, $this->pass($properties, ['aantal' => 5], 'read')['dubbel']);
	}//end testComputeValueAtReadTime()

	/**
	 * The save pass leaves a read-time field out of the data that is persisted.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-read-time-computed-field-is-not-stored-in-the-database
	 * @e2e computed-fields::read-time-computed-field-is-not-stored-in-the-database
	 *
	 * @return void
	 */
	public function testReadTimeComputedFieldIsNotStoredInTheDatabase(): void {
		$properties = [
			'aantal' => ['type' => 'integer'],
			'dubbel' => ['type' => 'integer', 'computed' => ['expression' => '{{ aantal * 2 }}', 'evaluateOn' => 'read']],
		];
		$stored = $this->pass($properties, ['aantal' => 4], 'save');
		$this->assertSame(['aantal' => 4], $stored);
		$this->assertArrayNotHasKey('dubbel', $stored);
	}//end testReadTimeComputedFieldIsNotStoredInTheDatabase()

	/**
	 * A demand-mode field appears in neither the save nor the read pass.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-demand-mode-field-excluded-by-default
	 * @e2e computed-fields::demand-mode-field-excluded-by-default
	 *
	 * @return void
	 */
	public function testDemandModeFieldExcludedByDefault(): void {
		$properties = [
			'score'            => ['type' => 'integer'],
			'gemiddelde_score' => ['type' => 'number', 'computed' => ['expression' => '{{ score / 2 }}', 'evaluateOn' => 'demand']],
		];
		$this->assertArrayNotHasKey('gemiddelde_score', $this->pass($properties, ['score' => 8], 'save'));
		$this->assertArrayNotHasKey('gemiddelde_score', $this->pass($properties, ['score' => 8], 'read'));
	}//end testDemandModeFieldExcludedByDefault()

	/**
	 * The demand pass evaluates the field and includes it.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-demand-mode-field-included-when-requested
	 * @e2e computed-fields::demand-mode-field-included-when-requested
	 *
	 * @return void
	 */
	public function testDemandModeFieldIncludedWhenRequested(): void {
		$properties = [
			'score'            => ['type' => 'integer'],
			'gemiddelde_score' => ['type' => 'number', 'computed' => ['expression' => '{{ score / 2 }}', 'evaluateOn' => 'demand']],
		];
		$this->assertEquals(4, $this->pass($properties, ['score' => 8], 'demand')['gemiddelde_score']);
	}//end testDemandModeFieldIncludedWhenRequested()

	/**
	 * All three source fields are in the Twig context.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-reference-multiple-fields-in-one-expression
	 * @e2e computed-fields::reference-multiple-fields-in-one-expression
	 *
	 * @return void
	 */
	public function testReferenceMultipleFieldsInOneExpression(): void {
		$properties = [
			'aantal'         => ['type' => 'integer'],
			'prijs_per_stuk' => ['type' => 'number'],
			'korting'        => ['type' => 'number'],
			'totaal'         => ['type' => 'number', 'computed' => ['expression' => '{{ (aantal * prijs_per_stuk) - korting }}']],
		];
		$this->assertEquals(450, $this->pass($properties, ['aantal' => 5, 'prijs_per_stuk' => 100, 'korting' => 50])['totaal']);
	}//end testReferenceMultipleFieldsInOneExpression()

	/**
	 * A computed field reading an earlier computed field sees its value: 500, then 450.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-computed-field-references-another-computed-field
	 * @e2e computed-fields::computed-field-references-another-computed-field
	 *
	 * @return void
	 */
	public function testComputedFieldReferencesAnotherComputedField(): void {
		$properties = [
			'aantal'         => ['type' => 'integer'],
			'prijs_per_stuk' => ['type' => 'number'],
			'korting'        => ['type' => 'number'],
			'subtotaal'      => ['type' => 'number', 'computed' => ['expression' => '{{ aantal * prijs_per_stuk }}']],
			'totaal'         => ['type' => 'number', 'computed' => ['expression' => '{{ subtotaal - korting }}']],
		];
		$stored = $this->pass($properties, ['aantal' => 5, 'prijs_per_stuk' => 100, 'korting' => 50]);
		$this->assertEquals(500, $stored['subtotaal']);
		$this->assertEquals(450, $stored['totaal']);
	}//end testComputedFieldReferencesAnotherComputedField()

	/**
	 * A computed attribute with no expression is skipped and adds no key.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-reject-a-computed-attribute-without-an-expression
	 * @e2e computed-fields::reject-a-computed-attribute-without-an-expression
	 *
	 * @return void
	 */
	public function testRejectAComputedAttributeWithoutAnExpression(): void {
		$properties = ['naam' => ['type' => 'string'], 'leeg' => ['type' => 'string', 'computed' => []]];
		$this->assertSame(['naam' => 'x'], $this->pass($properties, ['naam' => 'x']));
	}//end testRejectAComputedAttributeWithoutAnExpression()

	/**
	 * A numeric expression is cast to a number, not left as text.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-define-a-computed-property-with-numeric-calculation
	 * @e2e computed-fields::define-a-computed-property-with-numeric-calculation
	 *
	 * @return void
	 */
	public function testDefineAComputedPropertyWithNumericCalculation(): void {
		$properties = [
			'bedrag'          => ['type' => 'number'],
			'btw_percentage'  => ['type' => 'number'],
			'bedrag_incl_btw' => ['type' => 'number', 'computed' => ['expression' => '{{ bedrag * (1 + btw_percentage / 100) }}']],
		];
		$value = $this->pass($properties, ['bedrag' => 100, 'btw_percentage' => 21])['bedrag_incl_btw'];
		$this->assertTrue(is_int($value) || is_float($value));
		$this->assertEquals(121, $value);
	}//end testDefineAComputedPropertyWithNumericCalculation()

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
