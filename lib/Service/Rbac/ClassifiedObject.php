<?php

/**
 * ClassifiedObject: one object read against its schema's classification scale.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The scale and the object it ranks, so ranking takes one argument.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-an-unknown-label-is-most-restrictive-and-an-unresolvable-clearance-is-the-default
 */
final class ClassifiedObject {
	/**
	 * Constructor.
	 *
	 * @param ClassificationScale $scale  The schema's scale.
	 * @param ObjectEntity        $object The object: its data, and its uuid for the warning on an unknown label.
	 */
	public function __construct(
		public readonly ClassificationScale $scale,
		private readonly ObjectEntity $object,
	) {
	}//end __construct()

	/**
	 * The object's uuid, for the log line.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-an-unknown-label-is-most-restrictive-and-an-unresolvable-clearance-is-the-default
	 */
	public function objectId(): string {
		return (string) $this->object->getUuid();
	}//end objectId()

	/**
	 * The value the object carries in the scale's property, null when absent.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-an-unknown-label-is-most-restrictive-and-an-unresolvable-clearance-is-the-default
	 */
	public function label(): mixed {
		$data = (array) $this->object->getObject();

		return ($data[$this->scale->property()] ?? null);
	}//end label()
}//end class
