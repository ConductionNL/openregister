<?php

/**
 * ExpiryRequestInterface: what Core asks of a schema's expiry declaration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * What Core needs from a schema's expiry declaration, which Compliance owns.
 *
 * Core saves objects and lists the schemas a sweep may visit; it never acts on
 * the declared action itself. It only asks whether a schema declares a valid
 * expiry, and stamps a requested `@self.expires` on an object of such a schema.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
interface ExpiryRequestInterface {

	/**
	 * Whether the schema carries a valid expiry declaration.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when the schema declares a valid expiry.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function declares(Schema $schema): bool;

	/**
	 * Stamp the requested `@self.expires` on the object when its schema declares expiry.
	 *
	 * @param Schema       $schema   The object's schema.
	 * @param ObjectEntity $object   The object being saved.
	 * @param array        $selfData The request's `@self` block.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\ValidationException When the requested moment is not a date and time.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function stampRequestedExpiry(Schema $schema, ObjectEntity $object, array $selfData): void;
}//end interface
