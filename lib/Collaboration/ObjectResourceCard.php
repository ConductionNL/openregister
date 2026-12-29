<?php

/**
 * OpenRegister Object Resource Card
 *
 * The name, icon and link a collaboration collection shows for an object.
 *
 * @category Collaboration
 * @package  OCA\OpenRegister\Collaboration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Collaboration;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectPreviewInterface;
use OCP\IURLGenerator;

/**
 * Asks the reference formatter for the card of an object's API address, the
 * same card a pasted link to the object gets.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
 */
class ObjectResourceCard {

	/**
	 * Constructor.
	 *
	 * @param ObjectPreviewInterface $formatter The object's card: name, icon, link.
	 * @param IURLGenerator          $urls      Builds the object's reference address.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectPreviewInterface $formatter,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The rich object card the reference formatter builds for the object's API URL, or [] when it has none.
	 *
	 * @param array{register: int, schema: int, uuid: string} $ref The parsed resource id.
	 *
	 * @return array<string, mixed> The card.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
	 */
	public function of(array $ref): array {
		$reference = $this->formatter->buildReference(
			referenceText: $this->urls->getAbsoluteURL(
				'/apps/openregister/api/v1/objects/' . $ref['register'] . '/' . $ref['schema'] . '/' . $ref['uuid']
			)
		);
		$card = $reference?->getRichObject();
		if (is_array($card) === false) {
			return [];
		}

		return $card;
	}//end of()
}//end class
