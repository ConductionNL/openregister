<?php

/**
 * File Review Default
 *
 * Checks the instance review default a file settings save submits: who owns a
 * redaction decision on a file that belongs to no schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use Psr\Container\ContainerInterface;

/**
 * The instance review default from a settings save, refused when unsound.
 *
 * The review policy is looked up when a declaration is checked, not injected:
 * its implementation reads the instance default through the file settings
 * handler, so injecting it there would be a cycle.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class FileReviewDefault {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves the review policy port; without one no declaration can be checked.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The review default to store for a submitted declaration.
	 *
	 * An explicit null clears it; anything else is checked by the review policy.
	 *
	 * @param mixed $declaration The submitted declaration.
	 *
	 * @return array<string, mixed>|null The declaration to store, or null when there is none.
	 *
	 * @throws InvalidArgumentException When the declaration names an ownership nobody can honour,
	 *                                  or there is no review policy to check it with.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function submitted(mixed $declaration): ?array {
		if ($declaration === null) {
			return null;
		}

		if ($this->container === null) {
			throw new InvalidArgumentException('A review default cannot be checked without the review policy.');
		}

		$reviewPolicy = $this->container->get(ReviewPolicySettingsInterface::class);

		return $reviewPolicy->normalise(declaration: $declaration);
	}//end submitted()
}//end class
