<?php

/**
 * Y58: the Files image redaction reaches Core's image burner through its Kernel contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\ImageBurnerInterface;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRedactionRendering;
use OCA\OpenRegister\Service\File\OfficeMediaBurner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The image redaction service and the office media burner (Files) name only the contract.
 */
final class ImageBurnerPortBindingTest extends TestCase {

	public function testTheBurnerImplementsTheContract(): void {
		$this->assertContains(ImageBurnerInterface::class, class_implements(ImageBurner::class));
	}//end testTheBurnerImplementsTheContract()

	public function testTheContractIsBoundInTheFilesMap(): void {
		$this->assertSame(ImageBurner::class, FilesRegistrar::BINDINGS[ImageBurnerInterface::class]);
	}//end testTheContractIsBoundInTheFilesMap()

	public function testThePdfTypeIsUnchanged(): void {
		$this->assertSame('application/pdf', ImageBurner::PDF_TYPE);
		$this->assertSame(ImageBurner::PDF_TYPE, ImageBurnerInterface::PDF_TYPE);
	}//end testThePdfTypeIsUnchanged()

	/**
	 * The Files caller types its burner against the contract.
	 *
	 * @param class-string $caller The calling class.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerTypesTheBurnerAgainstTheContract(string $caller): void {
		$parameters = (new ReflectionClass($caller))->getConstructor()?->getParameters() ?? [];
		$burner     = array_values(array_filter($parameters, static fn ($p): bool => $p->getName() === 'burner'));

		$this->assertCount(1, $burner);
		$this->assertSame(ImageBurnerInterface::class, (string) $burner[0]->getType());
	}//end testTheCallerTypesTheBurnerAgainstTheContract()

	/**
	 * The Files callers of the burner.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function callers(): array {
		return [
			'image redaction service, through its rendering bundle' => [ImageRedactionRendering::class],
			'office media burner' => [OfficeMediaBurner::class],
		];
	}//end callers()
}//end class
