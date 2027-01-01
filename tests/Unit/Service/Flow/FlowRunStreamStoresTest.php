<?php

/**
 * FlowRunStreamStores: what a stream walk persists through, unset by default.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use Error;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowPlaceClaims;
use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\Flow\FlowRunStreamStores;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle holds exactly what it was given, and nothing when given nothing.
 */
#[CoversClass(FlowRunStreamStores::class)]
final class FlowRunStreamStoresTest extends TestCase {

	/**
	 * Without arguments every store is null, so the run walks one in-memory stream.
	 *
	 * @return void
	 */
	public function testEveryStoreIsUnsetByDefault(): void {
		$stores = new FlowRunStreamStores();

		$this->assertNull($stores->streamMapper);
		$this->assertNull($stores->claims);
		$this->assertNull($stores->commit);
	}//end testEveryStoreIsUnsetByDefault()

	/**
	 * Each collaborator passed in is the same instance read back.
	 *
	 * @return void
	 */
	public function testItHoldsTheGivenCollaborators(): void {
		$mapper = $this->createMock(FlowStreamMapperInterface::class);
		$claims = $this->createMock(FlowPlaceClaims::class);
		$commit = $this->createMock(FlowRunCommit::class);

		$stores = new FlowRunStreamStores(streamMapper: $mapper, claims: $claims, commit: $commit);

		$this->assertSame($mapper, $stores->streamMapper);
		$this->assertSame($claims, $stores->claims);
		$this->assertSame($commit, $stores->commit);
	}//end testItHoldsTheGivenCollaborators()

	/**
	 * A partial bundle keeps the unnamed stores null.
	 *
	 * @return void
	 */
	public function testAPartialBundleLeavesTheOthersUnset(): void {
		$mapper = $this->createMock(FlowStreamMapperInterface::class);

		$stores = new FlowRunStreamStores(streamMapper: $mapper);

		$this->assertSame($mapper, $stores->streamMapper);
		$this->assertNull($stores->claims);
		$this->assertNull($stores->commit);
	}//end testAPartialBundleLeavesTheOthersUnset()

	/**
	 * The bundle is read-only once built.
	 *
	 * @return void
	 */
	public function testTheBundleCannotBeChangedAfterConstruction(): void {
		$stores = new FlowRunStreamStores();

		$this->expectException(Error::class);
		$stores->claims = $this->createMock(FlowPlaceClaims::class);
	}//end testTheBundleCannotBeChangedAfterConstruction()
}//end class
