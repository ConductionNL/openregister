<?php

/**
 * OpenRegister RecordPdfDownload
 *
 * Reads one record with the user's rights and renders it as a PDF download.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExportService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;

/**
 * The record, read with the user's rights, as a PDF download; 404 when it is not found.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfDownload {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Reads the record with the user's rights.
	 * @param ExportService             $exportService Renders the PDF.
	 * @param RecordPdfFailures         $failures      Answers the 404.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly ExportService $exportService,
		private readonly RecordPdfFailures $failures,
	) {
	}//end __construct()

	/**
	 * The record as a PDF download, or a 404 when it is not found.
	 *
	 * @param array<string, mixed> $target The register, schema and user (keys register, schema, user).
	 * @param string               $id     The record's id.
	 *
	 * @return Response The PDF, or a 404.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function forTarget(array $target, string $id): Response {
		$object = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: $target['register']->getId(), schema: $target['schema']->getId())
		);
		if ($object === null) {
			return $this->failures->notFound();
		}

		$pdf = $this->exportService->recordToPdf(object: $object, schema: $target['schema'], currentUser: $target['user']);
		return new DataDownloadResponse($pdf, self::filename(name: $object->getName(), id: $id), 'application/pdf');
	}//end forTarget()

	/**
	 * The download's file name: the record's name, else its id, as safe characters.
	 *
	 * @param string|null $name The record's name.
	 * @param string      $id   The record's id.
	 *
	 * @return string The file name, ending in .pdf.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	private static function filename(?string $name, string $id): string {
		$base = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($name ?? '')), '-.');
		if ($base === '') {
			$base = (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $id);
		}

		return substr($base, 0, 120) . '.pdf';
	}//end filename()
}//end class
