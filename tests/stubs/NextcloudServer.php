<?php

/**
 * Psalm stubs for the Nextcloud server classes (`OC\*`) the lean entry point
 * boots by hand. They are not in nextcloud/ocp. Only the members OpenRegister
 * calls are declared; the real signatures are in the server's lib/OC.php and
 * lib/private. Members that are private in the server are declared public
 * here because LeanBoot reaches them through Closure::bind in the scope of
 * `OC`, which psalm does not model.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OC\AppFramework\Utility {
	class SimpleContainer {
		/** @var bool */
		public static bool $useLazyObjects = false;
	}
}

namespace OC\AppFramework {
	class App {
		/**
		 * @param array<string, mixed>|null $urlParams
		 */
		public static function main(string $controllerName, string $methodName, mixed $container, ?array $urlParams = null): void {
		}
	}
}

namespace OC\AppFramework\Bootstrap {
	class Coordinator {
		/** @param list<string> $appIds */
		public function registerApps(array $appIds): void {
		}
	}
}

namespace OC\Log {
	class ErrorHandler {
		public function __construct(\Psr\Log\LoggerInterface $logger) {
		}

		public function onError(int $number, string $message, string $file, int $line): bool {
			return true;
		}

		public function onAll(int $number, string $message, string $file, int $line): bool {
			return true;
		}
	}
}

namespace OC {
	class Config {
		public function getValue(string $key, mixed $default = null): mixed {
			return $default;
		}
	}

	class SystemConfig {
		public function getValue(string $key, mixed $default = ''): mixed {
			return $default;
		}
	}
}

namespace OC\DB {
	class ConnectionAdapter {
		public function getInner(): Connection {
		}
	}
}

namespace OC\User {
	class Database implements \OCP\UserInterface {
	}
}

namespace OC\Group {
	class Database implements \OCP\GroupInterface {
	}
}

namespace OC\Files\ObjectStore {
	class ObjectStoreStorage {
	}
}

namespace OC {
	class Server {
		public function __construct(string $webRoot, Config $config) {
		}

		public function boot(): void {
		}
	}
}

namespace OC\AppFramework\Middleware\Security\Exceptions {
	class SecurityException extends \Exception {
	}
}

namespace {
	class OC_Util {
		/**
		 * @return list<array{error: string, hint: string}>
		 */
		public static function checkServer(\OC\SystemConfig $config): array {
			return [];
		}
	}
}

namespace OCA\DAV\CardDAV {
	class CardDavBackend {
		/** @return array<string, mixed>|null */
		public function getAddressBookById(int $addressBookId): ?array {
			return null;
		}

		/** @return array<string, mixed>|false */
		public function getCard(mixed $addressBookId, string $cardUri): array|false {
			return false;
		}

		public function updateCard(mixed $addressBookId, string $cardUri, string $cardData): ?string {
			return null;
		}

		public function createCard(mixed $addressBookId, string $cardUri, string $cardData, bool $checkAlreadyExists = true): ?string {
			return null;
		}

		/** @return list<array<string, mixed>> */
		public function getAddressBooksForUser(string $principalUri): array {
			return [];
		}
	}
}
