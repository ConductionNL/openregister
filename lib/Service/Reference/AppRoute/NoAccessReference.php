<?php

/**
 * OpenRegister No Access Reference
 *
 * The card a link shows when its target cannot be read by the viewer, or does not exist.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;
use OCP\IL10N;

/**
 * Builds the "No access" reference: the same for a hidden target and a missing one, apart from the url (design D6).
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class NoAccessReference {

	/**
	 * The rich object type of the card.
	 */
	public const RICH_OBJECT_TYPE = 'conduction-no-access';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n OpenRegister's translations.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The "No access" reference of a link: a title, the link as given, and no field of the target.
	 *
	 * @param string $url   The link as given.
	 * @param string $appId The app the link points into.
	 *
	 * @return IReference
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function for(string $url, string $appId): IReference {
		$reference = new Reference($url);
		$reference->setTitle($this->l10n->t('No access'));
		$reference->setUrl($url);
		$reference->setRichObject(self::RICH_OBJECT_TYPE, ['app' => $appId]);

		return $reference;
	}//end for()
}//end class
