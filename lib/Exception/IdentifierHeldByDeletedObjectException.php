<?php

/**
 * OpenRegister IdentifierHeldByDeletedObjectException
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Exception;

/**
 * The refusal of a claim on an identifier that a soft-deleted object still holds.
 *
 * A tombstone keeps its uuid so the object can be restored, so every read
 * reports the object absent while a claim on its identifier is refused. The
 * message says so and names the two ways to free it (openregister#2492).
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
 */
class IdentifierHeldByDeletedObjectException extends ObjectExistsException {

	/**
	 * Constructor.
	 *
	 * @param string $uuid The identifier the deleted object holds.
	 *
	 * @return void
	 */
	public function __construct(string $uuid) {
		parent::__construct(
			message: sprintf(
				'The identifier "%s" is held by a deleted object. Restore it, or destroy it from the trash to free the identifier; '
				.'a claim that must be taken again is deleted with permanent: true.',
				$uuid
			),
			uuid: $uuid
		);
	}//end __construct()

	/**
	 * A deleted object holds the identifier.
	 *
	 * @return bool Always true.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	#[\Override]
	public function isHeldByDeletedObject(): bool {
		return true;
	}//end isHeldByDeletedObject()
}//end class
