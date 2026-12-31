<?php

/**
 * The listing entry GitLabHandler builds for a configuration file: info first, then x-openregister, then the defaults.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Characterisation of GitLabHandler::fileEntry().
 */
class GitLabHandlerFileEntryTest extends TestCase {

	/**
	 * The entry for a file.
	 *
	 * @param array<string, mixed> $item       The tree item.
	 * @param array<string, mixed> $configData The decoded file.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function entryOf(array $item, array $configData): array {
		$method = new ReflectionMethod(GitLabHandler::class, 'fileEntry');

		return $method->invoke(null, $item, $configData);
	}//end entryOf()

	/**
	 * A file with no metadata is named by its path and takes the defaults.
	 *
	 * @return void
	 */
	public function testAFileWithoutMetadataTakesTheDefaults(): void {
		$entry = $this->entryOf(['path' => 'configs/pets.json'], []);

		self::assertSame('configs/pets.json', $entry['path']);
		self::assertNull($entry['id']);
		self::assertSame(
			['title' => 'pets.json', 'description' => '', 'version' => '1.0.0', 'app' => null, 'type' => 'manual'],
			$entry['config']
		);
	}//end testAFileWithoutMetadataTakesTheDefaults()

	/**
	 * Info wins over x-openregister; x-openregister fills what info lacks and names the app and type.
	 *
	 * @return void
	 */
	public function testInfoWinsOverXOpenregister(): void {
		$entry = $this->entryOf(
			['path' => 'a.json', 'id' => 'abc'],
			[
				'info' => ['title' => 'From info', 'version' => '2.0.0'],
				'x-openregister' => ['title' => 'From x', 'description' => 'Described', 'version' => '9.9.9', 'app' => 'pets', 'type' => 'app'],
			]
		);

		self::assertSame('abc', $entry['id']);
		self::assertSame(
			['title' => 'From info', 'description' => 'Described', 'version' => '2.0.0', 'app' => 'pets', 'type' => 'app'],
			$entry['config']
		);
	}//end testInfoWinsOverXOpenregister()
}//end class
