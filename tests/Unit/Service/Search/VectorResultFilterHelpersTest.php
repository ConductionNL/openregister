<?php

/**
 * VectorResultFilter helpers: an anonymous caller has no view scopes, malformed metadata, and single ids.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\VectorResultFilter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Search\VectorResultFilter
 * @uses \OCA\OpenRegister\Contract\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Contract\BulkSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectSelection
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\Contract\SearchOptions
 */
final class VectorResultFilterHelpersTest extends TestCase {

	/**
	 * The filter, with every collaborator mocked; the session has no user.
	 *
	 * @return VectorResultFilter
	 */
	private function filter(): VectorResultFilter {
		$ctor = (new \ReflectionClass(VectorResultFilter::class))->getConstructor();
		$args = [];
		foreach ($ctor->getParameters() as $parameter) {
			$args[] = $this->createMock((string)$parameter->getType());
		}

		return new VectorResultFilter(...$args);
	}//end filter()

	/**
	 * Invoke a private method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		return (new \ReflectionMethod(VectorResultFilter::class, $method))->invokeArgs($this->filter(), $args);
	}//end call()

	/**
	 * Without a signed-in user no view scopes apply.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerHasNoViewScopes(): void {
		$this->assertSame([], $this->call('viewScopes', [['view-1']]));
	}//end testAnAnonymousCallerHasNoViewScopes()

	/**
	 * Metadata that is no array reads as none.
	 *
	 * @return void
	 */
	public function testNonArrayMetadataReadsAsNone(): void {
		$this->assertSame([], $this->call('metadataOf', [['metadata' => 'oops']]));
	}//end testNonArrayMetadataReadsAsNone()

	/**
	 * One id is a list of one; empty strings and non-scalars are dropped.
	 *
	 * @return void
	 */
	public function testIdListNormalisesSingleIdsAndDropsJunk(): void {
		$this->assertSame(['7'], $this->call('idList', [7]));
		$this->assertSame(['3', 'beleid'], $this->call('idList', [[3, '', 'beleid', null, 1.5]]));
	}//end testIdListNormalisesSingleIdsAndDropsJunk()
}//end class
