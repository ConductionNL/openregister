<?php

/**
 * Unit tests for the archival selection list overview read.
 *
 * Pins `ArchivalSelectionListOverview::read()`: the stored versions with their
 * counts, labels and active flag, the version in force from the settings, and
 * the empty, logged result when either source cannot be read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Service\Archival\ArchivalSelectionListOverview;
use OCA\OpenRegister\Service\Archival\SelectielijstImportService;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for read().
 */
class ArchivalSelectionListOverviewTest extends TestCase {

	private SelectielijstImportService&MockObject $selectielijst;

	private ArchivalSettingsInterface&MockObject $settings;

	private LoggerInterface&MockObject $logger;

	private ArchivalSelectionListOverview $overview;

	/**
	 * Build the overview over mocks; the translator echoes its source text.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->selectielijst = $this->createMock(SelectielijstImportService::class);
		$this->settings      = $this->createMock(ArchivalSettingsInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $many, int $count): string => ($count === 1 ? $one : $many)
		);

		$this->overview = new ArchivalSelectionListOverview(
			selectielijst: $this->selectielijst,
			settingsHandler: $this->settings,
			l10n: $l10n,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A stored version in force is flagged active and shown on the card.
	 *
	 * @return void
	 */
	public function testMarksTheVersionInForceActive(): void {
		$this->selectielijst->method('versions')->willReturn(['2020' => 12, '2023' => 1]);
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['selectielijstVersion' => ' 2023 ']);

		$result = $this->overview->read();

		$this->assertSame(2, $result['versionCount']);
		$this->assertFalse($result['versions'][0]['active']);
		$this->assertSame('Stored', $result['versions'][0]['statusLabel']);
		$this->assertSame('%n categories', $result['versions'][0]['categories']);
		$this->assertTrue($result['versions'][1]['active']);
		$this->assertSame('Active', $result['versions'][1]['statusLabel']);
		$this->assertSame('%n category', $result['versions'][1]['categories']);
		$this->assertSame('2023', $result['inUse']['version']);
		$this->assertSame(1, $result['inUse']['categoryCount']);
		$this->assertSame('Active', $result['inUse']['statusLabel']);
	}//end testMarksTheVersionInForceActive()

	/**
	 * A blank or missing setting leaves no version in force and an empty card.
	 *
	 * @return void
	 */
	public function testNoVersionInForceWhenTheSettingIsBlank(): void {
		$this->selectielijst->method('versions')->willReturn(['2020' => 3]);
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['selectielijstVersion' => '  ']);

		$result = $this->overview->read();

		$this->assertFalse($result['versions'][0]['active']);
		$this->assertNull($result['inUse']['version']);
		$this->assertSame(0, $result['inUse']['categoryCount']);
		$this->assertNull($result['inUse']['categories']);
		$this->assertNull($result['inUse']['statusLabel']);
	}//end testNoVersionInForceWhenTheSettingIsBlank()

	/**
	 * Unreadable lists give no versions and are logged.
	 *
	 * @return void
	 */
	public function testUnreadableListsAreLoggedAndEmpty(): void {
		$this->selectielijst->method('versions')->willThrowException(new RuntimeException('boom'));
		$this->settings->method('getArchivalSettingsOnly')->willReturn([]);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('boom'));

		$result = $this->overview->read();

		$this->assertSame(0, $result['versionCount']);
		$this->assertSame([], $result['versions']);
		$this->assertNull($result['inUse']['version']);
	}//end testUnreadableListsAreLoggedAndEmpty()

	/**
	 * Unreadable settings leave no version in force and are logged.
	 *
	 * @return void
	 */
	public function testUnreadableSettingsAreLoggedAndNothingIsInForce(): void {
		$this->selectielijst->method('versions')->willReturn(['2020' => 2]);
		$this->settings->method('getArchivalSettingsOnly')->willThrowException(new RuntimeException('no settings'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('no settings'));

		$result = $this->overview->read();

		$this->assertSame(1, $result['versionCount']);
		$this->assertFalse($result['versions'][0]['active']);
		$this->assertNull($result['inUse']['version']);
	}//end testUnreadableSettingsAreLoggedAndNothingIsInForce()
}//end class
