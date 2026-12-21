<?php

/**
 * OpenRegister draft promotion
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;


use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Promotes a draft and answers every way a promotion can end: the saved
 * object, 403, 409 with the conflicting fields, 422, or 202 when a change
 * gate holds it for approval.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class DraftPromotion {
	/**
	 * Constructor.
	 *
	 * @param DraftPromoter             $promoter Promotes the draft.
	 * @param ObjectOperationsInterface $objects  Answers a refused validation.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function __construct(
		private readonly DraftPromoter $promoter,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * Promote the draft, `force` from the request.
	 *
	 * @param DraftTarget $found   The draft and its object.
	 * @param IRequest    $request The request carrying `force`.
	 *
	 * @return JSONResponse 200 with the saved object; 403 without the right; 409 with the conflicting fields; 422 when the save refuses.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function answer(DraftTarget $found, IRequest $request): JSONResponse {
		$force = filter_var($request->getParam('force', false), FILTER_VALIDATE_BOOLEAN);
		try {
			$saved = $this->promoter->promote(draft: $found->draft, access: $found->target->access(), force: $force);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (DraftConflictException $e) {
			return new JSONResponse(['error' => $e->getMessage(), 'conflicts' => $e->getConflicts()], Http::STATUS_CONFLICT);
		} catch (ValidationException | CustomValidationException $e) {
			return $this->objects->handleValidationException(exception: $e);
		} catch (HookStoppedException $e) {
			return $this->stopped(exception: $e);
		}

		return new JSONResponse($saved->jsonSerialize());
	}//end answer()

	/**
	 * The answer to a promotion a hook stopped: 202 when a change gate holds it for approval, 422 otherwise.
	 *
	 * @param HookStoppedException $exception The refusal.
	 *
	 * @return JSONResponse
	 */
	private function stopped(HookStoppedException $exception): JSONResponse {
		$errors = $exception->getErrors();
		if (($errors['code'] ?? null) === HeldChangeCodes::PENDING) {
			return new JSONResponse(
				['message' => $exception->getMessage(), 'pendingChange' => (string)($errors['pendingChange'] ?? '')],
				Http::STATUS_ACCEPTED
			);
		}

		return new JSONResponse(['error' => $exception->getMessage(), 'errors' => $errors], Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end stopped()
}//end class
