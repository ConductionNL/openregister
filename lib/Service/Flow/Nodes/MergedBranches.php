<?php

/**
 * The branches the items of one merged record arrived over.
 *
 * A merge or join step builds new items from the ones that reached it. This
 * carries the branch each input item recorded ({@see FlowItems::BRANCH}) onto
 * the output: in the item envelope when all its inputs came over one branch,
 * and, with `branchField`, into the record itself.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCP\IL10N;

/**
 * Builds a merged output item that keeps its branches.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
final class MergedBranches {

	/**
	 * The config key naming the record field the branch is written to.
	 */
	public const FIELD_KEY = 'branchField';

	/**
	 * The distinct branches, in arrival order.
	 *
	 * @var array<int, string>
	 */
	private array $branches = [];

	/**
	 * Constructor.
	 *
	 * @param string $field The record field the branch is written to, or '' for none.
	 */
	public function __construct(private readonly string $field = '') {
	}//end __construct()

	/**
	 * The step config's `branchField`, as an empty set of branches.
	 *
	 * @param array $config The step config.
	 *
	 * @return self The set.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public static function forConfig(array $config): self {
		return new self(field: trim((string)($config[self::FIELD_KEY] ?? '')));
	}//end forConfig()

	/**
	 * A new, empty set with the same field.
	 *
	 * @return self The set.
	 */
	public function fresh(): self {
		return new self(field: $this->field);
	}//end fresh()

	/**
	 * Note the branch of one input item.
	 *
	 * @param array $item An input item.
	 *
	 * @return void
	 */
	public function add(array $item): void {
		$branch = FlowItems::branchOf(member: $item);
		if ($branch !== null && in_array($branch, $this->branches, true) === false) {
			$this->branches[] = $branch;
		}
	}//end add()

	/**
	 * The output item: the record (with the field written when set) and the
	 * branch in its envelope when there is exactly one.
	 *
	 * @param array           $json    The merged record.
	 * @param FlowItemOptions $options The binary and source index.
	 *
	 * @return array The item.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function item(array $json, FlowItemOptions $options): array {
		$single = $this->single();
		if ($this->field !== '' && $this->branches !== []) {
			FlowFieldPath::assign(json: $json, write: new FieldAssignment(path: $this->field, value: ($single ?? $this->branches)));
		}

		return FlowItems::onBranch(item: FlowItems::item(json: $json, options: $options), branch: $single);
	}//end item()

	/**
	 * One output item for one input item, keeping its branch.
	 *
	 * @param array $item  The input item.
	 * @param int   $index Its index.
	 *
	 * @return array The output item.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function passOn(array $item, int $index): array {
		$one = $this->fresh();
		$one->add(item: $item);

		return $one->item(
			json: (array)($item[FlowItems::JSON] ?? []),
			options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index)
		);
	}//end passOn()

	/**
	 * The config form field for `branchField`.
	 *
	 * @param IL10N $l10n The translator.
	 *
	 * @return array<string, string> The field.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public static function formField(IL10N $l10n): array {
		return [
			'key' => self::FIELD_KEY,
			'label' => $l10n->t('Branch field'),
			'type' => 'text',
			'help' => $l10n->t(
				'Optional. A field each record gets with the branch it arrived over: the branch label of its edge, '
					. 'or the id of the step before. A record merged from several branches gets the list. '
					. 'Empty: the branch stays with the item only, where an anti-join reads it.'
			),
		];
	}//end formField()

	/**
	 * The one branch every noted item came over, or null.
	 *
	 * @return string|null The branch.
	 */
	private function single(): ?string {
		if (count($this->branches) === 1) {
			return $this->branches[0];
		}

		return null;
	}//end single()
}//end class
