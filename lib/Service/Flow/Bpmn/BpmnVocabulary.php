<?php

/**
 * The BPMN mapping, declared once and read by both directions.
 *
 * 🔑 ONE TABLE, TWO READERS. The tasks ask for the extension namespace to be
 * declared "in one place both exporter and importer read", and the same
 * argument applies to the mapping itself: an exporter and an importer holding
 * separate tables drift, and the drift shows up as a file that does not
 * round-trip through its own product — the one property the acceptance
 * criteria name first.
 *
 * 🔴 AND A NODE TYPE WITH NO ENTRY IS NOT A `serviceTask` BY DEFAULT. It is
 * `serviceTask` because {@see self::FALLBACK} says so, which is a decision
 * somebody made and can change, rather than a hole that happens to behave. The
 * difference matters the moment a node type is added: with a declared
 * fallback it exports as a task carrying its own `type` in an extension
 * element, and round-trips; with an accidental one, nobody notices until a
 * file comes back missing a step.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Bpmn;

/**
 * The closed mapping between flow node types and BPMN elements.
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */
final class BpmnVocabulary {

	/**
	 * The namespace our extension elements live in.
	 *
	 * @var string
	 */
	public const EXTENSION_NS = 'https://openregister.app/schema/bpmn/1.0';

	/**
	 * The namespace prefix used in emitted documents.
	 *
	 * @var string
	 */
	public const EXTENSION_PREFIX = 'openregister';

	/**
	 * The extension element carrying a node's engine type.
	 *
	 * @var string
	 */
	public const ELEMENT_TYPE = 'type';

	/**
	 * The extension element carrying a node's configuration.
	 *
	 * @var string
	 */
	public const ELEMENT_CONFIG = 'config';

	/**
	 * What any node type with no declared mapping exports as.
	 *
	 * @var string
	 */
	public const FALLBACK = 'serviceTask';

	/**
	 * The BPMN element a node type exports as.
	 *
	 * @param string $nodeType The node type.
	 *
	 * @return string The element.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public function elementFor(string $nodeType): string {
		return (self::exportTable()[$nodeType] ?? self::FALLBACK);
	}//end elementFor()

	/**
	 * The verdict and node type for one BPMN element.
	 *
	 * @param string $element The BPMN element kind.
	 *
	 * @return array{verdict: string, type: string, note: string} The reading.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public function readingFor(string $element): array {
		return $this->tableReading(element: $element) ?? $this->untabledReading(element: $element);
	}//end readingFor()

	/**
	 * The reading of an element one of the refused, import or approximated tables names.
	 *
	 * @param string $element The BPMN element's local name.
	 *
	 * @return array{verdict: string, type: string, note: string}|null The reading, or null when no table names it.
	 */
	private function tableReading(string $element): ?array {
		$refusal = self::refusal(construct: $element);
		if ($refusal !== '') {
			return ['verdict' => BpmnMappingReport::REFUSED, 'type' => '', 'note' => $refusal];
		}

		return $this->mappedReading(element: $element);
	}//end tableReading()

	/**
	 * The reading of an element the import or approximated table names.
	 *
	 * @param string $element The BPMN element's local name.
	 *
	 * @return array{verdict: string, type: string, note: string}|null The reading, or null when neither table names it.
	 */
	private function mappedReading(string $element): ?array {
		$tables = self::tables();
		if (array_key_exists($element, $tables['import']) === true) {
			return ['verdict' => BpmnMappingReport::MAPPED, 'type' => $tables['import'][$element], 'note' => ''];
		}

		if (array_key_exists($element, $tables['approximated']) === true) {
			$approximated = $tables['approximated'][$element];
			return ['verdict' => BpmnMappingReport::APPROXIMATED, 'type' => $approximated['type'], 'note' => $approximated['lost']];
		}

		return null;
	}//end mappedReading()

	/**
	 * The reading of an element no table names: the typeless fallback task, or a dropped construct.
	 *
	 * @param string $element The BPMN element's local name.
	 *
	 * @return array{verdict: string, type: string, note: string} The reading.
	 */
	private function untabledReading(string $element): array {
		if ($element === self::FALLBACK) {
			// 🔴 A `serviceTask` WITHOUT our extension elements imports TYPELESS
			// and is listed as needing one. The importer must never guess a type
			// from the task's NAME: a flow that runs something because a box was
			// labelled "send email" is a flow nobody authorised.
			$note = 'this task carries no openregister type, so it is imported without one and the flow will refuse to run until you assign it.';
			return ['verdict' => BpmnMappingReport::APPROXIMATED, 'type' => '', 'note' => $note];
		}

		$note = sprintf('"%s" is not a construct this importer reads; it was dropped.', $element);
		return ['verdict' => BpmnMappingReport::REFUSED, 'type' => '', 'note' => $note];
	}//end untabledReading()
	/**
	 * Flow node type to the BPMN element it exports as.
	 *
	 * Only the rows the design's table names. Everything else is
	 * {@see self::FALLBACK}, which round-trips because the node's own `type`
	 * travels in an extension element.
	 *
	 * @return array<string, string> The export table.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public static function exportTable(): array {
		return self::tables()['export'];
	}//end exportTable()

	/**
	 * BPMN element to the node type it imports as, read in reverse.
	 *
	 * 🔴 NOT COMPUTED BY FLIPPING {@see self::exportTable()}. Two rows export to
	 * the same element — `switch` and `route` are both an exclusive gateway — so a
	 * flip would silently pick whichever came last and turn every imported
	 * `route` into a `switch`, or the other way round, depending on array
	 * order. The reverse direction is its own declaration, and the tolerated
	 * widenings only exist here: a parallel gateway passes its items on
	 * unchanged, a merge in its default `append` mode, and where two or more
	 * paths arrive the importer marks it `join: true` so it waits for all of
	 * them (flow-designer-parallel-paths-and-waits).
	 *
	 * @return array<string, string> The import table.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public static function importTable(): array {
		return self::tables()['import'];
	}//end importTable()

	/**
	 * Why a construct with no honest mapping is refused.
	 *
	 * 🔑 THE REASON IS PART OF THE VOCABULARY, not a string the importer
	 * invents at the point of refusal. A refusal an author cannot act on is a
	 * refusal they will read as a bug in the importer.
	 *
	 * @param string $construct The refused construct, e.g. `process:multiple`.
	 *
	 * @return string The reason, or an empty string when the construct is not refused.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public static function refusal(string $construct): string {
		return (self::tables()['refused'][$construct] ?? '');
	}//end refusal()

	/**
	 * The four mapping tables, read once per process from bpmn-vocabulary.json beside this class.
	 *
	 * `export` and `import` map node types and elements; `approximated` names,
	 * per element, the node type it becomes and the sentence the report carries
	 * about what is lost; `refused` names, per construct, why it is refused.
	 *
	 * @return array{export: array<string, string>, import: array<string, string>,
	 *     approximated: array<string, array{type: string, lost: string}>, refused: array<string, string>} The tables.
	 */
	private static function tables(): array {
		static $tables = null;
		if ($tables === null) {
			$tables = json_decode((string) file_get_contents(__DIR__ . '/bpmn-vocabulary.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $tables;
	}//end tables()
}//end class
