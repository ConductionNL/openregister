<?php

/**
 * TextExtractionSources: the stores TextExtractionService reads its sources from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureStoreInterface;

/**
 * Where text is extracted from (files, archive members and objects), and where
 * the signature of each extracted text is kept.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final class TextExtractionSources {
	/**
	 * Bundle the source stores.
	 *
	 * @param TextExtractionStorage            $storage    The file and database stores.
	 * @param TextExtractionObjects            $objects    The object, schema and register mappers.
	 * @param ArchiveTextExtractor|null        $archives   Reads zip members; null leaves archives unopened.
	 * @param TextSignatureStoreInterface|null $signatures The text signatures of extracted files (TextSignatureStore).
	 */
	public function __construct(
		public readonly TextExtractionStorage $storage,
		public readonly TextExtractionObjects $objects,
		public readonly ?ArchiveTextExtractor $archives = null,
		public readonly ?TextSignatureStoreInterface $signatures = null,
	) {
	}//end __construct()
}//end class
