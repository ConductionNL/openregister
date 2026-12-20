<?php

/**
 * ContactStringFormats: The contact string formats: `website`, `nl-phone` and `email`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Formats
 * @package  OCA\OpenRegister\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Formats;

/**
 * The contact string formats: `website`, `nl-phone` and `email`.
 *
 * @spec openspec/specs/extended-field-types/spec.md#REQ-EFT-005
 */
final class ContactStringFormats {
	/**
	 * The formats of this group, in the order FormatFactory lists them.
	 *
	 * @return array<string, object> The resolvers by format.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md#REQ-EFT-005
	 */
	public function byName(): array {
		return [
			'website'  => new WebsiteFormat(),
			'nl-phone' => new NlPhoneFormat(),
			'email'    => new EmailFormat(),
		];
	}//end byName()
}//end class
