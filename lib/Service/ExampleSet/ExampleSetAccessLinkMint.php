<?php

/**
 * OpenRegister Example Set Access Link Mint
 *
 * The mint step of an example set's access link: asks the mint guard whether
 * the declared account may publish the object at a link, then mints it.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use Psr\Container\ContainerInterface;

/**
 * Mints one access link of an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
final class ExampleSetAccessLinkMint {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out Core's mint port on first use.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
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
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function mint(array $data): array {
		$object    = (string) $data['object'];
		$createdBy = (string) $data['createdBy'];
		if ($this->port()->mayPublishObject(objectUuid: $object) === false) {
			throw new ExampleSetException('"'.$createdBy.'" may not read object "'.$object.'", so may not publish it at a link');
		}

		return $this->port()->mintObjectLink(minter: $createdBy, objectUuid: $object, terms: $this->termsOf(data: $data));
	}//end mint()

	/**
	 * The link's terms from the filled fields: its capabilities, expiry and label.
	 *
	 * @param array<string, mixed> $data The filled link fields.
	 *
	 * @return AccessLinkTerms
	 */
	private function termsOf(array $data): AccessLinkTerms {
		return new AccessLinkTerms(
			capabilities: array_values((array) ($data['capabilities'] ?? [])),
			expiresAt: (string) $data['expiresAt'],
			label: $this->labelOf(data: $data)
		);
	}//end termsOf()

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

	/**
	 * Core's mint port: the mint guard and the link service behind one Kernel contract.
	 *
	 * @return DeclaredObjectLinkMintInterface
	 */
	private function port(): DeclaredObjectLinkMintInterface {
		return $this->container->get(DeclaredObjectLinkMintInterface::class);
	}//end port()
}//end class
