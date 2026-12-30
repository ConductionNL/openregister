<?php
/**
 * RegisterLanguagesInterface: the languages a Register is kept in.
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
 * The languages a register is kept in: its default language and whether it offers one. One role of
 * RegisterInterface, which extends it, implemented by \OCA\OpenRegister\Db\Register.
 */
interface RegisterLanguagesInterface {

	/**
	 * Get the default language for this register.
	 *
	 * The default language is the first element in the languages array.
	 * Falls back to 'nl' if no languages are configured.
	 *
	 * @return string The default language code (BCP 47)
	 */
	public function getDefaultLanguage(): string;

	/**
	 * Check if a language is available for this register.
	 *
	 * @param string $language The language code to check
	 *
	 * @return bool True if the language is available
	 */
	public function hasLanguage(string $language): bool;
}//end interface
