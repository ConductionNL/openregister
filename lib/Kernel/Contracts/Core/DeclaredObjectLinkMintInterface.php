<?php

/**
 * Mints an access link over one object on behalf of a declared account.
 *
 * Callers outside Core (the example-set seeding in Configuration) type against
 * this port; CoreServiceBindings aliases it to DeclaredObjectLinkMint. The
 * mint guard and the link service it uses stay inside Core.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Mints an access link over one object on behalf of a declared account.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
interface DeclaredObjectLinkMintInterface {

	/**
	 * Whether the acting account may publish this object at a link.
	 *
	 * @param string $objectUuid The object the link would open.
	 *
	 * @return bool True when the mint guard admits the acting account.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mayPublishObject(string $objectUuid): bool;

	/**
	 * Mint a link over the object, recorded as minted by $minter.
	 *
	 * @param string            $minter       The declared account that mints the link.
	 * @param string            $objectUuid   The object the link opens.
	 * @param array<int,string> $capabilities The capabilities the link grants.
	 * @param string            $expiresAt    The expiry, as the link service accepts it.
	 * @param string|null       $label        The label, or null for none.
	 *
	 * @return array<string, mixed> The minted link.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mintObjectLink(string $minter, string $objectUuid, array $capabilities, string $expiresAt, ?string $label): array;
}//end interface
