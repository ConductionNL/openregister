<?php

/**
 * Unit tests for FlowColumns and how FlowSelection reads it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

use OCA\OpenRegister\Db\Flow\FlowColumns;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use PHPUnit\Framework\TestCase;

/**
 * Empty columns do not restrict, the others come back by their column name, and the selection exposes them.
 */
class FlowColumnsTest extends TestCase {

	/**
	 * Null and empty fields are left out; the rest keep the query order.
	 *
	 * @return void
	 */
	public function testValuesLeaveOutNullAndEmptyFields(): void {
		$columns = new FlowColumns(app: 'hydra', applicationSlug: '', organisation: 'org-1', slug: null, configuration: 'cfg');

		$this->assertSame(['app' => 'hydra', 'organisation' => 'org-1', 'configuration' => 'cfg'], $columns->values());
		$this->assertSame([], (new FlowColumns())->values());
	}//end testValuesLeaveOutNullAndEmptyFields()

	/**
	 * The selection carries each column as its own field and restricts by the same values.
	 *
	 * @return void
	 */
	public function testSelectionTakesEachColumnFromItsColumns(): void {
		$selection = new FlowSelection(columns: new FlowColumns(app: 'a', applicationSlug: 'b', organisation: 'c', slug: 'd', configuration: 'e'), enabled: true);

		$this->assertSame(['a', 'b', 'c', 'd', 'e'], [$selection->app, $selection->applicationSlug, $selection->organisation, $selection->slug, $selection->configuration]);
		$this->assertSame(['app' => 'a', 'application_slug' => 'b', 'organisation' => 'c', 'slug' => 'd', 'configuration' => 'e'], $selection->columnValues());
		$this->assertTrue($selection->enabled);
		$this->assertNull((new FlowSelection())->app);
	}//end testSelectionTakesEachColumnFromItsColumns()
}//end class
