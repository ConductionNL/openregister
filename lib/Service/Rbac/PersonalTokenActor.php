<?php

/**
 * The id a personal token (Nextcloud app password) is named by in `actorVia`, whoami and the rate limit.
 *
 * Split out of PersonalTokenGrantStore, which holds the config service; naming the token needs nothing but
 * its id, so the grants controller and the grant binder reach it statically, as with the other stateless
 * helpers listed in phpmd.xml.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-the-effective-grant-is-visible-and-writes-name-the-token
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Names a personal token as an actor.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-the-effective-grant-is-visible-and-writes-name-the-token
 */
final class PersonalTokenActor {

	/**
	 * The prefix a personal token's id carries as `actorVia`, telling it apart from a Consumer uuid.
	 *
	 * @var string
	 */
	public const PREFIX = 'app-password:';

	/**
	 * The id a personal token is named by in `actorVia`, whoami and the rate limit.
	 *
	 * @param string $tokenId The Nextcloud token id.
	 *
	 * @return string The prefixed id.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-the-effective-grant-is-visible-and-writes-name-the-token
	 */
	public static function idOf(string $tokenId): string {
		return self::PREFIX.$tokenId;
	}//end idOf()
}//end class
