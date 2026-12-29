<?php

/**
 * ChunkDetection holds a detection together with the scan of the chunk it was found in.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkDetection;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkEntityScan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The detection and the scan come back as they were given.
 */
#[CoversClass(ChunkDetection::class)]
#[UsesClass(ChunkEntityScan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
final class ChunkDetectionTest extends TestCase {
	/**
	 * One detection keeps its fields and the scan it came from.
	 *
	 * @return void
	 */
	public function testADetectionKeepsItsFieldsAndItsScan(): void {
		$scan  = new ChunkEntityScan(chunk: new Chunk(), text: 'mail a@example.com', method: 'regex', contextWindow: 5);
		$found = new ChunkDetection(detected: ['type' => 'EMAIL', 'value' => 'a@example.com'], scan: $scan);

		$this->assertSame(['type' => 'EMAIL', 'value' => 'a@example.com'], $found->detected);
		$this->assertSame($scan, $found->scan);
		$this->assertSame('mail a@example.com', $found->scan->text);
	}//end testADetectionKeepsItsFieldsAndItsScan()

	/**
	 * A method's list of detections is held as a list, in order.
	 *
	 * @return void
	 */
	public function testAListOfDetectionsIsKeptInOrder(): void {
		$scan  = new ChunkEntityScan(chunk: new Chunk(), text: 'x', method: 'hybrid', contextWindow: 50);
		$found = new ChunkDetection(detected: [['type' => 'PERSON'], ['type' => 'EMAIL']], scan: $scan);

		$this->assertSame(['PERSON', 'EMAIL'], array_column($found->detected, 'type'));
		$this->assertSame('hybrid', $found->scan->method);
	}//end testAListOfDetectionsIsKeptInOrder()
}//end class
