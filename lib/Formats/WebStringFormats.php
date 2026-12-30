<?php

/**
 * WebStringFormats: the string formats for web addresses.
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
 * The custom string formats for web addresses: a website and an e-mail address.
 *
 * @spec openspec/specs/extended-field-types/spec.md#requirement-the-schema-editor-and-the-openapi-document-know-both-types
 */
final class WebStringFormats {

	/**
	 * The resolvers by format name.
	 *
	 * @return array{website: WebsiteFormat, email: EmailFormat}
	 */
	public static function all(): array {
		return [
			'website' => new WebsiteFormat(),
			'email'   => new EmailFormat(),
		];
	}//end all()
}//end class
