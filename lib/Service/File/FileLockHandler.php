<?php

/**
 * FileLockHandler
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTime;
use Exception;
use OCA\OpenRegister\Exception\FileActionRefusedException;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Handles file locking operations.
 *
 * Provides advisory file-level locking with TTL expiry and admin force-unlock.
 *
 * Lock state is persisted in the distributed-cache layer (APCu / Redis,
 * whichever the operator has wired) keyed on `openregister:file-lock:{fileId}`.
 * That layer is shared across PHP-FPM workers within the same Nextcloud
 * instance so locks survive between requests, which an in-memory map on the
 * handler instance cannot. TTL expiry rides on the cache TTL itself: when
 * the lock TTL elapses the cache entry vanishes without an extra purge pass.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.1.0
 */
class FileLockHandler {

	/**
	 * Default lock TTL in minutes.
	 *
	 * @var int
	 */
	private const DEFAULT_TTL_MINUTES = 30;

	/**
	 * Cache key prefix for per-file lock state.
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'openregister:file-lock:';

	/**
	 * Cache used to persist locks across requests: the distributed cache,
	 * else the per-server local cache.
	 *
	 * Null when neither is configured — callers fall back to an
	 * in-memory replacement (single-request scope only) so the handler
	 * still works in test/CI environments without APCu/Redis.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Per-instance fallback when the distributed cache isn't configured.
	 *
	 * @var array<int, array{lockedBy: string, lockedAt: string, expiresAt: string}>
	 */
	private array $localFallback = [];

	/**
	 * User session for current user context.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for admin checks.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Logger for logging operations.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor for FileLockHandler.
	 *
	 * @param ICacheFactory $cacheFactory Distributed-cache factory; falls back
	 *                                    to a per-instance map when no cache
	 *                                    backend is wired.
	 * @param FileSession   $session      The user session, group manager and logger.
	 */
	public function __construct(
		ICacheFactory $cacheFactory,
		FileSession $session,
	) {
		$this->userSession = $session->userSession;
		$this->groupManager = $session->groupManager;
		$this->logger = $session->logger;
		$this->cache = $this->openCache(cacheFactory: $cacheFactory);
	}//end __construct()

	/**
	 * The lock cache: the distributed cache, else the per-server local cache,
	 * else null for the per-instance map.
	 *
	 * Nextcloud hands out a NullCache instead of throwing when no cache is
	 * configured; a NullCache stores nothing, so every lock would vanish the
	 * moment it was taken (openregister#14261). It counts as no cache here.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory.
	 *
	 * @return ICache|null The cache.
	 */
	private function openCache(ICacheFactory $cacheFactory): ?ICache {
		$distributed = self::usableCache(open: static fn (): ICache => $cacheFactory->createDistributed('openregister_file_locks'));
		if ($distributed !== null) {
			return $distributed;
		}

		return $this->localCache(cacheFactory: $cacheFactory);
	}//end openCache()

