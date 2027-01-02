<?php

/**
 * OpenRegister archival domain: an archivist sets one record's selectielijst category.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git_id>
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNominationDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReclassification;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\ArchivistRole;
use OCA\OpenRegister\Service\Archival\RecordCategoryWrite;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Lets an archivist set one record's selectielijst category.
 *
 * One action for both ways a record carries its own category (openregister#18885).
 * When the schema declares an override property the category is written there by
 * `RecordCategoryWrite`, which goes through the same method every save uses.
 * Otherwise it is stored as the record's `classificationAssignment` and the
 * nomination is derived again by `ArchivalNominationDesk`; a null category
 * removes that assignment. Both are audited as `archival.classification_set`.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalClassificationController extends Controller {

	/**
	 * Stores a category as the record's classification assignment.
	 *
	 * @var ArchivalNominationDesk
	 */
	private readonly ArchivalNominationDesk $assignments;

	/**
	 * Wire the two writes and the caller's session.
	 *
	 * @param IRequest                           $request     The request.
	 * @param RecordCategoryWrite                $categories  Writes the category through the override property.
	 * @param ControllerSession                  $session     The caller, their groups and the logger.
	 * @param ArchivalNominationServiceInterface $nominations Derives the nomination when the category is the assignment.
	 * @param ArchivalMappers                    $mappers     Reads and stores the record on the assignment path.
	 */
	public function __construct(
		IRequest $request,
		private readonly RecordCategoryWrite $categories,
		private readonly ControllerSession $session,
		ArchivalNominationServiceInterface $nominations,
		ArchivalMappers $mappers,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->assignments = new ArchivalNominationDesk(
			access: new ArchivalAccess(session: $session, mappers: $mappers),
			nominations: $nominations,
			mappers: $mappers
		);
	}//end __construct()

	/**
	 * Set one record's selectielijst category.
	 *
	 * PUT /api/archival/objects/{id}/classification with `classification` (a
	 * category, or null to remove an earlier assignment) and a required `reason`.
	 * 400 without a reason, without a classification key, for an empty classification or one that is not text,
	 * 401 when nobody is signed in, 403 for a caller who is neither archivist nor
	 * administrator, 404 for an unknown record, 409 when the record is already
	 * nominated or its schema declares no archiving, 422 for a category no
	 * selectielijst row answers.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return JSONResponse The record's category with its retention block or nomination after the write.
	 *
	 * @spec openspec/changes/archival-classification-one-action/specs/archival-destruction-workflow/spec.md
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		$refusal = $this->requireArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		$change = new ArchivalReclassification(
			classification: $this->request->getParam('classification'),
			reason: $this->textParam(name: 'reason')
		);
		if ($this->isIncomplete(change: $change) === true) {
			return $this->answer(error: 'Setting a category is recorded, so a classification and a reason are required', status: Http::STATUS_BAD_REQUEST);
		}

		return $this->setCategory(id: $id, change: $change);
	}//end update()

	/**
	 * Whether the request lacks a classification key or a reason, or sends an empty classification.
	 *
	 * @param ArchivalReclassification $change The classification and reason as sent.
	 *
	 * @return boolean True when the request must be refused with 400.
	 */
	private function isIncomplete(ArchivalReclassification $change): bool {
		if (array_key_exists('classification', $this->request->getParams()) === false || $change->reasonText() === '') {
			return true;
		}

		return is_string($change->classification) === true && trim($change->classification) === '';
	}//end isIncomplete()

	/**
	 * Set an object's category with its reason, and answer what the write that was used answered.
	 *
	 * @param string                   $id     The record uuid.
	 * @param ArchivalReclassification $change The category (null to remove the assignment, anything else to refuse) and why.
	 *
	 * @return JSONResponse
	 */
	private function setCategory(string $id, ArchivalReclassification $change): JSONResponse {
		try {
			return $this->write(id: $id, change: $change);
		} catch (Throwable $e) {
			$this->session->logger->error('[ArchivalClassificationController] Could not set the category of ' . $id . ': ' . $e->getMessage());
			return $this->answer(error: 'The category could not be set', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end setCategory()

	/**
	 * Write the category through the override property when the schema declares one, else as the assignment.
	 *
	 * @param string                   $id     The record uuid.
	 * @param ArchivalReclassification $change The category (null to remove the assignment, anything else to refuse) and why.
	 *
	 * @return JSONResponse The answer of the write that was used.
	 *
	 * @throws Throwable When storing the record fails.
	 */
	private function write(string $id, ArchivalReclassification $change): JSONResponse {
		$category = $change->category();
		if ($category !== null && $this->categories->allowsOverride(id: $id) === true) {
			$answer = $this->categories->set(id: $id, category: $category, reason: $change->reasonText());
			return new JSONResponse(data: $answer->data, statusCode: $answer->status);
		}

		return $this->assignments->classifyFor(id: $id, change: $change);
	}//end write()

	/**
	 * Refuse a caller who is neither an archivist nor an administrator.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may set a category.
	 */
	private function requireArchivist(): ?JSONResponse {
		$user = $this->session->userSession->getUser();
		if ($user === null) {
			return $this->answer(error: 'Niet geauthenticeerd', status: Http::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();
		if ((new ArchivistRole(groupManager: $this->session->groupManager))->isArchivistOrAdmin(uid: $uid) === false) {
			return $this->answer(error: 'Onvoldoende rechten: archivaris rol is vereist', status: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end requireArchivist()

	/**
	 * A request parameter as trimmed text; empty when absent.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string The value.
	 */
	private function textParam(string $name): string {
		$value = $this->request->getParam($name, '');
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end textParam()

	/**
	 * An error answer.
	 *
	 * @param string  $error  What went wrong.
	 * @param integer $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private function answer(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end answer()
}//end class
