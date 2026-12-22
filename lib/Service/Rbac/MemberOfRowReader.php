<?php

/**
 * Reads the caller's membership rows for a `$memberOf` operand, unscoped and capped.
 *
 * 🔴 THE READ RUNS WITHOUT RBAC, ON PURPOSE: it is called while a permission is
 * being decided (see MemberOfResolver). MagicMapper is fetched from the container
 * on first read, never at construction, so building this class resolves nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use Psr\Container\ContainerInterface;

/**
 * Searches the membership schema for one caller's rows.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MemberOfRowReader {

	/**
	 * Constructor.
	 *
	 * @param SchemaRegisterLookup $lookup    Loads the membership schema and finds the register that holds it.
	 * @param ContainerInterface   $container Resolves MagicMapper on first read, not at construction.
	 */
	public function __construct(
		private readonly SchemaRegisterLookup $lookup,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Search the membership schema for the caller's rows, unscoped and capped.
	 *
	 * @param MemberOfLookup $lookup The normalised operand and the current user.
	 *
	 * @return mixed The search answer, or null when no register holds the schema.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function searchRows(MemberOfLookup $lookup): mixed {
		$schema = $this->lookup->schemas->find($lookup->spec['schema'], _rbac: false, _multitenancy: false);

		$register = $this->registerHolding(lookup: $lookup, schemaId: (int)$schema->getId());
		if ($register === null) {
			return null;
		}

		return $this->container->get(MagicMapperInterface::class)->searchObjects(
			query: self::membershipQuery(
				lookup: $lookup,
				table: new RegisterSchemaRef(register: (string)$register->getId(), schema: (string)$schema->getId())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end searchRows()

	/**
	 * The register the operand names, else the first one holding the schema; null when there is none.
	 *
	 * @param MemberOfLookup $lookup   The normalised operand.
	 * @param int            $schemaId The membership schema's id.
	 *
	 * @return Register|null The register.
	 */
	private function registerHolding(MemberOfLookup $lookup, int $schemaId): ?Register {
		$registerId = $lookup->spec['register'];
		if ($registerId === '') {
			$registerId = (string)$this->lookup->registers->getFirstRegisterWithSchema($schemaId);
		}

		if ($registerId === '') {
			return null;
		}

		return $this->lookup->registers->find(id: $registerId, _rbac: false, _multitenancy: false);
	}//end registerHolding()

	/**
	 * The search for the caller's membership rows in one register and schema.
	 *
	 * @param MemberOfLookup    $lookup The operand's match field and the current user.
	 * @param RegisterSchemaRef $table  The register and the membership schema.
	 *
	 * @return array<string, mixed> The query.
	 */
	private static function membershipQuery(MemberOfLookup $lookup, RegisterSchemaRef $table): array {
		return [
			'@self'               => ['register' => $table->register, 'schema' => $table->schema],
			$lookup->spec['match'] => $lookup->userId,
			'_limit'              => MemberOfResolver::ROW_LIMIT,
		];
	}//end membershipQuery()
}//end class
