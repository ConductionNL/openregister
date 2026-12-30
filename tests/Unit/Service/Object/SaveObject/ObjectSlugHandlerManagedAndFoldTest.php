<?php

/**
 * Direct tests for ObjectSlugHandler::isManaged() and foldKey().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
final class ObjectSlugHandlerManagedAndFoldTest extends TestCase {
	use BuildsObjectSlugHandler;

	/**
	 * The handler, with collaborators these two methods never reach.
	 *
	 * @return ObjectSlugHandler
	 */
	private function handler(): ObjectSlugHandler {
		return $this->buildSlugHandler(
			$this->createMock(MagicMapper::class),
			$this->createMock(MetadataHydrationHandler::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end handler()

	/**
	 * Schema configurations and whether they opt into managed slugs.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: bool}>
	 */
	public static function configurations(): array {
		return [
			'no configuration'       => [null, false],
			'no slug field'          => [['objectNameField' => 'naam'], false],
			'a slug field'           => [['objectSlugField' => 'naam'], true],
			'a padded slug field'    => [['objectSlugField' => ' naam '], true],
			'a blank slug field'     => [['objectSlugField' => '   '], false],
			'an empty slug field'    => [['objectSlugField' => ''], false],
			'a non-text slug field'  => [['objectSlugField' => ['naam']], false],
			'a null slug field'      => [['objectSlugField' => null], false],
			'a number slug field'    => [['objectSlugField' => 7], false],
		];
	}//end configurations()

	/**
	 * A schema manages slugs only when it names a non-blank objectSlugField.
	 *
	 * @param array<string, mixed>|null $configuration The schema configuration.
	 * @param bool                      $managed       Whether slugs are managed.
	 *
	 * @return void
	 */
	#[DataProvider('configurations')]
	public function testIsManaged(?array $configuration, bool $managed): void {
		$schema = new Schema();
		if ($configuration !== null) {
			$schema->setConfiguration($configuration);
		}

		$this->assertSame($managed, $this->handler()->isManaged($schema));
	}//end testIsManaged()

	/**
	 * The fold key is the trimmed, lower-cased slug, multibyte-safe.
	 *
	 * @return void
	 */
	public function testFoldKeyTrimsAndLowersCase(): void {
		$handler = $this->handler();

		$this->assertSame('besluit-2026', $handler->foldKey('  Besluit-2026 '));
		$this->assertSame('één-ÿ', $handler->foldKey('ÉÉN-Ÿ'));
		$this->assertSame('', $handler->foldKey("\t\n"));
		$this->assertSame($handler->foldKey('Zaak-1'), $handler->foldKey('zaak-1'));
	}//end testFoldKeyTrimsAndLowersCase()
}//end class
