<?php

/**
 * OpenRegister Import Preview Controller
 *
 * The HTTP surface of a previewed import: the policy catalogue, taking a
 * preview, reading its counts and its per-row decisions, and committing it.
 *
 * Every route is owner-scoped, and a preview of an import into a register the
 * caller may not manage is refused before the file is read. Creating a
 * preview writes nothing to the register: the only thing it writes is the
 * record of what it would do.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ImportPreviewControllerServices;
use OCA\OpenRegister\Controller\Support\ImportRegisterManageCheck;
use OCA\OpenRegister\Controller\Support\ImportPreviewDomain;
use OCA\OpenRegister\Controller\Support\ImportPreviewRuns;
use OCA\OpenRegister\Controller\Support\WholeBaseImportRequests;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Import\ConflictPolicyNames;
use OCA\OpenRegister\Service\Import\ImportFailedRowsCsv;
use OCA\OpenRegister\Service\Import\ImportPreviewRefusedException;
use OCA\OpenRegister\Service\Import\SourceRowReaderInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ImportPreviewController.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A REST surface over the
 * preview record, its rows, the policy catalogue and the lifecycle service.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Six endpoints over one
 * resource. Splitting them across controllers to move the number under the
 * threshold would put the same ownership check in two places, which is the
 * failure the threshold exists to prevent.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Constructor injection of
 * the six collaborators those six endpoints need.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
class ImportPreviewController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * The largest page of rows one request returns.
	 *
	 * @var int
	 */
	private const MAX_PAGE = 500;

	/**
	 * The import services: the preview service, the row reader and the whole-base import parts,
	 * each base part null where a test built the controller without it.
	 *
	 * @var ImportPreviewDomain
	 */
	private readonly ImportPreviewDomain $domain;

	/**
	 * The whole-base import requests: propose, confirm and roll back.
	 *
	 * @var WholeBaseImportRequests
	 */
	private readonly WholeBaseImportRequests $wholeBase;

	/**
	 * Builds or commits a preview on the request, or queues it for the background runner.
	 *
	 * @var ImportPreviewRuns
	 */
	private readonly ImportPreviewRuns $runs;

	/**
	 * Preview persistence.
	 *
	 * @var ImportPreviewMapperInterface
	 */
	private readonly ImportPreviewMapperInterface $previewMapper;

	/**
	 * Per-row decision persistence.
	 *
	 * @var ImportPreviewRowMapperInterface
	 */
	private readonly ImportPreviewRowMapperInterface $rowMapper;

	/**
	 * Resolves the register a preview names and whether the caller may manage it.
	 *
	 * @var ImportRegisterManageCheck
	 */
	private readonly ImportRegisterManageCheck $manageCheck;

	/**
	 * Current-user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The answer to a failed-rows export of a run whose row detail was pruned.
	 *
	 * @var array{error: string, pruned: bool}
	 */
	private const PRUNED_REFUSAL = [
		'error'  => 'The row detail of this import run was pruned by the retention pass',
		'pruned' => true,
	];

	/**
	 * The conflict policies this instance understands, as policies() lists them.
	 *
	 * @var list<array{id: string, label: string, description: string}>
	 */
	private const POLICY_CATALOGUE = [
		[
			'id'          => ConflictPolicyNames::CREATE_ONLY,
			'label'       => 'Create only',
			'description' => 'Every row creates. A row that matches an existing object is refused.',
		],
		[
			'id'          => ConflictPolicyNames::UPDATE_ONLY,
			'label'       => 'Update only',
			'description' => 'Only matched rows are written. A row that matches nothing is skipped.',
		],
		[
			'id'          => ConflictPolicyNames::UPSERT,
			'label'       => 'Upsert',
			'description' => 'A matched row updates, an unmatched row creates.',
		],
		[
			'id'          => ConflictPolicyNames::REFUSE_ON_CONFLICT,
			'label'       => 'Refuse on conflict',
			'description' => 'A matched row is refused. Unmatched rows create.',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param ImportPreviewControllerServices $services The import preview controller services.
	 */
	public function __construct(
		IRequest $request,
		ImportPreviewControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->previewMapper  = $services->mappers->previewMapper;
		$this->rowMapper      = $services->mappers->rowMapper;
		$this->manageCheck    = new ImportRegisterManageCheck(mappers: $services->mappers, platform: $services->platform);
		$this->userSession    = $services->platform->userSession;
		$this->groupManager   = $services->platform->groupManager;
		$this->logger         = $services->logger;
		$this->domain         = $services->domain;
		$this->runs           = new ImportPreviewRuns(
			request: $request,
			domain: $services->domain,
			previewMapper: $services->mappers->previewMapper,
			jobList: $services->platform->jobList,
			userSession: $services->platform->userSession
		);
		$this->wholeBase      = new WholeBaseImportRequests(
			request: $request,
			domain: $services->domain,
			groupManager: $services->platform->groupManager,
			userSession: $services->platform->userSession
		);
	}//end __construct()

	/**
	 * The conflict policies this instance understands.
	 *
	 * @return JSONResponse The catalogue.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function policies(): JSONResponse {
		if ($this->currentUid() === null) {
			return $this->authRequired();
		}

		return new JSONResponse(
			data: [
				'results' => self::POLICY_CATALOGUE,
				'default' => ConflictPolicyNames::DEFAULT_POLICY,
				'formats' => SourceRowReaderInterface::FORMATS,
			]
		);
	}//end policies()

	/**
	 * The caller's own previews, newest first.
	 *
	 * @return JSONResponse The previews.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		$uid = $this->currentUid();

		if ($uid === null) {
			return $this->authRequired();
		}

		$state = $this->optionalParam(name: 'state');
		$limit = min((int)$this->request->getParam('limit', 50), self::MAX_PAGE);
		$offset = (int)$this->request->getParam('offset', 0);

		$previews = $this->previewMapper->findByActor(
			createdBy: $uid,
			query: new ListQuery(limit: $limit, offset: $offset, filters: ['state' => $state])
		);

		return new JSONResponse(data: ['results' => $previews]);
	}//end index()

	/**
	 * Take a preview of an import. Writes nothing to the register.
	 *
	 * @return JSONResponse The preview, with its counts.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$uid = $this->currentUid();

		if ($uid === null) {
			return $this->authRequired();
		}

		$uploadedFile = $this->request->getUploadedFile('file');

		if ($uploadedFile === null) {
			return new JSONResponse(data: ['error' => 'No file uploaded'], statusCode: 400);
		}

		$params = $this->previewInputs(uploadedFile: $uploadedFile);
		if ($params instanceof JSONResponse) {
			return $params;
		}

		return $this->runPreview(params: $params);
	}//end create()

	/**
	 * The preview parameters of a create request, once its register and retried run are accepted.
	 *
	 * @param array<string, mixed> $uploadedFile The uploaded `file`.
	 *
	 * @return array<string, mixed>|JSONResponse The preview parameters, or the refusal.
	 */
	private function previewInputs(array $uploadedFile): array|JSONResponse {
		$register = $this->manageableRegister();
		if ($register instanceof JSONResponse) {
			return $register;
		}

		$causeRun = $this->retriedRun();
		if ($causeRun instanceof JSONResponse) {
			return $causeRun;
		}

		$params = $this->previewParams(register: $register, uploadedFile: $uploadedFile);

		return ($params + self::causeRunParam(causeRun: $causeRun));
	}//end previewInputs()

	/**
	 * The preview parameters of a create request.
	 *
	 * @param Register             $register     The register the import writes into.
	 * @param array<string, mixed> $uploadedFile The uploaded `file`.
	 *
	 * @return array<string, mixed> The preview parameters.
	 */
	private function previewParams(Register $register, array $uploadedFile): array {
		return [
			'register' => $register,
			'schema' => $this->request->getParam('schema'),
			'filePath' => ($uploadedFile['tmp_name'] ?? ''),
			'sourceName' => ($uploadedFile['name'] ?? ''),
			'format' => $this->request->getParam('format'),
			'policy' => $this->request->getParam('policy'),
			'matchKey' => $this->request->getParam('matchKey'),
			'packSlug' => $this->request->getParam('mapping'),
		];
	}//end previewParams()

	/**
	 * The register named in the request, when the caller may manage it.
	 *
	 * @return Register|JSONResponse The register, or 404 / 403.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	private function manageableRegister(): Register|JSONResponse {
		$registerParam = $this->request->getParam('register');
		$register      = $this->manageCheck->register(value: $registerParam);
		if ($register === null) {
			return self::refusal(error: 'Register "'.(string)$registerParam.'" was not found', status: 404);
		}

		if ($this->manageCheck->mayManage(register: $register) === false) {
			return self::refusal(error: 'User does not have permission to manage this register', status: 403);
		}

		return $register;
	}//end manageableRegister()

	/**
	 * The preview parameter naming the run this one retries, when there is one.
	 *
	 * @param string|null $causeRun The run retried, or null.
	 *
	 * @return array<string, string> `causeRun` => the run, or nothing.
	 */
	private static function causeRunParam(?string $causeRun): array {
		if ($causeRun === null) {
			return [];
		}

		return ['causeRun' => $causeRun];
	}//end causeRunParam()

	/**
	 * Read a whole base export and propose the register it becomes. Writes nothing (REQ-IPC-006).
	 *
	 * The answer is the plan a person confirms: the proposed register,
	 * schemas and relations, the per-row outcomes of links to rows outside the
	 * export, each table's row count and the order the tables load in.
	 * Confirming it creates a register, which only an administrator may do, so
	 * only an administrator may ask for the proposal.
	 *
	 * @return JSONResponse 200 with the plan, or 400 / 401 / 403 / 500.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	#[NoAdminRequired]
	public function proposeBase(): JSONResponse {
		return $this->wholeBase->propose();
	}//end proposeBase()

	/**
	 * Import a whole base as confirmed: its register, its schemas, then one
	 * preview and commit per table in dependency order (REQ-IPC-006).
	 *
	 * The request carries the export again (`file`, `format`), the policy,
	 * and the administrator's changes to the proposal as JSON in `proposal`
	 * (`register` {title, slug} and `schemas` {table: {title, slug}}), and
	 * `trial` to import only the first 100 rows of each table. The
	 * import runs as a bulk job; its progress and per-table outcome are read
	 * at `/api/bulk-jobs/{id}`.
	 *
	 * @return JSONResponse 202 with the job, or 400 / 401 / 403 / 503.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	#[NoAdminRequired]
	public function confirmBase(): JSONResponse {
		return $this->wholeBase->confirm();
	}//end confirmBase()

	/**
	 * Roll a completed whole-base import back within seven days: the objects it
	 * created are deleted; updated objects, the register and its types stay (REQ-WBB-001).
	 *
	 * @param int $id The bulk job of the import.
	 *
	 * @return JSONResponse 200 with the job and `report.rolledBack`, or 400 / 401 / 403 / 503.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	#[NoAdminRequired]
	public function rollbackBase(int $id): JSONResponse {
		return $this->wholeBase->rollback(id: $id);
	}//end rollbackBase()

	/**
	 * The uuid of the run a retry names through `retryOf`, which the caller must be able to read.
	 *
	 * A retry is a new run naming the original as its cause (D-6). The cause
	 * is never taken from the request as a uuid: the request names a run by
	 * id, and only a run the caller may read is accepted.
	 *
	 * @return string|null|JSONResponse The original's uuid, null for a first load, or the refusal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-failed-rows-of-an-import-are-exportable-and-retryable-req-rcn-006
	 */
	private function retriedRun(): string|null|JSONResponse {
		$retryOf = $this->request->getParam('retryOf');
		if ($retryOf === null || $retryOf === '') {
			return null;
		}

		if (is_numeric($retryOf) === false) {
			return new JSONResponse(data: ['error' => 'retryOf names an import run by its id'], statusCode: 400);
		}

		$original = $this->ownedPreview(id: (int)$retryOf);
		if ($original instanceof JSONResponse) {
			return $original;
		}

		return $original->getUuid();
	}//end retriedRun()

	/**
	 * Build the preview now, or stage it and queue it when the request asks for async.
	 *
	 * @param array<string, mixed> $params The preview parameters.
	 *
	 * @return JSONResponse 201 with the preview, 202 for a queued one, or 400, a typed status, or a generic 500.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function runPreview(array $params): JSONResponse {
		$async = filter_var($this->request->getParam('async', false), FILTER_VALIDATE_BOOLEAN);

		try {
			if ($async === false) {
				$preview = $this->domain->service->preview(params: $params, currentUser: $this->userSession->getUser());

				return new JSONResponse(data: $preview->jsonSerialize(), statusCode: 201);
			}

			return $this->runs->enqueuePreview(params: $params);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 400);
		} catch (Throwable $exception) {
			return $this->handleApiException(e: $exception, context: 'Failed to build an import preview');
		}//end try
	}//end runPreview()

	/**
	 * One preview, with its state and its counts.
	 *
	 * @param int $id The preview id.
	 *
	 * @return JSONResponse The preview.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id): JSONResponse {
		$preview = $this->ownedPreview(id: $id);

		if ($preview instanceof JSONResponse) {
			return $preview;
		}

		return new JSONResponse(data: $preview->jsonSerialize());
	}//end show()

	/**
	 * One page of a preview's per-row decisions.
	 *
	 * @param int $id The preview id.
	 *
	 * @return JSONResponse The rows.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function rows(int $id): JSONResponse {
		$preview = $this->ownedPreview(id: $id);

		if ($preview instanceof JSONResponse) {
			return $preview;
		}

		return new JSONResponse(
			data: [
				'results' => $this->rowsPage(preview: $preview),
				'total' => $preview->getTotal(),
				'pruned' => $preview->getRowsPrunedAt() !== null,
			]
		);
	}//end rows()

	/**
	 * The page of a preview's rows the request asks for, filtered on `decision`.
	 *
	 * @param ImportPreview $preview The caller's own preview.
	 *
	 * @return array<mixed> The rows.
	 */
	private function rowsPage(ImportPreview $preview): array {
		$decision = $this->optionalParam(name: 'decision');
		$limit    = min((int)$this->request->getParam('limit', 100), self::MAX_PAGE);
		$offset   = (int)$this->request->getParam('offset', 0);

		return $this->rowMapper->findByPreview(
			previewId: (int)$preview->getId(),
			query: new ListQuery(limit: $limit, offset: $offset, filters: ['decision' => $decision])
		);
	}//end rowsPage()

	/**
	 * The failed rows of a run as CSV, in the shape they were submitted.
	 *
	 * Skipped, refused and failed rows, so they can be corrected and loaded
	 * again as a retry. A run whose row detail was pruned answers 410 and says
	 * so, rather than an empty file that reads as a run with no failures.
	 *
	 * @param int $id The run id.
	 *
	 * @return DataDownloadResponse|JSONResponse The CSV, or the refusal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-failed-rows-of-an-import-are-exportable-and-retryable-req-rcn-006
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function failed(int $id): DataDownloadResponse|JSONResponse {
		$preview = $this->ownedPreview(id: $id);

		if ($preview instanceof JSONResponse) {
			return $preview;
		}

		if ($preview->getRowsPrunedAt() !== null) {
			return new JSONResponse(data: self::PRUNED_REFUSAL, statusCode: 410);
		}

		return new DataDownloadResponse(
			(new ImportFailedRowsCsv(rowMapper: $this->rowMapper))->render(run: $preview),
			'import-'.(string)$preview->getUuid().'-failed.csv',
			'text/csv'
		);
	}//end failed()

	/**
	 * Apply the decisions a preview made.
	 *
	 * @param int $id The preview id.
	 *
	 * @return JSONResponse The committed preview, or the refusal.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[NoAdminRequired]
	public function commit(int $id): JSONResponse {
		$preview = $this->ownedPreview(id: $id);

		if ($preview instanceof JSONResponse) {
			return $preview;
		}

		return $this->runCommit(preview: $preview, sourceHash: $this->runs->sourceHashFromRequest());
	}//end commit()

	/**
	 * Commit the preview now, or queue the commit when the request asks for async.
	 *
	 * @param ImportPreview $preview    The caller's own preview.
	 * @param string|null   $sourceHash The source file's hash, or null when none was sent.
	 *
	 * @return JSONResponse 200 with the committed preview, 202 for a queued commit, or 409 / 400, a typed status, or a generic 500.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function runCommit(ImportPreview $preview, string|null $sourceHash): JSONResponse {
		try {
			$async = filter_var($this->request->getParam('async', false), FILTER_VALIDATE_BOOLEAN);

			if ($async === true) {
				return $this->runs->queueCommit(preview: $preview, sourceHash: $sourceHash);
			}

			return $this->runs->commitNow(preview: $preview, sourceHash: $sourceHash);
		} catch (ImportPreviewRefusedException $exception) {
			return self::refusal(error: $exception->getMessage(), status: 409);
		} catch (InvalidArgumentException $exception) {
			return self::refusal(error: $exception->getMessage(), status: 400);
		} catch (Throwable $exception) {
			return $this->handleApiException(e: $exception, context: 'Failed to commit an import preview');
		}//end try
	}//end runCommit()

	/**
	 * A JSON error answer.
	 *
	 * @param string $error  The message.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function refusal(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end refusal()

	/**
	 * Load a preview the caller may read.
	 *
	 * @param int $id The preview id.
	 *
	 * @return ImportPreview|JSONResponse The preview, or the refusal.
	 */
	private function ownedPreview(int $id): ImportPreview|JSONResponse {
		$uid = $this->currentUid();

		if ($uid === null) {
			return $this->authRequired();
		}

		try {
			$preview = $this->previewMapper->find($id);
		} catch (DoesNotExistException $exception) {
			return new JSONResponse(data: ['error' => 'Import preview not found'], statusCode: 404);
		}

		if ($preview->getCreatedBy() !== $uid && $this->groupManager->isAdmin($uid) === false) {
			return new JSONResponse(data: ['error' => 'Import preview not found'], statusCode: 404);
		}

		return $preview;
	}//end ownedPreview()

	/**
	 * One request parameter, with an empty string read as absent.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The value, or null when the request omits it.
	 */
	private function optionalParam(string $name): ?string {
		$value = $this->request->getParam($name);

		if ($value === null || $value === '') {
			return null;
		}

		return (string)$value;
	}//end optionalParam()

	/**
	 * The current user's uid, or null when nobody is signed in.
	 *
	 * @return string|null The uid.
	 */
	private function currentUid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end currentUid()

	/**
	 * The refusal for an unauthenticated caller.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function authRequired(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
	}//end authRequired()
}//end class
