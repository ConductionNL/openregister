<?php

/**
 * Class ExportRunsController
 *
 * The exports area: which copies of the register have left the building, who
 * made them, how many rows they carried, when their file stops existing and
 * how often the register served it.
 *
 * Scoped in the body to the caller's own runs. An administrator sees every
 * run, which is the whole point of the area: "who holds an export of this
 * register" is a question an administrator is asked rather than one they
 * choose to ask.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ExportRunFilters;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Service\Export\ExportRunViewer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Lists the produced exports.
 */
class ExportRunsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string            $appName      The app name.
	 * @param IRequest          $request      The request.
	 * @param ExportRunRecorder $runs         The export runs.
	 * @param IUserSession      $userSession  Resolves the caller.
	 * @param ExportRightService $rights      Decides whether the caller sees every run.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ExportRunRecorder $runs,
		private readonly IUserSession $userSession,
		private readonly ExportRightService $rights,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * GET /api/exports - the runs this caller made.
	 *
	 * Filters on register, schema, profile, source, status and actor, and on
	 * the period `from` / `until` (ISO 8601, inclusive) over when the export
	 * was produced. An unknown filter key is dropped rather than widening the
	 * result; a date that does not parse is refused with 400, because
	 * dropping it would widen the result too. Whether the caller sees every
	 * run or only their own is answered by ExportRightService.
	 *
	 * @return JSONResponse The runs, or 401 when anonymous.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded in-body: the listing is scoped to the SESSION's user, and takes no
	 *     actor from the request that could name somebody else's runs.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$filters = (new ExportRunFilters(request: $this->request))->requested();
		$refusal = (new ExportRunFilters(request: $this->request))->periodRefusal(filters: $filters);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->runPage(user: $user, filters: $filters);
	}//end index()

	/**
	 * List one page of the export runs the caller may see.
	 *
	 * @param IUser                 $user    The caller
	 * @param array<string, string> $filters The requested filters, period bounds already checked
	 *
	 * @return JSONResponse The runs, with the requested page and filters echoed
	 */
	private function runPage(IUser $user, array $filters): JSONResponse {
		$limit = (int)($this->request->getParam(key: 'limit') ?? 50);
		$offset = (int)($this->request->getParam(key: 'offset') ?? 0);

		$results = $this->runs->listVisible(
			viewer: $this->viewerOf(user: $user),
			query: new ListQuery(
				limit: max(1, min($limit, 200)),
				offset: max(0, $offset),
				filters: array_merge($filters, (new ExportRunFilters(request: $this->request))->period(filters: $filters))
			)
		);

		return $this->pageResponse(results: $results, filters: $filters);
	}//end runPage()

	/**
	 * The caller as a viewer of export runs.
	 *
	 * @param IUser $user The caller
	 *
	 * @return ExportRunViewer The viewer, with whether they see every run
	 */
	private function viewerOf(IUser $user): ExportRunViewer {
		return new ExportRunViewer(
			actor: $user->getUID(),
			seesEveryRun: $this->rights->seesEveryExportRun(userId: $user->getUID())
		);
	}//end viewerOf()

	/**
	 * The listing answer: the runs, the requested page and the filters as given.
	 *
	 * @param array<int, mixed>     $results The runs
	 * @param array<string, string> $filters The requested filters
	 *
	 * @return JSONResponse The answer
	 */
	private function pageResponse(array $results, array $filters): JSONResponse {
		return new JSONResponse(
			data: [
				'results' => $results,
				'limit' => (int)($this->request->getParam(key: 'limit') ?? 50),
				'offset' => (int)($this->request->getParam(key: 'offset') ?? 0),
				'filters' => $filters,
			]
		);
	}//end pageResponse()

	/**
	 * GET /api/exports/{uuid}/download - hand the run's file back, and count it.
	 *
	 * The maker of the run gets it, and so does a caller ExportRightService
	 * lets see every run; anybody else gets 404, as for a uuid nobody has. An
	 * expired run answers 410: the record stays, the file does not. Each
	 * served download counts once on the run, never on the file, because a
	 * file copied inside Files is no longer what the register handed out.
	 *
	 * @param string $uuid The run.
	 *
	 * @return Response The file, or a JSON error.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded in-body: ExportRunRecorder::openForDownload() serves only the
	 *     run's maker or a caller who sees every run, and answers 404 to anybody else.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-downloads-are-counted-on-the-run
	 */
	public function download(string $uuid): Response {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$found = $this->runForDownload(uuid: $uuid, user: $user);
		if ($found['status'] !== Http::STATUS_OK || isset($found['file']) === false) {
			return new JSONResponse(data: ['error' => ($found['error'] ?? 'No export with this id.')], statusCode: $found['status']);
		}

		return $this->streamed(uuid: $uuid, file: $found['file']);
	}//end download()

	/**
	 * The export run with this uuid when the caller may download it: their own, or any run for one who sees every run.
	 *
	 * @param string $uuid The run uuid.
	 * @param IUser  $user The signed-in caller.
	 *
	 * @return array{status: int, error?: string, run?: \OCA\OpenRegister\Db\ExportRun, file?: \OCP\Files\File} 200 with the run and its file, or the refusal.
	 */
	private function runForDownload(string $uuid, IUser $user): array {
		return $this->runs->openForDownload(
			uuid: $uuid,
			callerUid: $user->getUID(),
			seesEveryRun: $this->rights->seesEveryExportRun(userId: $user->getUID())
		);
	}//end runForDownload()

	/**
	 * The run's file streamed as a download under its own name and mime type, counting the download; 410 when it cannot be opened.
	 *
	 * @param string           $uuid The run uuid.
	 * @param \OCP\Files\File $file The export file.
	 *
	 * @return Response
	 */
	private function streamed(string $uuid, $file): Response {
		$handle = $file->fopen('r');
		if (is_resource($handle) === false) {
			return new JSONResponse(data: ['error' => 'The file of this export could not be opened.'], statusCode: Http::STATUS_GONE);
		}

		$this->runs->countDownload(uuid: $uuid);

		$response = new StreamResponse($handle);
		$response->addHeader('Content-Type', (string)$file->getMimetype());
		$response->addHeader('Content-Disposition', 'attachment; filename="'.rawurlencode((string)$file->getName()).'"');

		return $response;
	}//end streamed()
}//end class
