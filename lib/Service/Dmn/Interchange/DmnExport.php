<?php

/**
 * A stored decision table written out as DMN 1.3 XML.
 *
 * One `definitions` root, one `decision`, one `decisionTable`. Input entries
 * are the evaluator's unary tests, written as they are; output entries are
 * values, written as FEEL literals. The table's own JSON rides in the
 * decision's `extensionElements`, so a file exported here and imported here
 * reproduces the table exactly. Interchange only: nothing here evaluates.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn\Interchange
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
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

use DOMDocument;
use JsonException;

/**
 * Writes one stored decision table as a DMN 1.3 document.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */
final class DmnExport {

	/**
	 * The DMN 1.3 model namespace.
	 *
	 * @var string
	 */
	public const NS_DMN = 'https://www.omg.org/spec/DMN/20191111/MODEL/';

	/**
	 * The namespace of the round-trip copy in `extensionElements`.
	 *
	 * @var string
	 */
	public const NS_EXTENSION = 'https://www.openregister.app/schema/dmn/1.0';

	/**
	 * The prefix of that namespace.
	 *
	 * @var string
	 */
	public const EXTENSION_PREFIX = 'openregister';

	/**
	 * The DMN document for one stored table.
	 *
	 * @param array<string, mixed> $table The stored table: key, name, hitPolicy, inputs, outputs, rules.
	 *
	 * @return string The DMN 1.3 XML.
	 *
	 * @throws JsonException When the table cannot be encoded for the round-trip copy.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public function export(array $table): string {
		$doc = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$doc->formatOutput = true;

		$key  = DmnTableWriter::identifier(value: (string)($table['key'] ?? 'decision'));
		$name = (string)($table['name'] ?? $key);

		$root = $doc->createElementNS(self::NS_DMN, 'definitions');
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:' . self::EXTENSION_PREFIX, self::NS_EXTENSION);
		$root->setAttribute('id', 'definitions-' . $key);
		$root->setAttribute('name', $name);
		$root->setAttribute('namespace', self::NS_EXTENSION . '/' . $key);
		$doc->appendChild($root);

		$decision = DmnTableWriter::element(parent: $root, name: 'decision');
		$decision->setAttribute('id', $key);
		$decision->setAttribute('name', $name);

		$description = (string)($table['description'] ?? '');
		if ($description !== '') {
			DmnTableWriter::element(parent: $decision, name: 'description')->textContent = $description;
		}

		$extension = DmnTableWriter::element(parent: $decision, name: 'extensionElements');
		$copy      = $doc->createElementNS(self::NS_EXTENSION, self::EXTENSION_PREFIX . ':table');
		$copy->appendChild($doc->createTextNode(json_encode($table, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
		$extension->appendChild($copy);

		$decisionTable = DmnTableWriter::element(parent: $decision, name: 'decisionTable');
		$decisionTable->setAttribute('id', $key . '-table');
		$decisionTable->setAttribute('hitPolicy', strtoupper((string)($table['hitPolicy'] ?? 'UNIQUE')));

		$writer = new DmnTableWriter(table: $decisionTable, key: $key);
		foreach (array_values((array)($table['inputs'] ?? [])) as $position => $input) {
			$writer->input(position: $position, input: (array)$input);
		}

		foreach (array_values((array)($table['outputs'] ?? [])) as $position => $output) {
			$writer->output(position: $position, output: (array)$output);
		}

		foreach (array_values((array)($table['rules'] ?? [])) as $position => $rule) {
			$writer->rule(position: $position, rule: (array)$rule);
		}

		return (string)$doc->saveXML();

	}//end export()

	/**
	 * A value as a FEEL literal: a string quoted, a number bare, true/false/null as words.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The literal.
	 *
	 * @throws JsonException When a list or object cannot be encoded.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public static function literal(mixed $value): string {
		if ($value === null) {
			return 'null';
		}

		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string)$value;
		}

		if (is_string($value) === true) {
			return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
		}

		// A list or object has no plain FEEL literal here; the round-trip copy keeps it exact.
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	}//end literal()

}//end class
