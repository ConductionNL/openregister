<?php

/**
 * OpenRegister PayloadPathWrite
 *
 * One leaf value written at a path into a transition payload.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Writes one leaf at a path into a payload, creating the parents it needs.
 *
 * Used by {@see TransitionInputPaths::unfold()} to turn a literal dotted key
 * into the nested shape: the leaf replaces whatever stood there, and a parent
 * that holds no map is replaced by one.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class PayloadPathWrite {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $path  The path segments, at least one.
	 * @param mixed              $value The leaf value.
	 */
	public function __construct(
		private readonly array $path,
		private readonly mixed $value,
	) {
	}//end __construct()

	/**
	 * The payload with the leaf set.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return array<string, mixed> The payload with the leaf at the path.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function into(array $data): array {
		$rest = $this->path;
		$head = array_shift($rest);
		if ($rest === []) {
			$data[$head] = $this->value;
			return $data;
		}

		$child = $data[$head] ?? [];
		if (is_array($child) === false) {
			$child = [];
		}

		$data[$head] = (new self(path: $rest, value: $this->value))->into(data: $child);
		return $data;
	}//end into()
}//end class
