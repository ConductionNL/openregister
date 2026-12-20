<?php

/**
 * The config of one step in a flow graph's node list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * Finds a step's config among a graph's node entries by its id.
 *
 * Built by {@see TaskFormResolver} when it resolves a run's step declaration:
 * the first node whose trimmed id matches is the step.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
final class TaskStepConfig {

	/**
	 * The config of the first node carrying the step's id.
	 *
	 * @param array<int, mixed> $nodes The graph's node entries.
	 * @param string $nodeId The step's id.
	 *
	 * @return array<string, mixed>|null The step's config, or null when no node carries the id.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function configOf(array $nodes, string $nodeId): ?array {
		foreach ($nodes as $node) {
			if ($this->isStep(node: $node, nodeId: $nodeId) === true) {
				return (array)($node['config'] ?? []);
			}
		}

		return null;
	}//end configOf()

	/**
	 * Whether a node entry is the step with this id.
	 *
	 * @param mixed $node A node entry.
	 * @param string $nodeId The step's id.
	 *
	 * @return bool True when the entry is a node whose trimmed id matches.
	 *
	 * @psalm-assert-if-true array $node
	 * @phpstan-assert-if-true array<string, mixed> $node
	 */
	private function isStep(mixed $node, string $nodeId): bool {
		return is_array($node) === true && trim((string)($node['id'] ?? '')) === $nodeId;
	}//end isStep()

}//end class
