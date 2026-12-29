<?php

/**
 * OpenRegister DeckPickerRows
 *
 * Deck boards, stacks and cards as id/title picker rows.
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

use Throwable;

/**
 * Turns Deck boards, stacks and their cards into the id/title rows the
 * card picker lists, skipping entities whose id cannot be read or is 0.
 *
 * @spec openspec/specs/deck-integration/spec.md
 */
final class DeckPickerRows {

	/**
	 * The readable stacks of a board, each with its board id and cards.
	 *
	 * @param array<int|string, mixed> $stacks  The board's stacks.
	 * @param int                      $boardId The board id.
	 *
	 * @return array<int,array{id:int,title:string,boardId:int,cards:list<array{id:int,title:string}>}>
	 *
	 * @spec openspec/specs/deck-integration/spec.md
	 */
	public function stackRows(array $stacks, int $boardId): array {
		$result = [];
		foreach ($stacks as $stack) {
			$row = self::idTitleRow(item: $stack);
			if ($row !== null) {
				$result[] = $row + ['boardId' => $boardId, 'cards' => $this->stackCards(stack: $stack)];
			}
		}

		return $result;
	}//end stackRows()

	/**
	 * The id/title rows of the cards Deck put on a stack; none when it carries no card list.
	 *
	 * @param object $stack A Deck stack from StackService::findAll().
	 *
	 * @return list<array{id:int,title:string}>
	 */
	private function stackCards(object $stack): array {
		try {
			$cards = $stack->getCards();
		} catch (Throwable $e) {
			return [];
		}

		if (is_array($cards) === false) {
			return [];
		}

		return $this->idTitleRows(items: $cards);
	}//end stackCards()

	/**
	 * The id/title rows of Deck boards or stacks, skipping those whose id cannot be read or is 0.
	 *
	 * @param array<int,object> $items Deck Board or Stack entities.
	 *
	 * @return list<array{id:int,title:string}>
	 *
	 * @spec openspec/specs/deck-integration/spec.md
	 */
	public function idTitleRows(array $items): array {
		$result = [];
		foreach ($items as $item) {
			$row = self::idTitleRow(item: $item);
			if ($row !== null) {
				$result[] = $row;
			}
		}

		return $result;
	}//end idTitleRows()

	/**
	 * The id and title of one Deck entity; its getters may be missing on some Deck versions.
	 *
	 * @param mixed $item A Deck board or stack.
	 *
	 * @return array{id: int, title: string}|null Null when the id cannot be read or is 0.
	 */
	private static function idTitleRow(mixed $item): ?array {
		try {
			$id = (int)$item->getId();
		} catch (Throwable $e) {
			return null;
		}

		$title = self::titleOf(item: $item);
		if ($id === 0) {
			return null;
		}

		return ['id' => $id, 'title' => $title];
	}//end idTitleRow()

	/**
	 * The title of a Deck entity; empty when its getter is missing or fails.
	 *
	 * @param mixed $item A Deck board or stack.
	 *
	 * @return string The title.
	 */
	private static function titleOf(mixed $item): string {
		try {
			return (string)$item->getTitle();
		} catch (Throwable $e) {
			return '';
		}
	}//end titleOf()
}//end class
