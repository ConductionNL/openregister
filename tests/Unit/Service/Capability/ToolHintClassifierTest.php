<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of a capability helper (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolHintClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether a tool writes: its declared scope first, then its destructive hint,
 * then its read-only hint, else unknown.
 */
class ToolHintClassifierTest extends TestCase {

	/**
	 * Descriptors and the verdict each must get.
	 *
	 * @return array<string, array{array<string, mixed>, ?bool}>
	 */
	public static function descriptors(): array {
		return [
			'an update scope writes' => [['scope' => 'update'], true],
			'a delete scope writes, whatever the hints say' => [['scope' => 'delete', 'readOnlyHint' => true], true],
			'a write verb is matched exactly' => [['scope' => 'Update', 'readOnlyHint' => true], false],
			'a read scope does not write, whatever the hints say' => [['scope' => 'read', 'destructiveHint' => true], false],
			'a destructive hint writes' => [['destructiveHint' => true], true],
			'a non-destructive hint does not write, before the read-only hint' => [['destructiveHint' => false, 'readOnlyHint' => false], false],
			'a read-only hint does not write' => [['readOnlyHint' => true], false],
			'a not-read-only hint writes' => [['readOnlyHint' => false], true],
			'a hint that is not a boolean is no hint' => [['destructiveHint' => 'yes', 'readOnlyHint' => 1], null],
			'a scope that is not a string is no scope' => [['scope' => ['update'], 'readOnlyHint' => true], false],
			'nothing declared is unknown' => [[], null],
		];
	}//end descriptors()

	/**
	 * Each descriptor gets its verdict.
	 *
	 * @param array<string, mixed> $descriptor The tool descriptor.
	 * @param bool|null            $writes     The expected verdict.
	 *
	 * @return void
	 */
	#[DataProvider('descriptors')]
	public function testClassifiesTheTool(array $descriptor, ?bool $writes): void {
		$this->assertSame(expected: $writes, actual: (new ToolHintClassifier())->classify(descriptor: $descriptor));
	}//end testClassifiesTheTool()
}//end class
