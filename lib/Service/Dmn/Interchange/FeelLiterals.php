<?php

/**
 * OpenRegister FeelLiterals
 *
 * Reads FEEL literals and comma-separated lists of them, for the DMN import.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

/**
 * The FEEL literals the evaluator returns as they are: a string, a number, true, false or null.
 *
 * Split out of {@see DmnImportColumns}, which uses it to read output cells and
 * lists of values in input cells. No state.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class FeelLiterals {

	/**
	 * Whether every member is a FEEL literal other than null.
	 *
	 * @param array<int, string> $members The members.
	 *
	 * @return bool True when all are values.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function allValues(array $members): bool {
		foreach ($members as $member) {
			$literal = $this->parse(text: $member);
			if ($literal['ok'] === false || $literal['value'] === null) {
				return false;
			}
		}

		return true;
	}//end allValues()

	/**
	 * Split on the commas outside quotes, brackets and parentheses.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, string> The trimmed members.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function splitTopLevel(string $text): array {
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
	}//end splitTopLevel()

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

	/**
	 * Parse one FEEL literal.
	 *
	 * @param string $text The text.
	 *
	 * @return array{ok: bool, value: mixed} Whether it is a literal, and its value.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function parse(string $text): array {
		$text = trim($text);
		$fixed = ['' => null, 'null' => null, 'true' => true, 'false' => false];
		if (array_key_exists($text, $fixed) === true) {
			return ['ok' => true, 'value' => $fixed[$text]];
		}

		if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"$/s', $text, $string) === 1) {
			return ['ok' => true, 'value' => (string)preg_replace('/\\\\(.)/s', '$1', $string[1])];
		}

		return $this->parseNumber(text: $text);
	}//end parse()

	/**
	 * Parse one FEEL number literal.
	 *
	 * @param string $text The trimmed text.
	 *
	 * @return array{ok: bool, value: mixed} Whether it is a number, and its value.
	 */
	private function parseNumber(string $text): array {
		if (preg_match('/^-?\d+$/', $text) === 1) {
			return ['ok' => true, 'value' => (int)$text];
		}

		if (preg_match('/^-?(\d+\.\d*|\.\d+)$/', $text) === 1) {
			return ['ok' => true, 'value' => (float)$text];
		}

		return ['ok' => false, 'value' => null];
	}//end parseNumber()
}//end class
