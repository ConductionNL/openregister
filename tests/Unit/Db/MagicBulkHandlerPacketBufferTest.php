<?php

/**
 * MagicBulkHandler sizes its packet buffer from the detected max_allowed_packet.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-request-that-writes-nothing-in-bulk-does-not-read-the-packet-size
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class MagicBulkHandlerPacketBufferTest extends TestCase {

	/**
	 * Packet sizes on and around each bound, with the buffer they get.
	 *
	 * @return array<string, array{int, float}>
	 */
	public static function packetSizes(): array {
		return [
			'1 MB'          => [1048576, 0.3],
			'exactly 16 MB' => [16777216, 0.3],
			'just over 16'  => [16777217, 0.4],
			'exactly 32 MB' => [33554432, 0.4],
			'just over 32'  => [33554433, 0.5],
			'exactly 64 MB' => [67108864, 0.5],
			'just over 64'  => [67108865, 0.6],
			'1 GB'          => [1073741824, 0.6],
		];
	}

	#[DataProvider('packetSizes')]
	public function testTheBufferFollowsThePacketSize(int $maxPacketSize, float $buffer): void {
		$method = new ReflectionMethod(MagicPacketSizing::class, 'bufferFor');

		self::assertSame($buffer, $method->invoke(null, $maxPacketSize));
	}
}
