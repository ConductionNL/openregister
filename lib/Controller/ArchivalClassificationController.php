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
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Archival\RecordCategoryWrite;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Lets an archivist set the per-record category override a schema declares.
 *
 * What was missing is a way for a records manager to set it without write
 * rights on the register, and with the act recorded. The write itself is
 * `RecordCategoryWrite`, which goes through the same method every save uses.
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */
class ArchivalClassificationController extends Controller {
	/**
	 * The group whose members may set a category, besides administrators.
	 *
	 * @var string
	 */
	private const ARCHIVIST_GROUP = 'archivaris';

	/**
	 * Wire the write and the caller's session.
	 *
	 * @param IRequest            $request    The request.
	 * @param RecordCategoryWrite $categories Writes the category.
	 * @param ControllerSession   $session    The caller, their groups and the logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly RecordCategoryWrite $categories,
		private readonly ControllerSession $session,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Set one record's selectielijst category.
	 *
	 * PUT /api/archival/objects/{id}/classification with `classification` and
	 * `reason`. 400 without either, 403 for a caller who is neither archivist
	 * nor administrator, 404 for an unknown record, 409 when the schema allows
	 * no per-record category or the record is already nominated, 422 for a
	 * category no selectielijst row answers.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return JSONResponse The record's category and retention block after the write.
	 *
	 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		$refusal = $this->requireArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		$category = $this->textParam(name: 'classification');
		$reason   = $this->textParam(name: 'reason');
		if (in_array('', [$category, $reason], true) === true) {
			return $this->answer(error: 'Setting a category is recorded, so a classification and a reason are required', status: Http::STATUS_BAD_REQUEST);
		}

		return $this->setCategory(id: $id, asked: ['category' => $category, 'reason' => $reason]);
	}//end update()

	/**
	 * Set an object's category with its reason, and answer what the service answered.
	 *
	 * @param string $id The object id.
	 * @param array{category: string, reason: string} $asked The category and the reason for it.
	 *
	 * @return JSONResponse
	 */
	private function setCategory(string $id, array $asked): JSONResponse {
		try {
			$answer = $this->categories->set(id: $id, category: $asked['category'], reason: $asked['reason']);
		} catch (Throwable $e) {
			$this->session->logger->error('[ArchivalClassificationController] Could not set the category of ' . $id . ': ' . $e->getMessage());
			return $this->answer(error: 'The category could not be set', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $answer->data, statusCode: $answer->status);
	}//end setCategory()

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
		if ($this->session->groupManager->isInGroup($uid, self::ARCHIVIST_GROUP) === false && $this->session->groupManager->isAdmin($uid) === false) {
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
