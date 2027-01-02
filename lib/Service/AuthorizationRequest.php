<?php

/**
 * The request being authorised and the cache that refuses a replayed token, for AuthorizationService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\ICacheFactory;
use OCP\IRequest;

/**
 * The request-side collaborators of AuthorizationService.
 *
 * `request` is the current request (the OAuth Bearer guard and the CSRF check);
 * `cacheFactory` backs the jti replay refusal of the JWT validator. Both stay
 * optional, exactly as the separate constructor parameters were. A parameter
 * group of AuthorizationService only, not an ADR-011 Rule 4 aggregate (see the
 * open question on ConductionNL/openregister#23697); it holds no permission check.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class AuthorizationRequest {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ICacheFactory|null $cacheFactory Distributed cache for jti replay refusal.
	 * @param IRequest|null      $request      The current request.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function __construct(
		public readonly ?ICacheFactory $cacheFactory = null,
		public readonly ?IRequest $request = null,
	) {
	}//end __construct()
}//end class
