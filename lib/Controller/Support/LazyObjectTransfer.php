<?php

/**
 * OpenRegister lazy object transfer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use LogicException;
use Psr\Container\ContainerInterface;

/**
 * The export and import services, built on first use instead of with the controller.
 *
 * Every OpenRegister page reads GET /api/registers at boot. Building the
 * registers controller built ObjectTransfer with it, and with that the export
 * service, the import service and the whole object service behind them: about
 * 6 ms of construction per request on PHP 8.3, for a read that never exports
 * or imports. This holder resolves ObjectTransfer from the container the first
 * time an export, template or import asks for it.
 *
 * @spec openspec/specs/register-service-extensions/spec.md
 */
final class LazyObjectTransfer {
	/**
	 * The transfer services, once resolved or when handed in.
	 *
	 * @var ObjectTransfer|null
	 */
	private ?ObjectTransfer $transfer = null;

	/**
	 * Remember where the transfer services come from.
	 *
	 * @param ContainerInterface|null $container Resolves ObjectTransfer on first use; null only with holding().
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * A holder for transfer services that already exist (tests, hand-built controllers).
	 *
	 * @param ObjectTransfer $transfer The transfer services to hand out.
	 *
	 * @return self The holder.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public static function holding(ObjectTransfer $transfer): self {
		$lazy = new self(container: null);
		$lazy->transfer = $transfer;
		return $lazy;
	}//end holding()

	/**
	 * The transfer services, resolved once.
	 *
	 * @return ObjectTransfer The export and import services.
	 *
	 * @throws LogicException When neither a container nor transfer services were given.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function get(): ObjectTransfer {
		if ($this->transfer !== null) {
			return $this->transfer;
		}

		if ($this->container === null) {
			throw new LogicException('LazyObjectTransfer has neither a container nor transfer services.');
		}

		$transfer = $this->container->get(ObjectTransfer::class);
		if ($transfer instanceof ObjectTransfer === false) {
			throw new LogicException('The container did not return ObjectTransfer.');
		}

		$this->transfer = $transfer;
		return $this->transfer;
	}//end get()
}//end class
