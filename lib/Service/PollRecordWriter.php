<?php

/**
 * PollRecordWriter
 *
 * Inserts a new poll into NC Polls' own tables (`oc_polls_polls` and
 * `oc_polls_options`) for {@see PollLinkService::createAndLinkPoll()}. Polls'
 * own PollService::add needs Polls' UserSession, which is not bootstrapped
 * inside an OpenRegister controller, so the rows are written directly.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Writes a created poll and its options into the NC Polls tables.
 */
final class PollRecordWriter {
	/**
	 * Fixed `polls_polls` column values for a created poll: [value, parameter type].
	 */
	private const POLL_DEFAULTS = [
		'deleted' => [0, IQueryBuilder::PARAM_INT],
		'access' => ['private', IQueryBuilder::PARAM_STR],
		'anonymous' => [0, IQueryBuilder::PARAM_INT],
		'allow_maybe' => [1, IQueryBuilder::PARAM_INT],
		'allow_proposals' => ['disallow', IQueryBuilder::PARAM_STR],
		'show_results' => ['always', IQueryBuilder::PARAM_STR],
		'admin_access' => [0, IQueryBuilder::PARAM_INT],
		'allow_comment' => [1, IQueryBuilder::PARAM_INT],
		'hide_booked_up' => [1, IQueryBuilder::PARAM_INT],
		'use_no' => [1, IQueryBuilder::PARAM_INT],
		'voting_variant' => ['simple', IQueryBuilder::PARAM_STR],
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db      Database connection.
	 * @param LinkServiceRuntimeInterface $runtime The current user and the logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Insert the polls_polls row and its options, returning the new poll id.
	 *
	 * @param PollDraft $draft The poll, with owner and creation time.
	 *
	 * @return int The new poll id.
	 *
	 * @throws Exception When the insert fails or the new id cannot be retrieved.
	 */
	public function insertPollRecord(PollDraft $draft): int {
		try {
			$insert = $this->db->getQueryBuilder();
			$insert->insert('polls_polls')->values($this->pollRecordValues(insert: $insert, draft: $draft));
			$insert->executeStatement();

			$pollId = $this->createdPollId();
			$this->insertPollOptions(pollId: $pollId, draft: $draft);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('Failed to create poll: ' . $e->getMessage());
			throw new Exception('Failed to create poll: ' . $e->getMessage(), 500);
		}

		return $pollId;
	}//end insertPollRecord()

	/**
	 * The id of the poll just inserted.
	 *
	 * @return int
	 *
	 * @throws Exception When the id cannot be retrieved (500).
	 */
	private function createdPollId(): int {
		// OCP\IDBConnection::lastInsertId(string $table) requires the table; a zero
		// id falls through to the explicit throw below.
		$pollId = (int)$this->db->lastInsertId('*PREFIX*polls_polls_id_seq');
		if ($pollId === 0) {
			throw new Exception('Failed to retrieve created poll id', 500);
		}

		return $pollId;
	}//end createdPollId()

	/**
	 * The `polls_polls` column values for a new poll: its content, then the fixed defaults.
	 *
	 * @param IQueryBuilder $insert The insert being built.
	 * @param PollDraft     $draft  The poll, with owner and creation time.
	 *
	 * @return array<string,mixed>
	 */
	private function pollRecordValues(IQueryBuilder $insert, PollDraft $draft): array {
		$values = [
			'type' => $insert->createNamedParameter($draft->pollType()),
			'title' => $insert->createNamedParameter($draft->storedTitle()),
			'description' => $insert->createNamedParameter($draft->description),
			'owner' => $insert->createNamedParameter($draft->owner()),
			'created' => $insert->createNamedParameter($draft->created(), IQueryBuilder::PARAM_INT),
			'expire' => $insert->createNamedParameter($draft->expire(), IQueryBuilder::PARAM_INT),
		];

		return array_merge($values, $this->namedValues(qb: $insert, columns: self::POLL_DEFAULTS));
	}//end pollRecordValues()

	/**
	 * Named parameters for fixed column values.
	 *
	 * @param IQueryBuilder                                                                     $qb      The query being built.
	 * @param array<string,array{0:int|string,1:IQueryBuilder::PARAM_INT|IQueryBuilder::PARAM_STR}> $columns Column => [value, type].
	 *
	 * @return array<string,mixed>
	 */
	private function namedValues(IQueryBuilder $qb, array $columns): array {
		$values = [];
		foreach ($columns as $column => $spec) {
			$values[$column] = $qb->createNamedParameter($spec[0], $spec[1]);
		}

		return $values;
	}//end namedValues()

	/**
	 * Insert poll options.
	 *
	 * @param int       $pollId Created poll id.
	 * @param PollDraft $draft  The poll, with owner and creation time.
	 *
	 * @return void
	 */
	private function insertPollOptions(int $pollId, PollDraft $draft): void {
		$order = 0;
		foreach ($draft->options() as $option) {
			$text = trim((string)$option);
			if ($text === '') {
				continue;
			}

			$order++;
			$timestamp = $this->optionTimestamp(text: $text, draft: $draft);
			$this->insertPollOption(option: new PollOptionRow(pollId: $pollId, text: $text, order: $order, timestamp: $timestamp), draft: $draft);
		}
	}//end insertPollOptions()

	/**
	 * Insert one poll option.
	 *
	 * @param PollOptionRow $option The option of the created poll.
	 * @param PollDraft     $draft  The poll, with owner and creation time.
	 *
	 * @return void
	 */
	private function insertPollOption(PollOptionRow $option, PollDraft $draft): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('polls_options')->values(
			array_merge(
				$this->optionContentValues(qb: $qb, option: $option),
				$this->optionMetaValues(qb: $qb, draft: $draft)
			)
		);
		$qb->executeStatement();
	}//end insertPollOption()

