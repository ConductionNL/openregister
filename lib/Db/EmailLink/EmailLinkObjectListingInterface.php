<?php

/**
 * EmailLinkObjectListingInterface: one role of EmailLinkMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\EmailLink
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

namespace OCA\OpenRegister\Db\EmailLink;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The email links of one object: a page of them, all of them, and their count.
 *
 * A role of {@see \OCA\OpenRegister\Db\EmailLinkMapperInterface}, which extends it.
 */
interface EmailLinkObjectListingInterface {

	/**
	 * Find email links by object UUID.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param int|null $limit Maximum results.
	 * @param int|null $offset Results offset.
	 *
	 * @return EmailLink[] Array of email links.
	 */
	public function findByObjectUuid(string $objectUuid, ?int $limit = null, ?int $offset = null): array;

	/**
	 * One page of an object's email links, newest mail first.
	 *
	 * @param string    $objectUuid The object UUID.
	 * @param ListQuery $query      The page; unbounded for every link.
	 *
	 * @return EmailLink[] Array of email links.
	 *
	 * @spec exclude ADR-011 ListQuery variant of findByObjectUuid(), no capability of its own
	 */
	public function findByObject(string $objectUuid, ListQuery $query): array;

	/**
	 * Count the links of an object.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return int Count of links.
	 *
	 * @spec exclude shared link-mapper plumbing, not a capability of its own
	 */
	public function countByObjectUuid(string $objectUuid): int;
}//end interface
