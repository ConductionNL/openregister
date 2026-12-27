<?php

/**
 * Counts batched list reads against the user rate limit of their GET.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Controller\ObjectsController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use ReflectionMethod;

/**
 * Nextcloud's rate-limit middleware keys a GET on `ObjectsController::index`;
 * each batched read is registered under that key with index()'s own
 * `#[UserRateLimit]`, so batching never widens the limit.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class ObjectReadRateLimit {

	/**
	 * Count the reads of one caller.
	 *
	 * @param ILimiter   $limiter Nextcloud's rate limiter.
	 * @param IUser|null $user    The caller; null counts nothing (no user limit applies).
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function __construct(
		private readonly ILimiter $limiter,
		private readonly ?IUser $user,
	) {
	}//end __construct()

	/**
	 * Count one read; the 429 it answers when the caller is over the limit, or null.
	 *
	 * @return JSONResponse|null The refusal, or null when the read may run.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function refusal(): ?JSONResponse {
		$limit = self::indexUserRateLimit();
		if ($this->user === null || $limit === null) {
			return null;
		}

		try {
			$this->countRequest(limit: $limit, user: $this->user);
		} catch (IRateLimitExceededException $e) {
			return new JSONResponse(data: ['message' => 'Rate limit exceeded'], statusCode: Http::STATUS_TOO_MANY_REQUESTS);
		}

		return null;
	}//end refusal()

	/**
	 * Count the read against the user's limit of ObjectsController::index().
	 *
	 * @param UserRateLimit $limit The declared limit.
	 * @param IUser         $user  The signed-in user.
	 *
	 * @return void
	 *
	 * @throws IRateLimitExceededException When the user is over the limit.
	 */
	private function countRequest(UserRateLimit $limit, IUser $user): void {
		$this->limiter->registerUserRequest(
			ObjectsController::class . '::index',
			$limit->getLimit(),
			$limit->getPeriod(),
			$user
		);
	}//end countRequest()

	/**
	 * The user rate limit ObjectsController::index() declares, or null.
	 *
	 * @return UserRateLimit|null The limit.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function indexUserRateLimit(): ?UserRateLimit {
		$attributes = (new ReflectionMethod(ObjectsController::class, 'index'))->getAttributes(UserRateLimit::class);
		if ($attributes === []) {
			return null;
		}

		return $attributes[0]->newInstance();
	}//end indexUserRateLimit()
}//end class
