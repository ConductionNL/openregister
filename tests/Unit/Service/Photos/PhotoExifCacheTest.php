<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A photo's EXIF is read on first view and cached per file and etag; GPS is dropped when the setting is on.
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Service\Photos\PhotoExifCache;
use OCA\OpenRegister\Service\Photos\PhotoExifReader;
use OCA\OpenRegister\Service\Photos\PhotoExifSources;
use OCA\OpenRegister\Service\Photos\PhotoExifStamp;
use OCA\OpenRegister\Service\Photos\PhotoExifStore;
use OCP\Files\File;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PhotoExifCache.
 */
#[CoversClass(PhotoExifCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Photos\ExifGpsStripper::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PhotoExifSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PhotoExifStamp::class)]
final class PhotoExifCacheTest extends TestCase {

	private const EXIF = ['Make' => 'Canon', 'GPSLatitude' => ['52/1', '5/1', '0/1'], 'GPSLatitudeRef' => 'N'];

	private PhotoExifStore&MockObject $store;

	private PhotoExifReader&MockObject $reader;

	private IAppConfig&MockObject $appConfig;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store     = $this->createMock(originalClassName: PhotoExifStore::class);
		$this->reader    = $this->createMock(originalClassName: PhotoExifReader::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
	}//end setUp()

	/**
	 * Scenario "EXIF extracted on first view": a miss reads the file and stores the EXIF at its etag.
	 *
	 * @return void
	 */
	public function testExifIsExtractedOnFirstView(): void {
		$this->gpsSetting(on: false);
		$this->store->method('find')->with(41)->willReturn(null);
		$this->reader->expects($this->once())->method('read')->willReturn(self::EXIF);
		$this->store->expects($this->once())->method('save')->with(new PhotoExifStamp(fileId: 41, etag: 'etag-1'), self::EXIF);

		$this->assertSame(expected: self::EXIF, actual: $this->cache()->exifOf(file: $this->file(id: 41, etag: 'etag-1')));
	}//end testExifIsExtractedOnFirstView()

	/**
	 * A second view of the unchanged file is answered from the cache, without reading the file.
	 *
	 * @return void
	 */
	public function testASecondViewIsAnsweredFromTheCache(): void {
		$this->gpsSetting(on: false);
		$this->store->method('find')->willReturn(['etag' => 'etag-1', 'exif' => ['Make' => 'Canon']]);
		$this->reader->expects($this->never())->method('read');
		$this->store->expects($this->never())->method('save');

		$this->assertSame(expected: ['Make' => 'Canon'], actual: $this->cache()->exifOf(file: $this->file(id: 41, etag: 'etag-1')));
	}//end testASecondViewIsAnsweredFromTheCache()

	/**
	 * A changed file (another etag) is read again and its row replaced.
	 *
	 * @return void
	 */
	public function testAChangedFileIsReadAgain(): void {
		$this->gpsSetting(on: false);
		$this->store->method('find')->willReturn(['etag' => 'etag-old', 'exif' => ['Make' => 'Nikon']]);
		$this->reader->expects($this->once())->method('read')->willReturn(['Make' => 'Canon']);
		$this->store->expects($this->once())->method('save')->with(new PhotoExifStamp(fileId: 41, etag: 'etag-2'), ['Make' => 'Canon']);

		$this->assertSame(expected: ['Make' => 'Canon'], actual: $this->cache()->exifOf(file: $this->file(id: 41, etag: 'etag-2')));
	}//end testAChangedFileIsReadAgain()

	/**
	 * Scenario "GPS strip setting removes GPS data": the stored EXIF holds no GPS, and the file is only read.
	 *
	 * @return void
	 */
	public function testTheGpsSettingKeepsGpsOutOfTheStoredExif(): void {
		$this->gpsSetting(on: true);
		$this->store->method('find')->willReturn(null);
		$this->reader->method('read')->willReturn(self::EXIF);
		$this->store->expects($this->once())->method('save')->with(new PhotoExifStamp(fileId: 41, etag: 'etag-1'), ['Make' => 'Canon']);
		$file = $this->file(id: 41, etag: 'etag-1');
		$file->expects($this->never())->method('putContent');

		$this->assertSame(expected: ['Make' => 'Canon'], actual: $this->cache()->exifOf(file: $file));
	}//end testTheGpsSettingKeepsGpsOutOfTheStoredExif()

	/**
	 * A row cached while the setting was off is served without GPS once it is on.
	 *
	 * @return void
	 */
	public function testARowCachedBeforeTheSettingIsServedWithoutGps(): void {
		$this->gpsSetting(on: true);
		$this->store->method('find')->willReturn(['etag' => 'etag-1', 'exif' => self::EXIF]);

		$this->assertSame(expected: ['Make' => 'Canon'], actual: $this->cache()->exifOf(file: $this->file(id: 41, etag: 'etag-1')));
	}//end testARowCachedBeforeTheSettingIsServedWithoutGps()

	/**
	 * Scenario "an earlier cached row is stripped in storage": the stored copy loses its GPS tags too, without reading the file.
	 *
	 * @return void
	 */
	public function testARowCachedBeforeTheSettingIsStrippedInStorage(): void {
		$this->gpsSetting(on: true);
		$this->store->method('find')->willReturn(['etag' => 'etag-1', 'exif' => self::EXIF]);
		$this->reader->expects($this->never())->method(constraint: 'read');
		$this->store->expects($this->once())->method(constraint: 'save')->with(new PhotoExifStamp(fileId: 41, etag: 'etag-1'), ['Make' => 'Canon']);

		$this->cache()->exifOf(file: $this->file(id: 41, etag: 'etag-1'));
	}//end testARowCachedBeforeTheSettingIsStrippedInStorage()

	/**
	 * A cached row that holds no GPS is not written again.
	 *
	 * @return void
	 */
	public function testAStrippedCachedRowIsNotWrittenAgain(): void {
		$this->gpsSetting(on: true);
		$this->store->method('find')->willReturn(['etag' => 'etag-1', 'exif' => ['Make' => 'Canon']]);
		$this->store->expects($this->never())->method('save');

		$this->assertSame(expected: ['Make' => 'Canon'], actual: $this->cache()->exifOf(file: $this->file(id: 41, etag: 'etag-1')));
	}//end testAStrippedCachedRowIsNotWrittenAgain()

	/**
	 * The setting is read from the app config, off by default.
	 *
	 * @return void
	 */
	public function testTheGpsSettingIsOffByDefault(): void {
		$this->appConfig->expects($this->once())->method('getValueBool')
			->with('openregister', PhotoExifCache::STRIP_GPS_KEY, false)
			->willReturnArgument(2);

		$this->assertFalse(condition: $this->cache()->stripsGps());
	}//end testTheGpsSettingIsOffByDefault()

	/**
	 * The cache under test.
	 *
	 * @return PhotoExifCache
	 */
	private function cache(): PhotoExifCache {
		return new PhotoExifCache(sources: new PhotoExifSources(store: $this->store, reader: $this->reader), appConfig: $this->appConfig);
	}//end cache()

	/**
	 * Set the GPS setting.
	 *
	 * @param bool $on Whether GPS is stripped.
	 *
	 * @return void
	 */
	private function gpsSetting(bool $on): void {
		$this->appConfig->method('getValueBool')->willReturn($on);
	}//end gpsSetting()

	/**
	 * A photo file.
	 *
	 * @param int    $id   The file id.
	 * @param string $etag The etag.
	 *
	 * @return File&MockObject
	 */
	private function file(int $id, string $etag): File&MockObject {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getEtag')->willReturn($etag);

		return $file;
	}//end file()
}//end class
