<?php

/**
 * StateHiddenProperties: the properties an object's lifecycle state hides.
 *
 * Split from PropertyRbacHandler, which strips them on read and refuses them on write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * Reads the `hidden` field rule of the object's lifecycle state: removes the
 * hidden properties from an object on read, and names the hidden properties a
 * write would change.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class StateHiddenProperties {

	/**
	 * Constructor.
	 *
	 * @param PropertyRbacRules $rules  The lifecycle state's field-rule resolver.
	 * @param LoggerInterface   $logger Logger for each property removed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PropertyRbacRules $rules,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Remove the properties the object's lifecycle state hides.
	 *
	 * The state is read off the object's own data, so one call answers for
	 * whichever state it is in. A schema with no `states` block resolves to
	 * nothing and the object is returned untouched, which is why this costs
	 * a map lookup on every render rather than a rule walk.
	 *
	 * @param Schema $schema Schema containing the lifecycle annotation
	 * @param array $object Object data to filter
	 *
	 * @return array Object data with state-hidden properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function stripped(Schema $schema, array $object): array {
		$rules = $this->rules->stateFieldRules->resolve(schema: $schema, data: $object);
		foreach ($rules->getHidden() as $property) {
			if (array_key_exists($property, $object) === false) {
				continue;
			}

			unset($object[$property]);
			$this->logger->debug(
				message: '[PropertyRbacHandler] Filtered property hidden by lifecycle state',
				context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property, 'state' => $rules->getState()]
			);
		}

		return $object;
	}//end stripped()

	/**
	 * The incoming properties the object's current lifecycle state hides.
	 *
	 * Only `hidden` answers here. `readOnly` and `required` are refusals ABOUT
	 * the write rather than about a property the caller may not touch, and both
	 * name the state in their message, so both live in StateFieldRuleListener.
	 *
	 * @param PropertyWriteCheck $write The schema, the stored object and the incoming data.
	 *
	 * @return array Array of property names the state hides
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function hiddenWrites(PropertyWriteCheck $write): array {
		$object = $write->request->object;
		$incomingData = $write->incoming;
		$source = $object;
		if ($source === []) {
			$source = $incomingData;
		}

		$hidden = $this->rules->stateFieldRules->resolve(schema: $write->schema, data: $source)->getHidden();

		// Resubmitting the stored value is not a change, exactly as the
		// property-authorization loop below allows, so a PATCH may carry
		// the whole object back without tripping over its frozen fields.
		$changed = static fn ($property): bool => array_key_exists($property, $incomingData) === true
			&& ($object[$property] ?? null) !== $incomingData[$property];

		return array_values(array_filter($hidden, $changed));
	}//end hiddenWrites()
}//end class
