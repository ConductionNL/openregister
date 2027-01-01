<?php

/**
 * The Integrations adapter of Core's connected-sources port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ConnectedSources;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that the port reads through the system lookup and the reader-scoped list.
 */
#[CoversClass(ConnectedSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class ConnectedSourcesTest extends TestCase {

	/**
	 * A system lookup goes to findForSystem, never to the organisation-filtered reads.
	 *
	 * @return void
	 */
	public function testForSystemUsesTheSystemLookup(): void {
		$source = new Source();
		$mapper = $this->createMock(SourceMapperInterface::class);
		$mapper->expects($this->once())->method('findForSystem')->with('9')->willReturn($source);
		$mapper->expects($this->never())->method('findList');

		$this->assertSame($source, (new ConnectedSources($mapper))->forSystem('9'));
	}//end testForSystemUsesTheSystemLookup()

	/**
	 * A listing passes the list query through unchanged.
	 *
	 * @return void
	 */
	public function testConnectedSourcesPassesTheQueryThrough(): void {
		$query  = ListQuery::unbounded(filters: ['type' => 'database']);
		$source = new Source();
		$mapper = $this->createMock(SourceMapperInterface::class);
		$mapper->expects($this->once())->method('findList')->with($query)->willReturn([$source]);

		$this->assertSame([$source], (new ConnectedSources($mapper))->connectedSources($query));
	}//end testConnectedSourcesPassesTheQueryThrough()
}//end class
