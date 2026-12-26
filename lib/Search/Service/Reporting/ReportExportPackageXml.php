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
		$xml      = [];
		if (is_array($mapping) === true && is_array($mapping['xml'] ?? null) === true) {
			$xml = $mapping['xml'];
		}

		$root = self::name(value: ($xml['root'] ?? null), what: 'xml.root');
		$row  = self::name(value: ($xml['row'] ?? null), what: 'xml.row');
		foreach (array_keys($elements) as $path) {
			foreach (explode('.', $path) as $step) {
				self::name(value: $step, what: sprintf('element "%s"', $path));
			}
		}

		$namespace = ($xml['namespace'] ?? '');
		if (is_string($namespace) === false) {
			throw new InvalidArgumentException('The export mapping\'s `xml.namespace` MUST be a string');
		}

		return ['root' => $root, 'row' => $row, 'namespace' => $namespace, 'elements' => $elements];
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

		$document = new DOMDocument('1.0', 'UTF-8');
		$document->formatOutput = true;
		$root = self::create(document: $document, name: $shape['root'], namespace: $shape['namespace']);
		$document->appendChild($root);
		foreach (array_values($rows) as $row) {
			$item = self::create(document: $document, name: $shape['row'], namespace: $shape['namespace']);
			$root->appendChild($item);
			self::fill(item: $item, row: $row, shape: $shape);
		}

		return (string)$document->saveXML();
	}//end package()

	/**
	 * Write one row's mapped values into its row element; a value that is absent is left out.
	 *
	 * @param DOMElement           $item  The row element.
	 * @param array<string, mixed> $row   The row.
	 * @param array{namespace: string, elements: array<string, array{from: string, required: bool, attribute: bool}>} $shape The checked shape.
	 *
	 * @return void
	 */
	private static function fill(DOMElement $item, array $row, array $shape): void {
		foreach ($shape['elements'] as $path => $element) {
			$value = ReportRowFields::valueOf(row: $row, field: $element['from']);
			if ($value === null) {
				continue;
			}

			$steps  = explode('.', $path);
			$leaf   = (string)array_pop($steps);
			$parent = $item;
			foreach ($steps as $step) {
				$parent = self::child(parent: $parent, name: $step, namespace: $shape['namespace']);
			}

			if ($element['attribute'] === true) {
				$parent->setAttribute($leaf, self::attributeText(value: $value));
				continue;
			}

			$values = [$value];
			if (is_array($value) === true && array_is_list($value) === true && self::scalars(values: $value) === true) {
				$values = $value;
			}

			foreach ($values as $one) {
				$leafElement = self::create(document: $item->ownerDocument, name: $leaf, namespace: $shape['namespace']);
				$leafElement->appendChild($item->ownerDocument->createTextNode(self::text(value: $one)));
				$parent->appendChild($leafElement);
			}
		}
	}//end fill()

	/**
	 * The child element of that name, made when the parent has none yet, so paths that share a parent share its element.
	 *
	 * @param DOMElement $parent    The parent element.
	 * @param string     $name      The child's name.
	 * @param string     $namespace The default namespace, or ''.
	 *
	 * @return DOMElement
	 */
	private static function child(DOMElement $parent, string $name, string $namespace): DOMElement {
		foreach ($parent->childNodes as $node) {
			if ($node instanceof DOMElement && $node->localName === $name) {
				return $node;
			}
		}

		$child = self::create(document: $parent->ownerDocument, name: $name, namespace: $namespace);
		$parent->appendChild($child);

		return $child;
	}//end child()

	/**
	 * A new element, in the default namespace when there is one.
	 *
	 * @param DOMDocument $document  The document.
	 * @param string      $name      The element's name.
	 * @param string      $namespace The default namespace, or ''.
	 *
	 * @return DOMElement
	 */
	private static function create(DOMDocument $document, string $name, string $namespace): DOMElement {
		if ($namespace === '') {
			return $document->createElement($name);
		}

		return $document->createElementNS($namespace, $name);
	}//end create()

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
		if (is_array($value) === true && array_is_list($value) === true && self::scalars(values: $value) === true) {
			return implode(' ', array_map(static fn (mixed $one): string => self::text(value: $one), $value));
		}

		return self::text(value: $value);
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
