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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords::class)]
final class LifecycleActionWordsTest extends TestCase {
	public function testTheLanguageComesFromTheFactory(): void {
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->expects($this->once())->method('findLanguage')->with('openregister')->willReturn('nl');

		self::assertSame(expected: 'nl', actual: (new LifecycleActionWords(l10nFactory: $factory))->language());
	}

	public function testWithoutAFactoryTheLanguageIsEmpty(): void {
		self::assertSame(expected: '', actual: (new LifecycleActionWords(l10nFactory: null))->language());
	}

	public function testTheLabelIsReadInTheReadersLanguage(): void {
		$words = new LifecycleActionWords(l10nFactory: null);

		self::assertSame(expected: 'Oppakken', actual: $words->label(spec: ['label' => ['en' => 'Take up', 'nl' => 'Oppakken']], language: 'nl'));
		self::assertSame(expected: 'Close', actual: $words->label(spec: ['label' => ' Close '], language: 'nl'));
		self::assertSame(expected: '', actual: $words->label(spec: [], language: 'nl'));
	}

	public function testTheDescriptionIsNullWhenNoneIsDeclared(): void {
		$words = new LifecycleActionWords(l10nFactory: null);

		self::assertNull(actual: $words->description(spec: ['label' => 'Close'], language: 'en'));
		self::assertSame(expected: 'Sluit de zaak', actual: $words->description(spec: ['description' => ['nl' => 'Sluit de zaak', 'en' => 'Closes the case']], language: 'nl_NL'));
	}
}
