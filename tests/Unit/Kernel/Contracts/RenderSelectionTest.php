<?php

/**
 * RenderSelectionTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use PHPUnit\Framework\TestCase;

/**
 * RenderSelection::fromQuery() reads a search query's render options as RenderObject::renderEntities() did.
 */
class RenderSelectionTest extends TestCase {

	public function testAQueryWithoutOptionsSelectsNothingAndKeepsTheExtend(): void {
		$selection = RenderSelection::fromQuery(query: [], extend: ['owner']);

		$this->assertSame(['owner'], $selection->extend);
		$this->assertNull($selection->filter);
		$this->assertNull($selection->fields);
		$this->assertNull($selection->unset);
	}

	public function testCommaSeparatedOptionsBecomeTrimmedNonEmptyLists(): void {
		$selection = RenderSelection::fromQuery(
			query: ['_filter' => ' f1 , ,f2', '_fields' => 'name, ,title ', '_unset' => ' secret '],
			extend: 'owner,lead'
		);

		$this->assertSame(['f1', 2 => 'f2'], $selection->filter);
		$this->assertSame(['name', 2 => 'title'], $selection->fields);
		$this->assertSame(['secret'], $selection->unset);
		$this->assertSame('owner,lead', $selection->extend, 'The extend stays as given; renderRows() splits it.');
	}

	public function testListOptionsPassUnchanged(): void {
		$selection = RenderSelection::fromQuery(
			query: ['_filter' => ['status' => 'open'], '_fields' => [' name '], '_unset' => []],
			extend: null
		);

		$this->assertSame(['status' => 'open'], $selection->filter);
		$this->assertSame([' name '], $selection->fields);
		$this->assertSame([], $selection->unset);
		$this->assertNull($selection->extend);
	}
}
