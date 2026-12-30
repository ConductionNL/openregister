<?php

/**
 * InstanceSetObjectReaders: what an instance set reads from each exported object beyond its export.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\FieldEnvelopeOpenerInterface;

/**
 * The two optional readers {@see InstanceSetSerialiser} applies to the exported objects:
 * one reads their files into the set, the other opens their field-encrypted values for an
 * encrypted set. Either may be absent: without the first the set carries no files, without
 * the second an encrypted set leaves field-encrypted values out as a plain set does.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */
final class InstanceSetObjectReaders {
	/**
	 * Constructor.
	 *
	 * @param InstanceFileCollector|null        $files  Reads the objects' files into the set.
	 * @param FieldEnvelopeOpenerInterface|null $fields Opens field-encrypted values for an encrypted set.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?InstanceFileCollector $files=null,
		public readonly ?FieldEnvelopeOpenerInterface $fields=null,
	) {
	}//end __construct()
}//end class
