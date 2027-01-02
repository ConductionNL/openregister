<?php

/**
 * One refusal message in the caller's language: the catalogue, the templates and the locations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Middleware\ErrorMessageTranslator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ErrorMessageTranslator::class)]
final class ErrorMessageTranslatorTest extends TestCase {

	/**
	 * A translator whose catalogue holds these Dutch wordings; any other key comes back as given.
	 *
	 * @param array<string, string> $catalogue English key to Dutch wording, with `%s` where a value goes.
	 */
	private function translator(array $catalogue): ErrorMessageTranslator {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf(($catalogue[$text] ?? $text), $parameters)
		);

		return new ErrorMessageTranslator(l10n: $l10n);
	}

	public function testACatalogueKeyIsTranslated(): void {
		$translator = $this->translator(['Object not found' => 'Object niet gevonden']);

		$this->assertSame('Object niet gevonden', $translator->translated(message: 'Object not found'));
	}

	public function testAnUnknownMessageStaysAsItIs(): void {
		$this->assertSame('Something unheard of', $this->translator([])->translated(message: 'Something unheard of'));
		$this->assertSame('', $this->translator([])->translated(message: ''));
	}

	public function testAMessageBuiltFromATemplateIsTranslatedWithItsValue(): void {
		$translator = $this->translator(['Party "%s" cannot be its own parent' => 'Partij "%s" kan niet haar eigen ouder zijn']);

		$this->assertSame('Partij "acme" kan niet haar eigen ouder zijn', $translator->translated(message: 'Party "acme" cannot be its own parent'));
	}

	public function testALocatedTemplateTranslatesItsLocation(): void {
		$translator = $this->translator(
			[
				"Invalid authorization action '%s' in %s. Must be one of: %s" => "Ongeldige autorisatieactie '%s' in %s. Kies uit: %s",
				"property '%s'" => "eigenschap '%s'",
			]
		);

		$this->assertSame(
			"Ongeldige autorisatieactie 'fly' in eigenschap 'name'. Kies uit: read, update",
			$translator->translated(message: "Invalid authorization action 'fly' in property 'name'. Must be one of: read, update")
		);
	}

	public function testABareSchemaLocationIsItsOwnKey(): void {
		$translator = $this->translator(
			[
				"Invalid authorization action '%s' in %s. Must be one of: %s" => "Ongeldige autorisatieactie '%s' in %s. Kies uit: %s",
				'schema' => 'schema (nl)',
			]
		);

		$this->assertSame(
			"Ongeldige autorisatieactie 'fly' in schema (nl). Kies uit: read",
			$translator->translated(message: "Invalid authorization action 'fly' in schema. Must be one of: read")
		);
	}

	public function testAFailingTranslatorLeavesTheMessage(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willThrowException(new RuntimeException('catalogue broken'));
		$translator = new ErrorMessageTranslator(l10n: $l10n);

		$this->assertSame('Object not found', $translator->translated(message: 'Object not found'));
		$this->assertSame('Party "acme" cannot be its own parent', $translator->fromTemplateSafely(message: 'Party "acme" cannot be its own parent'));
	}
}
