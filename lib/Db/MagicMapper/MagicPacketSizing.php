<?php

/**
 * Magic packet sizing
 *
 * Sizes bulk-upsert chunks from the database's max_allowed_packet, read once
 * on the first bulk write. Split out of MagicBulkHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;


/**
 * Sizes bulk-upsert chunks from the packet limit.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
 */
class MagicPacketSizing {
	/**
	 * The packet buffer per packet size: the first bound the packet size exceeds sets the buffer.
	 *
	 * Above 64MB 60%, above 32MB 50%, above 16MB 40%; smaller packets keep 30%.
	 *
	 * @var array<int, float>
	 */
	private const PACKET_BUFFERS = [
		67108864 => 0.6,
		33554432 => 0.5,
		16777216 => 0.4,
	];

	/**
	 * Maximum packet size buffer percentage (0.1 = 10%, 0.5 = 50%)
	 * Lower values = more conservative chunk sizes
	 *
	 * Null until the first bulk write sizes it from the database.
	 *
	 * @var float|null
	 */
	private ?float $maxPacketSizeBuffer = null;

	/**
	 * The database's max_allowed_packet in bytes, read once on first use.
	 *
	 * @var integer|null
	 */
	private ?int $maxAllowedPacketSize = null;

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql $sql The connection the packet size is read through, and the logger.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
	) {
	}//end __construct()

	/**
	 * Calculate optimal chunk size for bulk operations
	 *
	 * @param array $objects Array of objects to analyze
	 *
	 * @return int Optimal chunk size
	 *
	 * @psalm-return int<5, 500>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	public function chunkSize(array $objects): int {
		if ($objects === []) {
			return 50;
		}

		// Sample objects to estimate size.
		$sampleSize = min(10, count($objects));
		$totalSize = 0;

		for ($i = 0; $i < $sampleSize; $i++) {
			$objectSize = strlen(json_encode($objects[$i]));
			$totalSize += $objectSize;
		}

		$averageSize = $totalSize / $sampleSize;

		// Calculate safe chunk size based on packet size.
		$maxPacketSize = (float) $this->getMaxAllowedPacketSize() * $this->packetSizeBuffer();
		$safeChunkSize = intval($maxPacketSize / (float) $averageSize);

		// Keep within reasonable bounds.
		return max(5, min(500, $safeChunkSize));
	}//end chunkSize()

	/**
	 * Get max_allowed_packet size from database
	 *
	 * @return int Max packet size in bytes
	 */
	private function getMaxAllowedPacketSize(): int {
		$this->maxAllowedPacketSize ??= $this->readMaxAllowedPacketSize();
		return $this->maxAllowedPacketSize;
	}//end getMaxAllowedPacketSize()

	/**
	 * Read max_allowed_packet from the database.
	 *
	 * @return int Max packet size in bytes
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-request-that-writes-nothing-in-bulk-does-not-read-the-packet-size
	 */
	private function readMaxAllowedPacketSize(): int {
		// `SHOW VARIABLES` is a MySQL-ism. On PostgreSQL the statement is a
		// syntax error — and although the exception is swallowed here, a
		// failed statement inside an OPEN TRANSACTION aborts the whole
		// transaction on postgres (SQLSTATE 25P02). This runs from the
		// handler CONSTRUCTOR (lazily instantiated mid-save), so it would
		// abort any caller-managed transaction wrapping a save (e.g. the
		// ADR-051 handoff engine). Only probe on MySQL/MariaDB.
		if ($this->sql->db->getDatabaseProvider() !== \OCP\IDBConnection::PLATFORM_MYSQL) {
			return 16777216;
		}

		try {
			$stmt = $this->sql->db->executeQuery('SHOW VARIABLES LIKE \'max_allowed_packet\'');
			$result = $stmt->fetch();

			if ($result !== false && (($result['Value'] ?? null) !== null)) {
				return (int)$result['Value'];
			}
		} catch (\Exception $e) {
			// Log error but continue with default.
		}

		// Default fallback value (16MB).
		return 16777216;
	}//end readMaxAllowedPacketSize()

	/**
	 * The share of the packet size a chunk may fill, sized from the database on first use.
	 *
	 * @return float The buffer fraction.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-request-that-writes-nothing-in-bulk-does-not-read-the-packet-size
	 */
	private function packetSizeBuffer(): float {
		if ($this->maxPacketSizeBuffer === null) {
			$this->maxPacketSizeBuffer = 0.5;
			$this->initializeMaxPacketSize();
		}

		return ($this->maxPacketSizeBuffer ?? 0.5);
	}//end packetSizeBuffer()

	/**
	 * Initialize max packet size buffer based on database configuration
	 *
	 * @return void
	 */
	private function initializeMaxPacketSize(): void {
		try {
			$this->maxPacketSizeBuffer = self::bufferFor(maxPacketSize: $this->getMaxAllowedPacketSize());
		} catch (\Exception $e) {
			// Use default buffer on error.
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Could not size the packet buffer, keeping the default',
				context: [
					'exception' => $e->getMessage(),
				]
			);
		}//end try
	}//end initializeMaxPacketSize()

	/**
	 * The packet buffer for a detected packet size.
	 *
	 * @param int $maxPacketSize The detected max_allowed_packet, in bytes.
	 *
	 * @return float The buffer fraction.
	 */
	private static function bufferFor(int $maxPacketSize): float {
		foreach (self::PACKET_BUFFERS as $bound => $buffer) {
			if ($maxPacketSize > $bound) {
				return $buffer;
			}
		}

		return 0.3;
	}//end bufferFor()
}//end class
