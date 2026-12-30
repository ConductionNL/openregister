<?php

/**
 * OpenRegister ObjectSaveOptions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Kernel\Contracts\Value;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectFindTarget;
use OCA\OpenRegister\Contract\SaveActor;
use OCA\OpenRegister\Contract\SavePolicy;

/**
 * The published ObjectSaveOptions, under the name openregister used before it was published.
 *
 * @deprecated Use \OCA\OpenRegister\Contract\ObjectSaveOptions, the published contract (task 7.2).
 *             This name keeps every construction, instanceof and type hint working.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ObjectSaveOptions extends \OCA\OpenRegister\Contract\ObjectSaveOptions {

	/**
	 * Constructor.
	 *
	 * @param ObjectFindTarget          $target        The register and schema the object is saved in.
	 * @param string|null               $uuid          The UUID of the object to update.
	 * @param array|null                $extend        Properties to extend the rendered result with.
	 * @param array|null                $uploadedFiles Uploaded files from multipart/form-data.
	 * @param SavePolicy                $policy        Events, validation, insert-only and duplicate-override choices.
	 * @param SaveActor                 $actor         The acting user and the owner the row is stamped with.
	 * @param ObjectEntityInterface|null $row           The stored row the caller already read; internal, not published.
	 *
	 * @phpstan-param array<array-key, mixed>|null $extend
	 * @phpstan-param array<array-key, mixed>|null $uploadedFiles
	 * @psalm-param   array<array-key, mixed>|null $extend
	 * @psalm-param   array<array-key, mixed>|null $uploadedFiles
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		ObjectFindTarget $target=new ObjectFindTarget(),
		?string $uuid=null,
		?array $extend=[],
		?array $uploadedFiles=null,
		SavePolicy $policy=new SavePolicy(),
		SaveActor $actor=new SaveActor(),
		public readonly ?ObjectEntityInterface $row=null,
	) {
		parent::__construct(target: $target, uuid: $uuid, extend: $extend, uploadedFiles: $uploadedFiles, policy: $policy, actor: $actor);
	}//end __construct()
}//end class
