<?php

/**
 * OpenRegister PermissionsAuditMatrixDownload
 *
 * Streams the authorisation matrix export with its provenance and audit row.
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
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixExport;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixProvenance;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixRequest;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubject;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementModeInterface;
use OCA\OpenRegister\Service\Rbac\PermissionReportScopeInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * GET /api/permissions/matrix after the admin check: the format and level
 * checked, the export built over every register and schema, its audit row
 * written, and the export streamed with its hash in the headers.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionsAuditMatrixDownload {

	/**
	 * The format sent when none is asked for.
	 *
	 * @var string
	 */
	public const DEFAULT_FORMAT = PermissionMatrixExport::FORMAT_CSV;

	/**
	 * The level reported when none is asked for.
	 *
	 * @var string
	 */
	public const DEFAULT_LEVEL = PermissionMatrixSubject::TYPE_GROUP;

	/**
	 * Constructor.
	 *
	 * @param PermissionsAuditMatrix|null    $matrix      The matrix export's services, or null where a test built the controller without them.
	 * @param PermissionReportScopeInterface $scope       Resolves the registers and schemas.
	 * @param DenyEnforcementModeInterface   $enforcement The deny staging switch.
	 */
	public function __construct(
		private readonly ?PermissionsAuditMatrix $matrix,
		private readonly PermissionReportScopeInterface $scope,
		private readonly DenyEnforcementModeInterface $enforcement,
	) {
	}//end __construct()

	/**
	 * The streamed export, or 400 for an unknown format or level, or 503 without the export services.
	 *
	 * @param string $format `csv` or `json`.
	 * @param string $level  `group` or `user`.
	 *
	 * @return Response The streamed export, or a JSON refusal.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function respond(string $format, string $level): Response {
		if (in_array($format, [PermissionMatrixExport::FORMAT_CSV, PermissionMatrixExport::FORMAT_JSON], true) === false
			|| in_array($level, [PermissionMatrixSubject::TYPE_GROUP, PermissionMatrixSubject::TYPE_USER], true) === false
		) {
			return new JSONResponse(['error' => 'format must be csv or json, and level group or user'], 400);
		}

		if ($this->matrix === null) {
			return new JSONResponse(['error' => 'The matrix export is not available.'], 503);
		}

		$export = $this->matrix->exporter->export(
			request: new PermissionMatrixRequest(
				registers: $this->scope->registers(filter: null),
				schemas: $this->scope->schemas(filter: null),
				subjects: $this->matrix->subjects->of(level: $level),
				denyEnforcing: $this->enforcement->enforces()
			),
			provenance: $this->provenance(matrix: $this->matrix, level: $level)
		);
		$this->auditExport(matrix: $this->matrix, export: $export, format: $format);

		return new StreamedTextResponse(chunks: $export->chunks(format: $format), headers: $this->downloadHeaders(export: $export, format: $format));
	}//end respond()

	/**
	 * Who asked, when, on which instance, at which level and under which deny mode.
	 *
	 * @param PermissionsAuditMatrix $matrix The matrix export's services.
	 * @param string                 $level  `group` or `user`.
	 *
	 * @return PermissionMatrixProvenance The provenance.
	 */
	private function provenance(PermissionsAuditMatrix $matrix, string $level): PermissionMatrixProvenance {
		return new PermissionMatrixProvenance(
			generatedAt: $matrix->time->getDateTime()->format(DATE_ATOM),
			generatedBy: (string)$matrix->userSession->getUser()?->getUID(),
			instanceId: $matrix->config->getSystemValueString('instanceid', ''),
			level: $level,
			denyEnforcement: $this->enforcement->current()
		);
	}//end provenance()

	/**
	 * Write the administrative audit row naming the export's hash.
	 *
	 * @param PermissionsAuditMatrix $matrix The matrix export's services.
	 * @param PermissionMatrixExport $export The sealed export.
	 * @param string                 $format The format sent.
	 *
	 * @return void
	 */
	private function auditExport(PermissionsAuditMatrix $matrix, PermissionMatrixExport $export, string $format): void {
		$matrix->dispatcher->dispatchTyped(
			new CriticalActionPerformedEvent(
				'Authorisation matrix exported by "%s": level %s, format %s, %s rows, sha256 %s',
				[
					'user' => $export->provenance->generatedBy,
					'level' => $export->provenance->level,
					'format' => $format,
					'rows' => $export->rowCount(),
					'sha256' => $export->sha256(),
				]
			)
		);
	}//end auditExport()

	/**
	 * The content type and download name of an export, and its hash for a client that checks it.
	 *
	 * @param PermissionMatrixExport $export The sealed export.
	 * @param string                 $format The format sent.
	 *
	 * @return array<string, string> The headers.
	 */
	private function downloadHeaders(PermissionMatrixExport $export, string $format): array {
		$type = 'text/csv; charset=utf-8';
		if ($format === PermissionMatrixExport::FORMAT_JSON) {
			$type = 'application/json; charset=utf-8';
		}

		$name = sprintf('permission-matrix-%s-%s.%s', $export->provenance->level, substr($export->sha256(), 0, 12), $format);

		return [
			'Content-Type' => $type,
			'Content-Disposition' => 'attachment; filename="'.$name.'"',
			'X-Matrix-Sha256' => $export->sha256(),
			'X-Matrix-Rows' => (string)$export->rowCount(),
		];
	}//end downloadHeaders()
}//end class
