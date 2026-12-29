<?php

/**
 * TaskInboxQueryReader: reading the task inbox listing into a selection.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the task inbox query reader (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskInboxQueryReader;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TaskInboxQueryReader.
 */
class TaskInboxQueryReaderTest extends TestCase {

	/**
	 * A listing whose filters are all keys the reader reads, overridden by $filters.
	 *
	 * @param array $filters The filters to set.
	 * @param array $sort    The sort.
	 *
	 * @return ListQuery
	 */
	private static function query(array $filters=[], array $sort=[]): ListQuery {
		$keys = ['objectUuid', 'runUuid', 'state', 'isTerminal', 'priority', 'kind', '_search', 'includeBlocked', 'flow', 'node', 'openFirst'];
		return new ListQuery(filters: $filters + array_fill_keys($keys, null), sort: $sort);
	}

	/**
	 * A listing is anchored by a non-blank object or run uuid.
	 *
	 * @return void
	 */
	public function testIsAnchored(): void {
		$this->assertFalse(TaskInboxQueryReader::isAnchored(self::query()));
		$this->assertFalse(TaskInboxQueryReader::isAnchored(self::query(['objectUuid' => '  ', 'runUuid' => ''])));
		$this->assertTrue(TaskInboxQueryReader::isAnchored(self::query(['objectUuid' => 'o-1'])));
		$this->assertTrue(TaskInboxQueryReader::isAnchored(self::query(['runUuid' => 'r-1'])));
	}

	/**
	 * The filter splits states, reads the terminal flag and trims kind and search.
	 *
	 * @return void
	 */
	public function testTheFilter(): void {
		$selection = TaskInboxQueryReader::selection(
			self::query(['state' => ' open, claimed ,,', 'isTerminal' => 'false', 'priority' => 'high', 'kind' => ' review ', '_search' => '  ']),
			new TaskInboxDueWindow()
		);
		$this->assertSame(['open', 'claimed'], $selection->filter->states);
		$this->assertFalse($selection->filter->isTerminal);
		$this->assertSame('high', $selection->filter->priority);
		$this->assertSame('review', $selection->filter->kind);
		$this->assertNull($selection->filter->term);
		$empty = TaskInboxQueryReader::selection(self::query(['state' => ' ']), new TaskInboxDueWindow());
		$this->assertSame([], $empty->filter->states);
		$this->assertNull($empty->filter->isTerminal);
	}

	/**
	 * The anchor carries the object, run, flow and node, and whether blocked tasks are wanted.
	 *
	 * @return void
	 */
	public function testTheAnchorAndOrder(): void {
		$window    = new TaskInboxDueWindow();
		$selection = TaskInboxQueryReader::selection(
			self::query(['objectUuid' => 'o-1', 'runUuid' => ' r-1 ', 'includeBlocked' => 'yes', 'flow' => ' f ', 'node' => '', 'openFirst' => '1'], ['dueAt' => 'desc']),
			$window
		);
		$this->assertSame($window, $selection->window);
		$this->assertSame(['o-1', 'r-1', true, 'f', null], [
			$selection->anchor->objectUuid,
			$selection->anchor->runUuid,
			$selection->anchor->includeBlocked,
			$selection->anchor->flowId,
			$selection->anchor->nodeId,
		]);
		$this->assertSame(['dueAt', true, true], [$selection->order->sort, $selection->order->sortDescending, $selection->order->openFirst]);
		$plain = TaskInboxQueryReader::selection(self::query(['includeBlocked' => 'no'], ['title' => 'asc']), $window);
		$this->assertSame(['title', false, false, false], [$plain->order->sort, $plain->order->sortDescending, $plain->order->openFirst, $plain->anchor->includeBlocked]);
	}

	/**
	 * isTrue reads loose booleans; null and anything unrecognised are false.
	 *
	 * @return void
	 */
	public function testIsTrue(): void {
		foreach (['1', 'true', 'on', 'yes'] as $on) {
			$this->assertTrue(TaskInboxQueryReader::isTrue($on), $on);
		}
		foreach ([null, '0', 'false', 'maybe', ''] as $off) {
			$this->assertFalse(TaskInboxQueryReader::isTrue($off), (string)$off);
		}
	}

	/**
	 * The due window parses both bounds; absent bounds are open.
	 *
	 * @return void
	 */
	public function testDueWindow(): void {
		$window = TaskInboxQueryReader::dueWindow(['dueAfter' => '2026-12-01T00:00:00Z', 'dueBefore' => ' 2026-12-31 '], new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger()));
		$this->assertNull($window['error']);
		$this->assertSame('2026-12-01', $window['after']->format('Y-m-d'));
		$this->assertSame('2026-12-31', $window['before']->format('Y-m-d'));
		$this->assertSame(['after' => null, 'before' => null, 'error' => null], TaskInboxQueryReader::dueWindow(['dueAfter' => null, 'dueBefore' => null], new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger())));
	}

	/**
	 * An unparsable bound is reported by name, with no window.
	 *
	 * @return void
	 */
	public function testAnUnparsableBoundIsAnError(): void {
		$this->assertSame(
			['after' => null, 'before' => null, 'error' => 'dueAfter is not a valid instant'],
			TaskInboxQueryReader::dueWindow(['dueAfter' => 'not a date', 'dueBefore' => '2026-12-31'], new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger()))
		);
		$this->assertSame(
			['after' => null, 'before' => null, 'error' => 'dueBefore is not a valid instant'],
			TaskInboxQueryReader::dueWindow(['dueAfter' => '2026-12-01', 'dueBefore' => 'garbage'], new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger()))
		);
	}
}
