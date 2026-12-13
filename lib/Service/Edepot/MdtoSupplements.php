<?php

/**
 * OpenRegister MDTO Supplements
 *
 * Asks the apps for extra informatieobject elements and keeps each one only
 * when the document still validates against the vendored MDTO-XML 1.0.1 XSD.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use DOMDocument;
use DOMElement;
use DOMNode;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\MdtoInformatieobjectSupplementEvent;
use OCA\OpenRegister\Service\Archival\MdtoElementCatalogue;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dispatches {@see MdtoInformatieobjectSupplementEvent} and writes what the listeners add.
 *
 * Each supplement goes where the XSD's informatieobject sequence puts it, and
 * the document is validated after each one. A supplement that makes the
 * document invalid is removed again and logged with the app that added it, so
 * one app's mistake never costs the record its export or another app's
 * elements. Validation reads the schema's contents and uses
 * `schemaValidateSource()`, for the reason {@see MdtoXmlGenerator} documents.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */
class MdtoSupplements {

	/**
	 * The informatieobject sequence of MDTO-XML 1.0.1 (objectType, then its extension).
	 *
	 * @var list<string>
	 */
	public const SEQUENCE = [
		'identificatie',
		'naam',
		'aggregatieniveau',
		'classificatie',
		'trefwoord',
		'omschrijving',
		'raadpleeglocatie',
		'dekkingInTijd',
		'dekkingInRuimte',
		'taal',
		'event',
		'waardering',
		'bewaartermijn',
		'informatiecategorie',
		'isOnderdeelVan',
		'bevatOnderdeel',
		'heeftRepresentatie',
		'aanvullendeMetagegevens',
		'gerelateerdInformatieobject',
		'archiefvormer',
		'betrokkene',
		'activiteit',
		'beperkingGebruik',
	];

	/**
	 * The elements the XSD allows once; a supplement does not replace the record's own.
	 *
	 * @var list<string>
	 */
	private const SINGLE = ['aggregatieniveau', 'activiteit'];

	/**
	 * The vendored schema's contents, read once.
	 *
	 * @var string|null
	 */
	private ?string $schema = null;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher   $dispatcher The dispatcher the listeners hang on.
	 * @param MdtoDocumentWriter $writer     The XML primitives.
	 * @param LoggerInterface    $logger     Where dropped supplements are reported.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
		private readonly MdtoDocumentWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ask the apps for supplements and write the valid ones into the document.
	 *
	 * @param ObjectEntity $object The record the document describes.
	 * @param DOMElement   $root   The informatieobject element, already complete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function apply(ObjectEntity $object, DOMElement $root): void {
		$event = new MdtoInformatieobjectSupplementEvent(object: $object);
		try {
			$this->dispatcher->dispatchTyped($event);
		} catch (Throwable $exception) {
			// A failing listener must not cost the record its export; what was added before it still counts.
			$this->logger->warning(
				'[MdtoSupplements] A supplement listener failed: {message}',
				['message' => $exception->getMessage(), 'uuid' => $object->getUuid(), 'exception' => $exception]
			);
		}

		foreach ($event->getElements() as $supplement) {
			$this->applyOne(object: $object, root: $root, supplement: $supplement);
		}
	}//end apply()

	/**
	 * Write one supplement, and take it out again when the document stops validating.
	 *
	 * @param ObjectEntity                                                        $object     The record.
	 * @param DOMElement                                                          $root       The informatieobject element.
	 * @param array{name: string, value: string|array<string, mixed>, source: string} $supplement The supplement.
	 *
	 * @return void
	 */
	private function applyOne(ObjectEntity $object, DOMElement $root, array $supplement): void {
		$name = $supplement['name'];
		if (in_array($name, self::SINGLE, true) === true && $this->hasChild(root: $root, name: $name) === true) {
			$this->logger->info(
				'[MdtoSupplements] Kept the record\'s own {element}; the supplement from {source} was not added',
				['element' => $name, 'source' => $supplement['source'], 'uuid' => $object->getUuid()]
			);
			return;
		}

		$element = $this->writer->element(parent: $root, name: $name);
		$this->fill(element: $element, value: $supplement['value']);
		$root->insertBefore($element, $this->successor(root: $root, name: $name));

		$errors = $this->schemaErrors(document: $root->ownerDocument);
		if ($errors === []) {
			return;
		}

		$root->removeChild($element);
		$this->logger->warning(
			'[MdtoSupplements] Dropped the {element} supplement from {source}: the MDTO document would not validate ({errors})',
			['element' => $name, 'source' => $supplement['source'], 'uuid' => $object->getUuid(), 'errors' => implode('; ', $errors)]
		);
	}//end applyOne()

