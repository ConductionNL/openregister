<?php

/**
 * Starts and stops the local `php -S` token stub (fixtures/token-stub-router.php).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

/**
 * A local HTTP stub server for one test class.
 */
final class LocalHttpStub {
	/**
	 * The server process.
	 *
	 * @var resource|null
	 */
	private static $server = null;

	/**
	 * Start the stub and return its base URL.
	 *
	 * @return string The base URL, e.g. http://127.0.0.1:12345.
	 */
	public static function start(): string {
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		$port = (int)substr((string)strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);

		self::$server = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/fixtures/token-stub-router.php'],
			[['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
			$pipes
		);
		for ($i = 0; $i < 100; $i++) {
			$socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
			if ($socket !== false) {
				fclose($socket);
				break;
			}

			usleep(50000);
		}

		return 'http://127.0.0.1:' . $port;
	}//end start()

	/**
	 * Stop the stub.
	 *
	 * @return void
	 */
	public static function stop(): void {
		if (is_resource(self::$server) === true) {
			proc_terminate(self::$server);
			proc_close(self::$server);
		}

		self::$server = null;
	}//end stop()
}//end class
