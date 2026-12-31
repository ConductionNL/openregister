<?php

/**
 * A flow message's context carries the item's object uuid as `_uuid`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/notification-object-reference/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItemUuidContext;
use PHPUnit\Framework\TestCase;

/**
 * The reserved uuid comes from the item, never from the run context.
 */
class FlowItemUuidContextTest extends TestCase {

	/**
	 * An item's own `uuid` becomes `_uuid`, and the run context's `_uuid` is dropped.
	 *
	 * @return void
	 */
	public function testTheItemsUuidWins(): void {
		$context = (new FlowItemUuidContext())->withUuid(context: ['runUuid' => 'r', '_uuid' => 'from-run'], json: ['uuid' => 'abc-1']);

		self::assertSame(expected: ['runUuid' => 'r', '_uuid' => 'abc-1'], actual: $context);
	}//end testTheItemsUuidWins()

	/**
	 * Without its own `uuid` the item's `@self.id` is used.
	 *
	 * @return void
	 */
	public function testTheEnvelopeIdIsTheFallback(): void {
		$context = (new FlowItemUuidContext())->withUuid(context: [], json: ['@self' => ['id' => '3f2a9c1e-7b4d']]);

		self::assertSame(expected: ['_uuid' => '3f2a9c1e-7b4d'], actual: $context);
	}//end testTheEnvelopeIdIsTheFallback()

	/**
	 * An item that names no object leaves `_uuid` out, so the placeholder stays as written.
	 *
	 * @return void
	 */
	public function testAnItemWithoutAnObjectHasNoUuid(): void {
		$context = (new FlowItemUuidContext())->withUuid(context: ['_uuid' => 'from-run'], json: ['name' => 'x']);

		self::assertSame(expected: [], actual: $context);
	}//end testAnItemWithoutAnObjectHasNoUuid()
}//end class
