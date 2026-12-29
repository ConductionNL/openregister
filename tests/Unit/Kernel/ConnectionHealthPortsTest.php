<?php

/**
 * Tests the options and kinds of the connection-health report kind, and its port binding.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthOptions;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthReportInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkDetailKeys;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Service\Connection\ConnectionReportKind;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Configuration reads the report kinds, the options and the e-mail detail keys from Kernel values.
 */
class ConnectionHealthPortsTest extends TestCase {

	/**
	 * No options give the defaults; given ones are kept.
	 *
	 * @return void
	 */
	public function testOptionsAreNormalised(): void {
		$given = ['onlyWhenAttention' => true, 'lookbackHours' => 168];
		$this->assertSame(expected: ['onlyWhenAttention' => false, 'lookbackHours' => 24], actual: ConnectionHealthOptions::normalise(options: null));
		$this->assertSame(expected: $given, actual: ConnectionHealthOptions::normalise(options: $given));
	}//end testOptionsAreNormalised()

	/**
	 * Options that are not valid are refused.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalidOptions(): array {
		return [
			'not an object'      => ['daily'],
			'quiet days not bool' => [['onlyWhenAttention' => 'yes']],
			'lookback too short' => [['lookbackHours' => 0]],
			'lookback too long'  => [['lookbackHours' => 169]],
			'lookback not int'   => [['lookbackHours' => '24']],
		];
	}//end invalidOptions()

	/**
	 * An invalid option set throws.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return void
	 */
	#[DataProvider('invalidOptions')]
	public function testInvalidOptionsAreRefused(mixed $options): void {
		$this->expectException(exception: InvalidArgumentException::class);
		ConnectionHealthOptions::normalise(options: $options);
	}//end testInvalidOptionsAreRefused()

	/**
	 * The kinds are the scheduled-report contract's, and the report kind keeps the same values.
	 *
	 * @return void
	 */
	public function testKindsAndQuietDayMatchTheReportKind(): void {
		$this->assertSame(
			expected: [ScheduledReportInterface::KIND_EXPORT, ScheduledReportInterface::KIND_CONNECTION_HEALTH, ScheduledReportInterface::KIND_REPORT_TEMPLATE],
			actual: ConnectionHealthOptions::KINDS
		);
		$this->assertSame(expected: ConnectionHealthOptions::KINDS, actual: ConnectionReportKind::KINDS);
		$this->assertSame(expected: ConnectionHealthOptions::QUIET_DAY, actual: ConnectionReportKind::QUIET_DAY);
		$this->assertSame(
			expected: ConnectionHealthOptions::normalise(options: ['lookbackHours' => 2]),
			actual: ConnectionReportKind::options(options: ['lookbackHours' => 2])
		);
	}//end testKindsAndQuietDayMatchTheReportKind()

	/**
	 * Integrations binds the run port to the report kind.
	 *
	 * @return void
	 */
	public function testIntegrationsBindsTheRunPort(): void {
		$kind = new ReflectionClass(objectOrClass: ConnectionReportKind::class);
		$this->assertTrue(condition: $kind->implementsInterface(interface: ConnectionHealthReportInterface::class));
		$this->assertSame(expected: ConnectionReportKind::class, actual: IntegrationWiring::bindings()[ConnectionHealthReportInterface::class]);
	}//end testIntegrationsBindsTheRunPort()

	/**
	 * The e-mail link entity keeps the Kernel detail keys.
	 *
	 * @return void
	 */
	public function testEmailLinkDetailKeysAreTheKernelOnes(): void {
		$this->assertSame(expected: EmailLinkDetailKeys::KEYS, actual: EmailLink::DETAIL_KEYS);
		$this->assertContains(needle: 'direction', haystack: EmailLinkDetailKeys::KEYS);
	}//end testEmailLinkDetailKeysAreTheKernelOnes()
}//end class