	/**
	 * Fill an element with a text or with child elements, recursively.
	 *
	 * @param DOMElement                  $element The element to fill.
	 * @param string|array<string, mixed> $value   The text, or child names to values; a list value repeats the child.
	 *
	 * @return void
	 */
	private function fill(DOMElement $element, mixed $value): void {
		if (is_array($value) === false) {
			$element->textContent = (string)$value;
			return;
		}

		foreach ($value as $childName => $childValue) {
			foreach ($this->repetitions(value: $childValue) as $item) {
				$this->fill(element: $this->writer->element(parent: $element, name: (string)$childName), value: $item);
			}
		}
	}//end fill()

	/**
	 * The values a child is written with: a list repeats the child, anything else writes it once.
	 *
	 * @param mixed $value The child's value.
	 *
	 * @return array<int, mixed> One value per child element.
	 */
	private function repetitions(mixed $value): array {
		if (is_array($value) === true && array_is_list($value) === true) {
			return $value;
		}

		return [$value];
	}//end repetitions()

	/**
	 * The first child that the XSD puts after an element of this name, or null to append.
	 *
	 * @param DOMElement $root The informatieobject element.
	 * @param string     $name The element being placed.
	 *
	 * @return DOMNode|null The node to insert before.
	 */
	private function successor(DOMElement $root, string $name): ?DOMNode {
		$position = array_search($name, self::SEQUENCE, true);
		foreach ($root->childNodes as $child) {
			$childPosition = $this->sequencePosition(node: $child);
			if ($childPosition !== false && $childPosition > $position) {
				return $child;
			}
		}

		return null;
	}//end successor()

	/**
	 * Where a child node stands in the informatieobject sequence.
	 *
	 * @param DOMNode $node The child node.
	 *
	 * @return int|false The position, or false for a non-element or an element outside the sequence.
	 */
	private function sequencePosition(DOMNode $node): int|false {
		if (($node instanceof DOMElement) === false) {
			return false;
		}

		return array_search($node->localName, self::SEQUENCE, true);
	}//end sequencePosition()

	/**
	 * Whether the informatieobject already holds an element of this name.
	 *
	 * @param DOMElement $root The informatieobject element.
	 * @param string     $name The element name.
	 *
	 * @return bool True when present.
	 */
	private function hasChild(DOMElement $root, string $name): bool {
		foreach ($root->childNodes as $child) {
			if ($child instanceof DOMElement && $child->localName === $name) {
				return true;
			}
		}

		return false;
	}//end hasChild()

	/**
	 * Validate the document against the vendored XSD.
	 *
	 * @param DOMDocument|null $document The document.
	 *
	 * @return list<string> libxml's error lines; empty when valid.
	 */
	private function schemaErrors(?DOMDocument $document): array {
		if ($document === null) {
			return ['the element is detached from its document'];
		}

		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$valid  = $document->schemaValidateSource($this->schemaSource());
		$errors = array_map(static fn (object $error): string => trim($error->message), libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return $this->failures(valid: $valid, errors: $errors);
	}//end schemaErrors()

	/**
	 * The vendored schema's contents, read on first use.
	 *
	 * @return string The XSD text.
	 */
	private function schemaSource(): string {
		if ($this->schema === null) {
			$this->schema = (string)file_get_contents(MdtoElementCatalogue::XSD_PATH);
		}

		return $this->schema;
	}//end schemaSource()

	/**
	 * The error lines of a validation: none when valid, and never none when invalid.
	 *
	 * @param bool         $valid  What schemaValidateSource returned.
	 * @param list<string> $errors libxml's error lines.
	 *
	 * @return list<string> The errors; empty when valid.
	 */
	private function failures(bool $valid, array $errors): array {
		if ($valid === true) {
			return [];
		}

		if ($errors === []) {
			return ['schemaValidateSource returned false without an error'];
		}

		return $errors;
	}//end failures()
}//end class
