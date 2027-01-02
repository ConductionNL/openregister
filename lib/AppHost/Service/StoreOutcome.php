<?php

/**
 * OpenRegister AppHost — Store outcome
 *
 * The outcomes the ADR-080 store plane reports for a search, a resolve or a
 * publish. They live apart from GenericStoreService so the sources, the
 * transport and the controllers that report an outcome do not depend on the
 * service itself.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

/**
 * The store plane's outcome codes.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class StoreOutcome {
	/**
	 * Outcome: the request succeeded.
	 */
	public const OK = 'ok';

	/**
	 * Outcome: no registry configured — no network call was made.
	 */
	public const NOT_CONFIGURED = 'not_configured';

	/**
	 * Outcome: registry unreachable / timed out / non-2xx / redirected.
	 */
	public const UNREACHABLE = 'store_unreachable';

	/**
	 * Outcome: registry returned an unparseable / unexpected body.
	 */
	public const INVALID = 'store_invalid_response';

	/**
	 * Outcome: the source refused because a rate limit is in force.
	 *
	 * 🔴 NOT INTERCHANGEABLE WITH `store_unreachable`. The remedy differs and
	 * the reader acts on it: rate limited means wait, or add a credential to
	 * raise the limit; unreachable means the network or the registry is
	 * broken. Reporting the first as the second sends somebody to debug a
	 * network that is fine.
	 */
	public const RATE_LIMITED = 'rate_limited';

	/**
	 * Outcome: the registry answered a publish and refused the object (4xx).
	 *
	 * Split from `store_unreachable` for the same reason `rate_limited` is:
	 * a refused object means fix the payload or the token's rights, an
	 * unreachable registry means fix the network or the server.
	 */
	public const REJECTED = 'store_rejected';

	/**
	 * Outcome: the publish body is larger than the plane sends.
	 */
	public const TOO_LARGE = 'too_large';

	/**
	 * Outcome: the descriptor did not opt in to publishing, or the payload
	 * carries no valid slug. No request was made.
	 */
	public const NOT_PUBLISHABLE = 'not_publishable';
}//end class
