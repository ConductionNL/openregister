<?php

/**
 * The answer to an authorization edit held for a second administrator.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\GrantHoldInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Asks the grant hold whether an update is held and, when it is, answers 202 with
 * the held grant. Nothing of a held update is written: the authorization is
 * applied once a different administrator confirms it
 * (`POST /api/hardening/held-grants/{id}/confirm`).
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HeldGrantAnswer {

	/**
	 * The 202 for a held update, or null when the update may go on.
	 *
	 * @param ContainerInterface   $container   Resolves the grant hold.
	 * @param Register|Schema      $target      The register or schema being edited.
	 * @param array<string, mixed> $document    The incoming document.
	 * @param string               $requestedBy The editing administrator.
	 *
	 * @return JSONResponse|null The answer.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public static function for(ContainerInterface $container, Register|Schema $target, array $document, string $requestedBy): ?JSONResponse {
		$hold = self::holdFrom(container: $container);
		if ($hold === null) {
			return null;
		}

		$held = $hold->hold(target: $target, document: $document, requestedBy: $requestedBy);
		if ($held === null) {
			return null;
		}

		return self::accepted(held: $held);
	}//end for()

	/**
	 * The grant hold, or null when the container cannot build one.
	 *
	 * @param ContainerInterface $container Resolves the grant hold.
	 *
	 * @return GrantHoldInterface|null The hold.
	 */
	private static function holdFrom(ContainerInterface $container): ?GrantHoldInterface {
		try {
			$hold = $container->get(GrantHoldInterface::class);
		} catch (Throwable $unresolved) {
			// A container that cannot build the hold leaves the update as it was before holds existed.
			return null;
		}

		if ($hold instanceof GrantHoldInterface === false) {
			return null;
		}

		return $hold;
	}//end holdFrom()

	/**
	 * The 202 answer that carries the held grant.
	 *
	 * @param array<string, mixed> $held The held grant.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function accepted(array $held): JSONResponse {
		return new JSONResponse(
			data: [
				'held'      => true,
				'reason'    => 'grant_held',
				'message'   => sprintf(
					'This grant reaches %s%% of the register, above the %s%% threshold. It waits for a second administrator; nothing of this update was saved.',
					$held['share'],
					$held['threshold']
				),
				'heldGrant' => $held,
			],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end accepted()
}//end class
