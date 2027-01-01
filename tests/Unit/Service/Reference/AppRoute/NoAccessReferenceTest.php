<?php

/**
 * Tests for NoAccessReference
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Service\Reference\AppRoute\NoAccessReference;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the "No access" card: a title and the link, no field of the target, the same for hidden and missing.
 */
#[CoversClass(NoAccessReference::class)]
final class NoAccessReferenceTest extends TestCase {

	/**
	 * The builder over translations that mark what they translated.
	 *
	 * @return NoAccessReference
	 */
	private function builder(): NoAccessReference {
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

		return new NoAccessReference(l10n: $l10n);
	}//end builder()

	/**
	 * The card has the translated title, the link as given and only the app in its rich object.
	 *
	 * @return void
	 */
	public function testTheCardCarriesNoFieldOfTheTarget(): void {
		$url       = 'https://cloud.example.com/apps/dossiq/cases/0b6f2c1e-3c2d-4a8f-9d2e-1f3a4b5c6d7e';
		$reference = $this->builder()->for(url: $url, appId: 'dossiq');

		self::assertSame(expected: 'nl:No access', actual: $reference->getTitle());
		self::assertSame(expected: $url, actual: $reference->getUrl());
		self::assertSame(expected: '', actual: (string)$reference->getDescription());
		self::assertNull(actual: $reference->getImageUrl());
		self::assertSame(expected: NoAccessReference::RICH_OBJECT_TYPE, actual: $reference->getRichObjectType());
		self::assertSame(expected: ['app' => 'dossiq'], actual: $reference->getRichObject());
	}//end testTheCardCarriesNoFieldOfTheTarget()

	/**
	 * A hidden target and a missing one give references that differ only in their url.
	 *
	 * @return void
	 */
	public function testHiddenAndMissingLookTheSame(): void {
		$hidden  = $this->builder()->for(url: 'https://cloud.example.com/apps/dossiq/cases/a', appId: 'dossiq')->jsonSerialize();
		$missing = $this->builder()->for(url: 'https://cloud.example.com/apps/dossiq/cases/b', appId: 'dossiq')->jsonSerialize();
		foreach (['id', 'link'] as $urlField) {
			unset($hidden['openGraphObject'][$urlField], $missing['openGraphObject'][$urlField]);
		}

		self::assertSame(expected: $hidden, actual: $missing);
	}//end testHiddenAndMissingLookTheSame()
}//end class
