<?php

/**
 * ApiVersionFieldTest — each field rule of a version declaration accepts what
 * it should, normalises it, and refuses the rest with a message naming the field.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ApiVersion
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ApiVersion;

use InvalidArgumentException;
use OCA\OpenRegister\Service\ApiVersion\ApiVersion;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ApiVersion\ApiVersionField::class)]
class ApiVersionFieldTest extends TestCase {

	public function testIdentifierIsTrimmed(): void {
		$this->assertSame('12', ApiVersionField::requireIdentifier(value: ' 12 ', field: 'id'));
	}//end testIdentifierIsTrimmed()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badIdentifiers(): array {
		return [
			'empty'      => [''],
			'letters'    => ['v1'],
			'four digits' => ['1000'],
			'decimal'    => ['1.0'],
		];
	}//end badIdentifiers()

	#[DataProvider('badIdentifiers')]
	public function testIdentifierThatIsNotOneToThreeDigitsIsRefused(string $value): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('API version successor must be one to three digits, got "' . $value . '".');

		ApiVersionField::requireIdentifier(value: $value, field: 'successor');
	}//end testIdentifierThatIsNotOneToThreeDigitsIsRefused()

	public function testAbsentOptionalIdentifierStaysNull(): void {
		$this->assertNull(ApiVersionField::optionalIdentifier(value: null, field: 'successor'));
	}//end testAbsentOptionalIdentifierStaysNull()

	public function testPresentOptionalIdentifierIsValidated(): void {
		$this->assertSame('2', ApiVersionField::optionalIdentifier(value: '2 ', field: 'successor'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageMatches('/successor must be one to three digits/');
		ApiVersionField::optionalIdentifier(value: 'two', field: 'successor');
	}//end testPresentOptionalIdentifierIsValidated()

	public function testStatusIsLowercasedAndTrimmed(): void {
		$this->assertSame(ApiVersion::STATUS_DEPRECATED, ApiVersionField::requireStatus(value: ' Deprecated '));
		$this->assertSame(ApiVersion::STATUS_WITHDRAWN, ApiVersionField::requireStatus(value: 'WITHDRAWN'));
	}//end testStatusIsLowercasedAndTrimmed()

	public function testUnknownStatusIsRefusedNamingTheAllowedOnes(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('API version status must be one of supported, deprecated, withdrawn, got "retired".');

		ApiVersionField::requireStatus(value: 'retired');
	}//end testUnknownStatusIsRefusedNamingTheAllowedOnes()

	public function testBlankOrAbsentDateIsNull(): void {
		$this->assertNull(ApiVersionField::normaliseDate(value: null, field: 'sunset'));
		$this->assertNull(ApiVersionField::normaliseDate(value: '   ', field: 'sunset'));
	}//end testBlankOrAbsentDateIsNull()

	public function testDateTimeIsCutToItsDate(): void {
		$this->assertSame('2027-03-01', ApiVersionField::normaliseDate(value: ' 2027-03-01T10:00:00Z ', field: 'sunset'));
		$this->assertSame('2027-03-01', ApiVersionField::normaliseDate(value: '2027-03-01', field: 'sunset'));
	}//end testDateTimeIsCutToItsDate()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badDates(): array {
		return [
			'not a date'      => ['next spring'],
			'impossible day'  => ['2027-02-30'],
			'day first'       => ['01-03-2027'],
		];
	}//end badDates()

	#[DataProvider('badDates')]
	public function testDateThatIsNotIso8601IsRefused(string $value): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('API version deprecatedOn must be an ISO 8601 date, got "' . $value . '".');

		ApiVersionField::normaliseDate(value: $value, field: 'deprecatedOn');
	}//end testDateThatIsNotIso8601IsRefused()
}//end class
