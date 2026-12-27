<?php

/**
 * EntityOrganisationResolver: the organisation a new detected entity belongs to.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Throwable;

/**
 * The source's organisation when it has one, else the creating user's active organisation.
 *
 * Chunks of an object carry the object's organisation; chunks of a Nextcloud
 * file carry none, so an entity found in a file belongs to the organisation of
 * whoever ran the detection or added it (Ruben, 5 Dec 2026). Without either
 * (a background run with no user) the entity has no organisation and only
 * administrators read it.
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class EntityOrganisationResolver implements EntityOrganisationResolverInterface {

	/**
	 * Constructor.
	 *
	 * @param OrganisationServiceInterface|null $organisations The active organisation of the signed-in user.
	 */
	public function __construct(
		private readonly ?OrganisationServiceInterface $organisations = null,
	) {
	}//end __construct()

	/**
	 * The organisation for a new entity.
	 *
	 * @param string|null $sourceOrganisation The organisation of the chunk it was found in.
	 *
	 * @return string|null The organisation UUID, or null when none is known.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	#[\Override]
	public function forSource(string|null $sourceOrganisation): string|null {
		if (self::namedOrNull(value: $sourceOrganisation) !== null) {
			return $sourceOrganisation;
		}

		try {
			$uuid = $this->organisations?->getActiveOrganisation()?->getUuid();
		} catch (Throwable) {
			return null;
		}

		return self::namedOrNull(value: $uuid);
	}//end forSource()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function namedOrNull(mixed $value): string|null {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end namedOrNull()
}//end class
