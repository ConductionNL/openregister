<?php

/**
 * OpenRegister Example Set Link Mint
 *
 * Mints one access link of an example set through AccessLinkService, once the
 * mint guard admits the acting account to the object. Runs inside the acting
 * scope ExampleSetAccessLinks opens for the link's declared account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use Psr\Container\ContainerInterface;

/**
 * Mints the access link of one example-set row as its declared account.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
class ExampleSetLinkMint {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the link service and the mint guard on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Mint the link as the declared account, once the guard says that account may publish the object at a link;
	 * run inside the acting scope.
	 *
	 * @param array<string, mixed> $data  The filled link fields: the object's uuid, the declared account (createdBy),
	 *                                    the capabilities and the expiry.
	 * @param string|null          $label The link's label, or null.
	 *
	 * @return array<string, mixed> The minted link.
	 *
	 * @throws ExampleSetException When the guard refuses.
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mint(array $data, ?string $label): array {
		$object    = (string) $data['object'];
		$createdBy = (string) $data['createdBy'];
		$guard     = $this->container->get(AccessLinkMintGuard::class);
		if ($guard->mayMint(subjectType: AccessLink::SUBJECT_OBJECT, subjectId: $object) === false) {
			throw new ExampleSetException('"'.$createdBy.'" may not read object "'.$object.'", so may not publish it at a link');
		}

		return $this->container->get(AccessLinkService::class)->mint($this->request(data: $data, label: $label));
	}//end mint()

	/**
	 * The mint request for one link: the declared account mints it over the object, with its terms.
	 *
	 * @param array<string, mixed> $data  The filled link fields.
	 * @param string|null          $label The link's label, or null.
	 *
	 * @return LinkMintRequest
	 */
	private function request(array $data, ?string $label): LinkMintRequest {
		return new LinkMintRequest(
			minter: (string) $data['createdBy'],
			subjectType: AccessLink::SUBJECT_OBJECT,
			subjectId: (string) $data['object'],
			terms: new AccessLinkTerms(
				capabilities: array_values((array) ($data['capabilities'] ?? [])),
				expiresAt: (string) $data['expiresAt'],
				label: $label
			)
		);
	}//end request()

	/**
	 * The public address of a link, from its anchor.
	 *
	 * @param string $anchor The link's anchor.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-change-may-quote-an-access-link-of-its-fragment
	 */
	public function linkUrl(string $anchor): string {
		return $this->container->get(AccessLinkService::class)->linkUrl(anchor: $anchor);
	}//end linkUrl()
}//end class
