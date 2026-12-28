<?php

/**
 * OpenRegister RecordPdfController
 *
 * Exports one record as a PDF.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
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

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\RecordPdfDownload;
use OCA\OpenRegister\Controller\Support\RecordPdfFailures;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Export\ExportGateInterface;
use OCA\OpenRegister\Service\ExportService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GET /api/objects/{register}/{schema}/{id}/pdf: the record's readable fields as a PDF.
 *
 * In order: a signed-in user (401); the register and the schema within it
 * (404); the export right on the schema, the same verb a list export needs
 * (its refusal); the record, read with the user's rights (404); then the PDF,
 * which leaves out every field the user may not read.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
class RecordPdfController extends Controller {

	/**
	 * What the export audit trail calls this export.
	 *
	 * @var string
	 */
	public const PROFILE = 'record-pdf';

	/**
	 * Reads the record and renders the PDF download.
	 *
	 * @var RecordPdfDownload
	 */
	private readonly RecordPdfDownload $download;

	/**
	 * Maps a failed export to its refusal.
	 *
	 * @var RecordPdfFailures
	 */
	private readonly RecordPdfFailures $failures;

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request        The request.
	 * @param IUserSession              $userSession    The signed-in user.
	 * @param ObjectOperationsInterface $objectService  Reads the record with the user's rights.
	 * @param ExportService             $exportService  Renders the PDF.
	 * @param ExportGateInterface       $exportGate     Checks the export right.
	 * @param LoggerInterface           $logger         Logs a failed export.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectOperationsInterface $objectService,
		ExportService $exportService,
		private readonly ExportGateInterface $exportGate,
		LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->failures = new RecordPdfFailures(logger: $logger);
		$this->download = new RecordPdfDownload(objectService: $objectService, exportService: $exportService);
	}//end __construct()

	/**
	 * The record as a PDF download.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The record's id.
	 *
	 * @return Response The PDF, or a refusal.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(string $register, string $schema, string $id): Response {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->failures->unauthenticated();
		}

		try {
			$pair = $this->resolvePair(register: $register, schema: $schema);
			return $this->exportTarget(target: self::withUser(pair: $pair, user: $user), id: $id);
		} catch (Throwable $e) {
			return $this->failures->responseFor(error: $e);
		}
	}//end show()

	/**
	 * The register and schema with the signed-in user added, or null when the pair is missing.
	 *
	 * @param array{register: mixed, schema: mixed}|null $pair The register and schema.
	 * @param IUser                                      $user The signed-in user.
	 *
	 * @return array{register: mixed, schema: mixed, user: IUser}|null The target, or null.
	 */
	private static function withUser(?array $pair, IUser $user): ?array {
		if ($pair === null) {
			return null;
		}

		return $pair + ['user' => $user];
	}//end withUser()

	/**
	 * The 404 or export refusal for the target, else its PDF download.
	 *
	 * @param array{register: mixed, schema: mixed, user: IUser}|null $target The register, schema and user, or null when not found.
	 * @param string                                                        $id     The record's id.
	 *
	 * @return Response The PDF, or a refusal.
	 */
	private function exportTarget(?array $target, string $id): Response {
		$refusal = $this->exportRefusal(pair: $target);
		if ($refusal !== null || $target === null) {
			return $refusal ?? $this->failures->notFound();
		}

		return ($this->download->forTarget(target: $target, id: $id) ?? $this->failures->notFound());
	}//end exportTarget()

	/**
	 * The register and the schema within it, or null when either is missing.
	 *
	 * The schema is resolved inside the register, never instance-wide: the
	 * same register-scoped resolution the list export uses.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 *
	 * @return array{register: mixed, schema: mixed}|null The pair, or null.
	 */
	private function resolvePair(string $register, string $schema): ?array {
		$this->objectService->setRegister(register: $register);
		$this->objectService->setSchema(schema: $schema);
		$pair = [
			'register' => $this->objectService->getCurrentRegisterEntity(),
			'schema'   => $this->objectService->getCurrentSchemaEntity(),
		];
		if ($pair['register'] === null || $pair['schema'] === null) {
			return null;
		}

		return $pair;
	}//end resolvePair()

	/**
	 * The 404 for a missing pair, else the export gate's refusal, else null.
	 *
	 * @param array<string, mixed>|null $pair The register and schema (and user).
	 *
	 * @return Response|null The refusal, or null when the export may go ahead.
	 */
	private function exportRefusal(?array $pair): ?Response {
		if ($pair === null) {
			return $this->failures->notFound();
		}

		return $this->exportGate->refusalFor(schema: $pair['schema'], profile: self::PROFILE, registerId: $pair['register']->getId());
	}//end exportRefusal()
}//end class
