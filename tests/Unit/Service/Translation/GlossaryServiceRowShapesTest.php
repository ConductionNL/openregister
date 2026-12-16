<?php

/**
 * GlossaryService: the shapes a glossary search may return.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Translation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Translation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Translation\GlossaryService;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * Plain array rows are read as they are; rows that are neither an array nor
 * an entity are skipped; a do-not-translate term without translation applies.
 *
 * @covers \OCA\OpenRegister\Service\Translation\GlossaryService
 * @uses   \OCA\OpenRegister\Service\Translation\LanguagePair
 * @uses   \OCA\OpenRegister\Service\Translation\GlossaryMatch
 * @uses   \OCA\OpenRegister\Contract\RegisterSchemaSlugs
 * @uses \OCA\OpenRegister\Contract\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Contract\BulkSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectSelection
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\Contract\SearchOptions
 */
final class GlossaryServiceRowShapesTest extends TestCase {

	/**
	 * Array rows count, other values are skipped, and a do-not-translate term needs no translation.
	 *
	 * @return void
	 */
	public function testArrayRowsAreReadAndOtherValuesSkipped(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn(
			[
				['term' => 'gemeente', 'translation' => 'municipality', 'sourceLanguage' => 'nl', 'targetLanguage' => 'en'],
				['term' => 'OpenRegister', 'doNotTranslate' => true, 'sourceLanguage' => 'nl', 'targetLanguage' => 'en'],
				'not a row',
				new stdClass(),
				['term' => 'zaak', 'sourceLanguage' => 'nl', 'targetLanguage' => 'en'],
			]
		);
		$service = new GlossaryService(objects: $objects, logger: $this->createMock(LoggerInterface::class));

		$entries = $service->entriesFor(text: 'De gemeente gebruikt OpenRegister voor elke zaak.', pair: new LanguagePair('nl', 'en'));

		$this->assertSame(['OpenRegister', 'gemeente'], array_column($entries, 'term'));
		$this->assertTrue($entries[0]['doNotTranslate']);
		$this->assertSame('', $entries[0]['translation']);
	}//end testArrayRowsAreReadAndOtherValuesSkipped()
}//end class
