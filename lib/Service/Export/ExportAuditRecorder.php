<?php

/**
 * ExportAuditRecorder — one row per export, and one per refusal.
 *
 * An export is a data transfer. Recording who took it, under which profile, how
 * many rows and when is what lets an incident be reconstructed later, and it
 * costs one row (design D-6). The refusal is recorded on the same terms,
 * because the attempt is the interesting event when somebody was told no.
 *
 * NEVER FAILS THE EXPORT. An audit write that throws is logged and swallowed
 * here, unlike a destruction record, which refuses. The difference is what the
 * two acts do: a destruction that is not recorded is unreconstructable and
 * irreversible, while an export that is not recorded has still only read data
 * the caller was allowed to read. Turning a hash-chain hiccup into a failed
 * monthly aanlevering would be the worse trade.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the export facts to the hash-chained audit trail.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportAuditRecorder implements ExportAuditRecorderInterface {
	/**
	 * The outcome of an export that produced a file.
	 *
	 * @var string
	 */
	public const OUTCOME_COMPLETED = 'completed';

	/**
	 * The outcome of an export that was refused before it read anything.
	 *
	 * @var string
	 */
	public const OUTCOME_REFUSED = 'refused';

	/**
	 * Wire the ledger.
	 *
	 * @param AuditRecorderInterface $auditTrailMapper The hash-chained audit trail.
	 * @param LoggerInterface        $logger           PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AuditRecorderInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a completed export.
	 *
	 * @param ExportCompletion $completion The profile, the row count, the format and the value mode.
	 * @param ExportScope      $scope      The register and schema exported, and the principal when it is not the session user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function recordCompletion(ExportCompletion $completion, ExportScope $scope): void {
		$summary = [
			'profile' => $completion->profile,
			'rowCount' => $completion->rowCount,
			'format' => $completion->format,
			'valueMode' => $completion->valueMode,
		];
		$this->write(entry: new ExportAuditEntry(outcome: self::OUTCOME_COMPLETED, summary: $summary, scope: $scope));
	}//end recordCompletion()

	/**
	 * Record a refused export.
	 *
	 * @param ExportRefusal $refusal The profile asked for, the rule that refused and the reason given.
	 * @param ExportScope   $scope   The register and schema asked for, and the principal when it is not the session user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function recordRefusal(ExportRefusal $refusal, ExportScope $scope): void {
		$summary = [
			'profile' => $refusal->profile,
			'rowCount' => 0,
			'verb' => ExportRightServiceInterface::ACTION,
			'rule' => $refusal->rule,
			'reason' => $refusal->reason,
		];
		// The object a row grant was judged against, so the refusal names what was refused.
		if ($scope->object !== null) {
			$summary['object'] = $scope->object;
		}

		$this->write(entry: new ExportAuditEntry(outcome: self::OUTCOME_REFUSED, summary: $summary, scope: $scope));
	}//end recordRefusal()

	/**
	 * Write one entry, swallowing a ledger failure.
	 *
	 * @param ExportAuditEntry $entry The outcome, summary, register, schema and principal.
	 *
	 * @return void
	 */
	private function write(ExportAuditEntry $entry): void {
		try {
			$this->auditTrailMapper->recordExport(
				export: new ExportOutcome(
					outcome: $entry->outcome,
					summary: $entry->summary,
					target: new AuditedObject(register: $entry->scope->register, schema: $entry->scope->schema),
					actorId: $entry->scope->actorId
				)
			);
		} catch (Throwable $e) {
			$this->logFailure(entry: $entry, error: $e);
		}
	}//end write()

	/**
	 * Log that an export could not be recorded.
	 *
	 * @param ExportAuditEntry $entry The entry that was not written.
	 * @param Throwable        $error Why.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function logFailure(ExportAuditEntry $entry, Throwable $error): void {
		$this->logger->error(
			message: '[ExportAudit] Could not record the export',
			context: ['outcome' => $entry->outcome, 'summary' => $entry->summary, 'error' => $error->getMessage()]
		);
	}//end logFailure()
}//end class
