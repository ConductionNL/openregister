<?php

/**
 * OpenRegister BAG register store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Bag
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Bag;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;

/**
 * The bag register reads and writes of BagBulkLoader: the stored rows among
 * a slice of identificaties, and the bulk save of new or changed addresses,
 * both as the system (no access checks).
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
 */
final class BagRegisterStore {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The bag register.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The stored rows whose identificatie is among the given ones.
	 *
	 * @param list<string> $identificaties At most BagBulkLoader's lookup slice of nummeraanduiding ids.
	 *
	 * @return array<mixed> The found rows: entities or rendered objects.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function rowsAmong(array $identificaties): array {
		$rows = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: BagAddressRecord::REGISTER, schema: BagAddressRecord::SCHEMA),
			filters: ['identificatie' => $identificaties, '_limit' => count($identificaties)],
			_rbac: false,
			_multitenancy: false
		);

		return (array) $rows;
	}//end rowsAmong()

	/**
	 * Save objects into the bag register without validation, events, audit or access checks.
	 *
	 * @param list<array<string, mixed>> $objects The objects.
	 *
	 * @return int How many could not be saved.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function save(array $objects): int {
		$result = $this->objects->saveObjects(
			objects: $objects,
			options: new BulkSaveOptions(
				defaults: new BulkBatchDefaults(register: BagAddressRecord::REGISTER, schema: BagAddressRecord::SCHEMA),
				validation: false,
				events: false,
				audit: false
			),
			_rbac: false,
			_multitenancy: false
		);

		return (int) (($result['statistics']['invalid'] ?? 0) + ($result['statistics']['errors'] ?? 0));
	}//end save()
}//end class
