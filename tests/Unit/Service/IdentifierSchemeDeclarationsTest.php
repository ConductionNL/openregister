<?php

/**
 * Unit tests for IdentifierSchemeDeclarations.
 *
 * Pins the current and previous declarations of a generated identifier that a
 * scheme change reads, and every refusal: a missing property, a property that
 * is not generated, a random code, and a previous format that is blank, equal
 * to the current one or unusable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\IdentifierSchemeDeclarations;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the declarations a scheme change reads, and what it refuses.
 */
final class IdentifierSchemeDeclarationsTest extends TestCase {

	/**
	 * A schema with a generated `identifier` and a plain `title`.
	 *
	 * @param array<string,mixed> $annotation The `x-openregister-generated` annotation.
	 *
	 * @return Schema
	 */
	private static function schema(array $annotation=['sequence' => 'case', 'format' => 'Z-{year}-{seq:5}']): Schema {
		$schema = new Schema();
		$schema->setId(9);
		$schema->setProperties(
			[
				'identifier' => ['type' => 'string', 'x-openregister-generated' => $annotation],
				'title'      => ['type' => 'string'],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * The current declaration is the counter the schema declares.
	 *
	 * @return void
	 */
	public function testCurrentReadsTheDeclaredCounter(): void {
		$current = (new IdentifierSchemeDeclarations(schema: self::schema(), property: 'identifier'))->current();

		$this->assertSame(expected: 'Z-{year}-{seq:5}', actual: $current->format());
		$this->assertSame(expected: 'case', actual: $current->sequence());
		$this->assertFalse(condition: $current->isRandom());
	}//end testCurrentReadsTheDeclaredCounter()

	/**
	 * The previous declaration is the current one with the old format, trimmed.
	 *
	 * @return void
	 */
	public function testPreviousSwapsInTheOldFormat(): void {
		$declarations = new IdentifierSchemeDeclarations(schema: self::schema(), property: 'identifier');

		$previous = $declarations->previous(previousFormat: '  Z-{seq:4}  ');

		$this->assertSame(expected: 'Z-{seq:4}', actual: $previous->format());
		$this->assertSame(expected: 'case', actual: $previous->sequence());
		$this->assertSame(expected: 'Z-{year}-{seq:5}', actual: $declarations->current()->format());
	}//end testPreviousSwapsInTheOldFormat()

	/**
	 * A property the schema does not have is refused, naming the schema and the property.
	 *
	 * @return void
	 */
	public function testAMissingPropertyIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Schema 9 has no property "caseNumber".');

		(new IdentifierSchemeDeclarations(schema: self::schema(), property: 'caseNumber'))->current();
	}//end testAMissingPropertyIsRefused()

	/**
	 * The previous format of a missing property is refused the same way.
	 *
	 * @return void
	 */
	public function testPreviousOfAMissingPropertyIsRefused(): void {
		$this->expectExceptionMessage(message: 'Schema 9 has no property "caseNumber".');

		(new IdentifierSchemeDeclarations(schema: self::schema(), property: 'caseNumber'))->previous(previousFormat: 'Z-{seq}');
	}//end testPreviousOfAMissingPropertyIsRefused()

	/**
	 * A plain property is not a generated identifier.
	 *
	 * @return void
	 */
	public function testAPlainPropertyIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: '"title" is not a generated identifier.');

		(new IdentifierSchemeDeclarations(schema: self::schema(), property: 'title'))->current();
	}//end testAPlainPropertyIsRefused()

	/**
	 * A random code has no number to carry over, now or before.
	 *
	 * @return void
	 */
	public function testARandomCodeIsRefused(): void {
		$schema = self::schema(annotation: ['sequence' => 'case', 'format' => 'Z-{seq}', 'kind' => 'random', 'length' => 6]);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'a random code has no number to carry over');

		(new IdentifierSchemeDeclarations(schema: $schema, property: 'identifier'))->current();
	}//end testARandomCodeIsRefused()

	/**
	 * A previous format that is blank or equal to the current one is refused.
	 *
	 * @param string $previousFormat The previous format given.
	 *
	 * @return void
	 */
	#[DataProvider('samePreviousFormats')]
	public function testAPreviousFormatMustDiffer(string $previousFormat): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Give the previous format of the identifier; it must differ from the current one.');

		(new IdentifierSchemeDeclarations(schema: self::schema(), property: 'identifier'))->previous(previousFormat: $previousFormat);
	}//end testAPreviousFormatMustDiffer()

	/**
	 * Previous formats that do not differ from the current one.
	 *
	 * @return array<string,array{string}>
	 */
	public static function samePreviousFormats(): array {
		return [
			'empty'                  => [''],
			'whitespace'             => ['   '],
			'the current format'     => ['Z-{year}-{seq:5}'],
			'the current, padded'    => [' Z-{year}-{seq:5} '],
		];
	}//end samePreviousFormats()

	/**
	 * A previous format the reader refuses is refused with the reader's reason.
	 *
	 * @return void
	 */
	public function testAnUnusablePreviousFormatIsRefusedWithTheReason(): void {
		$declarations = new IdentifierSchemeDeclarations(schema: self::schema(), property: 'identifier');

		try {
			$declarations->previous(previousFormat: 'Z-FIXED');
			$this->fail(message: 'An unusable previous format was accepted.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringStartsWith(prefix: 'The previous format is not usable: ', string: $e->getMessage());
			$this->assertStringContainsString(needle: 'has no {seq} placeholder', haystack: $e->getMessage());
			$this->assertInstanceOf(expected: GeneratedIdentifierException::class, actual: $e->getPrevious());
		}
	}//end testAnUnusablePreviousFormatIsRefusedWithTheReason()
}//end class
