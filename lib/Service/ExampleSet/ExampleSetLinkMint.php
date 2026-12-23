<?php

/**
 * OpenRegister Example Set Link Mint
 *
 * Mints one access link a set declares, as the declared account.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;

/**
 * Mints an access link once the mint guard admits the declared account to the object.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
class ExampleSetLinkMint {
	/**
	 * Constructor.
	 *
	 * @param Closure $guard       Answers the mint guard, which asks whether the acting account may read the object.
	 * @param Closure $links       Answers the link service.
	 * @param string  $subjectType The subject type a link is minted for.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly Closure $guard,
		private readonly Closure $links,
		private readonly string $subjectType,
	) {
	}//end __construct()

	/**
	 * Mint the link as the declared account, once the guard says that account may publish the object at a link;
	 * run inside the acting scope.
	 *
	 * @param array<string, mixed> $data The filled link fields: the object's uuid, the declared account (createdBy),
	 *                                   the capabilities, the expiry and the label.
	 *
	 * @return array<string, mixed> The minted link.
	 *
	 * @throws ExampleSetException When the guard refuses.
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mint(array $data): array {
		$object    = (string) $data['object'];
		$createdBy = (string) $data['createdBy'];
		if (($this->guard)()->mayMint(subjectType: $this->subjectType, subjectId: $object) === false) {
			throw new ExampleSetException('"'.$createdBy.'" may not read object "'.$object.'", so may not publish it at a link');
		}

		return ($this->links)()->mint(
			new LinkMintRequest(
				minter: $createdBy,
				subjectType: $this->subjectType,
				subjectId: $object,
				terms: new AccessLinkTerms(
					capabilities: array_values((array) ($data['capabilities'] ?? [])),
					expiresAt: (string) $data['expiresAt'],
					label: $this->labelOf(data: $data)
				)
			)
		);
	}//end mint()


	/**
	 * The declared label, or null when the row names none.
	 *
	 * @param array<string, mixed> $data The filled link fields.
	 *
	 * @return string|null
	 */
	private function labelOf(array $data): ?string {
		if (isset($data['label']) === false) {
			return null;
		}

		return (string) $data['label'];
	}//end labelOf()
}//end class
