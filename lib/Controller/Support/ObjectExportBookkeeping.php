<?php

/**
 * Records an object export on the audit trail and as an export run, never failing the export itself.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Export\ExportAuditRecorderInterface;
use OCA\OpenRegister\Service\Export\ExportCompletion;
use OCA\OpenRegister\Service\Export\ExportRefusal;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportScope;
use Throwable;

/**
 * The audit and run bookkeeping of an ad-hoc export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ObjectExportBookkeeping {

	/**
	 * Records the served export as a run.
	 *
	 * @var ExportRunLog
	 */
	private ExportRunLog $runs;

	/**
	 * Constructor.
	 *
	 * @param ExportServiceLookup $lookup Resolves the recorders.
	 */
	public function __construct(
		private readonly ExportServiceLookup $lookup,
	) {
		$this->runs = new ExportRunLog(lookup: $lookup);
	}//end __construct()

	/**
	 * This bookkeeping for one caller.
	 *
	 * @param string $actor The caller's user id, or empty.
	 *
	 * @return self A copy that records runs under this actor.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forActor(string $actor): self {
		$copy       = clone $this;
		$copy->runs = $this->runs->forActor(actor: $actor);
		return $copy;
	}//end forActor()

	/**
	 * Puts a refused export on the audit trail.
	 *
	 * @param ExportRefusedException $refusal The refusal.
	 * @param RegisterSchema         $table   The register and schema refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function refused(ExportRefusedException $refusal, RegisterSchema $table): void {
		$recorder = $this->auditRecorder();
		if ($recorder === null) {
			return;
		}

		$recorder->recordRefusal(
			refusal: new ExportRefusal(profile: 'ad-hoc', rule: $refusal->getRule(), reason: $refusal->getMessage()),
			scope: new ExportScope(register: $table->register->getId(), schema: $table->schema->getId(), actorId: null)
		);
	}//end refused()

	/**
	 * Puts a served export on the audit trail and records it as a run.
	 *
	 * @param ObjectExport $export What was exported.
	 * @param ServedExport $served The format and rows served.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function completed(ObjectExport $export, ServedExport $served): void {
		$recorder = $this->auditRecorder();
		if ($recorder === null) {
			return;
		}

		$recorder->recordCompletion(
			completion: new ExportCompletion(profile: 'ad-hoc', rowCount: $served->rowCount, format: $served->format, valueMode: null),
			scope: new ExportScope(register: $export->register->getId(), schema: $export->schema->getId(), actorId: null)
		);
		$this->runs->record(export: $export, served: $served);
	}//end completed()

	/**
	 * The audit recorder, or null (logged) when it cannot be resolved.
	 *
	 * @return ExportAuditRecorderInterface|null The recorder.
	 */
	private function auditRecorder(): ?ExportAuditRecorderInterface {
		try {
			return $this->lookup->container->get(ExportAuditRecorderInterface::class);
		} catch (Throwable $e) {
			$this->lookup->logger->warning(
				message: '[ObjectExportController] Export audit recorder unresolvable, the export is not on the trail',
				context: ['error' => $e->getMessage()]
			);
			return null;
		}
	}//end auditRecorder()
}//end class
