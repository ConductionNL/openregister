<?php

/**
 * Unit tests for the CodeRunAnswer value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\CodeRunAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What the code runner answered for one run. Every constructor argument is carried unchanged.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(CodeRunAnswer::class)]
final class CodeRunAnswerValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$items = [['json' => ['a' => 1]]];
		$logs = ['started'];
		$durationMs = 42;

		$value = new CodeRunAnswer(items: $items, logs: $logs, durationMs: $durationMs);

		$this->assertSame($items, $value->items);
		$this->assertSame($logs, $value->logs);
		$this->assertSame($durationMs, $value->durationMs);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
