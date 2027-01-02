<?php

/**
 * What the calling token may do, and who presented it, for AuthorizationService.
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

use OCA\OpenRegister\Kernel\Contracts\Compliance\TokenAttributionContextInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsumerTokenGrantBinderInterface;

/**
 * The two token collaborators of AuthorizationService, which travel together.
 *
 * `grants` answers what a token may DO; `attribution` carries who presented it
 * to the audit writer. Both stay optional and independent: leaving one out
 * turns off only its own feature, exactly as the separate constructor
 * parameters did before. A parameter group of
 * AuthorizationService only, not an ADR-011 Rule 4 aggregate (see the open
 * question on ConductionNL/openregister#23697); it holds no permission check.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class AuthorizationTokens {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ConsumerTokenGrantBinderInterface|null $grants      What the calling token may do.
	 * @param TokenAttributionContextInterface|null  $attribution Carries the calling token to the audit writer.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function __construct(
		public readonly ?ConsumerTokenGrantBinderInterface $grants = null,
		public readonly ?TokenAttributionContextInterface $attribution = null,
	) {
	}//end __construct()
}//end class
