<?php

/**
 * Serves one resolved object export: the purpose and right checks, then the public or the signed-in path.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The export flow behind `GET /api/objects/{register}/{schema}/export`.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ObjectExportDesk {

	/**
	 * The purpose and right checks.
	 *
	 * @var ObjectExportGate
	 */
	private ObjectExportGate $gate;

	/**
	 * The public principal's path.
	 *
	 * @var PublicObjectExport
	 */
	private PublicObjectExport $public;

	/**
	 * The signed-in formats.
	 *
	 * @var ObjectExportFormats
	 */
	private ObjectExportFormats $formats;

	/**
	 * Constructor.
	 *
	 * @param ExportServiceLookup     $lookup   Resolves the right service, the recorders and the public export.
	 * @param ObjectExporterInterface $exporter Writes the rows in each format.
	 */
	public function __construct(ExportServiceLookup $lookup, ObjectExporterInterface $exporter) {
		$books         = new ObjectExportBookkeeping(lookup: $lookup);
		$this->gate    = new ObjectExportGate(lookup: $lookup, books: $books);
		$this->public  = new PublicObjectExport(lookup: $lookup);
		$this->formats = new ObjectExportFormats(exporter: $exporter, books: $books);
	}//end __construct()

	/**
	 * The export of what the object service resolved, for this call.
	 *
	 * @param ObjectOperationsInterface $objectService The object service, register and schema set.
	 * @param ExportCall                $call          The caller, filters and format.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or the refusal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function serve(ObjectOperationsInterface $objectService, ExportCall $call): DataDownloadResponse|JSONResponse {
		$export = $call->resolve(objectService: $objectService);
		if ($export === null) {
			// Unreachable in practice: setRegister()/setSchema() either resolve or throw.
			// Refusing rather than re-resolving keeps the register a boundary.
			return new JSONResponse(data: ['error' => 'Register or schema not found'], statusCode: 404);
		}

		// DOELBINDING, before any row is read (#3976).
		$refusal = $this->gate->purposeRefusal(export: $export);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->forCaller(export: $export, call: $call);
	}//end serve()

	/**
	 * The public path without a session, else the right check and the signed-in formats.
	 *
	 * @param ObjectExport $export What to export.
	 * @param ExportCall   $call   The caller and format.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or the refusal.
	 */
	private function forCaller(ObjectExport $export, ExportCall $call): DataDownloadResponse|JSONResponse {
		if ($call->isPublic() === true) {
			return $this->public->export(export: $export, call: $call);
		}

		return ($this->gate->rightRefusal(export: $export) ?? $this->formats->forCaller(call: $call)->write(export: $export, call: $call));
	}//end forCaller()
}//end class
