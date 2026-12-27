<?php

/**
 * OpenRegister Declared Object Link Mint
 *
 * Core's side of DeclaredObjectLinkMintInterface: asks the mint guard whether
 * the acting account may publish an object, and mints an object link through
 * the link service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface;

/**
 * Mints an object link for a declared account, behind the mint guard.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
final class DeclaredObjectLinkMint implements DeclaredObjectLinkMintInterface {

	/**
	 * Constructor.
	 *
	 * @param AccessLinkMintGuardInterface $guard Decides whether the acting account may publish the object.
	 * @param AccessLinkServiceInterface   $links Mints the link.
	 */
	public function __construct(
		private readonly AccessLinkMintGuardInterface $guard,
		private readonly AccessLinkServiceInterface $links,
	) {
	}//end __construct()

	/**
	 * Whether the acting account may publish this object at a link.
	 *
	 * @param string $objectUuid The object the link would open.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mayPublishObject(string $objectUuid): bool {
		return $this->guard->mayMint(subjectType: AccessLink::SUBJECT_OBJECT, subjectId: $objectUuid);
	}//end mayPublishObject()

	/**
	 * Mint a link over the object, recorded as minted by $minter.
	 *
	 * @param string            $minter       The declared account that mints the link.
	 * @param string            $objectUuid   The object the link opens.
	 * @param array<int,string> $capabilities The capabilities the link grants.
	 * @param string            $expiresAt    The expiry, as the link service accepts it.
	 * @param string|null       $label        The label, or null for none.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mintObjectLink(string $minter, string $objectUuid, array $capabilities, string $expiresAt, ?string $label): array {
		return $this->links->mint(
			new LinkMintRequest(
				minter: $minter,
				subjectType: AccessLink::SUBJECT_OBJECT,
				subjectId: $objectUuid,
				terms: new AccessLinkTerms(capabilities: $capabilities, expiresAt: $expiresAt, label: $label)
			)
		);
	}//end mintObjectLink()
}//end class
