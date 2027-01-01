<?php

/**
 * OpenRegister LifecycleActionSubject
 *
 * The object whose lifecycle actions are listed, with the schema it was read under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * An object and its schema, read once and passed together while its actions are listed.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleActionSubject {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object The object the actions are asked for.
	 * @param Schema	   $schema The object's schema, which a move's `authorization` list is checked under.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly Schema $schema
	) {
	}//end __construct()

	/**
	 * The object's current value of a lifecycle field, as a string.
	 *
	 * @param string $field The lifecycle field.
	 *
	 * @return string The value; empty when the object has none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function current(string $field): string {
		return (string)($this->object->getObject()[$field] ?? '');
	}//end current()
}//end class
