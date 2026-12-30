<?php

/**
 * OpenRegister DeckCardFields
 *
 * The fields a Deck card link row caches, read from a Deck card.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCP\IUserManager;
use Throwable;

/**
 * Reads a Deck card's due date, labels, assignees and board/list titles
 * into the shape a Deck link row caches; each read is defensive, so a
 * missing entity method leaves that field empty.
 *
 * @spec openspec/specs/deck-integration/spec.md
 */
final class DeckCardFields {

	/**
	 * Constructor.
	 *
	 * @param LinkServiceRuntimeInterface $runtime     Supplies the logger.
	 * @param IUserManager       $userManager User lookup for assignee displayName.
	 */
	public function __construct(
		private readonly LinkServiceRuntimeInterface $runtime,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * Extract `dueDate`/`labels`/`assignees` from a Deck card.
	 *
	 * Returns:
	 *   - `dueDate`     — ISO 8601 string or null
	 *   - `dueDateRaw`  — DateTime|null (for persistence)
	 *   - `labels`      — list of {id,title,color}
	 *   - `assignees`   — list of {uid,type,displayName}
	 *
	 * Each call is defensive: missing entity methods are swallowed.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array{dueDate:?string,dueDateRaw:?DateTime,labels:array,assignees:array,boardTitle:string,stackTitle:string}
	 *
	 * @spec openspec/specs/deck-integration/spec.md
	 */
	public function extractCardFields(object $card): array {
		[$dueDate, $dueDateRaw] = $this->cardDueDates(card: $card);

		return [
			'dueDate' => $dueDate,
			'dueDateRaw' => $dueDateRaw,
			'labels' => $this->cardLabels(card: $card),
			'assignees' => $this->cardAssignees(card: $card),
			'boardTitle' => $this->relatedTitle(card: $card, getter: 'getRelatedBoard'),
			'stackTitle' => $this->relatedTitle(card: $card, getter: 'getRelatedStack'),
		];
	}//end extractCardFields()

	/**
	 * The due date of a card as an ATOM string and as a DateTime; nulls when it has none.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array{0:?string,1:?DateTime}
	 */
	private function cardDueDates(object $card): array {
		try {
			$due = $card->getDuedate();
			if ($due instanceof \DateTimeInterface) {
				$dueDate = $due->format(DateTime::ATOM);
				return [$dueDate, new DateTime($dueDate)];
			}
		} catch (Throwable $e) {
			// Leave default null.
			$this->runtime->logger()->debug('[DeckLinkService] Card due date not readable: ' . $e->getMessage());
		}

		return [null, null];
	}//end cardDueDates()

	/**
	 * The mapped labels of a card; none when they cannot be read.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function cardLabels(object $card): array {
		$labels = [];
		try {
			$rawLabels = $card->getLabels();
			if (is_array($rawLabels) === true) {
				foreach ($rawLabels as $label) {
					$labels[] = $this->mapLabel(label: $label);
				}
			}
		} catch (Throwable $e) {
			// Leave default empty.
			$this->runtime->logger()->debug('[DeckLinkService] Card labels not readable: ' . $e->getMessage());
		}

		return $labels;
	}//end cardLabels()

	/**
	 * The mapped assignees of a card; none when they cannot be read.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function cardAssignees(object $card): array {
		$assignees = [];
		try {
			$rawAssignees = $card->getAssignedUsers();
			if (is_array($rawAssignees) === true) {
				foreach ($rawAssignees as $assignment) {
					$assignees[] = $this->mapAssignee(assignment: $assignment);
				}
			}
		} catch (Throwable $e) {
			// Leave default empty.
			$this->runtime->logger()->debug('[DeckLinkService] Card assignees not readable: ' . $e->getMessage());
		}

		return $assignees;
	}//end cardAssignees()

	/**
	 * The title of the board or list Deck's card lookup put on the card, or ''.
	 *
	 * @param object $card   The card as Deck's card service returned it.
	 * @param string $getter `getRelatedBoard` or `getRelatedStack`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/deck-integration/spec.md
	 */
	private function relatedTitle(object $card, string $getter): string {
		try {
			$related = $card->{$getter}();
			if (is_object($related) === true) {
				return (string)$related->getTitle();
			}
		} catch (Throwable $e) {
			// Leave the title empty.
			$this->runtime->logger()->debug('[DeckLinkService] Card relation title not readable via ' . $getter . ': ' . $e->getMessage());
		}

		return '';
	}//end relatedTitle()

	/**
	 * Map a Deck Label entity to the leaf-row shape.
	 *
	 * @param object $label Deck Label.
	 *
	 * @return array{id:?int,title:string,color:string}
	 */
	private function mapLabel(object $label): array {
		return (new DeckRowMapper(userManager: $this->userManager))->label(label: $label);
	}//end mapLabel()

	/**
	 * Map a Deck Assignment entity to the leaf-row shape.
	 *
	 * @param object $assignment Deck Assignment.
	 *
	 * @return array{uid:string,type:string,displayName:string}
	 */
	private function mapAssignee(object $assignment): array {
		return (new DeckRowMapper(userManager: $this->userManager))->assignee(assignment: $assignment);
	}//end mapAssignee()
}//end class
