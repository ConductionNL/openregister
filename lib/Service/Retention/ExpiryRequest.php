<?php

/**
 * ExpiryRequest: answers Core's expiry questions from the schema's declaration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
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
namespace OCA\OpenRegister\Service\Retention;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface;

/**
 * Compliance's answer to Core's expiry questions, read from {@see ExpiryDeclaration}.
 *
 * Core reaches the declaration only through this port, so the declaration and
 * its fault rules stay inside Compliance.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ExpiryDeclaration is a stateless helper over its arguments; there is nothing to inject.
 */
final class ExpiryRequest implements ExpiryRequestInterface {

	/**
	 * Whether the schema carries a valid expiry declaration.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when the schema declares a valid expiry.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	#[\Override]
	public function declares(Schema $schema): bool {
		return ExpiryDeclaration::of(schema: $schema) !== null;
	}//end declares()

	/**
	 * Stamp the requested `@self.expires` on the object when its schema declares expiry.
	 *
	 * @param Schema       $schema   The object's schema.
	 * @param ObjectEntity $object   The object being saved.
	 * @param array        $selfData The request's `@self` block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	#[\Override]
	public function stampRequestedExpiry(Schema $schema, ObjectEntity $object, array $selfData): void {
		ExpiryDeclaration::stampRequestedExpiry(schema: $schema, object: $object, selfData: $selfData);
	}//end stampRequestedExpiry()
}//end class
