<?php

/**
 * OpenRegister whole-base import requests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\BaseImportUpload;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * The requests that import a whole base: propose its register, queue the confirmed import and
 * roll a completed one back. Importing a whole base creates a register, which only an
 * administrator may do, so every answer here is refused for anyone else.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class WholeBaseImportRequests {
	/**
	 * The HTTP request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * The import services, each base part null where a test built them without it.
	 *
	 * @var ImportPreviewDomain
	 */
	private readonly ImportPreviewDomain $domain;

	/**
	 * Admin status.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The current-user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request      The HTTP request.
	 * @param ImportPreviewDomain $domain       The import services.
	 * @param IGroupManager       $groupManager Admin status.
	 * @param IUserSession        $userSession  The current-user session.
	 */
	public function __construct(IRequest $request, ImportPreviewDomain $domain, IGroupManager $groupManager, IUserSession $userSession) {
		$this->request      = $request;
		$this->domain       = $domain;
		$this->groupManager = $groupManager;
		$this->userSession  = $userSession;
	}//end __construct()

	/**
	 * Read a whole base export and propose the register it becomes. Writes nothing.
	 *
	 * @return JSONResponse 200 with the plan, or 400 / 401 / 403 / 500.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function propose(): JSONResponse {
		$refusal = $this->importRefusal(available: ($this->domain->basePlanner !== null));
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->withBaseSource(
				use: fn (string $path): JSONResponse => new JSONResponse(
					data: $this->domain->basePlanner->plan(format: (string)$this->request->getParam('format', 'baserow'), filePath: $path)
				)
			);
		} catch (Throwable $exception) {
			return self::refusal(error: 'The base could not be read', status: 500);
		}
	}//end propose()

	/**
	 * Queue the whole-base import as confirmed.
	 *
	 * @return JSONResponse 202 with the job, or 400 / 401 / 403 / 503.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function confirm(): JSONResponse {
		$refusal = $this->importRefusal(available: ($this->domain->baseRun !== null));
		if ($refusal !== null) {
			return $refusal;
		}

		$uid = (string)$this->currentUid();

		$overrides = $this->proposalOverrides();
		if ($overrides === null) {
			return new JSONResponse(data: ['error' => 'The proposal changes are not valid JSON'], statusCode: 400);
		}

		return $this->queue(uid: $uid, overrides: $overrides);
	}//end confirm()

	/**
	 * Roll a completed whole-base import back: the objects it created are deleted.
	 *
	 * @param int $id The bulk job of the import.
	 *
	 * @return JSONResponse 200 with the job and `report.rolledBack`, or 400 / 401 / 403 / 503.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function rollback(int $id): JSONResponse {
		$uid     = $this->currentUid();
		$refusal = $this->rollbackRefusal(uid: $uid);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse(data: $this->domain->baseRollback->rollBack(jobId: $id, uid: $uid));
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 400);
		}
	}//end rollback()

	/**
	 * Hand the base the request names to `$use`, answering 400 for a refused input, and remove a
	 * temporary copy afterwards.
	 *
	 * @param \Closure(string): JSONResponse $use What to do with the path of the base.
	 *
	 * @return JSONResponse What `$use` answered, or the refusal.
	 */
	private function withBaseSource(\Closure $use): JSONResponse {
		$source = null;
		try {
			$source = $this->baseSource();
			if ($source instanceof JSONResponse) {
				return $source;
			}

			return $use($source['path']);
		} catch (InvalidArgumentException $exception) {
			return self::refusal(error: $exception->getMessage(), status: 400);
		} finally {
			self::forget(source: $source);
		}
	}//end withBaseSource()

	/**
	 * Queue the confirmed whole-base import as a bulk job.
	 *
	 * @param string       $uid       The administrator importing.
	 * @param array<mixed> $overrides The administrator's changes to the proposal.
	 *
	 * @return JSONResponse 202 with the job, or 400 / 503.
	 */
	private function queue(string $uid, array $overrides): JSONResponse {
		return $this->withBaseSource(
			use: fn (string $path): JSONResponse => new JSONResponse(
				data: $this->domain->baseRun->queue(
					upload: new BaseImportUpload(uid: $uid, format: (string)$this->request->getParam('format', 'baserow'), filePath: $path),
					options: $this->options(overrides: $overrides)
				),
				statusCode: 202
			)
		);
	}//end queue()

	/**
	 * The options of a confirmed whole-base import.
	 *
	 * @param array<mixed> $overrides The administrator's changes to the proposal.
	 *
	 * @return BaseImportOptions The options.
	 */
	private function options(array $overrides): BaseImportOptions {
		return new BaseImportOptions(
			overrides: $overrides,
			policy: $this->request->getParam('policy'),
			trial: filter_var($this->request->getParam('trial', false), FILTER_VALIDATE_BOOLEAN),
			views: filter_var($this->request->getParam('views', false), FILTER_VALIDATE_BOOLEAN)
		);
	}//end options()

	/**
	 * Why a whole-base import is refused for this caller, or null when it may go on.
	 *
	 * @param bool $available Whether the service the endpoint needs is there.
	 *
	 * @return JSONResponse|null 401 / 403 / 503, or null.
	 */
	private function importRefusal(bool $available): ?JSONResponse {
		$uid = $this->currentUid();
		if ($uid === null) {
			return self::authRequired();
		}

		if ($this->groupManager->isAdmin($uid) === false) {
			return new JSONResponse(data: ['error' => 'Only administrators may create registers, so only they may import a whole base'], statusCode: 403);
		}

		if ($available === false) {
			return new JSONResponse(data: ['error' => 'Importing a whole base is not available'], statusCode: 503);
		}

		return null;
	}//end importRefusal()

	/**
	 * The administrator's changes to the proposal, from a JSON string or a decoded map.
	 *
	 * @return array<mixed>|null The changes, or null when they are not valid JSON.
	 */
	private function proposalOverrides(): ?array {
		$overrides = $this->request->getParam('proposal', []);
		if (is_string($overrides) === true) {
			$overrides = json_decode($overrides, true);
		}

		if (is_array($overrides) === false) {
			return null;
		}

		return $overrides;
	}//end proposalOverrides()

	/**
	 * Where the base comes from: the uploaded export, or a NocoDB base read with a personal token.
	 *
	 * The token is a request parameter only: it is passed to the connection
	 * and never stored or logged. The base read through it lands in a
	 * temporary file that forget() removes after the call.
	 *
	 * @return array{path: string, temporary: bool}|JSONResponse The file to read, or 400.
	 *
	 * @throws InvalidArgumentException When NocoDB refuses or the input is incomplete.
	 */
	private function baseSource(): array|JSONResponse {
		$uploaded = $this->uploadedPath();
		if ($uploaded !== null) {
			return ['path' => $uploaded, 'temporary' => false];
		}

		$token = (string)$this->request->getParam('token', '');
		if ($token === '' || strtolower((string)$this->request->getParam('format', '')) !== 'nocodb') {
			return new JSONResponse(data: ['error' => 'No file uploaded'], statusCode: 400);
		}

		return $this->connectionSource(token: $token);
	}//end baseSource()

	/**
	 * The base read over its NocoDB connection with a personal token, into a temporary file.
	 *
	 * @param string $token The personal token; passed on, never stored or logged.
	 *
	 * @return array{path: string, temporary: bool}|JSONResponse The file to read, or 503.
	 *
	 * @throws InvalidArgumentException When NocoDB refuses or the input is incomplete.
	 */
	private function connectionSource(string $token): array|JSONResponse {
		if ($this->domain->baseConnection === null) {
			return self::refusal(error: 'Reading a base over its connection is not available', status: 503);
		}

		$path = $this->domain->baseConnection->export(
			address: (string)$this->request->getParam('address', ''),
			baseId: (string)$this->request->getParam('baseId', ''),
			token: $token
		);

		return ['path' => $path, 'temporary' => true];
	}//end connectionSource()

	/**
	 * The temporary path of the uploaded `file`, or null when none was uploaded.
	 *
	 * @return string|null The path.
	 */
	private function uploadedPath(): ?string {
		$uploadedFile = $this->request->getUploadedFile('file');
		if ($uploadedFile === null || ($uploadedFile['tmp_name'] ?? '') === '') {
			return null;
		}

		return (string)$uploadedFile['tmp_name'];
	}//end uploadedPath()

	/**
	 * Remove the temporary file a connection wrote.
	 *
	 * @param array{path: string, temporary: bool}|JSONResponse|null $source The source baseSource() gave.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Best-effort temp-file cleanup; a missing file must not fail it.
	 */
	private static function forget(array|JSONResponse|null $source): void {
		if (is_array($source) === true && $source['temporary'] === true && is_file($source['path']) === true) {
			@unlink($source['path']);
		}
	}//end forget()

	/**
	 * Why rolling a whole base back is refused for this caller, or null when it may go on.
	 *
	 * @param string|null $uid The caller, or null when nobody is logged in.
	 *
	 * @return JSONResponse|null 401 / 403 / 503, or null.
	 */
	private function rollbackRefusal(string|null $uid): JSONResponse|null {
		if ($uid === null) {
			return self::authRequired();
		}

		if ($this->groupManager->isAdmin($uid) === false) {
			return self::refusal(error: 'Only administrators may import a whole base, so only they may roll one back', status: 403);
		}

		if ($this->domain->baseRollback === null) {
			return self::refusal(error: 'Rolling back a whole base is not available', status: 503);
		}

		return null;
	}//end rollbackRefusal()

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
	private static function authRequired(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
	}//end authRequired()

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
}//end class
