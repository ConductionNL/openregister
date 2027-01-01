<?php

/**
 * The two configuration keys the form validator reads survive a save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An unknown configuration key is dropped in silence; these two must not be.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
class SchemaFormConfigurationTest extends TestCase {

	/**
	 * `staging` and `additionalProperties` round-trip as booleans.
	 */
	public function testStagingAndAdditionalPropertiesAreKept(): void {
		$schema = new Schema();
		$schema->setConfiguration(['staging' => true, 'additionalProperties' => true]);
		CheckedSchema::settled($schema);

		$configuration = $schema->getConfiguration();
		$this->assertTrue($configuration['staging'] ?? null);
		$this->assertTrue($configuration['additionalProperties'] ?? null);
	}//end testStagingAndAdditionalPropertiesAreKept()

	/**
	 * `draftLifetimeDays` (decision 216) is kept as a whole number of days, beside the other keys.
	 */
	public function testTheDraftLifetimeIsKept(): void {
		$schema = new Schema();
		$schema->setConfiguration(['draftLifetimeDays' => 7, 'draftsVisible' => true, 'draftsListed' => false]);
		CheckedSchema::settled($schema);
		$this->assertSame(['draftLifetimeDays' => 7, 'draftsVisible' => true, 'draftsListed' => false], $schema->getConfiguration());

		// A register file written by hand may carry the number as text.
		$schema->setConfiguration('{"draftLifetimeDays": "30"}');
		CheckedSchema::settled($schema);
		$this->assertSame(30, $schema->getConfiguration()['draftLifetimeDays'] ?? null);

		// It survives the serialisation an export and an API read are built from.
		$this->assertSame(30, $schema->jsonSerialize()['configuration']['draftLifetimeDays'] ?? null);

		// Control: a key nobody declared is still dropped, which is why this one had to be declared.
		$schema->setConfiguration(['draftLifetimeDays' => 7, 'draftLifetimeDay' => 7]);
		CheckedSchema::settled($schema);
		$this->assertSame(['draftLifetimeDays' => 7], $schema->getConfiguration());
	}//end testTheDraftLifetimeIsKept()

	/**
	 * A lifetime that is neither a whole number of days, one or more, nor false is refused and reported; the rest is kept.
	 *
	 * @spec openspec/specs/form-destination/spec.md#scenario-a-value-that-is-no-lifetime-keeps-the-drafts
	 */
	#[DataProvider('refusedLifetimes')]
	public function testAnUnusableDraftLifetimeIsDroppedAndReported(mixed $value): void {
		$schema = new Schema();
		$schema->setConfiguration(['draftLifetimeDays' => $value, 'staging' => true]);
		CheckedSchema::settled($schema);

		// Never stored as written: zero or a negative number must not read as "remove every draft now".
		// Stored as the opt-out instead, because dropping the key would mean "remove after 30 days".
		$this->assertSame(['draftLifetimeDays' => false, 'staging' => true], $schema->getConfiguration());
		// Reported, so SchemaMapper logs it instead of dropping it without a word.
		$this->assertSame(['draftLifetimeDays'], $schema->consumeDroppedAnnotationKeys());
	}//end testAnUnusableDraftLifetimeIsDroppedAndReported()

	/**
	 * Values that are no lifetime.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function refusedLifetimes(): array {
		return [
			'zero' => [0],
			'negative' => [-7],
			'a fraction' => [1.5],
			'text' => ['a week'],
			'zero as text' => ['0'],
			'a leading zero' => ['07'],
			'true' => [true],
			'a list' => [[7]],
		];
	}//end refusedLifetimes()

	/**
	 * False is the opt-out (decision 228): it is stored as false, reported by nobody, and survives serialisation.
	 */
	public function testFalseKeepsTheDraftsOfASchema(): void {
		$schema = new Schema();
		$schema->setConfiguration(['draftLifetimeDays' => false, 'staging' => true]);
		CheckedSchema::settled($schema);

		$this->assertSame(['draftLifetimeDays' => false, 'staging' => true], $schema->getConfiguration());
		$this->assertSame([], $schema->consumeDroppedAnnotationKeys());
		$this->assertFalse($schema->jsonSerialize()['configuration']['draftLifetimeDays'] ?? null);

		// Control: the text "false" is not the opt-out, it is a refused value (kept, and reported).
		$schema->setConfiguration(['draftLifetimeDays' => 'false']);
		CheckedSchema::settled($schema);
		$this->assertSame(['draftLifetimeDays'], $schema->consumeDroppedAnnotationKeys());
	}//end testFalseKeepsTheDraftsOfASchema()

	/**
	 * Null means "not set": nothing is stored, nothing is reported, and the default of 30 days applies.
	 */
	public function testANullDraftLifetimeSetsNone(): void {
		$schema = new Schema();
		$schema->setConfiguration(['draftLifetimeDays' => null, 'staging' => true]);
		CheckedSchema::settled($schema);

		$this->assertSame(['staging' => true], $schema->getConfiguration());
		$this->assertSame([], $schema->consumeDroppedAnnotationKeys());
	}//end testANullDraftLifetimeSetsNone()
}//end class
