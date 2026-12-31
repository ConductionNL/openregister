<?php

/**
 * The property vocabulary accepts both index switches of the property editor.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-property-editor-offers-both-index-kinds
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * `indexed` and `searchable` are vocabulary keys; a key beside them that is not still refuses.
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\CodedChoiceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ErrorMessagesDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertySourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyTitles::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SemanticReferenceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclarationFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
final class PropertyIndexFlagsTest extends TestCase {

	/**
	 * Both switches, on or off, pass the vocabulary.
	 *
	 * @return void
	 */
	public function testBothIndexSwitchesAreAcceptedOnAProperty(): void {
		self::assertTrue(
			(new PropertyValidatorHandler())->validateProperty(property: ['type' => 'string', 'indexed' => true, 'searchable' => true])
		);
		self::assertTrue(
			(new PropertyValidatorHandler())->validateProperty(property: ['type' => 'string', 'indexed' => false, 'searchable' => false])
		);
	}//end testBothIndexSwitchesAreAcceptedOnAProperty()

	/**
	 * Accepting them did not open the vocabulary: a made-up key beside them is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownKeyBesideThemIsStillRefused(): void {
		$this->expectException(PropertyVocabularyException::class);
		$this->expectExceptionMessage("'textIndexed'");

		(new PropertyValidatorHandler())->validateProperty(property: ['type' => 'string', 'searchable' => true, 'textIndexed' => true]);
	}//end testAnUnknownKeyBesideThemIsStillRefused()
}//end class
