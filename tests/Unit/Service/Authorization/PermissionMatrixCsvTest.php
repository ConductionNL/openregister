<?php

/**
 * Direct test of the permission matrix's CSV columns and lines.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\PermissionMatrixCsv;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins PermissionMatrixCsv and that PermissionMatrixExporter's COLUMNS and csvLine name the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Authorization\PermissionMatrixCsv::class)]
#[CoversClass(\OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PermissionMatrixCsvTest extends TestCase {

	/**
	 * A line follows the columns, fills a missing one with nothing, and ends in a newline.
	 *
	 * @return void
	 */
	public function testALineFollowsTheColumns(): void {
		$line = PermissionMatrixCsv::line(row: ['subject' => 'kees', 'subjectType' => 'user', 'action' => 'read', 'granted' => 'yes']);

		$this->assertSame('user,kees,,,,,read,yes,,,,'."\n", $line);
		$this->assertCount(count(PermissionMatrixCsv::COLUMNS), explode(',', rtrim($line, "\n")));
	}//end testALineFollowsTheColumns()

	/**
	 * A cell with a separator, quote or line break is quoted; a formula cell is defused.
	 *
	 * @return void
	 */
	public function testCellsAreQuotedAndFormulasDefused(): void {
		$line = PermissionMatrixCsv::line(row: ['subjectType' => 'a,b', 'subject' => 'say "hi"', 'groups' => "x\ny", 'register' => '=SUM(A1)', 'schema' => '-1', 'object' => "\tlead"]);

		$this->assertStringStartsWith('"a,b","say ""hi""","x'."\n".'y",\'=SUM(A1),\'-1,\''."\t".'lead,', $line);
	}//end testCellsAreQuotedAndFormulasDefused()

	/**
	 * The exporter's COLUMNS and csvLine are the same columns and the same line.
	 *
	 * @return void
	 */
	public function testExporterNamesTheSame(): void {
		$row = ['subjectType' => 'group', 'subject' => 'admin', 'rule' => '=x'];

		$this->assertSame(PermissionMatrixCsv::COLUMNS, PermissionMatrixExporter::COLUMNS);
		$this->assertSame(PermissionMatrixCsv::line(row: $row), PermissionMatrixExporter::csvLine(row: $row));
	}//end testExporterNamesTheSame()
}//end class
