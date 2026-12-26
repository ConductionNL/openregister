<?php

/**
 * OpenRegister DraftAccess
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Who asks about the drafts of which live object: the object, its schema and the calling user.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */
final class DraftAccess {

	/**
	 * Constructor for DraftAccess.
	 *
	 * @param ObjectEntity $object The live object.
	 * @param Schema       $schema The object's schema.
	 * @param string|null  $caller The calling user, or null when there is none.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly Schema $schema,
		public readonly ?string $caller,
	) {
	}//end __construct()

	/**
	 * The question whether a user may update the live object.
	 *
	 * @param string $caller The user asking.
	 *
	 * @return PermissionAsk
	 */
	public function updateAsk(string $caller): PermissionAsk {
		return (new PermissionAsk(schema: $this->schema, action: 'update'))
			->askedBy(userId: $caller, objectOwner: $this->object->getOwner())
			->about(object: $this->object, register: null);
	}//end updateAsk()
}//end class
