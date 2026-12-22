<?php

/**
 * Direct test of how an action's secret inputs are redacted from a run's step log.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use PHPUnit\Framework\TestCase;

/**
 * Pins (new ObjectActionSecrets())->redactLog() and redactItems().
 */
class ObjectActionSecretsRedactLogTest extends TestCase {

	/**
	 * The held secrets' reference.
	 *
	 * @var string
	 */
	private string $ref;

	/**
	 * Hold one secret input, `apiKey`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->ref = (new ObjectActionSecrets())->hold(['apiKey' => 'sk-live-123456']);
	}//end setUp()

	/**
	 * Release the held secrets.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new ObjectActionSecrets())->release($this->ref);
	}//end tearDown()

	/**
	 * An item whose inputs carry the secret and an ordinary value.
	 *
	 * @return array<string, mixed> The item.
	 */
	private static function item(): array {
		return ['json' => ['inputs' => ['apiKey' => 'sk-live-123456', 'reason' => 'renewal'], 'title' => 'Zaak 1']];
	}//end item()

	/**
	 * Secret inputs are redacted on both sides of every step; everything else stays.
	 *
	 * @return void
	 */
	public function testBothSidesOfEveryStepAreRedacted(): void {
		$log = [
			['node' => 'n1', 'input' => ['items' => [self::item()]], 'output' => ['items' => [self::item(), 'not an item']]],
			['node' => 'n2', 'output' => ['items' => [['json' => ['title' => 'no inputs']]]]],
			['node' => 'n3', 'input' => ['count' => 1]],
			'not an entry',
		];

		$redacted = (new ObjectActionSecrets())->redactLog(log: $log, ref: $this->ref);

		$expected = ['json' => ['inputs' => ['apiKey' => ObjectActionSecrets::REDACTED, 'reason' => 'renewal'], 'title' => 'Zaak 1']];
		$this->assertSame([$expected], $redacted[0]['input']['items']);
		$this->assertSame([$expected, 'not an item'], $redacted[0]['output']['items']);
		$this->assertSame($log[1], $redacted[1]);
		$this->assertSame($log[2], $redacted[2]);
		$this->assertSame('not an entry', $redacted[3]);
		$this->assertStringNotContainsString('sk-live', json_encode($redacted));
	}//end testBothSidesOfEveryStepAreRedacted()

	/**
	 * Without held secrets, or once released, the log is left as it is.
	 *
	 * @return void
	 */
	public function testNoHeldSecretsLeaveTheLog(): void {
		$log = [['input' => ['items' => [self::item()]]]];

		$this->assertSame($log, (new ObjectActionSecrets())->redactLog(log: $log, ref: 'unknown-ref'));
		$this->assertSame($log, (new ObjectActionSecrets())->redactLog(log: $log, ref: null));

		$released = (new ObjectActionSecrets())->hold(['apiKey' => 'x']);
		(new ObjectActionSecrets())->release($released);
		$this->assertSame($log, (new ObjectActionSecrets())->redactLog(log: $log, ref: $released));
	}//end testNoHeldSecretsLeaveTheLog()

	/**
	 * A secret name absent from an item's inputs is not added to them.
	 *
	 * @return void
	 */
	public function testAbsentSecretsAreNotAdded(): void {
		$items = [['json' => ['inputs' => ['reason' => 'renewal']]]];
		$this->assertSame($items, (new ObjectActionSecrets())->redactItems(items: $items, ref: $this->ref));
	}//end testAbsentSecretsAreNotAdded()
}//end class
