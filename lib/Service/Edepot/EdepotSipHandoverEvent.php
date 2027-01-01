<?php

/**
 * EdepotSipHandoverEvent: an e-Depot SIP package handed to a connector on this instance.
 *
 * OpenRegister assembles the SIP; a connector app (integriq, formerly
 * OpenConnector) pushes it through one of its sources. When that connector runs
 * on the same Nextcloud, the handover stays in the PHP process instead of an
 * HTTP call to our own server (#1262): nothing leaves the process, so nothing
 * on the way can intercept or rewrite it, and no base URL has to be guessed.
 *
 * A listener that owns the named source answers with {@see accept()} (the
 * transfer reference, for example its call log id) or {@see refuse()} (why it
 * cannot). The first answer wins. With {@see isProbe()} true the listener only
 * says whether the source exists, and pushes nothing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use OCP\EventDispatcher\Event;

/**
 * Carries one SIP package (or a probe) to the connector that owns the source.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
 */
class EdepotSipHandoverEvent extends Event {
	/**
	 * Whether a listener answered.
	 *
	 * @var bool
	 */
	private bool $answered = false;

	/**
	 * The transfer reference a listener accepted with.
	 *
	 * @var string|null
	 */
	private ?string $reference = null;

	/**
	 * Why a listener refused, or null.
	 *
	 * @var string|null
	 */
	private ?string $refusal = null;

	/**
	 * Constructor.
	 *
	 * @param string                                                                $sourceId The connector source to push through.
	 * @param array{type: string, filePath: string, fileName: string, fileSize: int|false}|null $payload  The SIP package, or null for a probe.
	 */
	public function __construct(
		private readonly string $sourceId,
		private readonly ?array $payload,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The connector source to push through.
	 *
	 * @return string The source id.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function getSourceId(): string {
		return $this->sourceId;
	}//end getSourceId()

	/**
	 * The SIP package to push, or null for a probe.
	 *
	 * @return array{type: string, filePath: string, fileName: string, fileSize: int|false}|null The payload.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function getPayload(): ?array {
		return $this->payload;
	}//end getPayload()

	/**
	 * Whether this only asks if the source exists.
	 *
	 * @return bool True for a probe.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function isProbe(): bool {
		return $this->payload === null;
	}//end isProbe()

	/**
	 * Take the package (or confirm the source, for a probe). The first answer wins.
	 *
	 * @param string $reference The transfer reference, for example a call log id ('' for a probe).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function accept(string $reference): void {
		if ($this->answered === true) {
			return;
		}

		$this->answered  = true;
		$this->reference = $reference;
	}//end accept()

	/**
	 * Refuse the package for a stated reason. The first answer wins.
	 *
	 * @param string $reason Why the connector cannot take it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function refuse(string $reason): void {
		if ($this->answered === true) {
			return;
		}

		$this->answered = true;
		$this->refusal  = $reason;
	}//end refuse()

	/**
	 * Whether any listener answered.
	 *
	 * @return bool True when accepted or refused.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function isAnswered(): bool {
		return $this->answered;
	}//end isAnswered()

	/**
	 * The accepted reference, or null when refused or unanswered.
	 *
	 * @return string|null The reference.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function getReference(): ?string {
		return $this->reference;
	}//end getReference()

	/**
	 * The refusal reason, or null.
	 *
	 * @return string|null The reason.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
	 */
	public function getRefusal(): ?string {
		return $this->refusal;
	}//end getRefusal()
}//end class
