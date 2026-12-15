<?php

/**
 * RegisterListReaderInterface: one role of RegisterMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Registers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Registers;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterListing;

/**
 * List registers: all, a filtered listing, or by identifier.
 *
 * A role of {@see \OCA\OpenRegister\Db\RegisterMapperInterface}, which extends it.
 */
interface RegisterListReaderInterface {

	/**
	 * Find all registers, optionally narrowed by column filters.
	 *
	 * @param array|null $filters       The column filters to apply.
	 * @param bool       $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return Register[]
	 *
	 * @psalm-return                                list<\OCA\OpenRegister\Db\Register>
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag controls the organisation filter.
	 */
	public function findAll(?array $filters=[], bool $_multitenancy=true): array;

	/**
	 * Find one page of registers, as a listing describes it.
	 *
	 * @param RegisterListing $listing The page, column filters, raw search conditions and organisation filter.
	 *
	 * @return Register[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Register>
	 */
	public function findListed(RegisterListing $listing): array;

	/**
	 * Every register an identifier could resolve to (uuid or slug in any case, numeric id), across all organisations.
	 *
	 * @param string $identifier A uuid, slug (any case) or numeric id.
	 * @param int    $limit      Maximum number of rows.
	 *
	 * @return list<Register> The matching registers.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function findAllByIdentifier(string $identifier, int $limit = 100): array;
}//end interface
