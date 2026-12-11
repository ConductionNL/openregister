<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File\Fixtures;

use OCP\ICache;

/**
 * Stand-in for Nextcloud's internal OC\Memcache\NullCache: accepts every
 * write and stores nothing. FileLockHandler recognises it by class name.
 */
final class NullCache implements ICache {
	public function get($key) {
		return null;
	}

	public function set($key, $value, $ttl = 0): bool {
		return true;
	}

	public function hasKey($key): bool {
		return false;
	}

	public function remove($key): bool {
		return true;
	}

	public function clear($prefix = ''): bool {
		return true;
	}

	public static function isAvailable(): bool {
		return true;
	}
}
