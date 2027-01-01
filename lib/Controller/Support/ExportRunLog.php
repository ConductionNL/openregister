<?php

/**
 * Records a served object export as an export run, never failing the export itself.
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

use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use Throwable;

/**
 * The export run of an ad-hoc export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportRunLog {

	/**
	 * Who exported; empty on the public path.
	 *
	 * @var string
	 */
	private string $actor = '';

	/**
	 * Constructor.
	 *
	 * @param ExportServiceLookup $lookup Resolves the run recorder.
	 */
	public function __construct(
		private readonly ExportServiceLookup $lookup,
	) {
	}//end __construct()

	/**
	 * This log for one caller.
	 *
	 * @param string $actor The caller's user id, or empty.
	 *
	 * @return self A copy that records runs under this actor.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forActor(string $actor): self {
		$copy        = clone $this;
		$copy->actor = $actor;
		return $copy;
	}//end forActor()

	/**
	 * Records the export run; a failure is logged, the export was served regardless.
	 *
	 * @param ObjectExport $export What was exported.
	 * @param ServedExport $served The format and rows served.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function record(ObjectExport $export, ServedExport $served): void {
		try {
			$this->runRecorder()?->record(
				origin: new ExportRunOrigin(source: 'api', actor: $this->actor, profile: 'ad-hoc'),
				content: self::runContent(export: $export, served: $served),
				file: new ExportRunFile(downloadCount: 1),
				retentionSeconds: null
			);
		} catch (Throwable $e) {
			$this->lookup->logger->warning(
				message: '[ObjectExportController] Could not record the export run; the export itself was served',
				context: ['error' => $e->getMessage()]
			);
		}//end try
	}//end record()

	/**
	 * The run recorder, or null when the container gives something else.
	 *
	 * @return ExportRunRecorder|null The recorder.
	 */
	private function runRecorder(): ?ExportRunRecorder {
		$runs = $this->lookup->container->get(ExportRunRecorder::class);
		if ($runs instanceof ExportRunRecorder) {
			return $runs;
		}

		return null;
	}//end runRecorder()

	/**
	 * What the run holds: format, rows and the register and schema names.
	 *
	 * @param ObjectExport $export What was exported.
	 * @param ServedExport $served The format and rows served.
	 *
	 * @return ExportRunContent The content.
	 */
	private static function runContent(ObjectExport $export, ServedExport $served): ExportRunContent {
		return new ExportRunContent(
			format: $served->format,
			rowCount: $served->rowCount,
			registerName: (string)($export->register->getSlug() ?? $export->register->getId()),
			schemaName: (string)($export->schema->getSlug() ?? $export->schema->getId())
		);
	}//end runContent()
}//end class
