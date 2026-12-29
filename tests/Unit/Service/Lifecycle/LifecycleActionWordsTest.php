<?php

/**
 * Tests for LifecycleActionWords: a declared action's label and description in the
 * reader's language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords
 */
final class LifecycleActionWordsTest extends TestCase {
	public function testTheLanguageComesFromTheFactory(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->once())->method('findLanguage')->with('openregister')->willReturn('nl');

		self::assertSame('nl', (new LifecycleActionWords(l10nFactory: $factory))->language());
	}

	public function testWithoutAFactoryTheLanguageIsEmpty(): void {
		self::assertSame('', (new LifecycleActionWords(l10nFactory: null))->language());
	}

	public function testTheLabelIsReadInTheReadersLanguage(): void {
		$words = new LifecycleActionWords(l10nFactory: null);

		self::assertSame('Oppakken', $words->label(spec: ['label' => ['en' => 'Take up', 'nl' => 'Oppakken']], language: 'nl'));
		self::assertSame('Close', $words->label(spec: ['label' => ' Close '], language: 'nl'));
		self::assertSame('', $words->label(spec: [], language: 'nl'));
	}

	public function testTheDescriptionIsNullWhenNoneIsDeclared(): void {
		$words = new LifecycleActionWords(l10nFactory: null);

		self::assertNull($words->description(spec: ['label' => 'Close'], language: 'en'));
		self::assertSame('Sluit de zaak', $words->description(spec: ['description' => ['nl' => 'Sluit de zaak', 'en' => 'Closes the case']], language: 'nl_NL'));
	}
}
