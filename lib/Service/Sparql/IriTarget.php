<?php

/**
 * OpenRegister IriTarget
 *
 * The object, or the node inside one, that an object IRI names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql;

/**
 * The object, or the node inside one, that an object IRI names.
 *
 * A thing IRI names the object and has an empty pointer; a skolem IRI adds
 * the JSON pointer of the nested node (`/adres`, `/contacten/0`).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */
final class IriTarget {

	/**
	 * Name the target.
	 *
	 * @param ObjectRef $object  The object.
	 * @param string    $pointer The JSON pointer of a nested node; empty for the object itself.
	 */
	public function __construct(
		public readonly ObjectRef $object,
		public readonly string $pointer='',
	) {
	}//end __construct()

	/**
	 * Whether the IRI names a node inside the object rather than the object.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function isSkolem(): bool {
		return $this->pointer !== '';
	}//end isSkolem()
}//end class
