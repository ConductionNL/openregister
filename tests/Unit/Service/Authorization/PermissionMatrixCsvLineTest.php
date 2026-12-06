<?php

/**
 * Direct test of one CSV line of the permission matrix export: column order, quoting and formula neutralising.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins PermissionMatrixExporter::csvLine().
 */
class PermissionMatrixCsvLineTest extends TestCase {

	/**
	 * A line with only the subject set to the given value.
	 *
	 * @param string $subject The subject cell.
	 *
	 * @return string The subject's cell as written.
	 */
	private static function subjectCell(string $subject): string {
		$line = PermissionMatrixExporter::csvLine(['subjectType' => 'user', 'subject' => $subject]);

		return substr($line, strlen('user,'), -strlen(str_repeat(',', count(PermissionMatrixExporter::COLUMNS) - 2) . "\n"));
	}//end subjectCell()

	/**
	 * Cells follow COLUMNS, missing ones are empty, unknown keys are dropped, and the line ends in a newline.
	 *
	 * @return void
	 */
	public function testColumnOrder(): void {
		$line = PermissionMatrixExporter::csvLine([
			'conditional' => 'no',
			'subjectType' => 'group',
			'subject' => 'finance',
			'action' => 'read',
			'granted' => 'yes',
			'extra' => 'dropped',
		]);

		$this->assertSame('group,finance,,,,,read,yes,,,,no' . "\n", $line);
		$this->assertSame(count(PermissionMatrixExporter::COLUMNS), count(str_getcsv(rtrim($line, "\n"))));
	}//end testColumnOrder()

	/**
	 * Values and how they are written.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function cells(): array {
		return [
			'plain' => ['bram', 'bram'],
			'empty' => ['', ''],
			'comma quoted' => ['Jansen, B.', '"Jansen, B."'],
			'quote doubled' => ['de "baas"', '"de ""baas"""'],
			'newline quoted' => ["a\nb", "\"a\nb\""],
			'formula' => ['=HYPERLINK("x")', '"\'=HYPERLINK(""x"")"'],
			'plus' => ['+31 6', "'+31 6"],
			'minus' => ['-1', "'-1"],
			'at' => ['@SUM(A1)', "'@SUM(A1)"],
			'leading tab' => ["\t=1+1", "'\t=1+1"],
			'leading carriage return' => ["\r=1+1", "\"'\r=1+1\""],
			'formula character later' => ['a=b', 'a=b'],
		];
	}//end cells()

	/**
	 * A formula-leading value is prefixed with a quote; a separator, quote or
	 * line break gets the cell quoted, inner quotes doubled.
	 *
	 * @param string $value   The value.
	 * @param string $written The cell as written.
	 *
	 * @return void
	 */
	#[DataProvider('cells')]
	public function testCell(string $value, string $written): void {
		$this->assertSame($written, self::subjectCell($value));
	}//end testCell()
}//end class
