<?php

/**
 * OpenRegister CmmnPlanWriter
 *
 * Writes the stages, plan items and definitions of one case plan into a CMMN 1.1 document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case\Interchange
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

namespace OCA\OpenRegister\Service\Case\Interchange;

use DOMElement;

/**
 * The content of one plan's stages, for {@see CmmnExport}: made per export, it holds the
 * plan's items so a nested stage can find its children, and every element it writes takes
 * its document from the element it is appended to.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */
final class CmmnPlanWriter {

	/**
	 * Our item types to CMMN plan item definition elements.
	 *
	 * @var array<string, string>
	 */
	private const ELEMENTS = [
		'stage'       => 'stage',
		'humanTask'   => 'humanTask',
		'processTask' => 'processTask',
		'milestone'   => 'milestone',
	];

	/**
	 * Constructor.
	 *
	 * @param array<int, mixed> $items Every item of the plan.
	 */
	public function __construct(
		private readonly array $items,
	) {
	}//end __construct()

	/**
	 * A stage's content, in the schema's order: plan items, planning table, definitions.
	 *
	 * @param DOMElement                       $stage    The stage (or the case plan model).
	 * @param array<int, array<string, mixed>> $children The stage's child items, in position order.
	 *
	 * @return void
	 */
	public function writeStage(DOMElement $stage, array $children): void {
		$discretionary = [];
		foreach ($children as $child) {
			if (($child['discretionary'] ?? false) === true) {
				$discretionary[] = $child;
				continue;
			}

			$this->writeItem(node: self::element(name: 'planItem', parent: $stage), item: $child);
		}

		$this->writePlanningTable(stage: $stage, discretionary: $discretionary);

		foreach ($children as $child) {
			$this->writeDefinition(parent: $stage, item: $child);
		}
	}//end writeStage()

	/**
	 * The child items of a parent (null: the top level), in position order.
	 *
	 * @param mixed $parent The parent's id, null for the top level.
	 *
	 * @return array<int, array<string, mixed>> The children.
	 */
	public function childrenOf(mixed $parent): array {
		$children = [];
		foreach ($this->items as $item) {
			if (is_array($item) === false) {
				continue;
			}

			if (self::isChildOf(item: $item, parent: $parent) === true) {
				$children[] = $item;
			}
		}

		usort($children, static fn (array $one, array $two): int => ((int)($one['position'] ?? 0) <=> (int)($two['position'] ?? 0)));

		return $children;
	}//end childrenOf()

	/**
	 * A CMMN element appended to a parent, made by the parent's document.
	 *
	 * @param string     $name   The local name.
	 * @param DOMElement $parent The parent.
	 *
	 * @return DOMElement The element.
	 */
	public static function element(string $name, DOMElement $parent): DOMElement {
		$element = $parent->ownerDocument->createElementNS(CmmnExport::NS_CMMN, $name);
		$parent->appendChild($element);

		return $element;
	}//end element()

	/**
	 * A valid XML id (NCName) from any text.
	 *
	 * @param string $value The text.
	 *
	 * @return string The id.
	 */
	public static function identifier(string $value): string {
		$clean = (string)preg_replace('/[^A-Za-z0-9._-]/', '-', $value);
		if ($clean === '' || preg_match('/^[A-Za-z_]/', $clean) !== 1) {
			$clean = 'c-' . $clean;
		}

		return $clean;
	}//end identifier()

	/**
	 * The stage's planning table with its discretionary items; none when there are none.
	 *
	 * @param DOMElement                       $stage         The stage (or the case plan model).
	 * @param array<int, array<string, mixed>> $discretionary The stage's discretionary child items.
	 *
	 * @return void
	 */
	private function writePlanningTable(DOMElement $stage, array $discretionary): void {
		if ($discretionary === []) {
			return;
		}

		$table = self::element(name: 'planningTable', parent: $stage);
		$table->setAttribute('id', $stage->getAttribute('id') . '-planning');
		foreach ($discretionary as $child) {
			$this->writeItem(node: self::element(name: 'discretionaryItem', parent: $table), item: $child);
		}
	}//end writePlanningTable()

	/**
	 * A plan item or discretionary item that refers to its definition.
	 *
	 * @param DOMElement           $node The `planItem` or `discretionaryItem`, already in its stage or planning table.
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return void
	 */
	private function writeItem(DOMElement $node, array $item): void {
		$ref = self::reference(item: $item);
		$node->setAttribute('id', 'item-' . $ref);
		$node->setAttribute('name', (string)($item['name'] ?? $item['key'] ?? ''));
		$node->setAttribute('definitionRef', 'def-' . $ref);

		self::writeCriteria(node: $node, item: $item);

		self::writeItemControl(node: $node, item: $item);
	}//end writeItem()

