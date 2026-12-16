<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The access-link reader filters reach the timeline through lib/Kernel/Contracts/Notifications/.
 *
 * Wave 6 package Y86: AccessLinkReaderFilters used to name the Notifications area's
 * PublicTimelineInterface; it now types against the Kernel port ObjectTimelineInterface, which
 * Notifications binds. This pins that no Notifications class comes back into the file.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class Y86SharingTimelinePortTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	/**
	 * AccessLinkReaderFilters names the Kernel timeline port and no Notifications class.
	 *
	 * @return void
	 */
	public function testTheReaderFiltersNameOnlyTheKernelTimelinePort(): void {
		$source = (string) file_get_contents(filename: self::LIB . 'Service/Sharing/AccessLinkReaderFilters.php');
		$this->assertStringContainsString(needle: 'use OCA\\OpenRegister\\Kernel\\Contracts\\Notifications\\ObjectTimelineInterface;', haystack: $source);
		$this->assertStringNotContainsString(needle: 'OCA\\OpenRegister\\Notifications\\', haystack: $source);
		$this->assertDoesNotMatchRegularExpression(pattern: '/\bPublicTimeline(Interface)?\b/', string: $source);
	}//end testTheReaderFiltersNameOnlyTheKernelTimelinePort()

	/**
	 * Notifications' ObjectTimeline implements the port the reader filters type against.
	 *
	 * @return void
	 */
	public function testNotificationsImplementsTheKernelTimelinePort(): void {
		$source = (string) file_get_contents(filename: self::LIB . 'Notifications/Service/ObjectTimeline.php');
		$this->assertMatchesRegularExpression(pattern: '/implements\s[^{]*\bObjectTimelineInterface\b/', string: $source);
	}//end testNotificationsImplementsTheKernelTimelinePort()
}//end class
