<?php

/**
 * Unit tests for the party profile loader.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\PartyProfiles;
use PHPUnit\Framework\TestCase;

/**
 * PartyProfilesTest.
 */
class PartyProfilesTest extends TestCase {

	/**
	 * A scratch directory holding profile files.
	 *
	 * @var string
	 */
	private string $directory;


	/**
	 * Create the scratch directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->directory = sys_get_temp_dir().'/party-profiles-'.bin2hex(random_bytes(4));
		mkdir($this->directory);
	}//end setUp()


	/**
	 * Remove the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ((glob($this->directory.'/*') ?: []) as $file) {
			unlink($file);
		}

		rmdir($this->directory);
	}//end tearDown()


	/**
	 * A profile file with properties is loaded under its name.
	 *
	 * @return void
	 */
	public function testLoadsAProfileByName(): void {
		file_put_contents($this->directory.'/person-nl.json', json_encode(['properties' => ['firstName' => ['type' => 'string']]]));

		$profile = (new PartyProfiles(directory: $this->directory))->find('person-nl');

		self::assertNotNull($profile);
		self::assertSame('person-nl', $profile->name());
		self::assertSame(['firstName' => ['type' => 'string']], $profile->properties());
	}//end testLoadsAProfileByName()


	/**
	 * An unknown profile is null.
	 *
	 * @return void
	 */
	public function testUnknownProfileIsNull(): void {
		self::assertNull((new PartyProfiles(directory: $this->directory))->find('nope'));
	}//end testUnknownProfileIsNull()


	/**
	 * A name that is not lower-case words joined by hyphens never reaches the file system.
	 *
	 * @return void
	 */
	public function testNamesThatCouldEscapeTheDirectoryAreRefused(): void {
		file_put_contents(dirname($this->directory).'/escape.json', json_encode(['properties' => []]));
		$profiles = new PartyProfiles(directory: $this->directory);

		try {
			self::assertNull($profiles->find('../escape'));
			self::assertNull($profiles->find('a/b'));
			self::assertNull($profiles->find('Upper'));
			self::assertNull($profiles->find('trailing-'));
			self::assertNull($profiles->find(''));
		} finally {
			unlink(dirname($this->directory).'/escape.json');
		}
	}//end testNamesThatCouldEscapeTheDirectoryAreRefused()


	/**
	 * A file that is not JSON, or has no properties array, is null.
	 *
	 * @return void
	 */
	public function testMalformedProfileFilesAreNull(): void {
		file_put_contents($this->directory.'/broken.json', '{not json');
		file_put_contents($this->directory.'/empty.json', json_encode(['title' => 'x']));
		file_put_contents($this->directory.'/scalar.json', json_encode(['properties' => 'x']));
		$profiles = new PartyProfiles(directory: $this->directory);

		self::assertNull($profiles->find('broken'));
		self::assertNull($profiles->find('empty'));
		self::assertNull($profiles->find('scalar'));
	}//end testMalformedProfileFilesAreNull()
}//end class
