<?php

/**
 * Vector Storage Log tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

use Exception;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorChunkPosition;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorPayload;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSubject;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorStorageLog;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The store-path log lines carry the entity and the event.
 */
class VectorStorageLogTest extends TestCase {
	/**
	 * Each event logs at its level with the entity in the context.
	 *
	 * @return void
	 */
	public function testEachEventLogsAtItsLevelWithTheEntity(): void {
		$seen = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context) use (&$seen, $level): void {
					unset($context['file'], $context['line']);
					$seen[] = [$level, $message, $context];
				}
			);
		}

		$vector = new StoredVector(
            subject: new VectorSubject(entityType: 'file', entityId: 'f-1'),
            payload: new VectorPayload(embedding: [0.5], model: 'nomic', dimensions: 1),
            position: new VectorChunkPosition(chunkIndex: 2, totalChunks: 3, chunkText: 'x'),
            metadata: []
        );
		$log = new VectorStorageLog(logger: $logger);
		$log->storing(vector: $vector);
		$log->stored(vector: $vector, vectorId: 7);
		$log->storeFailure(vector: $vector, error: new Exception('boom'));

		$this->assertSame(['debug', 'info', 'error'], array_column($seen, 0));
		$this->assertSame(7, $seen[1][2]['vector_id']);
		$this->assertSame('f-1', $seen[0][2]['entity_id']);
		$this->assertSame(2, $seen[0][2]['chunk_index']);
		$this->assertSame('boom', $seen[2][2]['error']);
	}//end testEachEventLogsAtItsLevelWithTheEntity()
}//end class
