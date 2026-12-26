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
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;

/**
 * A plan's wrapping nodes, peeled from the top in the order Slice, Distinct, Project, Sort,
 * Filter, each null when the plan has none, and the node under them as `source`.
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
		$layers = [];
		foreach ([Slice::class, Distinct::class, Project::class, Sort::class, Filter::class] as $class) {
			$layers[$class] = null;
			if ($plan instanceof $class) {
				$layers[$class] = $plan;
				$plan           = $plan->input;
			}
		}

		$this->slice    = $layers[Slice::class];
		$this->distinct = $layers[Distinct::class] !== null;
		$this->project  = $layers[Project::class];
		$this->sort     = $layers[Sort::class];
		$this->filter   = $layers[Filter::class];
		$this->source   = $plan;
	}//end __construct()
}//end class
