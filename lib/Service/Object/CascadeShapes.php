<?php

/**
 * OpenRegister Cascade Shapes
 *
 * Pure shapes of a cascading delete: analyses, targets, counts and cascade properties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;

/**
 * The value shapes DeleteObject builds while it cascades; none of them touches storage.
 */
final class CascadeShapes {

	/**
	 * The objects a cascade touched: deleted (less the retained ones), nullified and defaulted.
	 *
	 * @param DeletionAnalysis $analysis The deletion analysis.
	 * @param int              $retained How many cascade targets were retained.
	 *
	 * @return int The count.
	 */
	public function cascadeCount(DeletionAnalysis $analysis, int $retained): int {
		$cCount = (count($analysis->cascadeTargets) - $retained);
		$nCount = count($analysis->nullifyTargets);
		$dCount = count($analysis->defaultTargets);
		return (max(0, $cCount) + $nCount + $dCount);
	}//end cascadeCount()

	/**
	 * The analysis with the `cascade: true` children added as cascade targets.
	 *
	 * A child that is an onDelete cascade target already is not added twice.
	 *
	 * @param DeletionAnalysis            $analysis The onDelete analysis.
	 * @param array<string, CascadeChild> $children The checked children, keyed by uuid.
	 *
	 * @return DeletionAnalysis
	 */
	public function withChildren(DeletionAnalysis $analysis, array $children): DeletionAnalysis {
		return new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(
				cascadeTargets: $this->cascadeTargetsWith(targets: $analysis->cascadeTargets, children: $children),
				nullifyTargets: $analysis->nullifyTargets,
				defaultTargets: $analysis->defaultTargets
			),
			chainPaths: $analysis->chainPaths
		);
	}//end withChildren()

	/**
	 * The cascade targets with each child added that is not a target already.
	 *
	 * @param array<int, array<string, mixed>> $targets  The onDelete cascade targets.
	 * @param array<string, CascadeChild>      $children The checked children, keyed by uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function cascadeTargetsWith(array $targets, array $children): array {
		$known = array_flip(array_map(static fn (array $target): string => (string)($target['objectUuid'] ?? ''), $targets));
		foreach ($children as $uuid => $child) {
			if (isset($known[$uuid]) === false) {
				$targets[] = $child->cascadeTarget();
			}
		}

		return $targets;
	}//end cascadeTargetsWith()

	/**
	 * The children the cascade deleted: all but the retained ones.
	 *
	 * @param array<string, CascadeChild>      $children The checked children, keyed by uuid.
	 * @param array<int, array<string, mixed>> $retained The retained reports.
	 *
	 * @return array<int, ObjectEntity>
	 */
	public function withoutRetained(array $children, array $retained): array {
		foreach ($retained as $report) {
			unset($children[(string)($report['uuid'] ?? '')]);
		}

		return array_values(array_map(static fn (CascadeChild $child): ObjectEntity => $child->entity, $children));
	}//end withoutRetained()

	/**
	 * The analysis that refuses a root over one dependent: a cascade child outside its table, or one outside the reach.
	 *
	 * The blocker names the property, not the referenced id.
	 *
	 * @param DeletionRun $run          The root.
	 * @param string      $propertyName The cascade property.
	 * @param string      $reason       Why the dependent blocks.
	 *
	 * @return DeletionAnalysis
	 */
	public function blockedDependent(DeletionRun $run, string $propertyName, string $reason='out_of_scope'): DeletionAnalysis {
		return new DeletionAnalysis(
			deletable: false,
			blockers: [[
				'objectUuid' => '',
				'schema' => $run->object()->getSchema(),
				'property' => $propertyName,
				'action' => 'CASCADE',
				'reason' => $reason,
				'chain' => [],
			]]
		);
	}//end blockedDependent()

	/**
	 * Build cascade context metadata for audit trail tagging.
	 *
	 * @param DeletionRun      $run      The root's context (trigger schema) and uuid.
	 * @param DeletionAnalysis $analysis The deletion analysis
	 *
	 * @return array|null The cascade context, or null if no cascades occurred
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function buildCascadeContext(DeletionRun $run, DeletionAnalysis $analysis): ?array {
		$counts = self::cascadeCounts(analysis: $analysis);
		if (array_sum($counts) === 0) {
			return null;
		}

		return [
			'action_type' => 'referential_integrity.root_delete',
			'triggerObject' => $run->uuid,
			'triggerSchema' => $run->triggerSlug(),
		] + $counts;

	}//end buildCascadeContext()

	/**
	 * The number of cascade, set-null and set-default targets of a deletion, under their audit keys.
	 *
	 * @param DeletionAnalysis $analysis The deletion analysis.
	 *
	 * @return array{cascadeDeleteCount: int, setNullCount: int, setDefaultCount: int}
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function cascadeCounts(DeletionAnalysis $analysis): array {
		return [
			'cascadeDeleteCount' => count($analysis->cascadeTargets),
			'setNullCount' => count($analysis->nullifyTargets),
			'setDefaultCount' => count($analysis->defaultTargets),
		];
	}//end cascadeCounts()

	/**
	 * A link from a root's table through the cascade property with this name and definition, with no child yet.
	 *
	 * @param RegisterSchema       $owner      The root's table.
	 * @param string               $name       The property's name.
	 * @param array<string, mixed> $definition The property's definition.
	 *
	 * @return CascadeLink The link.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function cascadeLink(RegisterSchema $owner, string $name, array $definition): CascadeLink {
		return new CascadeLink(owner: $owner, property: new CascadeProperty(name: $name, definition: $definition));
	}//end cascadeLink()

	/**
	 * Whether a schema property declares `cascade: true`.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return bool
	 */
	public function isCascadeProperty(mixed $property): bool {
		return (isset($property['cascade']) === true && $property['cascade'] === true);
	}//end isCascadeProperty()

	/**
	 * The candidate references in one cascade property's value: none for null,
	 * the members of an array, or the single value.
	 *
	 * @param mixed $value The property value.
	 *
	 * @return array<mixed>
	 */
	public function cascadeCandidatesOf(mixed $value): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === true) {
			return $value;
		}

		return [$value];
	}//end cascadeCandidatesOf()

	/**
	 * The scalar, non-empty candidates as id strings, in order.
	 *
	 * @param array<mixed> $candidates The candidate references.
	 *
	 * @return array<int, string>
	 */
	public function usableCascadeIds(array $candidates): array {
		$ids = [];
		foreach ($candidates as $candidate) {
			if (is_scalar($candidate) === false || (string)$candidate === '') {
				continue;
			}

			$ids[] = (string)$candidate;
		}

		return $ids;
	}//end usableCascadeIds()

	/**
	 * The value as an integer id when it is numeric, otherwise null.
	 *
	 * @param mixed $value A register or schema reference.
	 *
	 * @return int|null The id.
	 */
	public function numericIdOrNull(mixed $value): ?int {
		if (is_numeric($value) === true) {
			return (int)$value;
		}

		return null;
	}//end numericIdOrNull()
}//end class
