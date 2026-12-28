<?php

/**
 * DbalObjectSourceProvider counts a failed connection on the source's breaker and fails closed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\DbalReadGuards;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\DbalConnectionException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalAggregator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalReadGuards::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DbalObjectSourceProviderBreakerTest extends TestCase {

	/**
	 * A connection that cannot be made is recorded as a failure on the breaker and rethrown.
	 *
	 * @return void
	 */
	public function testAFailedConnectionIsRecordedAndRethrown(): void {
		$source = new Source();
		$source->setId(42);

		$failure = new DbalConnectionException('host unreachable');
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->expects($this->once())->method('getConnection')->with($source)->willThrowException($failure);

		$breakers = $this->createMock(DependencyBreakerInterface::class);
		$breakers->method('sourceKey')->with('42')->willReturn('source:42');
		$breakers->expects($this->once())->method('allow')->with('source:42');
		$breakers->expects($this->once())->method('recordFailure')->with('source:42');

		$provider = new DbalObjectSourceProvider(
			sources: $this->createMock(ConnectedSourcesInterface::class),
			connectionFactory: $factory,
			logger: new NullLogger(),
			guards: new DbalReadGuards(breakers: $breakers)
		);

		try {
			(new \ReflectionMethod(DbalObjectSourceProvider::class, 'connect'))->invoke($provider, $source);
			$this->fail('The connection failure was swallowed.');
		} catch (DbalConnectionException $e) {
			$this->assertSame($failure, $e);
		}
	}//end testAFailedConnectionIsRecordedAndRethrown()
}//end class
