<?php

/**
 * A report's rows written as an XML export package, following the same
 * `export` mapping as the JSON package.
 *
 * The mapping's `xml` block names the root element, the element written once
 * per row and, optionally, a default namespace. Each mapped element is a child
 * element of the row, nested by the dots in its path, or, with `attribute`, an
 * attribute of the element its path's parent names (of the row itself for a
 * path without dots). Every value is escaped by the DOM, and characters XML
 * cannot carry are left out, so the output is always well-formed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Writes rows as an XML package and refuses an incomplete one, as the JSON package does.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
 */
final class ReportExportPackageXml {
	/**
	 * An XML element or attribute name without a prefix.
	 */
	private const NAME = '/^[\p{L}_][\p{L}\p{N}_-]*$/u';

	/**
	 * The characters XML 1.0 cannot carry.
	 */
	private const NOT_XML = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

	/**
	 * The document being written.
	 *
	 * @var DOMDocument
	 */
	private DOMDocument $document;

	/**
	 * The default namespace of every element, or ''.
	 *
	 * @var string
	 */
	private string $namespace = '';

	/**
	 * The checked elements of the mapping being written.
	 *
	 * @var array<string, array{from: string, required: bool, attribute: bool}>
	 */
	private array $elements = [];

	/**
	 * The checked XML shape of a mapping: its root and row element, its namespace and its elements.
	 *
	 * @param mixed $mapping The template's `export` mapping, with `xml: {root, row, namespace?}`.
	 *
	 * @return array{root: string, row: string, namespace: string, elements: array<string, array{from: string, required: bool, attribute: bool}>}
	 *
	 * @throws InvalidArgumentException When the mapping is malformed, names no root or row element, or a name is not an XML name.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
	 */
	public function shape(mixed $mapping): array {
		$elements = (new ReportExportPackage())->elements(mapping: $mapping);
		$xml      = self::xmlBlock(mapping: $mapping);
		foreach (array_keys($elements) as $path) {
			self::assertPathNames(path: $path);
		}

		return [
			'root'      => self::name(value: ($xml['root'] ?? null), what: 'xml.root'),
			'row'       => self::name(value: ($xml['row'] ?? null), what: 'xml.row'),
			'namespace' => self::namespaceOf(xml: $xml),
			'elements'  => $elements,
		];
	}//end shape()

	/**
	 * The package as an XML document: the root element, one row element per row, in the rows' order.
	 *
	 * @param array<int, array<string, mixed>> $rows    The rows.
	 * @param mixed                            $mapping The template's `export` mapping.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the mapping is malformed, or naming every row that lacks a required field.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
	 */
	public function package(array $rows, mixed $mapping): string {
		$shape = $this->shape(mapping: $mapping);
		(new ReportExportPackage())->assertComplete(rows: $rows, elements: $shape['elements']);
		[$this->namespace, $this->elements] = [$shape['namespace'], $shape['elements']];
		$this->document = new DOMDocument('1.0', 'UTF-8');
		$this->document->formatOutput = true;
		$root = $this->create(name: $shape['root']);
		$this->document->appendChild($root);
		foreach (array_values($rows) as $row) {
			$item = $this->create(name: $shape['row']);
			$root->appendChild($item);
			$this->fill(item: $item, row: $row);
		}

		return (string)$this->document->saveXML();
	}//end package()

	/**
	 * Write one row's mapped values into its row element; a value that is absent is left out.
	 *
	 * @param DOMElement           $item The row element.
	 * @param array<string, mixed> $row  The row.
	 *
	 * @return void
	 */
	private function fill(DOMElement $item, array $row): void {
		foreach ($this->present(row: $row) as $path => $value) {
			[$parent, $leaf] = $this->target(item: $item, path: $path);
			if ($this->elements[$path]['attribute'] === true) {
				$parent->setAttribute($leaf, self::attributeText(value: $value));
				continue;
			}

			foreach (self::repeated(value: $value) as $one) {
				$parent->appendChild($this->textElement(name: $leaf, value: $one));
			}
		}
	}//end fill()

	/**
	 * The row's mapped values by element path; an absent value is left out.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private function present(array $row): array {
		$values = [];
		foreach ($this->elements as $path => $element) {
			$values[$path] = ReportRowFields::valueOf(row: $row, field: $element['from']);
		}

		return array_filter($values, static fn (mixed $value): bool => $value !== null);
	}//end present()

	/**
	 * Where a path is written: the element its parent steps name under the row element (made where missing, so
	 * paths that share a parent share its element), and the name of its last step.
	 *
	 * @param DOMElement $item The row element.
	 * @param string     $path The element path.
	 *
	 * @return array{0: DOMElement, 1: string}
	 */
	private function target(DOMElement $item, string $path): array {
		$steps  = explode('.', $path);
		$leaf   = (string)array_pop($steps);
		$parent = $item;
		foreach ($steps as $step) {
			$child = $this->existingChild(parent: $parent, name: $step);
			if ($child === null) {
				$child = $this->create(name: $step);
				$parent->appendChild($child);
			}

			$parent = $child;
		}

		return [$parent, $leaf];
	}//end target()

