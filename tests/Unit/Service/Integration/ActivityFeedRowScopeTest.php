<?php

/**
 * Which activity feed rows a reader's actor and visibility filters admit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\ActivityFeedRowScope;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ActivityFeedRowScope.
 */
class ActivityFeedRowScopeTest extends TestCase {

	/**
	 * A public row by Jan.
	 *
	 * @var array<string, mixed>
	 */
	private const ROW = ['actor' => 'jan', 'visibility' => 'public'];

	/**
	 * Without filters every row is admitted.
	 *
	 * @return void
	 */
	public function testNoFiltersAdmitEveryRow(): void {
		$scope = new ActivityFeedRowScope();

		$this->assertTrue(condition: $scope->admits(row: self::ROW, options: []));
		$this->assertTrue(condition: $scope->admits(row: ['actor' => 'piet', 'visibility' => 'internal'], options: []));
	}//end testNoFiltersAdmitEveryRow()

	/**
	 * An actor filter admits only that actor's rows; an empty or non-string actor filters nothing.
	 *
	 * @return void
	 */
	public function testTheActorFilterAdmitsOnlyThatActor(): void {
		$scope = new ActivityFeedRowScope();

		$this->assertTrue(condition: $scope->admits(row: self::ROW, options: ['actor' => 'jan']));
		$this->assertFalse(condition: $scope->admits(row: self::ROW, options: ['actor' => 'piet']));
		$this->assertFalse(condition: $scope->admits(row: self::ROW, options: ['actor' => 'Jan']));
		$this->assertTrue(condition: $scope->admits(row: self::ROW, options: ['actor' => '']));
		$this->assertTrue(condition: $scope->admits(row: self::ROW, options: ['actor' => ['jan', 'piet']]));
	}//end testTheActorFilterAdmitsOnlyThatActor()

	/**
	 * A visibility filter of public or internal admits only matching rows; any other value filters nothing.
	 *
	 * @return void
	 */
	public function testTheVisibilityFilterAdmitsOnlyThatVisibility(): void {
		$scope    = new ActivityFeedRowScope();
		$internal = ['actor' => 'jan', 'visibility' => 'internal'];

		$this->assertTrue(condition: $scope->admits(row: self::ROW, options: ['visibility' => 'public']));
		$this->assertFalse(condition: $scope->admits(row: self::ROW, options: ['visibility' => 'internal']));
		$this->assertTrue(condition: $scope->admits(row: $internal, options: ['visibility' => 'internal']));
		$this->assertFalse(condition: $scope->admits(row: $internal, options: ['visibility' => 'public']));
		$this->assertTrue(condition: $scope->admits(row: $internal, options: ['visibility' => 'all']));
		$this->assertTrue(condition: $scope->admits(row: $internal, options: ['visibility' => null]));
	}//end testTheVisibilityFilterAdmitsOnlyThatVisibility()

	/**
	 * Both filters must hold.
	 *
	 * @return void
	 */
	public function testBothFiltersMustHold(): void {
		$scope = new ActivityFeedRowScope();

		$this->assertTrue(condition: $scope->admits(row: self::ROW, options: ['actor' => 'jan', 'visibility' => 'public']));
		$this->assertFalse(condition: $scope->admits(row: self::ROW, options: ['actor' => 'jan', 'visibility' => 'internal']));
		$this->assertFalse(condition: $scope->admits(row: self::ROW, options: ['actor' => 'piet', 'visibility' => 'public']));
	}//end testBothFiltersMustHold()

	/**
	 * Only a declared public visibility, trimmed and case-insensitive, reads as public; everything else is internal.
	 *
	 * @return void
	 */
	public function testOnlyADeclaredPublicRowIsPublic(): void {
		$scope = new ActivityFeedRowScope();

		$this->assertSame(expected: 'public', actual: $scope->visibilityOf(row: ['visibility' => 'public']));
		$this->assertSame(expected: 'public', actual: $scope->visibilityOf(row: ['visibility' => ' PUBLIC ']));
		$this->assertSame(expected: 'internal', actual: $scope->visibilityOf(row: ['visibility' => 'internal']));
		$this->assertSame(expected: 'internal', actual: $scope->visibilityOf(row: ['visibility' => 'publiek']));
		$this->assertSame(expected: 'internal', actual: $scope->visibilityOf(row: ['visibility' => true]));
		$this->assertSame(expected: 'internal', actual: $scope->visibilityOf(row: []));
	}//end testOnlyADeclaredPublicRowIsPublic()
}//end class
