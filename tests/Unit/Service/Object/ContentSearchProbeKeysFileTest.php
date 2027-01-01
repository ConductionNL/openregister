<?php

/**
 * The dropped-key lists ContentSearchProbes reads from content-search-probe-keys.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ContentSearchProbes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The lists hold the keys the constants named, and the probe drops every one of them while
 * keeping the search terms and property filters.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ContentSearchProbes::class)]
class ContentSearchProbeKeysFileTest extends TestCase {
	private const DROPPED = [
		'_limit', '_offset', '_page', '_facetable', '_facets', '_aggregations', '_extend', '_fields',
		'_content_search', '_register', '_registers', '_schema', '_schemas', 'register', 'schema', '_ids',
	];

	public function testTheSelfKeysAreTheScopeKeys(): void {
		$this->assertSame(['register', 'registers', 'schema', 'schemas'], (new ContentSearchProbes())->droppedSelfKeys());
	}

	public function testTheProbeDropsEveryListedKeyAndKeepsTheRest(): void {
		$query = array_fill_keys(self::DROPPED, 'x');
		$query['_search'] = 'permit';
		$query['colour']  = 'red';
		$query['@self']   = ['register' => 1, 'registers' => [1], 'schema' => 2, 'schemas' => [2], 'owner' => 'alice'];

		$probe = (new ContentSearchProbes())->probeQuery($query);

		$this->assertSame(['_search' => 'permit', 'colour' => 'red', '@self' => ['owner' => 'alice'], '_offset' => 0], $probe);
	}

	public function testTheFileHoldsExactlyTheTwoLists(): void {
		$path = __DIR__ . '/../../../../lib/Service/Object/content-search-probe-keys.json';
		$file = json_decode((string) file_get_contents($path), true, 3, JSON_THROW_ON_ERROR);

		$this->assertSame(['_about', 'dropped', 'droppedSelf'], array_keys($file));
		$this->assertSame(self::DROPPED, $file['dropped']);
	}
}
