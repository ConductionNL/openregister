<?php

/**
 * OpenRegister ShaclReport
 *
 * A SHACL validation report: whether the data conforms, and its results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\RdfNamespace;

/**
 * A `sh:ValidationReport`. The data conforms when there is no result at all,
 * whatever the severity (section 3.6.1 of the recommendation).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShaclReport {

	/**
	 * How many results a report lists; the rest are counted (REQ-SHV-015).
	 */
	public const RESULT_CAP = 5000;

	/**
	 * The listed results.
	 *
	 * @var array<int, ShaclResult>
	 */
	private readonly array $listed;

	/**
	 * How many results were found beyond the cap.
	 *
	 * @var integer
	 */
	private readonly int $omitted;

	/**
	 * Constructor.
	 *
	 * @param array<int, ShaclResult> $results The results; past the cap they are counted, not kept.
	 * @param int                     $cap     How many results to list.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function __construct(array $results=[], int $cap=self::RESULT_CAP) {
		$this->listed  = array_slice(array_values($results), 0, $cap);
		$this->omitted = max(0, (count($results) - $cap));
	}//end __construct()

	/**
	 * Whether the data conforms to the shapes.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function conforms(): bool {
		return $this->listed === [];
	}//end conforms()

	/**
	 * The listed results, in the order they were found.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function results(): array {
		return $this->listed;
	}//end results()

	/**
	 * How many results were found beyond the cap and are not listed.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function omitted(): int {
		return $this->omitted;
	}//end omitted()

	/**
	 * One entry per listed result in the shape of the JSON Schema validation errors (REQ-SHV-007).
	 *
	 * @param string $language The request language.
	 *
	 * @return list<array{property: string|null, keyword: string, message: string, severity: string, errors: array<string, mixed>}>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function toErrorEntries(string $language): array {
		return array_map(fn (ShaclResult $result): array => $this->errorEntry(result: $result, language: $language), array_values($this->listed));
	}//end toErrorEntries()

	/**
	 * One result in the shape of a JSON Schema validation error (REQ-SHV-007).
	 *
	 * @param ShaclResult $result   The result.
	 * @param string      $language The request language.
	 *
	 * @return array{property: string|null, keyword: string, message: string, severity: string, errors: array<string, mixed>}
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function errorEntry(ShaclResult $result, string $language): array {
		$messages = new ResultMessage();
		return [
			'property' => $messages->property(result: $result),
			'keyword'  => $messages->keyword(component: $result->component),
			'message'  => $messages->forLanguage(result: $result, language: $language),
			'severity' => strtolower(substr($result->severity, (strrpos($result->severity, '#') + 1))),
			'errors'   => [
				'shape'      => $result->shape,
				'focusNode'  => $result->focusNode['value'] ?? null,
				'value'      => $result->value,
				'constraint' => $result->component,
			],
		];
	}//end errorEntry()

	/**
	 * The report in Turtle.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EasyRdf keeps its prefixes in a static registry.
	 */
	public function toTurtle(): string {
		// Without a registered `sh:` prefix EasyRdf invents `ns0:` and keeps it in its
		// static registry, so every later Turtle in the process would read `ns0:` too.
		if (RdfNamespace::get(prefix: 'sh') === null) {
			RdfNamespace::set(prefix: 'sh', long: ShapeTriples::SH);
		}

		$turtle = (string)(new ReportTerms())->graph(report: $this)->serialise('turtle');

		// EasyRdf writes a blank node without triples, such as a blank source shape,
		// as `[ ]`, which is valid Turtle that its own parser refuses; `[]` reads in both.
		return (string)preg_replace('/(?<=\s)\[ \](?=\s*[;,.])/', '[]', $turtle);
	}//end toTurtle()

	/**
	 * The report as expanded JSON-LD, with omittedResults when the cap was reached.
	 *
	 * @return array<int|string, mixed>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function toJsonLd(): array {
		$document = json_decode((string)(new ReportTerms())->graph(report: $this)->serialise('jsonld'), true);
		if (is_array($document) === false) {
			$document = [];
		}

		if ($this->omitted > 0) {
			// EasyRdf may already give a top-level @graph object; keep one level either way.
			$nodes = ($document['@graph'] ?? $document);
			return ['@graph' => $nodes, 'omittedResults' => $this->omitted];
		}

		return $document;
	}//end toJsonLd()
}//end class
