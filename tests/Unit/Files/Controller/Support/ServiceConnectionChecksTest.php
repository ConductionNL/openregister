<?php

/**
 * ServiceConnectionChecks: the Dolphin and Presidio health checks against a local HTTP stub, and the OpenAnonymiser result.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Controller\Support\ServiceConnectionChecks;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
 */
class ServiceConnectionChecksTest extends TestCase {

	/**
	 * The stub server process.
	 *
	 * @var resource|null
	 */
	private static $server = null;

	/**
	 * The stub's base URL.
	 *
	 * @var string
	 */
	private static string $base = '';

	public static function setUpBeforeClass(): void {
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		$port = (int)substr((string)strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);
		self::$server = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/fixtures/health-stub-router.php'],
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
		self::$base = 'http://127.0.0.1:' . $port;
	}

	public static function tearDownAfterClass(): void {
		if (is_resource(self::$server) === true) {
			proc_terminate(self::$server);
			proc_close(self::$server);
		}
		self::$server = null;
	}

	public function testDolphinIsReachableWithItsKey(): void {
		$this->assertSame(
			['success' => true, 'message' => 'Dolphin connection successful'],
			(new ServiceConnectionChecks())->dolphin(self::$base . '/auth', 'k1')
		);
	}

	public function testDolphinWithAWrongKeyReportsTheStatus(): void {
		$this->assertSame(
			['success' => false, 'error' => 'Dolphin API returned HTTP 401'],
			(new ServiceConnectionChecks())->dolphin(self::$base . '/auth', 'wrong')
		);
	}

	public function testACreatedAnswerCountsAsHealthy(): void {
		$this->assertTrue((new ServiceConnectionChecks())->dolphin(self::$base . '/created', 'k')['success']);
	}

	public function testPresidioReportsItsSupportedEntities(): void {
		$this->assertSame(
			[
				'success' => true,
				'message' => 'Presidio connection successful',
				'capabilities' => ['supported_entities' => ['PERSON', 'EMAIL_ADDRESS']],
			],
			(new ServiceConnectionChecks())->presidio(self::$base . '/ok')
		);
	}

	public function testPresidioWithUnreadableEntitiesHasNoCapabilities(): void {
		$result = (new ServiceConnectionChecks())->presidio(self::$base . '/badjson');

		$this->assertTrue($result['success']);
		$this->assertSame([], $result['capabilities']);
	}

	public function testAnUnhealthyPresidioIsNotAskedForCapabilities(): void {
		$this->assertSame(
			['success' => false, 'error' => 'Presidio API returned HTTP 503'],
			(new ServiceConnectionChecks())->presidio(self::$base . '/down')
		);
	}

	public function testAnUnreachableServiceReportsTheConnectionFailure(): void {
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		$closed = 'http://' . stream_socket_get_name($probe, false);
		fclose($probe);

		$result = (new ServiceConnectionChecks())->presidio($closed);

		$this->assertFalse($result['success']);
		$this->assertStringStartsWith('Connection failed: ', $result['error']);
		$this->assertArrayNotHasKey('capabilities', $result);
	}

	public function testOpenAnonymiserReachable(): void {
		$this->assertSame(
			['success' => true, 'message' => 'OpenAnonymiser ExApp detected via AppAPI'],
			(new ServiceConnectionChecks())->openAnonymiserResult(true, 'ignored')
		);
	}

	public function testOpenAnonymiserUnreachableCarriesTheErrorOrADefault(): void {
		$checks = new ServiceConnectionChecks();

		$this->assertSame(['success' => false, 'error' => 'no AppAPI'], $checks->openAnonymiserResult(false, 'no AppAPI'));
		$this->assertSame(['success' => false, 'error' => 'OpenAnonymiser ExApp not available'], $checks->openAnonymiserResult(false, null));
	}
}
