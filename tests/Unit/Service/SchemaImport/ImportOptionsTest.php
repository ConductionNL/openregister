<?php

/**
 * Unit test for ImportOptions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ImportOptions::class)]
class ImportOptionsTest extends TestCase {

	public function testAnEmptyPayloadGivesTheDefaults(): void {
		$options = ImportOptions::fromArray(payload: []);

		$this->assertSame(expected: [], actual: $options->propertySubset);
		$this->assertFalse(condition: $options->includeAncestors);
		$this->assertNull(actual: $options->targetRegister);
		$this->assertSame(expected: [], actual: $options->include);
		$this->assertSame(expected: [], actual: $options->referencePlan);
		$this->assertNull(actual: $options->slug);
		$this->assertNull(actual: $options->title);
		$this->assertFalse(condition: $options->hasSubset());
	}

	public function testTheConstructorFillsMissingKeysWithDefaults(): void {
		$options = new ImportOptions(record: ['slug' => 'person', 'includeAncestors' => true]);

		$this->assertSame(expected: 'person', actual: $options->slug);
		$this->assertTrue(condition: $options->includeAncestors);
		$this->assertNull(actual: $options->title);
		$this->assertSame(expected: [], actual: $options->propertySubset);
	}

	public function testThePropertySubsetKeepsOnlyNonEmptyStrings(): void {
		$options = ImportOptions::fromArray(payload: ['propertySubset' => ['name', '', 7, null, 'birthDate']]);

		$this->assertSame(expected: ['name', 'birthDate'], actual: $options->propertySubset);
		$this->assertTrue(condition: $options->hasSubset());
	}

	public function testAPropertySubsetThatIsNotAListIsIgnored(): void {
		$options = ImportOptions::fromArray(payload: ['propertySubset' => 'name']);

		$this->assertSame(expected: [], actual: $options->propertySubset);
		$this->assertFalse(condition: $options->hasSubset());
	}

	#[DataProvider('includeAncestorsProvider')]
	public function testIncludeAncestorsReadsBooleanLikeValues(mixed $given, bool $expected): void {
		$options = ImportOptions::fromArray(payload: ['includeAncestors' => $given]);

		$this->assertSame(expected: $expected, actual: $options->includeAncestors);
	}

	public static function includeAncestorsProvider(): array {
		return [
			'true'        => [true, true],
			'string true' => ['true', true],
			'string 1'    => ['1', true],
			'yes'         => ['yes', true],
			'false'       => [false, false],
			'string 0'    => ['0', false],
			'nonsense'    => ['maybe', false],
		];
	}

	public function testANumericTargetRegisterBecomesAnInteger(): void {
		$this->assertSame(expected: 12, actual: ImportOptions::fromArray(payload: ['targetRegister' => '12'])->targetRegister);
		$this->assertSame(expected: 3, actual: ImportOptions::fromArray(payload: ['targetRegister' => 3])->targetRegister);
	}

	public function testANonNumericTargetRegisterIsDropped(): void {
		$this->assertNull(actual: ImportOptions::fromArray(payload: ['targetRegister' => 'people'])->targetRegister);
		$this->assertNull(actual: ImportOptions::fromArray(payload: ['targetRegister' => null])->targetRegister);
	}

	public function testIncludeKeepsNonEmptyStringsAndIgnoresAScalar(): void {
		$this->assertSame(
			expected: ['https://schema.org/Person', 'https://schema.org/Place'],
			actual: ImportOptions::fromArray(payload: ['include' => ['https://schema.org/Person', '', 4, 'https://schema.org/Place']])->include
		);
		$this->assertSame(expected: [], actual: ImportOptions::fromArray(payload: ['include' => 'https://schema.org/Person'])->include);
	}

	public function testSlugAndTitleAreTrimmedAndBlankOnesDropped(): void {
		$options = ImportOptions::fromArray(payload: ['slug' => '  person ', 'title' => '   ']);

		$this->assertSame(expected: 'person', actual: $options->slug);
		$this->assertNull(actual: $options->title);
		$this->assertNull(actual: ImportOptions::fromArray(payload: ['title' => 42])->title);
	}

	public function testTheReferencePlanKeepsValidDecisionsOnly(): void {
		$options = ImportOptions::fromArray(
			payload: [
				'referencePlan' => [
					'https://schema.org/Place'        => ['mode' => 'bound', 'schema' => ' place '],
					'https://schema.org/Organization' => ['mode' => 'inline'],
					'https://schema.org/Thing'        => ['mode' => 'imported', 'schema' => '  '],
					'https://schema.org/Event'        => ['mode' => 'merged'],
					'https://schema.org/Action'       => 'bound',
					0                                 => ['mode' => 'bound'],
				],
			]
		);

		$this->assertSame(
			expected: [
				'https://schema.org/Place'        => ['mode' => 'bound', 'schema' => 'place'],
				'https://schema.org/Organization' => ['mode' => 'inline'],
				'https://schema.org/Thing'        => ['mode' => 'imported'],
			],
			actual: $options->referencePlan
		);
	}

	public function testAReferencePlanThatIsNotAMapIsIgnored(): void {
		$this->assertSame(expected: [], actual: ImportOptions::fromArray(payload: ['referencePlan' => 'bound'])->referencePlan);
	}
}//end class
