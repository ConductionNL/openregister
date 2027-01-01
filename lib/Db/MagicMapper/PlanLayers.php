<?php

/**
 * PlanLayers: the wrapping nodes of a plan, peeled off the node they sit on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\Group;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;

/**
 * A plan's wrapping nodes, peeled from the top in the order Slice, Distinct, Project, Sort,
 * Group, Filter, each null when the plan has none, and the node under them as `source`.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanLayers {

	/**
	 * The Slice, or null.
	 *
	 * @var Slice|null
	 */
	public readonly ?Slice $slice;

	/**
	 * Whether the plan asks for distinct rows.
	 *
	 * @var bool
	 */
	public readonly bool $distinct;

	/**
	 * The Project, or null.
	 *
	 * @var Project|null
	 */
	public readonly ?Project $project;

	/**
	 * The Sort, or null.
	 *
	 * @var Sort|null
	 */
	public readonly ?Sort $sort;

	/**
	 * The Group, or null.
	 *
	 * @var Group|null
	 */
	public readonly ?Group $group;

	/**
	 * The Filter, or null.
	 *
	 * @var Filter|null
	 */
	public readonly ?Filter $filter;

	/**
	 * The node under the wrapping nodes.
	 *
	 * @var PlanNode
	 */
	public readonly PlanNode $source;

	/**
	 * Peel the wrapping nodes off a plan.
	 *
	 * @param PlanNode $plan The plan.
	 */
	public function __construct(PlanNode $plan) {
		[$this->slice, $distinct, $this->project, $this->sort, $this->group, $this->filter, $this->source] = self::peel(plan: $plan);
		$this->distinct = $distinct !== null;
	}//end __construct()

	/**
	 * The wrapping nodes in the order Slice, Distinct, Project, Sort, Group, Filter, each null when
	 * absent, followed by the node under them.
	 *
	 * @param PlanNode $plan The plan.
	 *
	 * @return array{0: Slice|null, 1: Distinct|null, 2: Project|null, 3: Sort|null, 4: Group|null, 5: Filter|null, 6: PlanNode}
	 */
	private static function peel(PlanNode $plan): array {
		$slice    = self::layer(plan: $plan, class: Slice::class);
		$plan     = $slice->input ?? $plan;
		$distinct = self::layer(plan: $plan, class: Distinct::class);
		$plan     = $distinct->input ?? $plan;
		$project  = self::layer(plan: $plan, class: Project::class);
		$plan     = $project->input ?? $plan;
		$sort     = self::layer(plan: $plan, class: Sort::class);
		$plan     = $sort->input ?? $plan;
		$group    = self::layer(plan: $plan, class: Group::class);
		$plan     = $group->input ?? $plan;
		$filter   = self::layer(plan: $plan, class: Filter::class);

		return [$slice, $distinct, $project, $sort, $group, $filter, $filter->input ?? $plan];
	}//end peel()

	/**
	 * The plan itself when it is a node of the given class, else null.
	 *
	 * @param PlanNode        $plan  The plan.
	 * @param class-string<T> $class The node class.
	 *
	 * @return T|null
	 *
	 * @template T of PlanNode
	 */
	private static function layer(PlanNode $plan, string $class): ?PlanNode {
		if ($plan instanceof $class) {
			return $plan;
		}

		return null;
	}//end layer()
}//end class
