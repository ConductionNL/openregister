<?php

/**
 * A schema's dependent values, reversibility and review declarations are refused on save when they cannot hold.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\ProcessDeclarationRefusals;
use OCA\OpenRegister\Service\BulkJob\ReversibilityDeclarationException;
use OCA\OpenRegister\Service\Decision\ReviewDeclarationException;
use OCA\OpenRegister\Service\Rules\DependentValueDeclarationException;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ProcessDeclarationRefusals.
 */
class ProcessDeclarationRefusalsTest extends TestCase {

	/**
	 * A schema without declarations passes all three checks.
	 *
	 * @return void
	 */
	public function testASchemaWithoutDeclarationsPasses(): void {
		$refusals = new ProcessDeclarationRefusals();
		$schema   = new Schema();

		$refusals->checkDependentValues(schema: $schema);
		$refusals->checkReversibility(schema: $schema);
		$refusals->checkReview(schema: $schema);

		$this->addToAssertionCount(3);
	}//end testASchemaWithoutDeclarationsPasses()

	/**
	 * Sound declarations pass all three checks.
	 *
	 * @return void
	 */
	public function testSoundDeclarationsPass(): void {
		$schema = $this->schema(
			properties: $this->properties(controlledBy: 'zaaktype'),
			configuration: [
				'x-openregister-action' => ['zet' => ['kind' => 'write', 'reversible' => true]],
				'x-openregister-review' => ['ownership' => 'decider', 'supervisors' => ['admin'], 'hideOthers' => true],
			]
		);
		$refusals = new ProcessDeclarationRefusals();

		$refusals->checkDependentValues(schema: $schema);
		$refusals->checkReversibility(schema: $schema);
		$refusals->checkReview(schema: $schema);

		$this->addToAssertionCount(3);
	}//end testSoundDeclarationsPass()

	/**
	 * A dependent-value table naming an unknown controlling property is refused with its errors.
	 *
	 * @return void
	 */
	public function testAnUnsoundDependentValueTableIsRefused(): void {
		try {
			(new ProcessDeclarationRefusals())->checkDependentValues(schema: $this->schema(properties: $this->properties(controlledBy: 'zaakType')));
			$this->fail('The table was accepted.');
		} catch (DependentValueDeclarationException $refused) {
			$this->assertNotSame([], $refused->getErrors());
			$this->assertStringContainsString('zaakType', $refused->getErrors()[0]['message']);
		}
	}//end testAnUnsoundDependentValueTableIsRefused()

	/**
	 * A destroy declared reversible is refused with its error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md#scenario-a-destruction-is-not-declarable-as-reversible
	 */
	public function testAReversibleDestroyIsRefused(): void {
		$schema = $this->schema(configuration: ['x-openregister-action' => ['wis' => ['kind' => 'destroy', 'reversible' => true]]]);

		try {
			(new ProcessDeclarationRefusals())->checkReversibility(schema: $schema);
			$this->fail('The reversible destroy was accepted.');
		} catch (ReversibilityDeclarationException $refused) {
			$this->assertSame(['reversibility-irreversible-kind'], array_column($refused->getErrors(), 'code'));
			$this->assertStringContainsString('"wis"', $refused->getErrors()[0]['message'], 'the refusal names the action');
		}
	}//end testAReversibleDestroyIsRefused()

	/**
	 * A review ownership that is neither open nor decider is refused with its error.
	 *
	 * @return void
	 */
	public function testAnUnknownReviewOwnershipIsRefused(): void {
		$schema = $this->schema(configuration: ['x-openregister-review' => ['ownership' => 'iedereen']]);

		try {
			(new ProcessDeclarationRefusals())->checkReview(schema: $schema);
			$this->fail('The ownership was accepted.');
		} catch (ReviewDeclarationException $refused) {
			$this->assertSame(
				[['code' => 'review-ownership', 'message' => 'Ownership "iedereen" is not open or decider.']],
				$refused->getErrors()
			);
		}
	}//end testAnUnknownReviewOwnershipIsRefused()

	/**
	 * A real schema entity.
	 *
	 * @param array<string, mixed> $properties    The property definitions.
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema
	 */
	private function schema(array $properties=[], array $configuration=[]): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * Properties whose resultaat follows the named controlling property.
	 *
	 * @param string $controlledBy The controlling property the table names.
	 *
	 * @return array<string, mixed>
	 */
	private function properties(string $controlledBy): array {
		return [
			'zaaktype' => ['type' => 'string', 'enum' => ['bezwaar', 'klacht']],
			'resultaat' => [
				'type' => 'string',
				'enum' => ['gegrond', 'ongegrond', 'afgehandeld'],
				'x-openregister-dependent-values' => [
					'controlledBy' => $controlledBy,
					'allowed' => ['bezwaar' => ['gegrond', 'ongegrond'], 'klacht' => ['afgehandeld']],
				],
			],
		];
	}//end properties()
}//end class
