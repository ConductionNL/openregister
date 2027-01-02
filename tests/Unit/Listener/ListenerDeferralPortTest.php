<?php

/**
 * Tests that three listeners take the Kernel deferral port, not the Core sub-interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Listener\AnnotationNotificationListener;
use OCA\OpenRegister\Listener\Support\SourceRecordChangeServices;
use OCA\OpenRegister\Listener\TranslationProjectionListener;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface as CoreDeferral;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * The listeners outside Core reach the deferral buffer through the Kernel port, and the
 * port resolves to the same service as the Core interface, so the buffers still coalesce.
 */
final class ListenerDeferralPortTest extends TestCase {

	/**
	 * The classes that take the deferral buffer in their constructor.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function consumers(): array {
		return [
			'annotation notifications' => [AnnotationNotificationListener::class],
			'source record changes'    => [SourceRecordChangeServices::class],
			'translation projection'   => [TranslationProjectionListener::class],
		];
	}//end consumers()

	/**
	 * Each consumer's `$deferral` parameter is typed with the Kernel port.
	 *
	 * @param class-string $class The consumer.
	 *
	 * @return void
	 */
	#[DataProvider('consumers')]
	public function testTheDeferralParameterIsTheKernelPort(string $class): void {
		$type = $this->deferralParameter(class: $class)->getType();

		$this->assertInstanceOf(expected: ReflectionNamedType::class, actual: $type);
		$this->assertSame(expected: ListenerDeferralInterface::class, actual: $type->getName());
	}//end testTheDeferralParameterIsTheKernelPort()

	/**
	 * The port and the Core interface are bound to one service class.
	 *
	 * @return void
	 */
	public function testThePortAndTheCoreInterfaceShareOneService(): void {
		$this->assertSame(
			expected: CoreServiceBindings::bindings()[CoreDeferral::class],
			actual: CoreServiceBindings::bindings()[ListenerDeferralInterface::class]
		);
	}//end testThePortAndTheCoreInterfaceShareOneService()

	/**
	 * The constructor parameter named `deferral` of a class.
	 *
	 * @param class-string $class The consumer.
	 *
	 * @return ReflectionParameter
	 */
	private function deferralParameter(string $class): ReflectionParameter {
		$constructor = (new \ReflectionClass(objectOrClass: $class))->getConstructor();
		$this->assertNotNull(actual: $constructor);
		foreach ($constructor->getParameters() as $parameter) {
			if ($parameter->getName() === 'deferral') {
				return $parameter;
			}
		}

		$this->fail(message: $class . ' has no $deferral constructor parameter');
	}//end deferralParameter()
}//end class
