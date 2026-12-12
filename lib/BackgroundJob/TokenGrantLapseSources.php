<?php

/**
 * OpenRegister TokenGrantLapseSources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\ConsumerGrantsInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCP\IUserManager;

/**
 * Where {@see TokenGrantLapseJob} reads the grants it warns about, and how it tells which lapse and who holds them.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class TokenGrantLapseSources {
	/**
	 * Bundle the services.
	 *
	 * @param ConsumerGrantsInterface      $consumers      Lists the Consumers whose grants are read.
	 * @param TokenGrantValidator          $validator      Answers whether a grant lapses soon.
	 * @param IUserManager                 $users          Confirms the holder still exists.
	 * @param PersonalTokenGrantStore|null $personalGrants The grants on personal tokens, when wired.
	 */
	public function __construct(
		public readonly ConsumerGrantsInterface $consumers,
		public readonly TokenGrantValidator $validator,
		public readonly IUserManager $users,
		public readonly ?PersonalTokenGrantStore $personalGrants = null,
	) {
	}//end __construct()
}//end class
