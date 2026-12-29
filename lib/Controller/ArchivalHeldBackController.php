<?php

/**
 * OpenRegister Archival Held-Back Controller
 *
 * Serves the records the next destruction run would hold back because an
 * ancestor's appraisal outweighs their own, for the destruction list review.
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
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ArchivalHeldBackServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Archival\DestructionDryRun;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The held-back read of the destruction list review.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
class ArchivalHeldBackController extends Controller {

	/**
	 * The group that does the archiving work.
	 */
	private const ARCHIVIST_GROUP = 'archivaris';

	/**
	 * What the next destruction run would do.
	 *
	 * @var DestructionDryRun
	 */
	private readonly DestructionDryRun $dryRun;

	/**
	 * Who is asking.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Whether they may.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Translates the reasons.
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request  The HTTP request.
	 * @param ArchivalHeldBackServices $services The controller's services.
	 */
	public function __construct(IRequest $request, ArchivalHeldBackServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->dryRun       = $services->dryRun;
		$this->userSession  = $services->userSession;
		$this->groupManager = $services->groupManager;
		$this->l10n         = $services->l10n;
	}//end __construct()

	/**
	 * The records held back by an inherited appraisal, each with the ancestor that holds it.
	 *
	 * GET /api/archival/held-back
	 *
	 * @return JSONResponse `results` and `truncated`, or 401/403.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md#requirement-the-hold-back-is-visible-before-anything-is-destroyed-req-aip-003
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$refusal = $this->refuseNonArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		$run  = $this->dryRun->run();
		$rows = [];
		foreach ($run['heldBack'] as $entry) {
			$rows[] = $this->row(entry: $entry);
		}

		return new JSONResponse(
			data: ['results' => $rows, 'truncated' => $run['truncated']],
			statusCode: Http::STATUS_OK
		);
	}//end index()

	/**
	 * One held-back record as the review shows it.
	 *
	 * @param array<string, mixed> $entry A held-back entry of the dry run.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md#requirement-the-hold-back-is-visible-before-anything-is-destroyed-req-aip-003
	 */
	private function row(array $entry): array {
		$ancestor = ($entry['ancestor'] ?? []);
		$heldBy   = self::heldByOf(ancestor: $ancestor);

		return [
			'uuid'       => self::text(values: $entry, key: 'uuid'),
			'name'       => self::text(values: $entry, key: 'name'),
			'schema'     => self::text(values: $entry, key: 'schema'),
			'heldBy'     => $heldBy,
			'heldByUuid' => self::text(values: $ancestor, key: 'uuid'),
			'appraisal'  => ($ancestor['appraisal'] ?? null),
			'reason'     => $this->reasonOf(entry: $entry, ancestor: $ancestor),
		];
	}//end row()

	/**
	 * The ancestor that holds a record back, by name, else by uuid.
	 *
	 * @param array<string, mixed> $ancestor The ancestor of a held-back entry.
	 *
	 * @return string The name or uuid.
	 */
	private static function heldByOf(array $ancestor): string {
		$name = ($ancestor['name'] ?? null);
		if (is_string($name) === true && $name !== '') {
			return $name;
		}

		return self::text(values: $ancestor, key: 'uuid');
	}//end heldByOf()

	/**
	 * Why a record is held back, in the user's language.
	 *
	 * @param array<string, mixed> $entry    A held-back entry of the dry run.
	 * @param array<string, mixed> $ancestor The entry's ancestor.
	 *
	 * @return string The reason.
	 */
	private function reasonOf(array $entry, array $ancestor): string {
		$heldBy = self::heldByOf(ancestor: $ancestor);
		if (($entry['reason'] ?? '') === InheritedAppraisal::REASON_UNRESOLVED_ANCESTOR
			|| is_string($ancestor['appraisal'] ?? null) === false
		) {
			return $this->l10n->t('Its ancestor %s could not be read', [$heldBy]);
		}

		return $this->l10n->t('Its ancestor %1$s has appraisal %2$s', [$heldBy, self::text(values: $ancestor, key: 'appraisal')]);
	}//end reasonOf()

	/**
	 * A value of an array as text, empty when absent.
	 *
	 * @param array<string, mixed> $values The array.
	 * @param string               $key    The key.
	 *
	 * @return string The text.
	 */
	private static function text(array $values, string $key): string {
		return (string) ($values[$key] ?? '');
	}//end text()

	/**
	 * Refuse anybody who is not an archivist or an admin.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 */
	private function refuseNonArchivist(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return self::refusal(error: 'Not authenticated', status: Http::STATUS_UNAUTHORIZED);
		}

		if ($this->isArchivistOrAdmin(uid: $user->getUID()) === false) {
			return self::refusal(error: 'Insufficient rights: the archivist role is required', status: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseNonArchivist()

	/**
	 * Whether the user is in the archivist group or is an admin.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool
	 */
	private function isArchivistOrAdmin(string $uid): bool {
		return $this->groupManager->isInGroup($uid, self::ARCHIVIST_GROUP) === true
			|| $this->groupManager->isAdmin($uid) === true;
	}//end isArchivistOrAdmin()

	/**
	 * A refusal response carrying its reason.
	 *
	 * @param string $error  The reason.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function refusal(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end refusal()
}//end class
