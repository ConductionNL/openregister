<?php

/**
 * TransparencyReportFieldsTest
 *
 * Unit tests for the field names a transparency report reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields::class)]
final class TransparencyReportFieldsTest extends TestCase {

	public function testNoParametersGiveTheDefaultFieldNames(): void {
		$fields = TransparencyReportFields::fromParams(params: []);

		$this->assertSame('categorie', $fields->category);
		$this->assertSame('publicatiedatum', $fields->published);
		$this->assertSame('wettelijke_deadline', $fields->deadline);
		$this->assertSame('titel', $fields->title);
	}

	public function testBlankParametersFallBackToTheDefaults(): void {
		$fields = TransparencyReportFields::fromParams(params: ['categoryField' => '   ', 'titleField' => '']);

		$this->assertSame('categorie', $fields->category);
		$this->assertSame('titel', $fields->title);
	}

	public function testGivenNamesAreTrimmedAndUsedPerField(): void {
		$fields = TransparencyReportFields::fromParams(
			params: [
				'categoryField' => ' type ',
				'publishedField' => '@self.created',
				'deadlineField' => 'due_date',
				'titleField' => 'name',
			]
		);

		$this->assertSame(['type', '@self.created', 'due_date', 'name'], [$fields->category, $fields->published, $fields->deadline, $fields->title]);
	}

	#[DataProvider('badNames')]
	public function testAnInvalidNameIsRefusedAndNamesItsParameter(string $param, string $name): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`'.$param.'` must be a property name or @self.<column>');

		TransparencyReportFields::fromParams(params: [$param => $name]);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function badNames(): array {
		return [
			'starts with a digit' => ['categoryField', '1category'],
			'has a dash' => ['publishedField', 'published-on'],
			'a path' => ['deadlineField', 'a.b'],
			'a wrong prefix' => ['titleField', '@other.title'],
		];
	}

	public function testReadListsEachFieldOnceInOrder(): void {
		$this->assertSame(
			['categorie', 'publicatiedatum', 'wettelijke_deadline', 'titel'],
			(new TransparencyReportFields())->read()
		);
		$this->assertSame(
			['type', 'created', 'title'],
			(new TransparencyReportFields(category: 'type', published: 'created', deadline: 'created', title: 'title'))->read()
		);
	}
}
