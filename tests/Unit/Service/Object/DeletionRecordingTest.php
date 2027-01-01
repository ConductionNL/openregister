<?php

/**
 * Unit tests for DeletionRecording.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Error;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Object\DeletionRecording::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\AuditRecording::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionAttribution::class)]
final class DeletionRecordingTest extends TestCase {

	/**
	 * Build a recording from fresh collaborators.
	 *
	 * @return array{DeletionRecording, AuditRecording, SettingsServiceInterface, DeletionAttribution}
	 */
	private function build(): array {
		$audit       = new AuditRecording(
			trail: $this->createMock(AuditTrailMapperInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$settings    = $this->createMock(SettingsServiceInterface::class);
		$attribution = new DeletionAttribution(
			userSession: $this->createMock(IUserSession::class),
			organisationMapper: $this->createMock(OrganisationMapperInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		return [new DeletionRecording(audit: $audit, settingsService: $settings, attribution: $attribution), $audit, $settings, $attribution];
	}//end build()

	/**
	 * The recording hands DeleteObject the very collaborators it was built with.
	 *
	 * @return void
	 */
	public function testItCarriesTheAuditTheSettingsAndTheAttribution(): void {
		[$recording, $audit, $settings, $attribution] = $this->build();

		$this->assertSame($audit, $recording->audit);
		$this->assertSame($settings, $recording->settingsService);
		$this->assertSame($attribution, $recording->attribution);
	}//end testItCarriesTheAuditTheSettingsAndTheAttribution()

	/**
	 * Two recordings built from different collaborators do not share them.
	 *
	 * @return void
	 */
	public function testEachRecordingKeepsItsOwnCollaborators(): void {
		[$first, $audit] = $this->build();
		[$second]        = $this->build();

		$this->assertNotSame($first->audit, $second->audit);
		$this->assertNotSame($first->settingsService, $second->settingsService);
		$this->assertNotSame($first->attribution, $second->attribution);
		$this->assertSame($audit, $first->audit);
	}//end testEachRecordingKeepsItsOwnCollaborators()

	/**
	 * The collaborators cannot be swapped once the recording is built.
	 *
	 * @return void
	 */
	public function testTheCollaboratorsCannotBeReplaced(): void {
		[$recording] = $this->build();
		[$other]     = $this->build();

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$recording->attribution = $other->attribution;
	}//end testTheCollaboratorsCannotBeReplaced()
}//end class
