<?php

/**
 * FeelListMembers
 *
 * Splits a FEEL list on its top-level commas: commas inside a quoted string
 * or inside brackets do not split.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

/**
 * The top-level members of a FEEL list.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class FeelListMembers {

	/**
	 * Split on the commas outside quotes, brackets and parentheses.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, string> The trimmed members.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function split(string $text): array {
		$members = [''];
		$state   = ['quoted' => false, 'escaped' => false, 'depth' => 0];
		foreach (str_split($text) as $char) {
			if ($state['quoted'] === false && $char === ',' && $state['depth'] === 0) {
				$members[] = '';
				continue;
			}

			$members[array_key_last($members)] .= $char;
			$state = $this->scanned(state: $state, char: $char);
		}

		return array_map('trim', $members);
	}//end split()

	/**
	 * The scanner state after one character: inside quotes, after a backslash, and the bracket depth.
	 *
	 * @param array{quoted: bool, escaped: bool, depth: int} $state The state before the character.
	 * @param string                                         $char  The character.
	 *
	 * @return array{quoted: bool, escaped: bool, depth: int} The state after it.
	 */
	private function scanned(array $state, string $char): array {
		if ($state['quoted'] === true) {
			return [
				'quoted'  => ($state['escaped'] === true || $char !== '"'),
				'escaped' => ($state['escaped'] === false && $char === '\\'),
				'depth'   => $state['depth'],
			];
		}

		$depth = $state['depth'] + (int)in_array($char, ['(', '['], true) - (int)in_array($char, [')', ']'], true);
		return ['quoted' => ($char === '"'), 'escaped' => false, 'depth' => $depth];
	}//end scanned()
}//end class
