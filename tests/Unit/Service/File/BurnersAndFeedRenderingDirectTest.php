<?php

/**
 * Direct tests for ImageBurner::burnPdfPages, ImageRedactionService::burnOfficeMedia and
 * ObjectCalendarFeedRendering::eventBuilder.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Service\Calendar\IcalendarWriter;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedRendering;
use OCA\OpenRegister\Service\Calendar\ObjectDateEventBuilder;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRedactionRecords;
use OCA\OpenRegister\Service\File\ImageRedactionService;
use OCA\OpenRegister\Service\File\ImageRedactionTools;
use OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\OcrWordLocator;
use OCA\OpenRegister\Service\File\OfficeMediaBurner;
use OCP\IDateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\File\ImageBurner::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\ImageRedactionService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedRendering::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeMediaBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionNotBurnableException::class)]
#[UsesClass(\OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionTools::class)]
final class BurnersAndFeedRenderingDirectTest extends TestCase {

	/**
	 * Bytes that are no PDF are refused by name, never passed through unburned.
	 *
	 * @return void
	 */
	public function testBurnPdfPagesRefusesBytesThatAreNoPdf(): void {
		try {
			(new ImageBurner())->burnPdfPages(bytes: 'not a pdf', regions: [], fileName: 'besluit.pdf');
			$this->fail('bytes that are no PDF were burned');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString('besluit.pdf', $e->getMessage());
			$this->assertStringContainsString('corrupt or encrypted', $e->getMessage());
		}
	}//end testBurnPdfPagesRefusesBytesThatAreNoPdf()

	/**
	 * An injected media burner receives the call as given and its answer is returned.
	 *
	 * @return void
	 */
	public function testBurnOfficeMediaUsesTheInjectedMediaBurner(): void {
		$regions = [['page' => 1, 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]];
		$media   = $this->createMock(OfficeMediaBurner::class);
		$media->expects($this->once())->method('burn')
			->with('docx-bytes', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $regions, 'brief.docx')
			->willReturn('burned-bytes');

		$service = $this->redaction(media: $media);

		$this->assertSame(
			'burned-bytes',
			$service->burnOfficeMedia(
				bytes: 'docx-bytes',
				mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				regions: $regions,
				fileName: 'brief.docx'
			)
		);
	}//end testBurnOfficeMediaUsesTheInjectedMediaBurner()

	/**
	 * Without an injected media burner the default one answers, and refuses a type it has no media folder for.
	 *
	 * @return void
	 */
	public function testBurnOfficeMediaWithoutAnInjectedBurnerRefusesAnUnknownType(): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('text/plain files have no media folder');

		$this->redaction(media: null)->burnOfficeMedia(bytes: 'x', mimeType: 'text/plain', regions: [], fileName: 'notitie.txt');
	}//end testBurnOfficeMediaWithoutAnInjectedBurnerRefusesAnUnknownType()

	/**
	 * The event builder is fetched from the container once, on first use, and reused.
	 *
	 * @return void
	 */
	public function testEventBuilderIsFetchedOnceAndReused(): void {
		$builder   = $this->createMock(ObjectDateEventBuilder::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(ObjectDateEventBuilder::class)->willReturn($builder);

		$rendering = new ObjectCalendarFeedRendering(
			dateTimeZone: $this->createMock(IDateTimeZone::class),
			container: $container,
			writer: $this->createMock(IcalendarWriter::class)
		);

		$this->assertSame($builder, $rendering->eventBuilder());
		$this->assertSame($builder, $rendering->eventBuilder());
	}//end testEventBuilderIsFetchedOnceAndReused()

	/**
	 * The redaction service with mocked readers and the given media burner.
	 *
	 * @param OfficeMediaBurner|null $media The media burner, or null for the default.
	 *
	 * @return ImageRedactionService
	 */
	private function redaction(?OfficeMediaBurner $media): ImageRedactionService {
		return new ImageRedactionService(
			records: new ImageRedactionRecords(
				chunks: $this->createMock(ChunkSourceReaderInterface::class),
				relations: $this->createMock(EntityRelationMapperInterface::class),
				entities: $this->createMock(GdprEntityMapperInterface::class)
			),
			tools: new ImageRedactionTools(
				detectors: $this->createMock(ImageRegionDetectorRegistry::class),
				locator: $this->createMock(OcrWordLocator::class),
				burner: new ImageBurner(),
				media: $media
			)
		);
	}//end redaction()
}//end class