	/**
	 * The option's timestamp: the parsed date for a date poll, else 0.
	 *
	 * @param string    $text  The option text.
	 * @param PollDraft $draft The poll.
	 *
	 * @return int
	 */
	private function optionTimestamp(string $text, PollDraft $draft): int {
		if ($draft->pollType() !== 'datePoll') {
			return 0;
		}

		$parsedTime = strtotime($text);
		if ($parsedTime === false) {
			return 0;
		}

		return $parsedTime;
	}//end optionTimestamp()

	/**
	 * The `polls_options` columns that describe the option itself.
	 *
	 * @param IQueryBuilder $qb     The insert being built.
	 * @param PollOptionRow $option The option of the created poll.
	 *
	 * @return array<string,mixed>
	 */
	private function optionContentValues(IQueryBuilder $qb, PollOptionRow $option): array {
		return [
			'poll_id' => $qb->createNamedParameter($option->pollId, IQueryBuilder::PARAM_INT),
			'poll_option_text' => $qb->createNamedParameter(mb_substr($option->text, 0, 1024)),
			'poll_option_hash' => $qb->createNamedParameter($option->hash()),
			'order' => $qb->createNamedParameter($option->order, IQueryBuilder::PARAM_INT),
			'timestamp' => $qb->createNamedParameter($option->timestamp, IQueryBuilder::PARAM_INT),
		];
	}//end optionContentValues()

	/**
	 * The `polls_options` bookkeeping columns: fixed flags, owner and creation time.
	 *
	 * @param IQueryBuilder $qb    The insert being built.
	 * @param PollDraft     $draft The poll, with owner and creation time.
	 *
	 * @return array<string,mixed>
	 */
	private function optionMetaValues(IQueryBuilder $qb, PollDraft $draft): array {
		$int = IQueryBuilder::PARAM_INT;

		return [
			'duration' => $qb->createNamedParameter(0, $int),
			'confirmed' => $qb->createNamedParameter(0, $int),
			'owner' => $qb->createNamedParameter($draft->owner()),
			'released' => $qb->createNamedParameter(0, $int),
			'deleted' => $qb->createNamedParameter(0, $int),
			'created' => $qb->createNamedParameter($draft->created(), $int),
		];
	}//end optionMetaValues()
}//end class
