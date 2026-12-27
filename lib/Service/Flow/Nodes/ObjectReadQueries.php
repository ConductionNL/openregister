<?php

/**
 * Builds one object-read step's query for one item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use RuntimeException;

/**
 * The register and schema of the run, the filters rendered from the item, and the page.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class ObjectReadQueries {

	/**
	 * How many objects one read returns when the step names no `limit`.
	 *
	 * A default rather than "everything": a reaper over a runaway lock table
	 * should process a bounded batch and come back on the next tick, not build
	 * a million-item walk in memory and time the run out.
	 *
	 * @var int
	 */
	private const DEFAULT_LIMIT = 100;

	/**
	 * The ceiling on `limit`, whatever the step asks for.
	 *
	 * @var int
	 */
	private const MAX_LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation $presentation Translations for the refusals.
	 */
	public function __construct(
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * One item's query: the run's register and schema, the filters rendered from the item, and the cap.
	 *
	 * @param ObjectReadRun $run  The step's run.
	 * @param array         $json The item's record.
	 *
	 * @return ObjectReadQuery
	 *
	 * @throws RuntimeException When a filter placeholder renders empty.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function queryFor(ObjectReadRun $run, array $json): ObjectReadQuery {
		return new ObjectReadQuery(
			register: $run->register,
			schema: $run->schema,
			filters: $this->renderFilters(config: $run->step->config, json: $json),
			page: new ListQuery(
				limit: $this->limitFrom(config: $run->step->config),
				offset: $this->pageOffset(config: $run->step->config, json: $json)
			)
		);
	}//end queryFor()

	/**
	 * Where a paged read starts: the repeat pass it is on times the page size.
	 *
	 * A read that is not paged, or that runs outside a repeat step, starts at 0.
	 *
	 * @param array $config The step configuration.
	 * @param array $json   The item the read runs for; a repeat step puts `iteration.index` on it.
	 *
	 * @return int The offset of the first object to read.
	 *
	 * @spec openspec/changes/flow-object-read-pages/specs/flow-engine/spec.md
	 */
	private function pageOffset(array $config, array $json): int {
		$pass = ($json['iteration']['index'] ?? 0);
		if (($config['paged'] ?? false) !== true || is_int($pass) === false) {
			return 0;
		}

		return max(0, $pass) * $this->limitFrom(config: $config);
	}//end pageOffset()

	/**
	 * Render the step's filters, refusing any placeholder that comes out empty.
	 *
	 * A FILTER IS A QUESTION, AND AN EMPTY ONE IS STILL A QUESTION.
	 * ------------------------------------------------------------
	 * `FlowValueTemplate::render()` cannot fail: a path the item does not carry
	 * resolves to null and substitutes as the empty string. For a written FIELD
	 * that is a deliberate narrowing, governed by `onMissing`. For a filter it
	 * is a silent change of meaning — `"ZZ issue-lock {{repo}}"` becomes
	 * `"ZZ issue-lock "`, which matches nothing, and the step then returns zero
	 * rows and reports success.
	 *
	 * That is not hypothetical. hydra's lock reaper is a scheduled flow whose
	 * filter interpolated `{{repo}}`, and a schedule tick's payload is only
	 * `{flowId, scheduledAt}` — so under its own trigger the filter always
	 * rendered empty and the reaper swept nothing, every run `completed`. It
	 * reaped correctly whenever a human passed `repo` in a test payload, which
	 * is exactly what kept it hidden.
	 *
	 * So an unfilled placeholder throws here, the same way
	 * `ObjectWriteNode::findMatch()` refuses an unfilled MATCH key: a guard
	 * that gets weaker when its input is missing is not a guard. `null` and the
	 * empty string count as unfilled alongside an absent path, because all
	 * three render identically — a computed field whose expression returned
	 * null is present in the record and just as empty.
	 *
	 * A step that genuinely wants "everything" says so by authoring no filter,
	 * which is a different sentence from one whose filter did not render.
	 *
	 * @param array $config The step configuration.
	 * @param array $json The current item's record.
	 *
	 * @return array The rendered filters.
	 *
	 * @throws RuntimeException When a filter placeholder renders empty.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function renderFilters(array $config, array $json): array {
		$rendered = FlowValueTemplate::renderTracked(
			value: (array)($config['filters'] ?? []),
			json: $json
		);

		if ($rendered['unresolved'] !== []) {
			throw $this->unrenderedFilter(unresolved: $rendered['unresolved']);
		}

		return (array)$rendered['value'];
	}//end renderFilters()

	/**
	 * The refusal for filter placeholders that rendered empty.
	 *
	 * @param array<int, string> $unresolved The placeholder paths that resolved to nothing.
	 *
	 * @return RuntimeException
	 */
	private function unrenderedFilter(array $unresolved): RuntimeException {
		return new RuntimeException(
			$this->presentation->l10n->t(
				'The object-read step\'s filter could not be rendered: %s resolved to nothing on this item. '
				. 'A filter that renders empty matches nothing, so the step would report success having read no objects.',
				[implode(', ', $unresolved)]
			)
		);
	}//end unrenderedFilter()

	/**
	 * The bounded result cap for one read.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return int The limit.
	 */
	private function limitFrom(array $config): int {
		$limit = (int)($config['limit'] ?? self::DEFAULT_LIMIT);
		if ($limit < 1) {
			return self::DEFAULT_LIMIT;
		}

		return min($limit, self::MAX_LIMIT);
	}//end limitFrom()

}//end class
