<?php

/**
 * Unit tests for the `score` block of a coded-property declaration arriving as
 * an object, the shape a decoded JSON schema hands over.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Vocabulary
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Vocabulary;

use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration;
use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclarationFactory;
use OCA\OpenRegister\Service\Vocabulary\CodedNarrowing;
use OCA\OpenRegister\Service\Vocabulary\CodedValueRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CodedPropertyDeclarationFactory::class)]
#[UsesClass(CodedValueRules::class)]
#[UsesClass(CodedPropertyDeclaration::class)]
#[UsesClass(CodedNarrowing::class)]
final class CodedPropertyDeclarationScoreObjectTest extends TestCase {

	public function testAnObjectScoreBlockNamesItsProperty(): void {
		$declaration = (new CodedPropertyDeclarationFactory())->fromProperty(
			property: [CodedPropertyDeclaration::ANNOTATION => ['scheme' => 'https://example.org/s', 'score' => (object) ['property' => ' totaal ']]]
		);

		$this->assertNotNull($declaration);
		$this->assertSame('totaal', $declaration->scoreProperty);
	}//end testAnObjectScoreBlockNamesItsProperty()
}//end class
