<?php

/**
 * OpenRegister UrnCatalogLookup
 *
 * Finds the register and schema a URN names, quietly: a miss or a failed lookup yields null.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Urn;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Looks up registers and schemas by id, uuid or slug, without RBAC or multitenancy, for URN resolution.
 *
 * @spec openspec/specs/urn-resource-addressing/spec.md
 */
final class UrnCatalogLookup {

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface $catalog The register and schema mappers.
	 * @param LoggerInterface        $logger  Logs a failed lookup at debug.
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find a register by id, uuid, or slug. Returns null on miss.
	 *
	 * @param string $ref The register reference.
	 *
	 * @return Register|null The register entity, or null on miss.
	 *
	 * @spec openspec/specs/urn-resource-addressing/spec.md
	 */
	public function register(string $ref): ?Register {
		return $this->quietly(
			failure: sprintf('register lookup failed for "%s"', $ref),
			lookup: fn (): Register => $this->catalog->registers()->find($ref, _rbac: false, _multitenancy: false)
		);
	}//end register()

	/**
	 * Find a schema by id, uuid, or slug. Returns null on miss.
	 *
	 * @param string $ref The schema reference.
	 *
	 * @return Schema|null The schema entity, or null on miss.
	 *
	 * @spec openspec/specs/urn-resource-addressing/spec.md
	 */
	public function schema(string $ref): ?Schema {
		return $this->quietly(
			failure: sprintf('schema lookup failed for "%s"', $ref),
			lookup: fn (): Schema => $this->catalog->schemas()->find($ref, _rbac: false, _multitenancy: false)
		);
	}//end schema()

	/**
	 * Run a lookup, null on a miss; any other failure is logged at debug and also yields null.
	 *
	 * @param string        $failure The debug message prefix for a failed lookup.
	 * @param \Closure(): T $lookup  The lookup.
	 *
	 * @template T of object
	 *
	 * @return T|null
	 */
	private function quietly(string $failure, \Closure $lookup): ?object {
		try {
			return $lookup();
		} catch (DoesNotExistException $e) {
			return null;
		} catch (\Throwable $e) {
			$this->logger->debug('[UrnService] ' . $failure . ': ' . $e->getMessage());
			return null;
		}
	}//end quietly()

}//end class
