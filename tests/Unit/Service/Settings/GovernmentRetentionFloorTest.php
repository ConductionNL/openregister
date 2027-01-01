<?php

/**
 * Tests for the government-record floor on the soft-delete retention
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Settings\GovernmentRetentionFloor;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Service\Settings\RetentionSaveHooks;
use OCA\OpenRegister\Service\Settings\RetentionBelowGovernmentFloorException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * A register of government records keeps deleted objects for at least ten years.
 */
class GovernmentRetentionFloorTest extends TestCase {
	private const NINE_YEARS = 283824000000;

	/**
	 * Nine years is refused while an archival schema exists.
	 *
	 * @return void
	 */
	public function testNineYearsIsRefusedWhileAGovernmentRecordExists(): void {
		$this->expectException(exception: RetentionBelowGovernmentFloorException::class);
		$this->expectExceptionMessage(message: 'at least ten years');

		$this->floor(archival: true)->check(retention: self::NINE_YEARS);
	}//end testNineYearsIsRefusedWhileAGovernmentRecordExists()

	/**
	 * Exactly ten years passes, and so does a short window on an instance without government records.
	 *
	 * @return void
	 */
	public function testTenYearsOrNoGovernmentRecordPasses(): void {
		$this->floor(archival: true)->check(retention: GovernmentRetentionFloor::MINIMUM_MILLISECONDS);
		$this->floor(archival: false)->check(retention: 7776000000);
		$this->assertSame(expected: 3653 * 86400 * 1000, actual: GovernmentRetentionFloor::MINIMUM_MILLISECONDS);
	}//end testTenYearsOrNoGovernmentRecordPasses()

	/**
	 * The handler refuses before it stores anything, and lets the refusal through as itself.
	 *
	 * @return void
	 */
	public function testTheHandlerStoresNothingWhenRefused(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->expects(matcher: $this->never())->method(constraint: 'setValueString');
		$handler = new ObjectRetentionHandler(appConfig: $appConfig, hooks: new RetentionSaveHooks(governmentFloor: $this->floor(archival: true)));

		$this->expectException(exception: RetentionBelowGovernmentFloorException::class);
		$handler->updateRetentionSettingsOnly(retentionData: ['objectDeleteRetention' => self::NINE_YEARS]);
	}//end testTheHandlerStoresNothingWhenRefused()

	/**
	 * A value that is not a number, or none at all, is refused while an archival schema exists.
	 *
	 * @return void
	 */
	public function testAValueThatIsNotANumberIsRefused(): void {
		$this->floor(archival: false)->check(retention: 'soon');
		$this->floor(archival: false)->check(retention: null);

		$this->expectException(exception: RetentionBelowGovernmentFloorException::class);
		$this->floor(archival: true)->check(retention: 'soon');
	}//end testAValueThatIsNotANumberIsRefused()

	/**
	 * A PUT that leaves out the retention cannot store the two-year default while a government record exists.
	 *
	 * @return void
	 */
	public function testAnOmittedRetentionIsRefusedAndNothingIsStored(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->expects(matcher: $this->never())->method(constraint: 'setValueString');
		$handler = new ObjectRetentionHandler(appConfig: $appConfig, hooks: new RetentionSaveHooks(governmentFloor: $this->floor(archival: true)));

		$this->expectException(exception: RetentionBelowGovernmentFloorException::class);
		$handler->updateRetentionSettingsOnly(retentionData: ['searchTrailRecordingMode' => 'off']);
	}//end testAnOmittedRetentionIsRefusedAndNothingIsStored()

	/**
	 * A floor over an instance whose only schemas are, or are not, archival.
	 *
	 * @param bool $archival Whether one of the schemas declares x-openregister-archival.
	 *
	 * @return GovernmentRetentionFloor
	 */
	private function floor(bool $archival): GovernmentRetentionFloor {
		$plain = $this->createMock(originalClassName: Schema::class);
		$plain->method('hasArchivalAnnotation')->willReturn(false);
		$record = $this->createMock(originalClassName: Schema::class);
		$record->method('hasArchivalAnnotation')->willReturn($archival);
		$mapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$mapper->method('findAllWithConfigurationKey')->with('x-openregister-archival', false)->willReturn([$plain, $record]);

		return new GovernmentRetentionFloor(schemaMapper: $mapper);
	}//end floor()
}//end class
