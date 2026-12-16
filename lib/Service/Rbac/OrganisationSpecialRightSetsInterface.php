<?php

/**
 * OrganisationSpecialRightSetsInterface: the lists of special rights.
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
 * Every special right, and the ones open to everybody unless an organisation narrows them.
 */
interface OrganisationSpecialRightSetsInterface extends OrganisationSpecialRightNamesInterface {

	/**
	 * Every special right an organisation carries, in the order the editor shows them.
	 *
	 * @var string[]
	 */
	public const ALL = [
		self::AGENT_USE,
		self::LLM_USE,
		self::GRANT_MANAGE,
	];

	/**
	 * The rights where `*` means every signed-in user, and a missing key means nobody narrowed it.
	 *
	 * Not `grant_manage`: a right that decides who reads a record is never given
	 * to everybody by a wildcard or by leaving it out.
	 *
	 * @var string[]
	 */
	public const OPEN_BY_DEFAULT = [
		self::AGENT_USE,
		self::LLM_USE,
	];
}//end interface
