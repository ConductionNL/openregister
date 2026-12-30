<?php

/**
 * Characterisation test for the per-option poll tally.
 *
 * Pins the row shape and key order, the ignored answers and options, and
 * which answer is marked as the reader's own, so the tally can be split into
 * smaller units without changing what the Polls tab shows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\PollLinkService;
use PHPUnit\Framework\TestCase;

/**
 * Golden tally rows.
 */
class PollLinkServiceTallyRowsTest extends TestCase {

	/**
	 * Counts per answer, skips unknown answers and options, marks the reader's last own answer.
	 *
	 * @return void
	 */
	public function testTallyRowsCountsAndMarksOwnAnswers(): void {
		$tally = PollLinkService::tallyRows(
			rows: [
				'options' => [['id' => '7', 'poll_option_text' => 'A'], ['poll_option_text' => 'B']],
				'votes' => [
					['vote_option_text' => 'A', 'vote_answer' => 'yes', 'user_id' => 'bob'],
					['vote_option_text' => 'A', 'vote_answer' => 'no', 'user_id' => 'alice'],
					['vote_option_text' => 'A', 'vote_answer' => 'maybe', 'user_id' => 'alice'],
					['vote_option_text' => 'B', 'vote_answer' => 'yes', 'user_id' => 'carol'],
					['vote_option_text' => 'B', 'vote_answer' => 'yes'],
					['vote_option_text' => 'B', 'vote_answer' => 'abstain', 'user_id' => 'alice'],
					['vote_option_text' => 'C', 'vote_answer' => 'yes', 'user_id' => 'alice'],
					['vote_answer' => 'no'],
				],
			],
			uid: 'alice'
		);

		$this->assertSame(
			expected: [
				'options' => [
					['id' => 7, 'text' => 'A', 'votes' => 1, 'yes' => 1, 'no' => 1, 'maybe' => 1, 'ownAnswer' => 'maybe'],
					['id' => 0, 'text' => 'B', 'votes' => 2, 'yes' => 2, 'no' => 0, 'maybe' => 0, 'ownAnswer' => ''],
				],
				'totals' => ['yes' => 3, 'no' => 1, 'maybe' => 1],
			],
			actual: $tally
		);

	}//end testTallyRowsCountsAndMarksOwnAnswers()

	/**
	 * No options give no rows and zero totals, whatever the votes.
	 *
	 * @return void
	 */
	public function testNoOptionsTallyNothing(): void {
		$this->assertSame(
			expected: ['options' => [], 'totals' => ['yes' => 0, 'no' => 0, 'maybe' => 0]],
			actual: PollLinkService::tallyRows(rows: ['options' => [], 'votes' => [['vote_option_text' => '', 'vote_answer' => 'yes']]], uid: '')
		);

	}//end testNoOptionsTallyNothing()
}//end class
