<?php

/**
 * OpenRegister transfer lists
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;

/**
 * The transfer lists: their approval and the records due for and already on one.
 *
 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
 */
final class TransferLists {
	/**
	 * Bundle the services.
	 *
	 * @param TransferListServiceInterface $transferListService Approves and rejects transfer lists.
	 * @param TransferDueRecords           $due                 The due and listed records.
	 *
	 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
	 */
	public function __construct(
		public readonly TransferListServiceInterface $transferListService,
		public readonly TransferDueRecords $due,
	) {
	}//end __construct()
}//end class
