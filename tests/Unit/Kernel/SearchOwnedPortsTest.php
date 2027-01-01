<?php

/**
 * The ports Search offers higher areas: their methods, their implementations and their bindings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingAdministrationInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchScopesInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\VectorIndexInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\VectorSearchInterface;
use OCA\OpenRegister\Search\SearchScopeCatalog;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Search\Service\SavedViews;
use OCA\OpenRegister\Search\Service\Vectorization\ChunkVectorIndex;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddings;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each Search-owned port lists only what its callers use, is implemented by its Search class and bound in SearchWiring.
 */
final class SearchOwnedPortsTest extends TestCase {

	/**
	 * Port, implementing class and the port's methods.
	 *
	 * @return array<string, array{0: class-string, 1: class-string, 2: list<string>}>
	 */
	public static function ports(): array {
		return [
			'saved views' => [SavedViewsInterface::class, SavedViews::class, ['ownedBy', 'find']],
			'vector search' => [VectorSearchInterface::class, VectorEmbeddings::class, ['semanticSearch', 'hybridSearch']],
			'embedding administration' => [
				EmbeddingAdministrationInterface::class,
				VectorEmbeddings::class,
				['getVectorStats', 'checkEmbeddingModelMismatch', 'clearAllEmbeddings', 'testEmbedding'],
			],
			'vector index' => [VectorIndexInterface::class, ChunkVectorIndex::class, ['vectorizeBatch', 'storeChunk', 'backfill']],
			'search scopes' => [SearchScopesInterface::class, SearchScopeCatalog::class, ['describe', 'providers']],
		];
	}//end ports()

	/**
	 * The port has exactly its methods.
	 *
	 * @param class-string $port    The port.
	 * @param class-string $service The implementing class.
	 * @param list<string> $methods The methods.
	 *
	 * @return void
	 */
	#[DataProvider('ports')]
	public function testThePortListsOnlyItsMethods(string $port, string $service, array $methods): void {
		unset($service);
		$this->assertSame($methods, get_class_methods($port));
	}//end testThePortListsOnlyItsMethods()

	/**
	 * The Search class implements the port and SearchWiring binds the port to it.
	 *
	 * @param class-string $port    The port.
	 * @param class-string $service The implementing class.
	 * @param list<string> $methods The methods.
	 *
	 * @return void
	 */
	#[DataProvider('ports')]
	public function testSearchImplementsAndBindsThePort(string $port, string $service, array $methods): void {
		unset($methods);
		$this->assertTrue(is_subclass_of($service, $port), $service . ' must implement ' . $port);
		$this->assertSame($service, SearchWiring::bindings()[$port]);

		$context = new RecordingRegistrationContext();
		SearchWiring::register(context: $context);
		$this->assertContains(['alias' => $port, 'target' => $service], $context->aliases);
	}//end testSearchImplementsAndBindsThePort()
}//end class
