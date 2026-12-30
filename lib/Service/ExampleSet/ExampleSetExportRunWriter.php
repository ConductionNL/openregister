<?php

/**
 * OpenRegister Example Set Export Run Writer
 *
 * Records the export run an example set's export file stands for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-an-account-an-export-it-made
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapperInterface;
use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\Files\File;
use Psr\Container\ContainerInterface;

/**
 * Records and backdates the export run of an example set export.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-an-account-an-export-it-made
 */
class ExampleSetExportRunWriter {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the run recorder and mapper lazily.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Record the run for an export file and backdate it when the row says when it was produced.
	 *
	 * @param array<string, mixed> $data The row's data.
	 * @param File                 $file The export file.
	 *
	 * @return string The uuid of the run.
	 */
	public function record(array $data, File $file): string {
		$run = $this->backdate(run: $this->recordRun(data: $data, file: $file), data: $data);

		return (string) $run->getUuid();
	}//end record()

	/**
	 * Record the run that names the file.
	 *
	 * @param array<string, mixed> $data The filled fields.
	 * @param File                 $file The written file.
	 *
	 * @return ExportRun The recorded run.
	 */
	private function recordRun(array $data, File $file): ExportRun {
		return $this->container->get(ExportRunRecorder::class)->record(
			origin: new ExportRunOrigin(
				source: ExampleSetExportRuns::SOURCE,
				actor: (string) $data['user']
			),
			content: $this->runContent(data: $data),
			file: self::runFile(data: $data, file: $file)
		);
	}//end recordRun()
	/**
	 * What the run says the export holds.
	 *
	 * @param array<string, mixed> $data The filled fields.
	 *
	 * @return ExportRunContent The content.
	 */
	private function runContent(array $data): ExportRunContent {
		return new ExportRunContent(
			format: (string) ($data['format'] ?? pathinfo((string) $data['fileName'], PATHINFO_EXTENSION)),
			rowCount: (int) ($data['rowCount'] ?? 0),
			registerName: $this->text(value: ($data['registerName'] ?? null)),
			schemaName: $this->text(value: ($data['schemaName'] ?? null))
		);
	}//end runContent()
	/**
	 * The file the run names.
	 *
	 * @param array<string, mixed> $data The filled fields.
	 * @param File                 $file The written file.
	 *
	 * @return ExportRunFile The run's file.
	 */
	private static function runFile(array $data, File $file): ExportRunFile {
		return new ExportRunFile(
			filename: (string) $data['fileName'],
			fileId: (int) $file->getId(),
			filePath: (string) $file->getPath(),
			downloadCount: (int) ($data['downloadCount'] ?? 0)
		);
	}//end runFile()
	/**
	 * Date the run to its declared moment, when one is given.
	 *
	 * @param ExportRun            $run  The recorded run.
	 * @param array<string, mixed> $data The filled fields.
	 *
	 * @return ExportRun The run, updated when it was backdated.
	 */
	private function backdate(ExportRun $run, array $data): ExportRun {
		$producedAt = ExampleSetDateValue::moment(value: ($data['producedAt'] ?? null));
		if ($producedAt === null) {
			return $run;
		}

		// The run reads as made then, and lives its usual time from that moment.
		$run->setProducedAt($producedAt);
		$run->setCreated($producedAt);
		$keep = (int) ($run->getRetentionSeconds() ?? ExportRunRecorder::DEFAULT_RETENTION_SECONDS);
		$run->setExpiresAt((clone $producedAt)->modify('+'.$keep.' seconds'));

		return $this->container->get(ExportRunMapperInterface::class)->update($run);
	}//end backdate()
	/**
	 * A text, or null for none.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string|null
	 */
	private function text(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end text()
}//end class
