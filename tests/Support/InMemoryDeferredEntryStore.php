<?php

/**
 * A DeferredEntryStore over an in-memory app data folder, for unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\TestCase;

/**
 * Builds the real store on a folder whose files live in an array.
 */
final class InMemoryDeferredEntryStore {
	/**
	 * The stored files by name.
	 *
	 * @var array<string, string>
	 */
	public array $files = [];

	/**
	 * Whether writing a file throws.
	 *
	 * @var boolean
	 */
	public bool $failWrites = false;

	/**
	 * The store under test.
	 *
	 * @var DeferredEntryStore
	 */
	public DeferredEntryStore $store;

	/**
	 * Build the store on mocks made by the given test case.
	 *
	 * @param TestCase $test The test case that makes the mocks.
	 */
	public function __construct(TestCase $test) {
		$mock = (fn (string $class) => $this->createMock($class));
		$folder = $mock->call($test, ISimpleFolder::class);
		$folder->method('newFile')->willReturnCallback(
			function (string $name, $content = null) use ($mock, $test): ISimpleFile {
				if ($this->failWrites === true) {
					throw new \RuntimeException('disk full');
				}

				$this->files[$name] = (string)$content;
				return $mock->call($test, ISimpleFile::class);
			}
		);
		$folder->method('getFile')->willReturnCallback(
			function (string $name) use ($mock, $test): ISimpleFile {
				if (array_key_exists($name, $this->files) === false) {
					throw new NotFoundException($name);
				}

				$file = $mock->call($test, ISimpleFile::class);
				$file->method('getContent')->willReturn($this->files[$name]);
				$file->method('delete')->willReturnCallback(function () use ($name): void {
					unset($this->files[$name]);
				});
				return $file;
			}
		);
		$appData = $mock->call($test, IAppData::class);
		$appData->method('getFolder')->willReturn($folder);
		$factory = $mock->call($test, IAppDataFactory::class);
		$factory->method('get')->willReturn($appData);

		$this->store = new DeferredEntryStore(appDataFactory: $factory);
	}//end __construct()
}//end class
