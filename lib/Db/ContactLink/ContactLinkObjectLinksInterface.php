<?php

/**
 * ContactLinkObjectLinksInterface: one role of ContactLinkMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\ContactLink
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

namespace OCA\OpenRegister\Db\ContactLink;

use OCA\OpenRegister\Db\ContactLink;

/**
 * All contact links of one object: list, count and remove them.
 *
 * A role of {@see \OCA\OpenRegister\Db\ContactLinkMapperInterface}, which extends it.
 */
interface ContactLinkObjectLinksInterface {

	/**
	 * Find the links of an object, newest first.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return ContactLink[] The links.
	 *
	 * @spec exclude shared link-mapper plumbing, not a capability of its own
	 */
	public function findByObjectUuid(string $objectUuid): array;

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

	/**
	 * Delete all links of an object.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return int Number of deleted rows.
	 *
	 * @spec exclude shared link-mapper plumbing, not a capability of its own
	 */
	public function deleteByObjectUuid(string $objectUuid): int;
}//end interface
