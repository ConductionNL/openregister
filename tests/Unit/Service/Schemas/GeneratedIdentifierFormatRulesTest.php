<?php

/**
 * GeneratedIdentifierFormatRules: a format that cannot produce a unique value is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use PHPUnit\Framework\Attributes\DataProvider;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierFormatRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Unknown placeholders, a missing {seq} and a yearly reset without {year} are refused; a renderable format passes.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierFormatRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
final class GeneratedIdentifierFormatRulesTest extends TestCase {

	/**
	 * Formats that can produce a unique value pass without a refusal.
	 *
	 * @return array<string, array{0: string, 1: string}> The format and the reset period.
	 */
	public static function renderableFormats(): array {
		return [
			'plain sequence'      => ['{seq}', GeneratedIdentifierDeclaration::RESET_NEVER],
			'padded with year'    => ['Z-{year}-{seq:5}', GeneratedIdentifierDeclaration::RESET_YEAR],
			'month without reset' => ['{month}/{seq:3}', GeneratedIdentifierDeclaration::RESET_NEVER],
		];
	}//end renderableFormats()

	/**
	 * A renderable format passes.
	 *
	 * @param string $format  The format.
	 * @param string $resetOn The reset period.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('renderableFormats')]
	public function testRenderableFormatPasses(string $format, string $resetOn): void {
		GeneratedIdentifierFormatRules::assertRenderable(format: $format, resetOn: $resetOn, path: 'p');

		$this->addToAssertionCount(1);
	}//end testRenderableFormatPasses()

	/**
	 * Formats that would collide, each with a fragment of its refusal.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The format, the reset period and the fragment.
	 */
	public static function collidingFormats(): array {
		return [
			'unknown placeholder' => ['Z-{day}-{seq}', GeneratedIdentifierDeclaration::RESET_NEVER, "unknown placeholder '{day}'"],
			'bad pad'             => ['Z-{seq:x}', GeneratedIdentifierDeclaration::RESET_NEVER, "unknown placeholder '{seq:x}'"],
			'no sequence'         => ['Z-{year}', GeneratedIdentifierDeclaration::RESET_NEVER, 'has no {seq} placeholder'],
			'yearly without year' => ['Z-{seq:5}', GeneratedIdentifierDeclaration::RESET_YEAR, 'does not render {year}'],
		];
	}//end collidingFormats()

	/**
	 * A format that would collide is refused with a message naming the annotation and the path.
	 *
	 * @param string $format   The format.
	 * @param string $resetOn  The reset period.
	 * @param string $fragment A fragment of the refusal.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('collidingFormats')]
	public function testCollidingFormatIsRefused(string $format, string $resetOn, string $fragment): void {
		try {
			GeneratedIdentifierFormatRules::assertRenderable(format: $format, resetOn: $resetOn, path: 'caseNumber');
			$this->fail('A colliding format was accepted.');
		} catch (GeneratedIdentifierException $e) {
			$this->assertStringContainsString($fragment, $e->getMessage());
			$this->assertStringContainsString(GeneratedIdentifierDeclaration::ANNOTATION, $e->getMessage());
			$this->assertStringContainsString("'caseNumber'", $e->getMessage());
		}
	}//end testCollidingFormatIsRefused()
}//end class