	/**
	 * The child element of that name, or null when the parent has none yet.
	 *
	 * @param DOMElement $parent The parent element.
	 * @param string     $name   The child's name.
	 *
	 * @return DOMElement|null
	 */
	private function existingChild(DOMElement $parent, string $name): ?DOMElement {
		foreach ($parent->childNodes as $node) {
			if ($node instanceof DOMElement && $node->localName === $name) {
				return $node;
			}
		}

		return null;
	}//end existingChild()

	/**
	 * An element holding one value as its text.
	 *
	 * @param string $name  The element's name.
	 * @param mixed  $value The value.
	 *
	 * @return DOMElement
	 */
	private function textElement(string $name, mixed $value): DOMElement {
		$element = $this->create(name: $name);
		$element->appendChild($this->document->createTextNode(self::text(value: $value)));

		return $element;
	}//end textElement()

	/**
	 * A new element, in the default namespace when there is one.
	 *
	 * @param string $name The element's name.
	 *
	 * @return DOMElement
	 */
	private function create(string $name): DOMElement {
		if ($this->namespace === '') {
			return $this->document->createElement($name);
		}

		return $this->document->createElementNS($this->namespace, $name);
	}//end create()

	/**
	 * The mapping's `xml` block, or an empty one.
	 *
	 * @param mixed $mapping The template's `export` mapping.
	 *
	 * @return array<string, mixed>
	 */
	private static function xmlBlock(mixed $mapping): array {
		if (is_array($mapping) === true && is_array($mapping['xml'] ?? null) === true) {
			return $mapping['xml'];
		}

		return [];
	}//end xmlBlock()

	/**
	 * Refuse an element path whose steps are not all XML names.
	 *
	 * @param string $path The element path.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a step is not an XML name.
	 */
	private static function assertPathNames(string $path): void {
		foreach (explode('.', $path) as $step) {
			self::name(value: $step, what: sprintf('element "%s"', $path));
		}
	}//end assertPathNames()

	/**
	 * The default namespace of the `xml` block, or ''.
	 *
	 * @param array<string, mixed> $xml The `xml` block.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not a string.
	 */
	private static function namespaceOf(array $xml): string {
		$namespace = ($xml['namespace'] ?? '');
		if (is_string($namespace) === false) {
			throw new InvalidArgumentException('The export mapping\'s `xml.namespace` MUST be a string');
		}

		return $namespace;
	}//end namespaceOf()

	/**
	 * The values an element is written for: each value of a list of scalars, else the value once.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int, mixed>
	 */
	private static function repeated(mixed $value): array {
		if (is_array($value) === true && array_is_list($value) === true && self::scalars(values: $value) === true) {
			return $value;
		}

		return [$value];
	}//end repeated()

	/**
	 * A checked XML name.
	 *
	 * @param mixed  $value The name.
	 * @param string $what  What it names, for the refusal.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not an XML name.
	 */
	private static function name(mixed $value, string $what): string {
		if (is_string($value) === false || preg_match(self::NAME, $value) !== 1) {
			throw new InvalidArgumentException(sprintf('The export mapping\'s %s MUST be an XML name', $what));
		}

		return $value;
	}//end name()

	/**
	 * Whether every value of a list is a scalar, so the list repeats its element.
	 *
	 * @param array<int, mixed> $values The list.
	 *
	 * @return bool
	 */
	private static function scalars(array $values): bool {
		foreach ($values as $value) {
			if (is_scalar($value) === false && $value !== null) {
				return false;
			}
		}

		return true;
	}//end scalars()

	/**
	 * An attribute's text: a list of scalars joined by spaces, as XML lists are.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function attributeText(mixed $value): string {
		return implode(' ', array_map(static fn (mixed $one): string => self::text(value: $one), self::repeated(value: $value)));
	}//end attributeText()

	/**
	 * A value as text XML can carry: booleans as `true`/`false`, structures as JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		$text = match (true) {
			$value === true            => 'true',
			$value === false           => 'false',
			is_scalar($value) === true => (string)$value,
			$value === null            => '',
			default                    => (string)json_encode($value, (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)),
		};

		return (string)preg_replace(self::NOT_XML, '', mb_scrub($text, 'UTF-8'));
	}//end text()
}//end class
