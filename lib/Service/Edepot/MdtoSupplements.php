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

use DOMElement;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\MdtoInformatieobjectSupplementEvent;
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
 * elements. The XSD check is {@see MdtoSchemaCheck}, the placement
 * {@see MdtoSequencePlacement}.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */
class MdtoSupplements {

	/**
	 * The elements the XSD allows once; a supplement does not replace the record's own.
	 *
	 * @var list<string>
	 */
	private const SINGLE = ['aggregatieniveau', 'activiteit'];

	/**
	 * The XSD validation run after each supplement.
	 *
	 * @var MdtoSchemaCheck
	 */
	private readonly MdtoSchemaCheck $schemaCheck;

	/**
	 * Where a supplement goes in the informatieobject sequence.
	 *
	 * @var MdtoSequencePlacement
	 */
	private readonly MdtoSequencePlacement $placement;

	/**
	 * The XML primitives. Stateless, so this class builds it itself.
	 *
	 * @var MdtoDocumentWriter
	 */
	private readonly MdtoDocumentWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher   $dispatcher The dispatcher the listeners hang on.
	 * @param LoggerInterface    $logger     Where dropped supplements are reported.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
		$this->writer = new MdtoDocumentWriter();
		$this->schemaCheck = new MdtoSchemaCheck();
		$this->placement   = new MdtoSequencePlacement();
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
		$context = ['element' => $name, 'source' => $supplement['source'], 'uuid' => $object->getUuid()];
		if (in_array($name, self::SINGLE, true) === true && $this->hasChild(root: $root, name: $name) === true) {
			$this->keepOwn(context: $context);
			return;
		}

		$element = $this->writer->element(parent: $root, name: $name);
		$this->fill(element: $element, value: $supplement['value']);
		$root->insertBefore($element, $this->placement->successor(root: $root, name: $name));

		$errors = $this->schemaCheck->errors(document: $root->ownerDocument);
		if ($errors !== []) {
			$this->drop(element: $element, context: $context + ['errors' => implode('; ', $errors)]);
		}
	}//end applyOne()

	/**
	 * Log that the record's own element stays and the supplement was not added.
	 *
	 * @param array<string, mixed> $context The element, the supplement's source and the record's uuid.
	 *
	 * @return void
	 */
	private function keepOwn(array $context): void {
		$this->logger->info(
			'[MdtoSupplements] Kept the record\'s own {element}; the supplement from {source} was not added',
			$context
		);
	}//end keepOwn()

	/**
	 * Take a supplement out of the document again and log why.
	 *
	 * @param DOMElement           $element The supplement's element, a child of the informatieobject element.
	 * @param array<string, mixed> $context The element, the supplement's source, the record's uuid and the validation errors.
	 *
	 * @return void
	 */
	private function drop(DOMElement $element, array $context): void {
		$element->parentNode?->removeChild($element);
		$this->logger->warning(
			'[MdtoSupplements] Dropped the {element} supplement from {source}: the MDTO document would not validate ({errors})',
			$context
		);
	}//end drop()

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
}//end class
