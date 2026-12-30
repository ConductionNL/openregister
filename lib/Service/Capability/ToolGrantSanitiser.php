<?php
/**
 * Tool Grant Sanitiser
 *
 * Cleans a stored tool-grant structure (app → subject → action → entries) before
 * ToolGrantSet holds it: the value is decoded JSON from an older version of this
 * app or from an API caller, so it is not trusted to be well formed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/structured-tool-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Capability;

/**
 * Drops every level that is not a non-empty string key over an array, and every
 * entry ToolGrantCodec does not accept; an action left without entries, a subject
 * without actions and an app without subjects are dropped with it.
 *
 * @spec openspec/specs/structured-tool-grants/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) {@see ToolGrantCodec} is a pure,
 *   stateless grammar, a namespace for functions, not a collaborator; the same
 *   reason ToolGrantSet gives, which this code was moved from unchanged.
 */
final class ToolGrantSanitiser {

	/**
	 * Drop anything in a stored structure that is not shaped like a grant.
	 *
	 * The value arrives as decoded JSON written by a previous version of this
	 * app or by an API caller, so it is not trusted to be well formed.
	 *
	 * @param array<mixed> $raw The stored structure.
	 *
	 * @return array<string, array<string, array<string, array<int, string|array<string, mixed>>>>> The clean structure.
	 */
	public function sanitise(array $raw): array {
		$clean = [];
		foreach ($raw as $app => $subjects) {
			if ($this->isUsableLevel(key: $app, value: $subjects) === false) {
				continue;
			}

			$kept = $this->sanitiseSubjects(subjects: $subjects);
			if ($kept !== []) {
				$clean[$app] = $kept;
			}
		}

		return $clean;
	}//end sanitise()

	/**
	 * The usable subjects of one app, each with its usable actions.
	 *
	 * @param array<mixed> $subjects The stored subjects for one app.
	 *
	 * @return array<string, array<string, array<int, string|array<string, mixed>>>> The clean subjects.
	 */
	private function sanitiseSubjects(array $subjects): array {
		$clean = [];
		foreach ($subjects as $subject => $actions) {
			if ($this->isUsableLevel(key: $subject, value: $actions) === false) {
				continue;
			}

			$kept = $this->sanitiseActions(actions: $actions);
			if ($kept !== []) {
				$clean[$subject] = $kept;
			}
		}

		return $clean;
	}//end sanitiseSubjects()

	/**
	 * Whether one level of the stored structure is worth descending into.
	 *
	 * Both the app and the subject level ask the same two questions — is the key
	 * a usable name, and is the value something to walk — and the stored value is
	 * decoded JSON written by an older build or an API caller, so neither can be
	 * assumed.
	 *
	 * @param mixed $key   The level's key.
	 * @param mixed $value The level's value.
	 *
	 * @return bool True when it can be descended into.
	 */
	private function isUsableLevel(mixed $key, mixed $value): bool {
		return (is_string($key) === true && $key !== '' && is_array($value) === true);
	}//end isUsableLevel()

	/**
	 * The usable entries of one subject's actions.
	 *
	 * @param array<mixed> $actions The stored actions for one subject.
	 *
	 * @return array<string, array<int, string|array<string, mixed>>> The clean actions.
	 */
	private function sanitiseActions(array $actions): array {
		$clean = [];
		foreach ($actions as $action => $entry) {
			if (is_string($action) === false || $action === '') {
				continue;
			}

			$kept = $this->sanitiseEntries(candidates: $this->candidatesOf(entry: $entry));
			if ($kept !== []) {
				$clean[$action] = $kept;
			}
		}

		return $clean;
	}//end sanitiseActions()

	/**
	 * The entries one stored action holds, as a list.
	 *
	 * An action holds a LIST of entries, but a single unconstrained grant may be
	 * written as the bare id — that is the common case, and spelling every one of
	 * them `["id"]` in stored JSON would bury the few that genuinely carry
	 * constraints. A single constrained entry (a map) is wrapped the same way.
	 *
	 * @param mixed $entry The stored action value.
	 *
	 * @return array<mixed> The candidate entries.
	 */
	private function candidatesOf(mixed $entry): array {
		if (is_array($entry) === false || array_is_list($entry) === false) {
			return [$entry];
		}

		return $entry;
	}//end candidatesOf()

	/**
	 * The usable entries among one action's candidates, in order.
	 *
	 * @param array<mixed> $candidates The candidate entries.
	 *
	 * @return array<int, string|array<string, mixed>> The clean entries.
	 */
	private function sanitiseEntries(array $candidates): array {
		$kept = [];
		foreach ($candidates as $candidate) {
			$one = ToolGrantCodec::sanitiseEntry(entry: $candidate);
			if ($one !== null) {
				$kept[] = $one;
			}
		}

		return $kept;
	}//end sanitiseEntries()
}//end class
