<?php

/**
 * Save-time refusal of a malformed processing annotation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the save-time refusal of a malformed `x-openregister-processing` annotation.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\ProcessingAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class SchemaProcessingAnnotationRefusalTest extends TestCase {

	/**
	 * A schema carrying the given configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema The schema.
	 */
	private static function schemaWith(array $configuration): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schemaWith()

	/**
	 * The refusals under test.
	 *
	 * @return RecordAnnotationRefusals The checks.
	 */
	private function checks(): RecordAnnotationRefusals {
		return new RecordAnnotationRefusals();
	}//end checks()

	/**
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-malformed-annotation-rejected-at-save-time
	 */
	public function testAnUnknownLegalBasisFailsTheSaveAndNamesTheField(): void {
		$schema = self::schemaWith(
			configuration: ['x-openregister-processing' => ['activities' => [['code' => 'mail', 'rechtsgrond' => 'marketing']]]]
		);

		try {
			$this->checks()->checkProcessing(schema: $schema);
			$this->fail(message: 'The save went through.');
		} catch (Exception $refusal) {
			$this->assertStringContainsString(needle: 'x-openregister-processing', haystack: $refusal->getMessage());
			$this->assertStringContainsString(needle: 'activities[0].rechtsgrond', haystack: $refusal->getMessage());
		}
	}//end testAnUnknownLegalBasisFailsTheSaveAndNamesTheField()

	/**
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-malformed-annotation-rejected-at-save-time
	 */
	public function testALogReadsThatIsNotABooleanFailsTheSave(): void {
		try {
			$this->checks()->checkProcessing(schema: self::schemaWith(configuration: ['x-openregister-processing' => ['logReads' => 'yes']]));
			$this->fail(message: 'The save went through.');
		} catch (Exception $refusal) {
			$this->assertStringContainsString(needle: 'logReads must be true or false', haystack: $refusal->getMessage());
		}
	}//end testALogReadsThatIsNotABooleanFailsTheSave()

	public function testAnAnnotationThatIsNotAnObjectFailsTheSave(): void {
		$this->expectException(exception: Exception::class);
		$this->checks()->checkProcessing(schema: self::schemaWith(configuration: ['x-openregister-processing' => 'yes']));
	}//end testAnAnnotationThatIsNotAnObjectFailsTheSave()

	/**
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-legacy-string-annotation-keeps-working
	 */
	public function testAValidLegacyOrAbsentAnnotationSaves(): void {
		$valid = self::schemaWith(
			configuration: [
				'x-openregister-processing' => [
					'logReads'   => true,
					'activities' => [['code' => 'permit', 'rechtsgrond' => 'public-task'], ['code' => 'mail', 'legalBasis' => 'consent']],
				],
			]
		);
		$this->checks()->checkProcessing(schema: $valid);
		$this->checks()->checkProcessing(schema: self::schemaWith(configuration: ['x-openregister-processing-activity' => '3f2c0a1e-0000-4000-8000-000000000001']));
		$this->checks()->checkProcessing(schema: self::schemaWith(configuration: []));

		$this->assertTrue(condition: $valid->getConfiguration()['x-openregister-processing']['logReads']);
	}//end testAValidLegacyOrAbsentAnnotationSaves()
}//end class
