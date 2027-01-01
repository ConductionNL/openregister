<?php

/**
 * The translation rows and the object reader (for a schema's translatable properties) of the translation services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;

/**
 * The translation rows and the object reader (for a schema's translatable properties) of the translation services.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationStores {
	/**
	 * Bundle the collaborators.
	 *
	 * @param TranslationMapperInterface $translationMapper Translation row mapper.
	 * @param ObjectReaderInterface      $objectReader      Names a schema's translatable properties.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function __construct(
		public readonly TranslationMapperInterface $translationMapper,
		public readonly ObjectReaderInterface $objectReader,
	) {
	}//end __construct()
}//end class
