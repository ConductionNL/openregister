<?php

/**
 * Lets an app add elements to the MDTO informatieobject document of a record.
 *
 * Dispatched by {@see \OCA\OpenRegister\Service\Edepot\MdtoSupplements} once per
 * informatieobject document, after openregister has written every element it
 * sources itself. A listener adds elements with {@see self::addElement()};
 * openregister places each one where the MDTO-XML 1.0.1 sequence puts it and
 * keeps it only when the document still validates against the vendored XSD.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;

/**
 * Collects the supplement elements apps add to one informatieobject document.
 *
 * A value is either a string (a simple element such as `taal` or `omschrijving`)
 * or an ordered map of child element names to values, nested the same way. A
 * list as a child value writes that child once per item. Example, a
 * `beperkingGebruik`:
 *
 * ```php
 * $event->addElement('beperkingGebruik', [
 *     'beperkingGebruikType' => [
 *         'begripLabel' => 'Openbaarheid',
 *         'begripBegrippenlijst' => ['verwijzingNaam' => 'BeperkingGebruikTypeLijst'],
 *     ],
 *     'beperkingGebruikNadereBeschrijving' => 'Bevat persoonsgegevens',
 * ], 'myapp');
 * ```
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */
class MdtoInformatieobjectSupplementEvent extends Event {

	/**
	 * The informatieobject elements an app may add.
	 *
	 * The identity, the appraisal, the retention, the containment, the
	 * representations and the archive creator are openregister's own facts
	 * and are not open to supplements.
	 *
	 * @var list<string>
	 */
	public const SUPPLEMENTABLE = [
		'aggregatieniveau',
		'trefwoord',
		'omschrijving',
		'raadpleeglocatie',
		'dekkingInTijd',
		'dekkingInRuimte',
		'taal',
		'aanvullendeMetagegevens',
		'gerelateerdInformatieobject',
		'betrokkene',
		'activiteit',
		'beperkingGebruik',
	];

	/**
	 * The elements added so far, in the order they were added.
	 *
	 * @var list<array{name: string, value: string|array<string, mixed>, source: string}>
	 */
	private array $elements = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object The record the document describes.
	 */
	public function __construct(
		private readonly ObjectEntity $object,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * The record the document describes.
	 *
	 * @return ObjectEntity The record.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function getObject(): ObjectEntity {
		return $this->object;
	}//end getObject()

	/**
	 * Add one informatieobject element.
	 *
	 * @param string                      $name   An element of {@see self::SUPPLEMENTABLE}.
	 * @param string|array<string, mixed> $value  The text, or the child elements in XSD order.
	 * @param string                      $source Who adds it (an app id), named in the log when it is dropped.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the element is not open to supplements or the value is empty.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function addElement(string $name, string|array $value, string $source = ''): void {
		if (in_array($name, self::SUPPLEMENTABLE, true) === false) {
			throw new InvalidArgumentException(
				sprintf('"%s" cannot be added to an MDTO informatieobject; open to supplements: %s', $name, implode(', ', self::SUPPLEMENTABLE))
			);
		}

		if ($value === '' || $value === []) {
			throw new InvalidArgumentException(sprintf('An MDTO "%s" supplement needs a value; MDTO never carries an empty element', $name));
		}

		$this->elements[] = ['name' => $name, 'value' => $value, 'source' => $source];
	}//end addElement()

	/**
	 * The elements added, in the order they were added.
	 *
	 * @return list<array{name: string, value: string|array<string, mixed>, source: string}>
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function getElements(): array {
		return $this->elements;
	}//end getElements()
}//end class
