<?php

/**
 * The brute-force throttle in front of the consumer credential check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\Bruteforce\MaxDelayReached;
use Psr\Log\LoggerInterface;

/**
 * Slows down an address that keeps presenting refused consumer credentials.
 *
 * A uniform 401 hides WHICH part of a credential was wrong; it does nothing
 * about how fast a caller may keep guessing keys. This is the other half. A
 * throttler that fails is logged and the refusal it was counting still stands.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final readonly class ConsumerCredentialThrottle {

	/**
	 * The brute-force action a refused consumer credential counts against.
	 *
	 * @var string
	 */
	public const ACTION = 'openregister_consumer_credential';

	/**
	 * Hold the throttler and the logger.
	 *
	 * @param IThrottler      $throttler Nextcloud's brute-force throttler.
	 * @param LoggerInterface $logger    Records a throttler that failed.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function __construct(
		private IThrottler $throttler,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Wait out the address's delay before a credential is checked.
	 *
	 * @param string $address The caller's remote address.
	 *
	 * @return void
	 *
	 * @throws MaxDelayReached When the address has guessed too often.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function holdBack(string $address): void {
		$this->throttler->sleepDelayOrThrowOnMax(ip: $address, action: self::ACTION);
	}//end holdBack()

	/**
	 * Count one refused credential from the address.
	 *
	 * @param string $address The caller's remote address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function countRefusal(string $address): void {
		try {
			$this->throttler->registerAttempt(action: self::ACTION, ip: $address);
		} catch (\Throwable $failure) {
			$this->logger->warning('[ConsumerCredentialThrottle] registerAttempt failed: '.$failure->getMessage());
		}
	}//end countRefusal()
}//end class
