<?php

/**
 * Seven callers outside Core reach Core through a Kernel port instead of naming a Core class.
 *
 * - The view alert sweep (Search) parses an alert through ViewAlertsInterface and
 *   holds it as ViewAlertInterface, so it no longer names Core's ViewAlert.
 * - The AVG retention pass (Compliance) asks RetentionClockRefusalInterface,
 *   which Core's RetentionClockService implements and is bound to.
 * - The URL file fetcher (Files) checks an address with the Kernel SafeFetchUrl
 *   guard that SecurityService only delegated to.
 * - The URL file source (Files) parses size shorthands with the Kernel
 *   PhpSizeShorthand, and the hardening report (Compliance) reads the upload
 *   ceiling through UploadCeilingInterface.
 * - The audit row writer (Compliance) owns its sealed-window size instead of
 *   reading it off Core's RevealFlusher, which never used it.
 * - The required-when write listener (Processes) asks RequiredWhenRefusalsInterface,
 *   which Core's RequiredWhenRefusals implements over its declaration value object.
 *
 * A caller that names the Core class again brings the cross-area reference back;
 * this test pins each one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionClockRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewAlertInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals;
use OCA\OpenRegister\Service\View\ViewAlert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
final class CoreCallersOnKernelPortsTest extends TestCase {

	/**
	 * Each moved caller and the Core class it must no longer name.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function callers(): array {
		return [
			'ViewAlertSweepJob' => ['lib/BackgroundJob/ViewAlertSweepJob.php', 'OCA\\OpenRegister\\Service\\View\\ViewAlert'],
			'AvgRetentionService' => ['lib/Service/AvgRetentionService.php', 'OCA\\OpenRegister\\Service\\Deletion\\RetentionClockService'],
			'UrlFileFetcher' => ['lib/Service/File/UrlFileFetcher.php', 'OCA\\OpenRegister\\Service\\SecurityService'],
			'RequiredWhenListener' => ['lib/Listener/RequiredWhenListener.php', 'OCA\\OpenRegister\\Service\\Schemas\\RequiredWhenDeclaration'],
			'UrlFileSource' => ['lib/Service/File/UrlFileSource.php', 'OCA\\OpenRegister\\Service\\ApiVersion\\ApiCapabilitiesService'],
			'HardeningReportService' => ['lib/Service/Hardening/HardeningReportService.php', 'OCA\\OpenRegister\\Service\\ApiVersion\\ApiCapabilitiesService'],
			'AuditRowWriter' => ['lib/Service/Rbac/AuditRowWriter.php', 'OCA\\OpenRegister\\Service\\Rbac\\RevealFlusher'],
		];
	}//end callers()

	/**
	 * The caller neither imports the Core class nor reaches it by its short name (same namespace).
	 *
	 * @param string $file      The caller's path from the app root.
	 * @param string $coreClass The Core class it must not name.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerDoesNotNameTheCoreClass(string $file, string $coreClass): void {
		$source = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
		$short  = preg_quote(substr($coreClass, (strrpos($coreClass, '\\') + 1)), '/');

		$this->assertDoesNotMatchRegularExpression(
			pattern: '/^use ' . preg_quote($coreClass, '/') . ';$/m',
			string: $source
		);
		$this->assertDoesNotMatchRegularExpression(
			pattern: '/(new ' . $short . '\\(|\\b' . $short . '::|\\b' . $short . '\\s+\\$)/',
			string: $source
		);
	}//end testTheCallerDoesNotNameTheCoreClass()

	/**
	 * The retention clock port is bound to Core's retention clock service.
	 *
	 * @return void
	 */
	public function testTheRetentionClockPortIsBoundToTheClockService(): void {
		$this->assertSame(
			expected: RetentionClockService::class,
			actual: CoreServiceBindings::BINDINGS[RetentionClockRefusalInterface::class] ?? null
		);
		$this->assertTrue(condition: is_subclass_of(object_or_class: RetentionClockService::class, class: RetentionClockRefusalInterface::class));
	}//end testTheRetentionClockPortIsBoundToTheClockService()

	/**
	 * The required-when port is bound to Core's implementation.
	 *
	 * @return void
	 */
	public function testTheRequiredWhenPortIsBoundToCoresImplementation(): void {
		$this->assertSame(
			expected: RequiredWhenRefusals::class,
			actual: CoreServiceBindings::BINDINGS[RequiredWhenRefusalsInterface::class] ?? null
		);
	}//end testTheRequiredWhenPortIsBoundToCoresImplementation()

	/**
	 * The upload ceiling port is bound to the API capabilities, and the Kernel size parser reads shorthands.
	 *
	 * @return void
	 */
	public function testTheUploadCeilingPortAndTheSizeParser(): void {
		$this->assertSame(
			expected: \OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesService::class,
			actual: CoreServiceBindings::BINDINGS[\OCA\OpenRegister\Kernel\Contracts\Core\UploadCeilingInterface::class] ?? null
		);
		$this->assertSame(expected: (512 * 1024 * 1024), actual: \OCA\OpenRegister\Support\PhpSizeShorthand::toBytes(value: '512M'));
		$this->assertSame(expected: 2048, actual: \OCA\OpenRegister\Support\PhpSizeShorthand::toBytes(value: '2k'));
		$this->assertSame(expected: 100, actual: \OCA\OpenRegister\Support\PhpSizeShorthand::toBytes(value: '100'));
		$this->assertNull(actual: \OCA\OpenRegister\Support\PhpSizeShorthand::toBytes(value: ''));
		$this->assertNull(actual: \OCA\OpenRegister\Support\PhpSizeShorthand::toBytes(value: 'none'));
	}//end testTheUploadCeilingPortAndTheSizeParser()

	/**
	 * The alert port answers isDue the way Core's alert does: never evaluated, or the interval passed.
	 *
	 * @return void
	 */
	public function testTheAlertPortAnswersIsDue(): void {
		$alert = ViewAlert::parse(raw: ['operator' => 'gte', 'threshold' => 5, 'recipients' => ['teamlead'], 'every' => 600]);

		$this->assertInstanceOf(expected: ViewAlertInterface::class, actual: $alert);
		$port = $alert;
		$now  = (new DateTimeImmutable('2026-12-27T06:00:00Z'))->getTimestamp();

		$this->assertTrue(condition: $port->isDue(lastEvaluated: null, now: $now));
		$this->assertFalse(condition: $port->isDue(lastEvaluated: ($now - 599), now: $now));
		$this->assertTrue(condition: $port->isDue(lastEvaluated: ($now - 600), now: $now));
	}//end testTheAlertPortAnswersIsDue()
}//end class
