<?php

/**
 * OpenRegister VersionsController promotion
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

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Make a draft the published object, and answer each way that can be refused.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */
final class VersionsPromotion {
	/**
	 * Name what the promotion works with.
	 *
	 * @param VersionsControllerServices $services Drafts, promotion and preview links.
	 * @param VersionsObjectLookup       $lookup   Its object operations answer a refused save.
	 */
	public function __construct(
		private readonly VersionsControllerServices $services,
		private readonly VersionsObjectLookup $lookup,
	) {
	}//end __construct()

	/**
	 * Promote the draft.
	 *
	 * @param DraftTarget $found The draft and its object.
	 * @param bool        $force Promote over conflicting changes (administrators only).
	 *
	 * @return JSONResponse 200 with the saved object; 403 without the right; 409 with the conflicting fields; 422 when the save refuses.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function promote(DraftTarget $found, bool $force): JSONResponse {
		try {
			$saved = $this->services->promoter->promote(draft: $found->draft, access: $found->target->access(), force: $force);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (DraftConflictException $e) {
			return new JSONResponse(['error' => $e->getMessage(), 'conflicts' => $e->getConflicts()], Http::STATUS_CONFLICT);
		} catch (ValidationException | CustomValidationException $e) {
			return $this->lookup->objects->handleValidationException(exception: $e);
		} catch (HookStoppedException $e) {
			return self::stopped(exception: $e);
		}

		return new JSONResponse($saved->jsonSerialize());
	}//end promote()

	/**
	 * The answer to a promotion a hook stopped: 202 when a change gate holds it for approval, 422 otherwise.
	 *
	 * @param HookStoppedException $exception The refusal.
	 *
	 * @return JSONResponse
	 */
	private static function stopped(HookStoppedException $exception): JSONResponse {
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
