<?php

/**
 * OpenRegister CmmnExport
 *
 * Writes a case plan as a CMMN 1.1 document, for interchange only.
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

use DOMDocument;
use DOMElement;

/**
 * A case plan (stages, human and process tasks, milestones) as CMMN 1.1 XML.
 *
 * The plan is the one `CasePlanService::getPlan()` returns: flat items with
 * `id`, `parentItemId`, `position`, `key`, `type`, `name`, `description`,
 * `required`, `discretionary`, `repetition` and criteria. Each item becomes a
 * plan item definition in its parent stage plus a plan item, or a
 * discretionary item in the stage's planning table when it is discretionary.
 * Required and repeatable items carry a `requiredRule` / `repetitionRule`.
 *
 * Entry and exit criteria are written in the system's own vocabulary
 * (events and if-parts), which has no CMMN sentry equivalent; they ride in
 * `extensionElements` so nothing is dropped. CMMN is never read back here:
 * interchange out only, and never an execution semantic.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */
final class CmmnExport {

	/**
	 * The CMMN 1.1 model namespace.
	 *
	 * @var string
	 */
	public const NS_CMMN = 'http://www.omg.org/spec/CMMN/20151109/MODEL';

	/**
	 * The namespace of the criteria copy in `extensionElements`.
	 *
	 * @var string
	 */
	public const NS_EXTENSION = 'https://www.openregister.app/schema/cmmn/1.0';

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
	 * The CMMN document for one plan.
	 *
	 * @param array<string, mixed> $plan The plan: objectUuid and items.
	 * @param string               $name The case's name, the anchoring object's uuid when empty.
	 *
	 * @return string The CMMN 1.1 XML.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
	 */
	public function export(array $plan, string $name=''): string {
		$anchor = (string)($plan['objectUuid'] ?? 'plan');
		if (trim($name) === '') {
			$name = $anchor;
		}

		$doc = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$doc->formatOutput = true;

		$root = $doc->createElementNS(self::NS_CMMN, 'definitions');
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:openregister', self::NS_EXTENSION);
		$root->setAttribute('id', self::identifier(value: 'definitions-' . $anchor));
		$root->setAttribute('name', $name);
		$root->setAttribute('targetNamespace', self::NS_EXTENSION . '/' . rawurlencode($anchor));
		$doc->appendChild($root);

		$case = $this->element(doc: $doc, name: 'case', parent: $root);
		$case->setAttribute('id', self::identifier(value: 'case-' . $anchor));
		$case->setAttribute('name', $name);

		$model = $this->element(doc: $doc, name: 'casePlanModel', parent: $case);
		$model->setAttribute('id', self::identifier(value: 'plan-' . $anchor));
		$model->setAttribute('name', $name);

		$items = (array)($plan['items'] ?? []);
		$this->writeStage(doc: $doc, stage: $model, children: $this->childrenOf(items: $items, parent: null), items: $items);

		return (string)$doc->saveXML();
	}//end export()

	/**
	 * A stage's content, in the schema's order: plan items, planning table, definitions.
	 *
	 * @param DOMDocument                      $doc      The document.
	 * @param DOMElement                       $stage    The stage (or the case plan model).
	 * @param array<int, array<string, mixed>> $children The stage's child items, in position order.
	 * @param array<int, array<string, mixed>> $items    Every item of the plan.
	 *
	 * @return void
	 */
	private function writeStage(DOMDocument $doc, DOMElement $stage, array $children, array $items): void {
		$discretionary = [];
		foreach ($children as $child) {
			if (($child['discretionary'] ?? false) === true) {
				$discretionary[] = $child;
				continue;
			}

			$this->writeItem(doc: $doc, parent: $stage, element: 'planItem', item: $child);
		}

		$this->writePlanningTable(doc: $doc, stage: $stage, discretionary: $discretionary);

		foreach ($children as $child) {
			$this->writeDefinition(doc: $doc, parent: $stage, item: $child, items: $items);
		}
	}//end writeStage()

	/**
	 * The stage's planning table with its discretionary items; none when there are none.
	 *
	 * @param DOMDocument                      $doc           The document.
	 * @param DOMElement                       $stage         The stage (or the case plan model).
	 * @param array<int, array<string, mixed>> $discretionary The stage's discretionary child items.
	 *
	 * @return void
	 */
	private function writePlanningTable(DOMDocument $doc, DOMElement $stage, array $discretionary): void {
		if ($discretionary === []) {
			return;
		}

		$table = $this->element(doc: $doc, name: 'planningTable', parent: $stage);
		$table->setAttribute('id', $stage->getAttribute('id') . '-planning');
		foreach ($discretionary as $child) {
			$this->writeItem(doc: $doc, parent: $table, element: 'discretionaryItem', item: $child);
		}
	}//end writePlanningTable()

