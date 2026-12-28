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

use OCA\OpenRegister\Controller\Support\RecordPdfRefusals;
use OCA\OpenRegister\Controller\Support\RecordPdfServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportGateInterface;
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
	 * The signed-in user.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Reads the record with the user's rights.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Renders the PDF.
	 *
	 * @var ExportService
	 */
	private readonly ExportService $exportService;

	/**
	 * Checks the export right.
	 *
	 * @var ExportGateInterface
	 */
	private readonly ExportGateInterface $exportGate;

	/**
	 * Logs a failed export.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request  The HTTP request.
	 * @param RecordPdfServices $services The controller's services.
	 */
	public function __construct(IRequest $request, RecordPdfServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->userSession   = $services->userSession;
		$this->objectService = $services->objectService;
		$this->exportService = $services->exportService;
		$this->exportGate    = $services->exportGate;
		$this->logger        = $services->logger;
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
			return $this->refusals()->notAuthenticated();
		}

		try {
			$pair = $this->resolvePair(register: $register, schema: $schema);
			return $this->exportTarget(target: self::withUser(pair: $pair, user: $user), id: $id);
		} catch (Throwable $e) {
			return $this->refusals()->forFailure(error: $e);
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
	 * The refusals and download of this export.
	 *
	 * @return RecordPdfRefusals The helper.
	 */
	private function refusals(): RecordPdfRefusals {
		return new RecordPdfRefusals(logger: $this->logger);
	}//end refusals()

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
			return $refusal ?? $this->refusals()->notFound();
		}

		return $this->pdfDownload(target: $target, id: $id);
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
			return $this->refusals()->notFound();
		}

		return $this->exportGate->refusalFor(schema: $pair['schema'], profile: self::PROFILE, registerId: $pair['register']->getId());
	}//end exportRefusal()

	/**
	 * The record, read with the user's rights, as a PDF download; 404 when it is not found.
	 *
	 * @param array{register: mixed, schema: mixed, user: IUser} $target The register, schema and user.
	 * @param string                                                   $id     The record's id.
	 *
	 * @return Response The PDF, or a 404.
	 *
	 * @throws Throwable When the record lookup fails; show() turns it into failureResponse().
	 */
	private function pdfDownload(array $target, string $id): Response {
		$object = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: $target['register']->getId(), schema: $target['schema']->getId())
		);
		if ($object === null) {
			return $this->refusals()->notFound();
		}

		$pdf = $this->exportService->recordToPdf(object: $object, schema: $target['schema'], currentUser: $target['user']);
		return $this->refusals()->download(pdf: $pdf, name: $object->getName(), id: $id);
	}//end pdfDownload()
}//end class
