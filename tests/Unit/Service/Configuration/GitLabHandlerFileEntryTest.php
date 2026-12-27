<?php

/**
 * GitLabHandler::fileEntry: where a configuration file is and what it says about itself.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * GitLabHandler::fileEntry.
 */
class GitLabHandlerFileEntryTest extends TestCase {

	/**
	 * @param array<string, mixed> $item       The tree entry.
	 * @param array<string, mixed> $configData The parsed configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(array $item, array $configData): array {
		$method = new ReflectionMethod(GitLabHandler::class, 'fileEntry');
		return $method->invoke(null, $item, $configData);
	}

	public function testInfoIsPreferredOverXOpenregister(): void {
		$entry = self::entry(
			['path' => 'cfg/cases.json', 'id' => 'abc'],
			[
				'info' => ['title' => 'Cases', 'description' => 'Case config', 'version' => '2.1.0'],
				'x-openregister' => ['title' => 'Other', 'description' => 'Other', 'version' => '9', 'app' => 'dossiq', 'type' => 'app'],
			]
		);

		$this->assertSame(
			[
				'path' => 'cfg/cases.json',
				'id' => 'abc',
				'config' => ['title' => 'Cases', 'description' => 'Case config', 'version' => '2.1.0', 'app' => 'dossiq', 'type' => 'app'],
			],
			$entry
		);
	}

	public function testXOpenregisterFillsWhatInfoLeavesOut(): void {
		$entry = self::entry(
			['path' => 'a.json'],
			['x-openregister' => ['title' => 'X title', 'description' => 'X desc', 'version' => '3.0.0']]
		);

		$this->assertNull($entry['id']);
		$this->assertSame(['title' => 'X title', 'description' => 'X desc', 'version' => '3.0.0', 'app' => null, 'type' => 'manual'], $entry['config']);
	}

	public function testDefaultsApplyWhenTheFileSaysNothing(): void {
		$entry = self::entry(['path' => 'dir/sub/plain.json', 'id' => 'z'], []);

		$this->assertSame(['title' => 'plain.json', 'description' => '', 'version' => '1.0.0', 'app' => null, 'type' => 'manual'], $entry['config']);
	}
}//end class
