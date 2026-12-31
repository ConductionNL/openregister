<?php

/**
 * OpenRegister Harvest Claim Lookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Finds the local object that already claims a harvested external id in the source's identityProperty.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final readonly class HarvestClaimLookup {

	/**
	 * Hold the object search.
	 *
	 * @param ObjectOperationsInterface $objectService Searches the target schema.
	 */
	public function __construct(
		private ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The uuid of a local object in the target schema that already holds this
	 * external id in the source's identityProperty, or null.
	 *
	 * @param Source $source     The source.
	 * @param string $externalId The item's external id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function claimingObject(Source $source, string $externalId): ?string {
		$found = $this->claimSearch(source: $source, externalId: $externalId);
		if (is_array($found) === false || $found === []) {
			return null;
		}

		return self::uuidOf(found: reset($found));
	}//end claimingObject()

	/**
	 * Search the target schema for one object holding the external id in the identityProperty.
	 *
	 * @param Source $source     The source.
	 * @param string $externalId The item's external id.
	 *
	 * @return mixed The search result; null when the source names no identityProperty.
	 */
	private function claimSearch(Source $source, string $externalId): mixed {
		$property = $source->getIdentityProperty();
		if ($property === null || $property === '') {
			return null;
		}

		return $this->objectService->searchObjects(
			query: [
				'@self' => ['register' => self::idOrSlug(value: $source->getTargetRegister()), 'schema' => self::idOrSlug(value: $source->getTargetSchema())],
				$property => $externalId,
				'_limit' => 1,
			]
		);
	}//end claimSearch()

	/**
	 * The uuid of a search hit: an entity's uuid or a rendered object's `@self.id`, else null.
	 *
	 * @param mixed $found The first search hit.
	 *
	 * @return string|null
	 */
	private static function uuidOf(mixed $found): string|null {
		if (is_object($found) === true && method_exists($found, 'getUuid') === true) {
			return (string)$found->getUuid();
		}

		if (is_array($found) === true && isset($found['@self']['id']) === true) {
			return (string)$found['@self']['id'];
		}

		return null;
	}//end uuidOf()

	/**
	 * A register or schema reference as a search filter: an int for a numeric id.
	 *
	 * @param string|null $value The reference.
	 *
	 * @return int|string|null
	 */
	private static function idOrSlug(?string $value): int|string|null {
		if ($value !== null && ctype_digit($value) === true) {
			return (int)$value;
		}

		return $value;
	}//end idOrSlug()
}//end class