	/**
	 * A plan item or discretionary item that refers to its definition.
	 *
	 * @param DOMDocument          $doc     The document.
	 * @param DOMElement           $parent  The stage or planning table.
	 * @param string               $element `planItem` or `discretionaryItem`.
	 * @param array<string, mixed> $item    The plan item.
	 *
	 * @return void
	 */
	private function writeItem(DOMDocument $doc, DOMElement $parent, string $element, array $item): void {
		$ref  = self::reference(item: $item);
		$node = $this->element(doc: $doc, name: $element, parent: $parent);
		$node->setAttribute('id', 'item-' . $ref);
		$node->setAttribute('name', (string)($item['name'] ?? $item['key'] ?? ''));
		$node->setAttribute('definitionRef', 'def-' . $ref);

		$this->writeCriteria(doc: $doc, node: $node, item: $item);

		$this->writeItemControl(doc: $doc, node: $node, item: $item);
	}//end writeItem()

	/**
	 * The item's control: a repetition rule when it repeats, a required rule when it is required,
	 * no control when neither.
	 *
	 * @param DOMDocument          $doc  The document.
	 * @param DOMElement           $node The plan or discretionary item.
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return void
	 */
	private function writeItemControl(DOMDocument $doc, DOMElement $node, array $item): void {
		$repeats  = self::repeats(item: $item);
		$required = self::isRequired(item: $item);
		if ($repeats === false && $required === false) {
			return;
		}

		$ref     = self::reference(item: $item);
		$control = $this->element(doc: $doc, name: 'itemControl', parent: $node);
		$control->setAttribute('id', 'control-' . $ref);
		if ($repeats === true) {
			$this->element(doc: $doc, name: 'repetitionRule', parent: $control)->setAttribute('id', 'repeat-' . $ref);
		}

		if ($required === true) {
			$this->element(doc: $doc, name: 'requiredRule', parent: $control)->setAttribute('id', 'required-' . $ref);
		}
	}//end writeItemControl()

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
	 * @param DOMDocument          $doc  The document.
	 * @param DOMElement           $node The plan or discretionary item.
	 * @param array<string, mixed> $item The plan item.
	 *
	 * @return void
	 */
	private function writeCriteria(DOMDocument $doc, DOMElement $node, array $item): void {
		$criteria = array_filter(
			['entryCriteria' => ($item['entryCriteria'] ?? []), 'exitCriteria' => ($item['exitCriteria'] ?? [])],
			static fn (mixed $value): bool => empty($value) === false
		);
		if ($criteria === []) {
			return;
		}

		$extension = $this->element(doc: $doc, name: 'extensionElements', parent: $node);
		$copy      = $doc->createElementNS(self::NS_EXTENSION, 'openregister:criteria');
		$copy->appendChild($doc->createTextNode((string)json_encode($criteria, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
		$extension->appendChild($copy);
	}//end writeCriteria()

	/**
	 * The plan item definition: a stage (with its own content), a task or a milestone.
	 *
	 * @param DOMDocument                      $doc    The document.
	 * @param DOMElement                       $parent The stage.
	 * @param array<string, mixed>             $item   The plan item.
	 * @param array<int, array<string, mixed>> $items  Every item of the plan.
	 *
	 * @return void
	 */
	private function writeDefinition(DOMDocument $doc, DOMElement $parent, array $item, array $items): void {
		$type       = (string)($item['type'] ?? '');
		$definition = $this->element(doc: $doc, name: (self::ELEMENTS[$type] ?? 'humanTask'), parent: $parent);
		$definition->setAttribute('id', 'def-' . self::reference(item: $item));
		$definition->setAttribute('name', (string)($item['name'] ?? $item['key'] ?? ''));

		$description = trim((string)($item['description'] ?? ''));
		if ($description !== '') {
			$documentation = $this->element(doc: $doc, name: 'documentation', parent: $definition);
			$documentation->appendChild($doc->createTextNode($description));
		}

		if ($type === 'stage') {
			$this->writeStage(doc: $doc, stage: $definition, children: $this->childrenOf(items: $items, parent: $item['id'] ?? null), items: $items);
		}
	}//end writeDefinition()

	/**
	 * The child items of a parent (null: the top level), in position order.
	 *
	 * @param array<int, mixed> $items  Every item of the plan.
	 * @param mixed             $parent The parent's id, null for the top level.
	 *
	 * @return array<int, array<string, mixed>> The children.
	 */
	private function childrenOf(array $items, mixed $parent): array {
		$children = [];
		foreach ($items as $item) {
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

	/**
	 * A valid XML id (NCName) from any text.
	 *
	 * @param string $value The text.
	 *
	 * @return string The id.
	 */
	private static function identifier(string $value): string {
		$clean = (string)preg_replace('/[^A-Za-z0-9._-]/', '-', $value);
		if ($clean === '' || preg_match('/^[A-Za-z_]/', $clean) !== 1) {
			$clean = 'c-' . $clean;
		}

		return $clean;
	}//end identifier()

	/**
	 * A CMMN element appended to a parent.
	 *
	 * @param DOMDocument $doc    The document.
	 * @param string      $name   The local name.
	 * @param DOMElement  $parent The parent.
	 *
	 * @return DOMElement The element.
	 */
	private function element(DOMDocument $doc, string $name, DOMElement $parent): DOMElement {
		$element = $doc->createElementNS(self::NS_CMMN, $name);
		$parent->appendChild($element);

		return $element;
	}//end element()
}//end class