	/**
	 * The per-server local cache when there is no distributed one, or null when there is none at all.
	 *
	 * Either way the administrator is told: a warning that locks hold per server
	 * only, or an error that they last one request only.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory.
	 *
	 * @return ICache|null The local cache.
	 */
	private function localCache(ICacheFactory $cacheFactory): ?ICache {
		$local = self::usableCache(open: static fn (): ICache => $cacheFactory->createLocal('openregister_file_locks'));
		if ($local !== null) {
			$this->logger->warning(
				message: '[FileLockHandler] No distributed cache; file locks hold per server only. Configure memcache.distributed for a cluster.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return $local;
		}

		$this->logger->error(
			message: '[FileLockHandler] No memory cache configured; file locks last one request only. Configure memcache.local or memcache.distributed.',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return null;
	}//end localCache()

	/**
	 * A cache that really stores, or null for none, a NullCache, or a failing factory.
	 *
	 * @param callable(): ICache $open Opens the cache.
	 *
	 * @return ICache|null The cache.
	 */
	private static function usableCache(callable $open): ?ICache {
		try {
			$cache = $open();
		} catch (\Throwable $e) {
			return null;
		}

		// OC\Memcache\NullCache is internal, so it is matched by name.
		if (str_ends_with(get_class($cache), '\\NullCache') === true) {
			return null;
		}

		return $cache;
	}//end usableCache()

	/**
	 * Lock a file.
	 *
	 * @param int $fileId The file ID to lock.
	 * @param int|null $ttlMinutes Optional TTL in minutes (default: 30).
	 *
	 * @return array Lock metadata.
	 *
	 * @throws Exception If the file is already locked by another user.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function lockFile(int $fileId, ?int $ttlMinutes = null): array {
		$currentUserId = $this->getCurrentUserId();
		$entry = $this->newLockEntry(userId: $currentUserId, ttlMinutes: ($ttlMinutes ?? self::DEFAULT_TTL_MINUTES));

		// Check for existing lock; the same user refreshes it.
		$existingLock = $this->getLockInfo(fileId: $fileId);
		if ($existingLock !== null && $existingLock['lockedBy'] !== $currentUserId) {
			throw new FileActionRefusedException(
				message: 'File is locked by ' . $existingLock['lockedBy'],
				httpStatus: FileActionRefusedException::LOCKED
			);
		}

		return $this->setLock(fileId: $fileId, entry: $entry);
	}//end lockFile()

	/**
	 * Unlock a file.
	 *
	 * @param int $fileId The file ID to unlock.
	 * @param bool $force Force unlock (admin only).
	 *
	 * @return array{locked: false} Unlock confirmation.
	 *
	 * @throws Exception If the current user is not the lock owner and not admin.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function unlockFile(int $fileId, bool $force = false): array {
		$currentUserId = $this->getCurrentUserId();
		$lockInfo = $this->getLockInfo(fileId: $fileId);

		if ($lockInfo === null) {
			return ['locked' => false];
		}

		$this->assertMayUnlock(lockedBy: $lockInfo['lockedBy'], force: $force);
		$this->removeLockEntry(fileId: $fileId);

		$this->logger->info(
			message: "[FileLockHandler] File {$fileId} unlocked by {$currentUserId}" . ($force === true ? ' (force)' : ''), // phpcs:ignore
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return ['locked' => false];
	}//end unlockFile()

	/**
	 * Refuse an unlock unless the caller owns the lock, or forces it as an
	 * administrator. Forcing needs administrator rights even for the owner.
	 *
	 * @param string $lockedBy Who holds the lock.
	 * @param bool   $force    Whether the caller forces the unlock.
	 *
	 * @return void
	 *
	 * @throws Exception When the unlock is not allowed.
	 */
	private function assertMayUnlock(string $lockedBy, bool $force): void {
		// Allow unlock if: same user, admin with force, or no lock.
		if ($force === false && $lockedBy !== $this->getCurrentUserId()) {
			throw new FileActionRefusedException(
				message: 'Only the lock owner or an admin can unlock this file',
				httpStatus: FileActionRefusedException::FORBIDDEN
			);
		}

		if ($force === true && $this->isCurrentUserAdmin() === false) {
			throw new FileActionRefusedException(message: 'Only administrators can force-unlock files', httpStatus: FileActionRefusedException::FORBIDDEN);
		}
	}//end assertMayUnlock()

	/**
	 * Check if a file is locked.
	 *
	 * Automatically clears expired locks.
	 *
	 * @param int $fileId The file ID to check.
	 *
	 * @return bool True if the file is currently locked.
	 */
	public function isLocked(int $fileId): bool {
		return $this->getLockInfo(fileId: $fileId) !== null;
	}//end isLocked()

	/**
	 * Get lock information for a file.
	 *
	 * Returns null if the file is not locked or the lock has expired. The
	 * cache layer naturally evicts entries past their TTL but we re-check
	 * the stored `expiresAt` defensively in case clock drift / different
	 * cache backend semantics let an expired entry leak through.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return array|null Lock metadata or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getLockInfo(int $fileId): ?array {
		$entry = $this->readLockEntry(fileId: $fileId);
		if ($entry === null) {
			return null;
		}

		$expiresAt = $this->liveExpiry(fileId: $fileId, entry: $entry);
		if ($expiresAt === null) {
			return null;
		}

		return [
			'lockedBy' => $entry['lockedBy'],
			'lockedAt' => new DateTime($entry['lockedAt']),
			'expiresAt' => $expiresAt,
		];
	}//end getLockInfo()

	/**
	 * When a stored lock expires, or null when it has expired or is malformed;
	 * either way the entry is removed. This is a defensive TTL re-check: the
	 * cache may serve a slightly stale entry.
	 *
	 * @param int                  $fileId The file id.
	 * @param array<string, mixed> $entry  The stored entry.
	 *
	 * @return DateTime|null The expiry of a live lock.
	 */
	private function liveExpiry(int $fileId, array $entry): ?DateTime {
		$now = new DateTime();
		try {
			$expiresAt = new DateTime($entry['expiresAt']);
		} catch (\Throwable $e) {
			// Malformed entry — drop it.
			$this->removeLockEntry(fileId: $fileId);
			return null;
		}

		if ($expiresAt > $now) {
			return $expiresAt;
		}

		$this->clearExpired(fileId: $fileId);
		return null;
	}//end liveExpiry()

	/**
	 * Remove an expired lock entry and log it.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 */
	private function clearExpired(int $fileId): void {
		$this->removeLockEntry(fileId: $fileId);
		$this->logger->info(
			message: "[FileLockHandler] Lock on file {$fileId} expired, auto-cleared",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end clearExpired()

	/**
	 * Check if the current user can modify a locked file.
	 *
	 * The lock owner can always modify. Non-owners are blocked.
	 *
	 * @param int $fileId The file ID to check.
	 *
	 * @return void
	 *
	 * @throws Exception If the file is locked by another user.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function assertCanModify(int $fileId): void {
		$lockInfo = $this->getLockInfo(fileId: $fileId);
		if ($lockInfo === null) {
			return;
		}

		$currentUserId = $this->getCurrentUserId();
		if ($lockInfo['lockedBy'] !== $currentUserId) {
			throw new FileActionRefusedException(message: 'File is locked by ' . $lockInfo['lockedBy'], httpStatus: FileActionRefusedException::LOCKED);
		}

	}//end assertCanModify()

	/**
	 * Set a lock on a file.
	 *
	 * @param int                                                          $fileId The file ID.
	 * @param array{lockedBy: string, lockedAt: string, expiresAt: string} $entry  The lock entry.
	 *
	 * @return array Lock metadata.
	 */
	private function setLock(int $fileId, array $entry): array {
		$this->writeLockEntry(fileId: $fileId, entry: $entry);

		$this->logger->info(
			message: "[FileLockHandler] File {$fileId} locked by {$entry['lockedBy']} until {$entry['expiresAt']}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return (['locked' => true] + $entry);
	}//end setLock()

	/**
	 * A lock entry for the user, starting now and lasting the TTL.
	 *
	 * @param string $userId     The user ID claiming the lock.
	 * @param int    $ttlMinutes TTL in minutes.
	 *
	 * @return array{lockedBy: string, lockedAt: string, expiresAt: string} The entry.
	 */
	private function newLockEntry(string $userId, int $ttlMinutes): array {
		$now = new DateTime();
		$expires = (clone $now)->modify("+{$ttlMinutes} minutes");

		return [
			'lockedBy' => $userId,
			'lockedAt' => $now->format('c'),
			'expiresAt' => $expires->format('c'),
		];
	}//end newLockEntry()

	/**
	 * Read a lock entry from the persistence layer.
	 *
	 * @param int $fileId File ID.
	 *
	 * @return array{lockedBy: string, lockedAt: string, expiresAt: string}|null
	 */
	private function readLockEntry(int $fileId): ?array {
		if ($this->cache !== null) {
			$entry = $this->cache->get(self::CACHE_PREFIX . $fileId);
			if (is_array($entry) === true) {
				return $entry;
			}

			return null;
		}

		return ($this->localFallback[$fileId] ?? null);
	}//end readLockEntry()

	/**
	 * Persist a lock entry.
	 *
	 * @param int $fileId File ID.
	 * @param array{lockedBy: string, lockedAt: string, expiresAt: string} $entry Entry payload; the cache TTL is its lock span.
	 *
	 * @return void
	 */
	private function writeLockEntry(int $fileId, array $entry): void {
		if ($this->cache !== null) {
			$ttlSeconds = (new DateTime($entry['expiresAt']))->getTimestamp() - (new DateTime($entry['lockedAt']))->getTimestamp();
			$this->cache->set(self::CACHE_PREFIX . $fileId, $entry, $ttlSeconds);
			return;
		}

		$this->localFallback[$fileId] = $entry;

	}//end writeLockEntry()

	/**
	 * Remove a lock entry from persistence.
	 *
	 * @param int $fileId File ID.
	 *
	 * @return void
	 */
	private function removeLockEntry(int $fileId): void {
		if ($this->cache !== null) {
			$this->cache->remove(self::CACHE_PREFIX . $fileId);
			return;
		}

		unset($this->localFallback[$fileId]);

	}//end removeLockEntry()

	/**
	 * Get the current user ID.
	 *
	 * @return string The current user ID.
	 *
	 * @throws Exception If no user is logged in.
	 */
	private function getCurrentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return $user->getUID();
	}//end getCurrentUserId()

	/**
	 * Check if the current user is an admin.
	 *
	 * @return bool True if the current user is in the admin group.
	 */
	private function isCurrentUserAdmin(): bool {
		$user = $this->userSession->getUser();

		return $user !== null && $this->groupManager->isAdmin($user->getUID()) === true;
	}//end isCurrentUserAdmin()
}//end class
