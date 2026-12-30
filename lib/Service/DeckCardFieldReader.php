<?php

/**
 * Reads one Deck card's due date, labels and assignees.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The card-reading half of {@see DeckCardService}, split out of it.
 *
 * Deck's Card entity resolves getters through Entity::__call magic, so each
 * read is wrapped in its own try/catch.
 */
class DeckCardFieldReader {

	/**
	 * Constructor.
	 *
	 * @param LinkServiceRuntimeInterface $runtime The logger.
	 */
	public function __construct(
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Extract the due date string from a Deck card entity.
	 *
	 * Returns null when the card has no due date or `getDuedate()` is unavailable
	 * (resolved via OCP Entity magic — method_exists returns false).
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return string|null ISO 8601 datetime, or null.
	 */
	public function extractDueDate(object $card): ?string {
		try {
			$due = $card->getDuedate();
			if ($due instanceof \DateTimeInterface) {
				return $due->format(\DateTime::ATOM);
			}
		} catch (\Throwable $e) {
			// GetDuedate missing on this Deck version — leave null.
			$this->runtime->logger()->debug('[DeckCardService] Card due date not readable: ' . $e->getMessage());
		}

		return null;
	}//end extractDueDate()

	/**
	 * Extract the labels array from a Deck card entity.
	 *
	 * Returns an empty array when `getLabels()` is unavailable or returns an
	 * unexpected shape.
	 *
	 * @param object   $card     Deck Card entity.
	 * @param callable $mapLabel Maps one Deck label to its row.
	 *
	 * @return array
	 */
	public function extractLabels(object $card, callable $mapLabel): array {
		try {
			$rawLabels = $card->getLabels();
			if (is_array($rawLabels) === true) {
				$labels = [];
				foreach ($rawLabels as $label) {
					$labels[] = $mapLabel($label);
				}

				return $labels;
			}
		} catch (\Throwable $e) {
			// GetLabels missing or returned unexpected shape — leave empty.
			$this->runtime->logger()->debug('[DeckCardService] Card labels not readable: ' . $e->getMessage());
		}

		return [];
	}//end extractLabels()

	/**
	 * Extract the assignees array from a Deck card entity.
	 *
	 * Returns an empty array when `getAssignedUsers()` is unavailable.
	 *
	 * @param object   $card        Deck Card entity.
	 * @param callable $mapAssignee Maps one Deck assignment to its row.
	 *
	 * @return array
	 */
	public function extractAssignees(object $card, callable $mapAssignee): array {
		try {
			$rawAssignees = $card->getAssignedUsers();
			if (is_array($rawAssignees) === true) {
				$assignees = [];
				foreach ($rawAssignees as $assignment) {
					$assignees[] = $mapAssignee($assignment);
				}

				return $assignees;
			}
		} catch (\Throwable $e) {
			// GetAssignedUsers missing — leave empty.
			$this->runtime->logger()->debug('[DeckCardService] Card assignees not readable: ' . $e->getMessage());
		}

		return [];
	}//end extractAssignees()

}//end class
