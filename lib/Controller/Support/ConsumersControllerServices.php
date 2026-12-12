<?php

/**
 * OpenRegister ConsumersController services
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

use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * The collaborators of ConsumersController, wired by DI autowiring.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
final class ConsumersControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ConsumerMapperInterface $consumerMapper The consumer database mapper
	 * @param IL10N                   $l10n           The localization service
	 * @param ObjectGrantsInterface   $grants         The verbs this instance knows, and why a token grant cannot be issued
	 * @param IUserSession|null       $userSession    Who is changing a consumer, for the recorded renewal
	 */
	public function __construct(
		public readonly ConsumerMapperInterface $consumerMapper,
		public readonly IL10N $l10n,
		public readonly ObjectGrantsInterface $grants,
		public readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()
}//end class
