<?php

/**
 * ProviderUnavailableExceptionTest
 *
 * The cause vocabulary of an unavailable integration provider and the details payload the UI renders.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/generic-integrations/spec.md#permitted-cause-vocabulary
 * @spec openspec/specs/generic-integrations/spec.md#getcause-returns-the-constructor-cause
 * @spec openspec/specs/generic-integrations/spec.md#getdetails-returns-the-cause-payload
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 */
#[CoversClass(\OCA\OpenRegister\Exception\ProviderUnavailableException::class)]
final class ProviderUnavailableExceptionTest extends TestCase {

	/**
	 * Exactly five cause constants exist, with these values.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#permitted-cause-vocabulary
	 *
	 * @return void
	 */
	public function testTheCauseVocabularyIsExactlyTheFivePermittedCauses(): void {
		$causes = array_filter(
			(new ReflectionClass(ProviderUnavailableException::class))->getConstants(),
			static fn (string $name): bool => str_starts_with($name, 'CAUSE_'),
			ARRAY_FILTER_USE_KEY
		);
		ksort($causes);

		$this->assertSame(
			[
				'CAUSE_CONNECTOR_CANNOT_WITHHOLD_BODIES' => 'connector-cannot-withhold-bodies',
				'CAUSE_OPENCONNECTOR_DOWN' => 'openconnector-down',
				'CAUSE_OPENCONNECTOR_SOURCE_MISSING' => 'openconnector-source-missing',
				'CAUSE_PROVIDER_AUTH' => 'provider-auth',
				'CAUSE_UPSTREAM_SERVICE_DOWN' => 'upstream-service-down',
			],
			$causes
		);
	}//end testTheCauseVocabularyIsExactlyTheFivePermittedCauses()

	/**
	 * getCause() returns the cause it was constructed with.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#getcause-returns-the-constructor-cause
	 *
	 * @return void
	 */
	public function testGetCauseReturnsTheConstructorCause(): void {
		$exception = new ProviderUnavailableException('down', ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN);

		$this->assertSame('openconnector-down', $exception->getCause());
	}//end testGetCauseReturnsTheConstructorCause()

	/**
	 * getDetails() is the `details.cause` payload and nothing else.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#getdetails-returns-the-cause-payload
	 *
	 * @return void
	 */
	public function testGetDetailsReturnsTheCausePayload(): void {
		$exception = new ProviderUnavailableException('down', 'upstream-service-down', null, 503);

		$this->assertSame(['cause' => 'upstream-service-down'], $exception->getDetails());
	}//end testGetDetailsReturnsTheCausePayload()
}//end class
