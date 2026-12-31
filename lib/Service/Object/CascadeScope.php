<?php

/**
 * OpenRegister Cascade Scope
 *
 * The children a cascading delete may take and the refusals when it may not.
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

use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;

/**
 * Checks what a delete may cascade to for DeleteObject: the caller's reach, the child rows' rules, the refusal.
 */
final class CascadeScope {

	/**
	 * Pure shapes of a cascading delete.
	 *
	 * @var CascadeShapes
	 */
	private readonly CascadeShapes $shapes;

	/**
	 * CascadeScope constructor
	 *
	 * @param DeletionChecks    $checks    The onDelete integrity and the cascade-child row rules.
	 * @param DeletionRecording $recording The deleting user and organisation.
	 */
	public function __construct(
		private readonly DeletionChecks $checks,
		private readonly DeletionRecording $recording,
	) {
		$this->shapes = new CascadeShapes();
	}//end __construct()

	/**
	 * Log a RESTRICT block and throw the exception.
	 *
	 * @param DeletionRun      $run      The resolved context and the uuid asked for.
	 * @param DeletionAnalysis $analysis The analysis result
	 *
	 * @return never
	 *
	 * @throws ReferentialIntegrityException Always thrown
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function logAndThrowRestrict(DeletionRun $run, DeletionAnalysis $analysis): never {
		[$userId] = $this->recording->attribution->actingUser();

		$this->checks->integrity->refuse(
			refused: new RefusedDeletion(objectUuid: $run->uuid, schemaId: $run->object()->getSchema(), userId: $userId),
			analysis: $analysis
		);
	}//end logAndThrowRestrict()

	/**
	 * Refuse the delete when the caller's reach does not cover every object it would change.
	 *
	 * Asked of each onDelete cascade, set-null and set-default target and each `cascade: true`
	 * child, before anything is written. The blocker names the property, not the object.
	 *
	 * @param DeletionRun                 $run      The root and the caller's reach.
	 * @param DeletionAnalysis            $analysis The onDelete analysis.
	 * @param array<string, CascadeChild> $children The checked `cascade: true` children, keyed by uuid.
	 *
	 * @return void
	 *
	 * @throws ReferentialIntegrityException When a dependent is outside the reach.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function refuseUnreachedDependents(DeletionRun $run, DeletionAnalysis $analysis, array $children): void {
		$reach = $run->caller->reach;
		if ($reach === null) {
			return;
		}

		foreach ($this->dependentsOf(analysis: $analysis, children: $children) as $dependent) {
			if ($reach((string)($dependent['objectUuid'] ?? '')) !== true) {
				$blocked = $this->shapes->blockedDependent(run: $run, propertyName: (string)($dependent['property'] ?? ''), reason: 'out_of_reach');
				$this->logAndThrowRestrict(run: $run, analysis: $blocked);
			}
		}
	}//end refuseUnreachedDependents()

	/**
	 * Every row the delete would touch: the analysed targets plus each child's own target.
	 *
	 * @param DeletionAnalysis $analysis The analysis of the object being deleted.
	 * @param array            $children The child deletions the run has planned.
	 *
	 * @return array
	 */
	private function dependentsOf(DeletionAnalysis $analysis, array $children): array {
		$dependents = array_merge($analysis->cascadeTargets, $analysis->nullifyTargets, $analysis->defaultTargets);
		foreach ($children as $child) {
			$dependents[] = $child->cascadeTarget();
		}

		return $dependents;
	}//end dependentsOf()
}//end class
