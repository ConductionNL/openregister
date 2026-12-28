<?php

/**
 * PlannedObjectValidationInterface: what a schema refuses in an object that is not written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Asks a schema's validator about an object without writing it, accepting accounts that do not exist yet.
 *
 * For a caller outside Core, such as the example-set check, that must not name the
 * Core validator or its value objects. Implemented by Service/Object/PlannedObjectValidation.
 */
interface PlannedObjectValidationInterface {

	/**
	 * What the schema refuses in the object; '' when the schema accepts it.
	 *
	 * The validator runs whether or not the schema has hard validation on. An account id
	 * in $plannedUsers passes a property of format `user` although the account does not
	 * exist yet; every other id is still asked of Nextcloud's user manager.
	 *
	 * @param int                $schemaId     The schema's id.
	 * @param array              $object       The object's data.
	 * @param array<int, string> $plannedUsers The account ids created before the object is written.
	 *
	 * @return string The validator's message, or '' when the object passes.
	 *
	 * @throws \Throwable When the validator cannot run.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function refusal(int $schemaId, array $object, array $plannedUsers=[]): string;
}//end interface
