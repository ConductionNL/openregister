<?php

/**
 * OpenRegister file text options
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\RedactionProfileApplierInterface;

/**
 * The optional parts of the file text API: the redaction profile and the file access scopes.
 *
 * Both have a default (no profile, no scopes), so they sit in one value object and FileTextDomain
 * keeps four parameters.
 *
 * @spec openspec/specs/api-test-coverage/spec.md
 */
final readonly class FileTextOptions {
	/**
	 * Bundle the optional parts.
	 *
	 * @param RedactionProfileApplierInterface|null $profiles The redaction profile an anonymisation runs under.
	 * @param FileAccessScopes                      $scopes   The object rules for reading an object's file and adding one beside it.
	 *
	 * @spec openspec/specs/api-test-coverage/spec.md
	 */
	public function __construct(
		public ?RedactionProfileApplierInterface $profiles = null,
		public FileAccessScopes $scopes = new FileAccessScopes(),
	) {
	}//end __construct()
}//end class
