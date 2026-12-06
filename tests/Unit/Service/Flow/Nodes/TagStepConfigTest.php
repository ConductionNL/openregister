<?php

/**
 * A tag step's configuration: its action, tag, object, colour and whether it may create the tag.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\TagStepConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Unit tests for TagStepConfig.
 */
class TagStepConfigTest extends TestCase {

	/**
	 * A complete add and a minimal remove pass.
	 *
	 * @return void
	 */
	public function testAWellFormedStepPasses(): void {
		$config = $this->config();

		$config->validate(config: ['operation' => 'add', 'tag' => 'Spoed', 'uuid' => '{{uuid}}', 'color' => '#D94C3D']);
		$config->validate(config: ['operation' => 'remove', 'tag' => 'Spoed']);

		$this->addToAssertionCount(count: 2);
	}//end testAWellFormedStepPasses()

	/**
	 * Each malformed configuration is refused with its own sentence.
	 *
	 * @param array<string, mixed> $step    The step configuration.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedStepIsRefused(array $step, string $message): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: $message);

		$this->config()->validate(config: $step);
	}//end testAMalformedStepIsRefused()

	/**
	 * The malformed configurations.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function malformed(): array {
		$action = 'A tag step\'s action must be "add" or "remove".';
		$tag    = 'A tag step needs the name of a tag.';

		return [
			'no action' => [['tag' => 'Spoed'], $action],
			'unknown action' => [['operation' => 'toggle', 'tag' => 'Spoed'], $action],
			'action in capitals' => [['operation' => 'ADD', 'tag' => 'Spoed'], $action],
			'no tag' => [['operation' => 'add'], $tag],
			'blank tag' => [['operation' => 'add', 'tag' => '  '], $tag],
			'tag not text' => [['operation' => 'add', 'tag' => ['Spoed']], $tag],
			'object not text' => [['operation' => 'add', 'tag' => 'Spoed', 'uuid' => 12], 'A tag step\'s object must be text.'],
			'colour not hex' => [['operation' => 'add', 'tag' => 'Spoed', 'color' => 'red'], 'A tag step\'s colour must be six hex digits, such as d94c3d.'],
		];
	}//end malformed()

	/**
	 * A colour is six hex digits, answered lower-case without the hash; none means no colour.
	 *
	 * @return void
	 */
	public function testTheColourIsNormalised(): void {
		$config = $this->config();

		$this->assertSame(expected: 'd94c3d', actual: $config->colour(config: ['color' => '#D94C3D']));
		$this->assertSame(expected: 'a1b2c3', actual: $config->colour(config: ['color' => 'a1b2c3']));
		$this->assertNull(actual: $config->colour(config: []));
		$this->assertNull(actual: $config->colour(config: ['color' => '']));

		foreach (['#abc', 'abcdefa', 'ggg000', 123456, "d94c3d\n", '##d94c3d'] as $colour) {
			try {
				$config->colour(config: ['color' => $colour]);
				$this->fail(message: 'Accepted colour ' . var_export($colour, true));
			} catch (UnexpectedValueException $refused) {
				$this->addToAssertionCount(count: 1);
			}
		}
	}//end testTheColourIsNormalised()

	/**
	 * A step may create a missing tag unless it switches that off.
	 *
	 * @return void
	 */
	public function testAStepMayCreateUnlessSwitchedOff(): void {
		$config = $this->config();

		$this->assertTrue(condition: $config->mayCreate(config: []));
		$this->assertTrue(condition: $config->mayCreate(config: ['createIfMissing' => true]));
		$this->assertTrue(condition: $config->mayCreate(config: ['createIfMissing' => 'ja']));
		foreach ([false, 0, '0', 'false'] as $off) {
			$this->assertFalse(condition: $config->mayCreate(config: ['createIfMissing' => $off]), message: var_export($off, true));
		}
	}//end testAStepMayCreateUnlessSwitchedOff()

	/**
	 * The configuration reader with an untranslated l10n.
	 *
	 * @return TagStepConfig
	 */
	private function config(): TagStepConfig {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return new TagStepConfig(l10n: $l10n);
	}//end config()
}//end class
