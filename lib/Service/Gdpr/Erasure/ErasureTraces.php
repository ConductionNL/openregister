<?php

/**
 * What an erasure leaves behind: the server log and the audit trail
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

use Psr\Log\LoggerInterface;

/**
 * The logger a failed erase writes to, and the trail step that takes the subject out of an erased object's audit trail.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
final class ErasureTraces {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface        $logger Logger.
	 * @param ErasedObjectTrail|null $trail  The audit-trail side of an erasure; null leaves the trail as it is.
	 */
	public function __construct(
		public readonly LoggerInterface $logger,
		public readonly ?ErasedObjectTrail $trail = null,
	) {
	}//end __construct()
}//end class
