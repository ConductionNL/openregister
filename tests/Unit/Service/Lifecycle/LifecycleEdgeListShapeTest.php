<?php

/**
 * LifecycleEdgeList: declarations of the wrong shape fall back to the defaults.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList::class)]
class LifecycleEdgeListShapeTest extends TestCase {

	/**
	 * Key names and defaults that are no lists are ignored; the standard keys are read.
	 *
	 * @return void
	 */
	public function testNonListKeysAndDefaultsFallBack(): void {
		$result = (new LifecycleEdgeList())->read(
			definition: ['moves' => [['id' => 'open', 'from' => 'draft', 'to' => 'open']]],
			edges: ['list' => 'moves', 'keys' => 'from', 'defaults' => 'none']
		);

		$this->assertSame(['open' => ['from' => 'draft', 'to' => 'open']], $result['transitions']);
		$this->assertSame([], $result['skipped']);
	}//end testNonListKeysAndDefaultsFallBack()

	/**
	 * A from-list holding anything but non-empty state names is skipped.
	 *
	 * @return void
	 */
	public function testAFromListWithABadStateIsSkipped(): void {
		$result = (new LifecycleEdgeList())->read(
			definition: [
				'moves' => [
					['id' => 'a', 'from' => ['draft', ''], 'to' => 'open'],
					['id' => 'b', 'from' => ['draft', 7], 'to' => 'open'],
					['id' => 'c', 'from' => ['draft', 'review'], 'to' => 'open'],
				],
			],
			edges: ['list' => 'moves']
		);

		$this->assertSame(['c'], array_keys($result['transitions']));
		$this->assertSame([0, 1], $result['skipped']);
	}//end testAFromListWithABadStateIsSkipped()
}//end class
