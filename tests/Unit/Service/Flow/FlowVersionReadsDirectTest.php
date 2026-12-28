<?php

/**
 * The three version reads of FlowVersionService, called by name: every version of a flow, one numbered version, and the graph a version pins.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowLifecycleGuard;
use OCA\OpenRegister\Service\Flow\FlowSemanticVersion;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowVersionGraphs;
use OCA\OpenRegister\Service\Flow\FlowVersionRows;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see FlowVersionService::versionsOf()}, {@see FlowVersionService::versionOf()} and {@see FlowVersionService::graphOfVersion()}.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowVersionGraphs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowVersionRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSemanticVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraphDiff::class)]
final class FlowVersionReadsDirectTest extends TestCase {

	/**
	 * The version rows.
	 *
	 * @var FlowVersionMapper&MockObject
	 */
	private FlowVersionMapper&MockObject $versions;

	/**
	 * The definition pin.
	 *
	 * @var FlowDefinitionPin&MockObject
	 */
	private FlowDefinitionPin&MockObject $pin;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->versions = $this->createMock(originalClassName: FlowVersionMapper::class);
		$this->pin      = $this->createMock(originalClassName: FlowDefinitionPin::class);
	}//end setUp()

	/**
	 * The service over the mocked version rows and pin.
	 *
	 * @return FlowVersionService The service.
	 */
	private function service(): FlowVersionService {
		$rows = new FlowVersionRows(
			versions: $this->versions,
			flows: $this->createMock(originalClassName: FlowMapper::class),
			db: $this->createMock(originalClassName: IDBConnection::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$graphs = new FlowVersionGraphs(
			pin: $this->pin,
			guard: $this->createMock(originalClassName: FlowLifecycleGuard::class),
			triggers: $this->createMock(originalClassName: FlowTriggerIndex::class),
			semver: new FlowSemanticVersion()
		);

		return new FlowVersionService(rows: $rows, graphs: $graphs);
	}//end service()

	/**
	 * Version $number of `flow-1`, pinned to $hash.
	 *
	 * @param integer $number The version number.
	 * @param string  $hash   The definition hash.
	 *
	 * @return FlowVersion The row.
	 */
	private function version(int $number, string $hash): FlowVersion {
		$row = new FlowVersion();
		$row->setFlowUuid('flow-1');
		$row->setVersion($number);
		$row->setDefinitionHash($hash);

		return $row;
	}//end version()

	/**
	 * versionsOf answers exactly the rows the mapper lists for that flow, in its order.
	 *
	 * @return void
	 */
	public function testVersionsOfAnswersTheMappersRowsForThatFlow(): void {
		$newest = $this->version(number: 2, hash: 'h2');
		$oldest = $this->version(number: 1, hash: 'h1');
		$this->versions->expects(self::once())->method('findAllForFlow')->with('flow-1')->willReturn([$newest, $oldest]);

		self::assertSame(expected: [$newest, $oldest], actual: $this->service()->versionsOf(flowUuid: 'flow-1'));
	}//end testVersionsOfAnswersTheMappersRowsForThatFlow()

	/**
	 * A flow without versions answers an empty list, not null.
	 *
	 * @return void
	 */
	public function testVersionsOfAFlowWithoutVersionsIsEmpty(): void {
		$this->versions->expects(self::once())->method('findAllForFlow')->with('flow-none')->willReturn([]);

		self::assertSame(expected: [], actual: $this->service()->versionsOf(flowUuid: 'flow-none'));
	}//end testVersionsOfAFlowWithoutVersionsIsEmpty()

	/**
	 * versionOf asks for that flow and that number and answers the row.
	 *
	 * @return void
	 */
	public function testVersionOfAnswersTheNumberedRow(): void {
		$row = $this->version(number: 3, hash: 'h3');
		$this->versions->expects(self::once())->method('find')->with('flow-1', 3)->willReturn($row);

		self::assertSame(expected: $row, actual: $this->service()->versionOf(flowUuid: 'flow-1', number: 3));
	}//end testVersionOfAnswersTheNumberedRow()

	/**
	 * An unknown version number answers null.
	 *
	 * @return void
	 */
	public function testVersionOfAnUnknownNumberIsNull(): void {
		$this->versions->expects(self::once())->method('find')->with('flow-1', 99)->willReturn(null);

		self::assertNull(actual: $this->service()->versionOf(flowUuid: 'flow-1', number: 99));
	}//end testVersionOfAnUnknownNumberIsNull()

	/**
	 * graphOfVersion resolves the version's own definition hash through the pin.
	 *
	 * @return void
	 */
	public function testGraphOfVersionResolvesItsDefinitionHash(): void {
		$graph = ['nodes' => [['id' => 'start']], 'edges' => []];
		$this->pin->expects(self::once())->method('graphFor')->with('h7')->willReturn($graph);

		self::assertSame(expected: $graph, actual: $this->service()->graphOfVersion(version: $this->version(number: 7, hash: 'h7')));
	}//end testGraphOfVersionResolvesItsDefinitionHash()

	/**
	 * A hash the pin cannot resolve answers null.
	 *
	 * @return void
	 */
	public function testGraphOfVersionUnresolvableIsNull(): void {
		$this->pin->expects(self::once())->method('graphFor')->with('gone')->willReturn(null);

		self::assertNull(actual: $this->service()->graphOfVersion(version: $this->version(number: 1, hash: 'gone')));
	}//end testGraphOfVersionUnresolvableIsNull()
}//end class
