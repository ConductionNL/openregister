<?php

/**
 * Tallies a poll's votes per option for one reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Counts yes / no / maybe per option and marks the reader's own answer.
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
class PollVoteTally {

	/**
	 * Constructor.
	 *
	 * @param string $uid The reader; '' marks no vote as own.
	 */
	public function __construct(
		private readonly string $uid,
	) {
	}//end __construct()

	/**
	 * Count the votes per option, and the yes / no / maybe totals.
	 *
	 * @param array<int,array<string,mixed>> $options `polls_options` rows (id, poll_option_text).
	 * @param array<int,array<string,mixed>> $votes   `polls_votes` rows (vote_option_text, vote_answer, user_id).
	 *
	 * @return array{options: array<int,array<string,mixed>>, totals: array<string,int>}
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function rows(array $options, array $votes): array {
		$byText = self::emptyOptionRows(options: $options);
		$totals = ['yes' => 0, 'no' => 0, 'maybe' => 0];
		foreach ($votes as $vote) {
			$read            = $this->readVote(vote: $vote);
			[$text, $answer] = $read;
			if (isset($byText[$text]) === true && isset($totals[$answer]) === true) {
				$byText[$text] = self::countVote(row: $byText[$text], read: $read);
				$totals[$answer]++;
			}
		}

		return ['options' => self::withYesVotes(rows: $byText), 'totals' => $totals];
	}//end rows()

	/**
	 * One zero-count tally row per option, keyed by option text.
	 *
	 * @param array<int,array<string,mixed>> $options `polls_options` rows (id, poll_option_text).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function emptyOptionRows(array $options): array {
		$byText = [];
		foreach ($options as $option) {
			$text          = (string)($option['poll_option_text'] ?? '');
			$byText[$text] = ['id' => (int)($option['id'] ?? 0), 'text' => $text, 'votes' => 0, 'yes' => 0, 'no' => 0, 'maybe' => 0, 'ownAnswer' => ''];
		}

		return $byText;
	}//end emptyOptionRows()
	/**
	 * A vote as [option text, answer, whether it is the reader's own].
	 *
	 * @param array<string,mixed> $vote A `polls_votes` row.
	 *
	 * @return array{0:string,1:string,2:bool}
	 */
	private function readVote(array $vote): array {
		$own = ($this->uid !== '' && (string)($vote['user_id'] ?? '') === $this->uid);

		return [(string)($vote['vote_option_text'] ?? ''), (string)($vote['vote_answer'] ?? ''), $own];
	}//end readVote()
	/**
	 * A tally row with one more answer counted, marked as own when it is.
	 *
	 * @param array<string,mixed>          $row  The option's tally row.
	 * @param array{0:string,1:string,2:bool} $read The vote, as readVote() gives it.
	 *
	 * @return array<string,mixed>
	 */
	private static function countVote(array $row, array $read): array {
		[, $answer, $own] = $read;
		$row[$answer]++;
		if ($own === true) {
			$row['ownAnswer'] = $answer;
		}

		return $row;
	}//end countVote()
	/**
	 * The tally rows as a list, each with `votes` set to its yes answers.
	 *
	 * @param array<string,array<string,mixed>> $rows Tally rows keyed by option text.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function withYesVotes(array $rows): array {
		$list = [];
		foreach ($rows as $row) {
			$row['votes'] = $row['yes'];
			$list[]       = $row;
		}

		return $list;
	}//end withYesVotes()
}//end class
