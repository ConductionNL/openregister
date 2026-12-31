<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ObjectSlugSource's suffix and client-value side: the UTC
 * stamp from the time factory, the suffix base cut to leave room for the
 * stamp (no trailing dash), the anchored suffix check, and the client slug
 * normalisation and stored-value comparison.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
final class ObjectSlugSourceDirectTest extends TestCase {

	private function source(): ObjectSlugSource {
		$hydrator = $this->createMock(MetadataHydrationHandler::class);
		$hydrator->method('createSlug')->willReturnCallback(
			// No trimming here, so the source's own trim is what the test sees.
			static fn (string $text): string => str_replace(' ', '-', (string)preg_replace('/[^a-z0-9 ]/', '', strtolower($text)))
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-12-06 05:07:09', new DateTimeZone('Europe/Amsterdam')));
		return new ObjectSlugSource($hydrator, $time);
	}//end source()

	public function testTheStampIsUtcFromTheTimeFactory(): void {
		$zone = date_default_timezone_get();
		date_default_timezone_set('Europe/Amsterdam');
		try {
			$this->assertSame('20261206040709', $this->source()->currentStamp());
		} finally {
			date_default_timezone_set($zone);
		}

		$this->assertSame('vergunning-20261206040709', $this->source()->withSuffix('vergunning'));
		$this->assertSame('vergunning-20200101000000', $this->source()->withSuffix('vergunning', '20200101000000'));
	}//end testTheStampIsUtcFromTheTimeFactory()

	public function testTheSuffixBaseLeavesRoomForTheStamp(): void {
		$long = str_repeat('a', 300);
		$suffixed = $this->source()->withSuffix($long, '20261206040709');
		$this->assertSame(255, strlen($suffixed));
		$this->assertSame(str_repeat('a', 240).'-20261206040709', $suffixed);

		$dashAtCut = str_repeat('b', 238).'--tail';
		$this->assertSame(str_repeat('b', 238).'-20261206040709', $this->source()->withSuffix($dashAtCut, '20261206040709'));
	}//end testTheSuffixBaseLeavesRoomForTheStamp()

	public function testASuffixIsTheBasePlusFourteenDigits(): void {
		$source = $this->source();
		$this->assertTrue($source->isSuffixOf('vergunning-20261206040709', 'vergunning'));
		$this->assertFalse($source->isSuffixOf('vergunning-2026120604070', 'vergunning'));
		$this->assertFalse($source->isSuffixOf('vergunning-202612060407091', 'vergunning'));
		$this->assertFalse($source->isSuffixOf('xvergunning-20261206040709', 'vergunning'));
		$this->assertFalse($source->isSuffixOf('vergunning-20261206040709', 'vergunning.'));
		$this->assertTrue($source->isSuffixOf('a.b-20261206040709', 'a.b'));
		$this->assertFalse($source->isSuffixOf('axb-20261206040709', 'a.b'));

		$long = str_repeat('c', 300);
		$this->assertTrue($source->isSuffixOf($source->withSuffix($long), $long));
	}//end testASuffixIsTheBasePlusFourteenDigits()

	public function testTheClientSlugIsNormalisedOrDropped(): void {
		$source = $this->source();
		$this->assertNull($source->normaliseClient(null));
		$this->assertNull($source->normaliseClient('   '));
		$this->assertNull($source->normaliseClient('!!!'));
		$this->assertSame('mijn-zaak', $source->normaliseClient('  Mijn Zaak '));
		$this->assertSame(255, strlen((string)$source->normaliseClient(str_repeat('d', 300))));
	}//end testTheClientSlugIsNormalisedOrDropped()

	public function testOnlyARealChangeDiffersFromTheStoredSlug(): void {
		$source = $this->source();
		$this->assertFalse($source->differsFromStored(null, 'mijn-zaak'));
		$this->assertFalse($source->differsFromStored('', 'mijn-zaak'));
		$this->assertFalse($source->differsFromStored('mijn-zaak', 'mijn-zaak'));
		$this->assertFalse($source->differsFromStored('Mijn Zaak', 'mijn-zaak'));
		$this->assertFalse($source->differsFromStored('!!!', 'mijn-zaak'));
		$this->assertTrue($source->differsFromStored('Andere zaak', 'mijn-zaak'));
		// An unnormalised stored slug the client repeats as-is is no change.
		$this->assertFalse($source->differsFromStored('Mijn Zaak', 'Mijn Zaak'));
	}//end testOnlyARealChangeDiffersFromTheStoredSlug()
}//end class
