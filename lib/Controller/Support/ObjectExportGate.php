<?php

/**
 * The checks before an export reads a row: the schema's purpose, and the export verb.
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
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Service\Export\ExportRightServiceInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Refuses an export the purpose or the export right does not allow.
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */
final class ObjectExportGate {

	/**
	 * Constructor.
	 *
	 * @param ExportServiceLookup     $lookup Resolves the purpose check and the right service.
	 * @param ObjectExportBookkeeping $books  Puts a refusal on the audit trail.
	 */
	public function __construct(
		private readonly ExportServiceLookup $lookup,
		private readonly ObjectExportBookkeeping $books,
	) {
	}//end __construct()

	/**
	 * The refusal of an export whose schema asks for a purpose the request does not carry, or null.
	 *
	 * Without a guard in the container (an older one) the export reads as before.
	 *
	 * @param ObjectExport $export What is exported.
	 *
	 * @return JSONResponse|null The refusal, or null when the export may proceed.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function purposeRefusal(ObjectExport $export): ?JSONResponse {
		$container = $this->lookup->container;
		if ($container->has(ReadPurposeCheckInterface::class) === false) {
			return null;
		}

		try {
			$container->get(ReadPurposeCheckInterface::class)->enforce(register: $export->register, schema: $export->schema);
		} catch (ReadPurposeRefusalReaderInterface $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		}

		return null;
	}//end purposeRefusal()

	/**
	 * The refusal of an export the caller holds no export right for, or null.
	 *
	 * Hiding the menu item is not a control: this endpoint is what an integration
	 * calls, so this is where the right has to hold (design D-1). A right service
	 * that cannot be resolved refuses, it never lets the export run unchecked.
	 *
	 * @param ObjectExport $export What is exported.
	 *
	 * @return JSONResponse|null The refusal, or null when the export may proceed.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function rightRefusal(ObjectExport $export): ?JSONResponse {
		$rightService = $this->lookup->find(
			class: ExportRightServiceInterface::class,
			failure: '[ObjectExportController] Export right service unresolvable, refusing the export'
		);
		if ($rightService === null) {
			return self::rightServiceUnavailable();
		}

		// The rows are read as the caller with RBAC (ExportService), so a
		// row grant on read may export the rows it selects (REQ-EXP-003).
		$refusal = $rightService->refusalForFilteredList(schema: $export->schema);
		if ($refusal === null) {
			return null;
		}

		$this->books->refused(refusal: $refusal, table: new RegisterSchema(register: $export->register, schema: $export->schema));
		return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
	}//end rightRefusal()

	/**
	 * The 503 answer when the export right cannot be evaluated.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function rightServiceUnavailable(): JSONResponse {
		return new JSONResponse(
			data: [
				'error'   => 'EXPORT_REFUSED',
				'verb'    => ExportRightServiceInterface::ACTION,
				'rule'    => 'right-service-unavailable',
				'message' => 'The export right cannot be evaluated right now, so nothing was exported.',
			],
			statusCode: 503
		);
	}//end rightServiceUnavailable()
}//end class
