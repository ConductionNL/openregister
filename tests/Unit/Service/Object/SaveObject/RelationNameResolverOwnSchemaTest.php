<?php

/**
 * RelationNameResolver: a failed read in the relation's own schema is logged and answers no name.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\RelationNameResolver;
use OCA\OpenRegister\Service\Object\SaveObject\RelationTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(RelationNameResolver::class)]
#[UsesClass(RelationTarget::class)]
final class RelationNameResolverOwnSchemaTest extends TestCase {

	/**
	 * A read that fails in the schema the relation names answers null and logs the field, uuid, schema and error.
	 *
	 * @return void
	 */
	public function testAFailedReadInTheOwnSchemaIsLoggedAndAnswersNoName(): void {
		$cache = $this->createMock(originalClassName: CacheHandlerInterface::class);
		$cache->method('preloadObjects')->willThrowException(exception: new RuntimeException(message: 'table gone'));

		$logged = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(matcher: $this->once())->method(constraint: 'warning')->willReturnCallback(callback: 
			function (string|\Stringable $message, array $context = []) use (&$logged): void {
				$logged = ['message' => (string) $message, 'context' => $context];
			}
		);

		$resolver = new RelationNameResolver(logger: $logger, cacheHandler: $cache);
		$name     = (new ReflectionMethod(objectOrMethod: RelationNameResolver::class, method: 'nameInOwnSchema'))->invokeArgs(
			object: $resolver,
			args: [new RelationTarget(uuid: 'u-1', fieldName: 'owner'), 8]
		);

		$this->assertNull(actual: $name);
		$this->assertSame(expected: '[MetadataHydrationHandler] Failed to read a related object in its own schema', actual: $logged['message']);
		$this->assertSame(
			expected: ['field' => 'owner', 'uuid' => 'u-1', 'schema' => 8, 'error' => 'table gone'],
			actual: array_diff_key($logged['context'], ['file' => true, 'line' => true])
		);
	}//end testAFailedReadInTheOwnSchemaIsLoggedAndAnswersNoName()
}//end class
