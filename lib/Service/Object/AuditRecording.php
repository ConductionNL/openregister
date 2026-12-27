<?php

/**
 * OpenRegister audit recording
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use Psr\Log\LoggerInterface;

/**
 * Writing an audit trail entry: the trail it is written to, and the log a
 * failed write is reported to instead of failing the change it describes.
 *
 * Consumed by ObjectSlugBackfillLedger, GrantChangeAuditor and DeleteObject (ADR-011 Rule 4).
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditRecording {
	/**
	 * Bundle the audit trail and its failure log.
	 *
	 * @param AuditTrailMapperInterface $trail  The audit trail entries are written to.
	 * @param LoggerInterface           $logger The log a failed audit write is reported to.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function __construct(
		public readonly AuditTrailMapperInterface $trail,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the audit row of an external delete, best effort: a failure is logged, never thrown.
	 *
	 * @param ObjectEntity|null $old  The row as it was, or null when the pre-read found none.
	 * @param string            $uuid The id deleted.
	 *
	 * @return void
	 */
	public function externalDelete(?ObjectEntity $old, string $uuid): void {
		if ($old === null) {
			return;
		}

		try {
			$this->trail->createAuditTrail(old: $old, new: null, action: 'delete');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[DeleteObject] audit trail for external delete on uuid ' . $uuid . ' could not be recorded: ' . $e->getMessage(),
				['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end externalDelete()
}//end class
