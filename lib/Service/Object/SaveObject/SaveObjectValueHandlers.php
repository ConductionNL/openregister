<?php

/**
 * The handlers that transform stored values: translations and field encryption.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Kernel\Contracts\Core\DerivedTranslationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SourceLanguagesInterface;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;

/**
 * The handlers that transform stored values: translations and field encryption.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class SaveObjectValueHandlers {
	/**
	 * Bundle the collaborators.
	 *
	 * @param TranslationHandlerInterface           $translationHandler           Handler for translation operations.
	 * @param SourceLanguagesInterface     $sourceLanguages              Resolves a translatable property's source language.
	 * @param DerivedTranslationsInterface $translationStatus            Marks the translations derived from a changed source value.
	 * @param ?FieldEncryptionHandler      $fieldEncryption              Field-level encryption handler.
	 * @param ?ExpiryRequestInterface      $expiry                       Stamps a requested expiry where the schema declares one.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly TranslationHandlerInterface $translationHandler,
		public readonly SourceLanguagesInterface $sourceLanguages,
		public readonly DerivedTranslationsInterface $translationStatus,
		public readonly ?FieldEncryptionHandler $fieldEncryption = null,
		public readonly ?ExpiryRequestInterface $expiry = null,
	) {
	}//end __construct()
}//end class