	/**
	 * The item's control: a repetition rule when it repeats, a required rule when it is required,
	 * no control when neither.
	 *
	 * @param DOMElement           $node The plan or discretionary item.
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return void
	 */
	private static function writeItemControl(DOMElement $node, array $item): void {
		$repeats  = self::repeats(item: $item);
		$required = self::isRequired(item: $item);
		if ($repeats === false && $required === false) {
			return;
		}

		$ref     = self::reference(item: $item);
		$control = self::itemControl(node: $node, ref: $ref);
		if ($repeats === true) {
			self::element(name: 'repetitionRule', parent: $control)->setAttribute('id', 'repeat-' . $ref);
		}

		if ($required === true) {
			self::element(name: 'requiredRule', parent: $control)->setAttribute('id', 'required-' . $ref);
		}
	}//end writeItemControl()

	/**
	 * Add an item's control element, with an id after the item's reference.
	 *
	 * @param DOMElement $node The plan item.
	 * @param string     $ref  The item's reference.
	 *
	 * @return DOMElement The control element.
	 */
	private static function itemControl(DOMElement $node, string $ref): DOMElement {
		$control = self::element(name: 'itemControl', parent: $node);
		$control->setAttribute('id', 'control-' . $ref);

		return $control;
	}//end itemControl()

	/**
	 * Whether the item has a non-empty repetition.
	 *
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return bool True when it repeats.
	 */
	private static function repeats(array $item): bool {
		return isset($item['repetition']) === true && $item['repetition'] !== [];
	}//end repeats()

	/**
	 * Whether the item is required: required unless it says otherwise, and never when discretionary.
	 *
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return bool True when required.
	 */
	private static function isRequired(array $item): bool {
		return ($item['required'] ?? true) === true && ($item['discretionary'] ?? false) !== true;
	}//end isRequired()

	/**
	 * The item's entry and exit criteria, as our own JSON in `extensionElements`.
	 *
	 * @param DOMElement           $node The plan or discretionary item.
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return void
	 */
	private static function writeCriteria(DOMElement $node, array $item): void {
		$criteria = array_filter(
			['entryCriteria' => ($item['entryCriteria'] ?? []), 'exitCriteria' => ($item['exitCriteria'] ?? [])],
			static fn (mixed $value): bool => empty($value) === false
		);
		if ($criteria === []) {
			return;
		}

		$doc       = $node->ownerDocument;
		$extension = self::element(name: 'extensionElements', parent: $node);
		$copy      = $doc->createElementNS(CmmnExport::NS_EXTENSION, 'openregister:criteria');
		$copy->appendChild($doc->createTextNode((string)json_encode($criteria, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
		$extension->appendChild($copy);
	}//end writeCriteria()

	/**
	 * The plan item definition: a stage (with its own content), a task or a milestone.
	 *
	 * @param DOMElement           $parent The stage.
	 * @param array<string, mixed> $item   The plan item.
	 *
	 * @return void
	 */
	private function writeDefinition(DOMElement $parent, array $item): void {
		$type       = (string)($item['type'] ?? '');
		$definition = self::element(name: (self::ELEMENTS[$type] ?? 'humanTask'), parent: $parent);
		$definition->setAttribute('id', 'def-' . self::reference(item: $item));
		$definition->setAttribute('name', (string)($item['name'] ?? $item['key'] ?? ''));

		$description = trim((string)($item['description'] ?? ''));
		if ($description !== '') {
			self::element(name: 'documentation', parent: $definition)->appendChild($parent->ownerDocument->createTextNode($description));
		}

		if ($type === 'stage') {
			$this->writeStage(stage: $definition, children: $this->childrenOf(parent: $item['id'] ?? null));
		}
	}//end writeDefinition()

	/**
	 * Whether an item sits under a parent: both top level, or the same id as text.
	 *
	 * @param array<string, mixed> $item   The plan item.
	 * @param mixed                $parent The parent's id, null for the top level.
	 *
	 * @return bool True when the item is the parent's child.
	 */
	private static function isChildOf(array $item, mixed $parent): bool {
		$itsParent = $item['parentItemId'] ?? null;
		if ($parent === null || $itsParent === null) {
			return $parent === null && $itsParent === null;
		}

		return (string)$itsParent === (string)$parent;
	}//end isChildOf()

	/**
	 * A unique, valid id part for an item: its key and its row id.
	 *
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return string The id part.
	 */
	private static function reference(array $item): string {
		return self::identifier(value: (string)($item['key'] ?? 'item') . '-' . (string)($item['id'] ?? $item['uuid'] ?? ''));
	}//end reference()
}//end class
