<?php

/**
 * DraftPromotionWrites — the stores one draft promotion writes to, and their transaction.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IDBConnection;

/**
 * What a promotion writes in one transaction: the object, its audit entry and the deleted draft.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */
final class DraftPromotionWrites {

	/**
	 * Constructor.
	 *
	 * @param DraftVersionMapper        $draftVersions The draft store.
	 * @param AuditTrailMapperInterface $auditTrails   The object's state at the base version, and the promotion entry.
	 * @param ObjectOperationsInterface $objects       The normal save path.
	 * @param IDBConnection             $db            The transaction.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function __construct(
		public readonly DraftVersionMapper $draftVersions,
		public readonly AuditTrailMapperInterface $auditTrails,
		public readonly ObjectOperationsInterface $objects,
		public readonly IDBConnection $db,
	) {
	}//end __construct()
}//end class
