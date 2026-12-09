<?php

/**
 * DocumentStoreRootInterface: where the managed document store lives, for areas outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The root folder path of the managed document store in the openregister account's home.
 *
 * Bound to \OCA\OpenRegister\Service\File\DocumentStore, which reads and guards the setting.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface DocumentStoreRootInterface {

	/**
	 * The root when none is configured; the only place lib/ spells it out.
	 *
	 * @var string
	 */
	public const DEFAULT_ROOT = 'Open Registers';

	/**
	 * The store's root folder path; the default when the setting is empty or escapes the home.
	 *
	 * @return string The root, without leading or trailing slashes.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function root(): string;
}//end interface
