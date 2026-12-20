<?php

/**
 * DeckCardFacts
 *
 * Reads the due date, labels and assignees off a Deck card entity for the
 * leaf row DeckCardService returns. Split out of DeckCardService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Psr\Log\LoggerInterface;

/**
 * The card facts of a Deck card: due date, labels, assignees.
 *
 * Each getter resolves through Deck's Entity magic, so each read has its own
 * try/catch and degrades to null or an empty list.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-8
 */
final class DeckCardFacts {

	/**
	 * Constructor.
	 *
	 * @param DeckRowMapper   $rows   Maps a Deck label or assignment to its leaf-row shape.
	 * @param LoggerInterface $logger Logger for unreadable card getters.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeckRowMapper $rows,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The due date, labels and assignees of a Deck card.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array{dueDate: ?string, labels: array, assignees: array}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-8
	 */
	public function of(object $card): array {
		return [
			'dueDate' => $this->extractDueDate(card: $card),
			'labels' => $this->extractLabels(card: $card),
			'assignees' => $this->extractAssignees(card: $card),
		];
	}//end of()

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
	private function extractDueDate(object $card): ?string {
		try {
			$due = $card->getDuedate();
			if ($due instanceof \DateTimeInterface) {
				return $due->format(\DateTime::ATOM);
			}
		} catch (\Throwable $e) {
			// GetDuedate missing on this Deck version — leave null.
			$this->logger->debug('[DeckCardService] Card due date not readable: ' . $e->getMessage());
		}

		return null;
	}//end extractDueDate()

	/**
	 * Extract the labels array from a Deck card entity.
	 *
	 * Returns an empty array when `getLabels()` is unavailable or returns an
	 * unexpected shape.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array
	 */
	private function extractLabels(object $card): array {
		try {
			$rawLabels = $card->getLabels();
			if (is_array($rawLabels) === true) {
				$labels = [];
				foreach ($rawLabels as $label) {
					$labels[] = $this->rows->label(label: $label);
				}

				return $labels;
			}
		} catch (\Throwable $e) {
			// GetLabels missing or returned unexpected shape — leave empty.
			$this->logger->debug('[DeckCardService] Card labels not readable: ' . $e->getMessage());
		}

		return [];
	}//end extractLabels()

	/**
	 * Extract the assignees array from a Deck card entity.
	 *
	 * Returns an empty array when `getAssignedUsers()` is unavailable.
	 *
	 * @param object $card Deck Card entity.
	 *
	 * @return array
	 */
	private function extractAssignees(object $card): array {
		try {
			$rawAssignees = $card->getAssignedUsers();
			if (is_array($rawAssignees) === true) {
				$assignees = [];
				foreach ($rawAssignees as $assignment) {
					$assignees[] = $this->rows->assignee(assignment: $assignment);
				}

				return $assignees;
			}
		} catch (\Throwable $e) {
			// GetAssignedUsers missing — leave empty.
			$this->logger->debug('[DeckCardService] Card assignees not readable: ' . $e->getMessage());
		}

		return [];
	}//end extractAssignees()
}//end class
