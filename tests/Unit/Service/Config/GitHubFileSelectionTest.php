<?php

/**
 * GitHubFileSelection and GitHubFileBudget carry the paths and bounds of a package read unchanged.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\GitHubFileBudget;
use OCA\OpenRegister\Service\Config\GitHubFileSelection;
use PHPUnit\Framework\TestCase;

/**
 * Tests for GitHubFileSelection and GitHubFileBudget.
 */
class GitHubFileSelectionTest extends TestCase {

	/**
	 * The budget keeps the byte and file bounds apart.
	 *
	 * @return void
	 */
	public function testTheBudgetKeepsItsBounds(): void {
		$budget = new GitHubFileBudget(maxBytes: 2048, maxFiles: 7);

		self::assertSame(2048, $budget->maxBytes);
		self::assertSame(7, $budget->maxFiles);
	}//end testTheBudgetKeepsItsBounds()

	/**
	 * The selection keeps its paths in order and hands back the same budget.
	 *
	 * @return void
	 */
	public function testTheSelectionKeepsItsPathsAndBudget(): void {
		$budget    = new GitHubFileBudget(maxBytes: 10, maxFiles: 1);
		$selection = new GitHubFileSelection(paths: ['b.md', 'schemas/', 'a.md'], budget: $budget);

		self::assertSame(['b.md', 'schemas/', 'a.md'], $selection->paths);
		self::assertSame($budget, $selection->budget);
	}//end testTheSelectionKeepsItsPathsAndBudget()

	/**
	 * An empty path list is kept as empty: the reader reads it as "every file".
	 *
	 * @return void
	 */
	public function testAnEmptySelectionStaysEmpty(): void {
		$selection = new GitHubFileSelection(paths: [], budget: new GitHubFileBudget(maxBytes: 1, maxFiles: 1));

		self::assertSame([], $selection->paths);
	}//end testAnEmptySelectionStaysEmpty()
}//end class
