<?php

/**
 * OpenRegister PropertyRbacPortMethods
 *
 * The two methods PropertyRbacHandler answers for the Core ports, kept apart from the handler so
 * the port value types stay out of its coupling count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;

/**
 * Port-facing methods of PropertyRbacHandler; uses its `rules` and getUnauthorizedProperties().
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
trait PropertyRbacPortMethods {

	/**
	 * The port's form of getUnauthorizedProperties(): the same check for a write described by the Core port value.
	 *
	 * @param Schema        $schema The schema the object belongs to.
	 * @param PropertyWrite $write  The stored object, the create flag and the incoming data.
	 *
	 * @return array<int, string> The refused property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	#[\Override]
	public function unauthorizedWrites(Schema $schema, PropertyWrite $write): array {
		return $this->getUnauthorizedProperties(
			write: new PropertyWriteCheck(
				schema: $schema,
				request: new PropertyAccessRequest(object: $write->stored, isCreate: $write->isCreate),
				incoming: $write->incoming
			)
		);
	}//end unauthorizedWrites()

	/**
	 * The lifecycle state's field rules for one object, already decided.
	 *
	 * The render path publishes these as `@self.fieldRules`. It asks through
	 * this handler rather than holding the resolver of its own, so the rules a
	 * form is shown and the rules the strip applies can never be two different
	 * readings of the same declaration.
	 *
	 * @param Schema $schema Schema containing the lifecycle annotation
	 * @param array $object Object data to resolve against
	 *
	 * @return StateFieldRulesInterface The hidden, read-only and required lists
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function stateFieldRulesFor(Schema $schema, array $object): StateFieldRulesInterface {
		return $this->rules->stateFieldRules->resolve(schema: $schema, data: $object);
	}//end stateFieldRulesFor()

}//end trait
