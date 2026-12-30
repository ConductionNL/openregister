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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\VectorResultFilter::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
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
