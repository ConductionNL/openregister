<?php

/**
 * UrlStreamOpener against a real (local) HTTP server: the status comes from
 * the first response header line, and an error status is reported rather than
 * hidden.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\UrlStreamOpener;
use OCA\OpenRegister\Tests\Unit\Service\LocalHttpStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../LocalHttpStub.php';

#[CoversClass(\OCA\OpenRegister\Service\File\UrlStreamOpener::class)]
class UrlStreamOpenerHttpTest extends TestCase {
	private static string $base = '';

	public static function setUpBeforeClass(): void {
		self::$base = LocalHttpStub::start();
	}//end setUpBeforeClass()

	public static function tearDownAfterClass(): void {
		LocalHttpStub::stop();
	}//end tearDownAfterClass()

	public function testTheStatusIsReadFromTheResponseLine(): void {
		$opened = (new UrlStreamOpener())->open(url: self::$base . '/status/200');

		self::assertSame(200, $opened['status']);
		self::assertSame('status 200', stream_get_contents($opened['stream']));
		fclose($opened['stream']);
	}//end testTheStatusIsReadFromTheResponseLine()

	public function testAnErrorStatusIsReportedWithItsBody(): void {
		$opened = (new UrlStreamOpener())->open(url: self::$base . '/status/404');

		self::assertSame(404, $opened['status']);
		self::assertSame('status 404', stream_get_contents($opened['stream']));
		fclose($opened['stream']);
	}//end testAnErrorStatusIsReportedWithItsBody()
}//end class
