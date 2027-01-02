<?php

/**
 * The published-file digest contract keeps its values and is what the callers depend on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\BackgroundJob\Support\PublishedDigestWork;
use OCA\OpenRegister\Service\File\FilePublishingHandler;
use OCA\OpenRegister\Service\File\PublishedDigestInterface;
use OCA\OpenRegister\Service\File\PublishedDigestReader;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCA\OpenRegister\Service\File\PublishedDownloadGuard;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The constants keep their values under both names, and the callers take the interface.
 */
class PublishedDigestInterfaceTest extends TestCase {

	/**
	 * Every constant keeps its stored value, and the service still answers to its old names.
	 *
	 * @return void
	 */
	public function testTheConstantsKeepTheirValuesUnderBothNames(): void {
		$expected = [
			'ACTION'          => 'file.published',
			'METADATA_KEY'    => 'openregister-published-sha256',
			'MISMATCH_ACTION' => 'file.digest-mismatch',
			'IDENTICAL'       => 'identical',
			'CHANGED'         => 'changed',
		];

		$this->assertSame($expected, (new ReflectionClass(PublishedDigestInterface::class))->getConstants());
		foreach ($expected as $name => $value) {
			$this->assertSame($value, constant(PublishedDigestService::class.'::'.$name), $name);
		}
	}//end testTheConstantsKeepTheirValuesUnderBothNames()

	/**
	 * The service implements the interface, and the interface names each public operation of the service.
	 *
	 * @return void
	 */
	public function testTheServiceImplementsEveryOperationOfTheInterface(): void {
		$this->assertTrue(is_subclass_of(PublishedDigestService::class, PublishedDigestInterface::class));

		$operations = [];
		foreach ((new ReflectionClass(PublishedDigestInterface::class))->getMethods() as $method) {
			$operations[] = $method->getName();
		}

		sort($operations);
		$this->assertSame(
			['closePublication', 'digestOf', 'flagMismatch', 'publishSealed', 'recordMismatch', 'sealOf', 'verify'],
			$operations
		);
	}//end testTheServiceImplementsEveryOperationOfTheInterface()

	/**
	 * The callers take the interface, so no caller names the service class.
	 *
	 * @return void
	 */
	public function testTheCallersTakeTheInterface(): void {
		$holders = [
			PublishedDownloadGuard::class  => 'service',
			PublishedDigestReader::class   => 'service',
			FilePublishingHandler::class   => 'publishedDigests',
			PublishedDigestWork::class     => 'service',
		];

		foreach ($holders as $class => $parameter) {
			$found = null;
			foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $candidate) {
				if ($candidate->getName() === $parameter) {
					$found = (string) $candidate->getType();
				}
			}

			$this->assertSame(PublishedDigestInterface::class, $found, $class);
		}
	}//end testTheCallersTakeTheInterface()
}//end class
