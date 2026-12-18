<?php

/**
 * OrganisationSpecialRightNamesInterface: the keys of the special rights an organisation carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The special-right keys and the entry that gives a right to every signed-in user.
 */
interface OrganisationSpecialRightNamesInterface {

	/**
	 * The special right to manage the grants and the owning group of a record.
	 *
	 * @var string
	 */
	public const GRANT_MANAGE = 'grant_manage';

	/**
	 * The special right to run an agent.
	 *
	 * @var string
	 */
	public const AGENT_USE = 'agent_use';

	/**
	 * The special right to have a language model called on one's behalf.
	 *
	 * @var string
	 */
	public const LLM_USE = 'llm_use';

	/**
	 * The entry that gives a right to every signed-in user.
	 *
	 * @var string
	 */
	public const EVERYONE = '*';
}//end interface
