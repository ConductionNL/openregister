<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TransparencyReportFields directly: the default Woo field names, names taken
 * from the request parameters (trimmed, blank falling back to the default),
 * a name that is not a property name or `@self.<column>` refused, and the
 * fields the report reads without duplicates.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields
 */
final class TransparencyReportFieldsTest extends TestCase {

	public function testWithoutParametersTheDefaultsAreUsed(): void {
		$fields = TransparencyReportFields::fromParams([]);

		$this->assertSame('categorie', $fields->category);
		$this->assertSame('publicatiedatum', $fields->published);
		$this->assertSame('wettelijke_deadline', $fields->deadline);
		$this->assertSame('titel', $fields->title);
		$this->assertSame(['categorie', 'publicatiedatum', 'wettelijke_deadline', 'titel'], $fields->read());
	}

	public function testNamedParametersReplaceTheDefaultsTrimmedAndBlankOnesFallBack(): void {
		$fields = TransparencyReportFields::fromParams([
			'categoryField'  => ' theme ',
			'publishedField' => '@self.published',
			'deadlineField'  => '   ',
			'titleField'     => 'name',
		]);

		$this->assertSame('theme', $fields->category);
		$this->assertSame('@self.published', $fields->published);
		$this->assertSame('wettelijke_deadline', $fields->deadline);
		$this->assertSame('name', $fields->title);
	}

	public function testTheReadFieldsLeaveOutDuplicates(): void {
		$fields = TransparencyReportFields::fromParams(['categoryField' => 'title', 'titleField' => 'title']);

		$this->assertSame(['title', 'publicatiedatum', 'wettelijke_deadline'], $fields->read());
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedNames(): array {
		return [
			'a dotted relation path'  => ['categoryField', 'owner.name'],
			'a leading digit'         => ['publishedField', '1date'],
			'a space inside'          => ['deadlineField', 'legal deadline'],
			'an injection attempt'    => ['titleField', "title'); DROP"],
			'another metadata prefix' => ['titleField', '@other.title'],
		];
	}

	#[DataProvider('refusedNames')]
	public function testANameThatIsNotAPropertyOrSelfColumnIsRefusedNamingTheParameter(string $param, string $name): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`'.$param.'` must be a property name or @self.<column>');

		TransparencyReportFields::fromParams([$param => $name]);
	}
}//end class
