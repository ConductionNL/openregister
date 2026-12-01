<?php

/**
 * The one resolved answer to "what happens to this object, and when".
 *
 * 🔴 THIS EXISTS BECAUSE THE ANSWER WAS SCATTERED AND THE ABSTRACT SLOT WAS
 * EMPTY. `@self._retention` has been declared in `ObjectEntity::getObjectArray()`
 * since add-archival-annotation-support, and `setArchivalRetention()` — the only
 * way to fill it — was called from exactly one place in the whole repository: a
 * unit test. Every consumer that asked an object what its archival constraints
 * were therefore got nothing, while the facts themselves sat in five different
 * shapes nobody had merged:
 *
 *   1. `retention.archiefnominatie` / `bewaartermijn` / `archiefactiedatum`,
 *      written by {@see \OCA\OpenRegister\Service\RetentionService::applyArchivalMetadata()}
 *      but only for schemas whose `archive` block is enabled;
 *   2. `retention.annotation`, the `x-openregister-archival` evaluation written
 *      by RenderObject, in `effectiveRetention` / `matchedRule` / `expiresAt`;
 *   3. `retention.legalHold`, which overrides both and which neither of the
 *      other two mentions;
 *   4. the object's OWN archival properties, in the ZGW zaak vocabulary, which
 *      an app implementing that API declares as ordinary schema fields;
 *   5. `@self.tmlo` — the block {@see \OCA\OpenRegister\Service\TmloService}
 *      populates and validates and {@see \OCA\OpenRegister\Service\Edepot\MdtoXmlGenerator}
 *      exports from. THIS ONE WAS MISSED on the first pass, so an object whose
 *      archival metadata lived only in `tmlo` resolved to no decision at all —
 *      the exact silence this class exists to end, reproduced one level up.
 *      Recorded as gap A1 in openspec/changes/archive/2026-11-30-archival-conformance.
 *
 * VOCABULARY. The resolved keys are MDTO CONCEPTS IN ENGLISH. MDTO supersedes
 * TMLO, so `archiefnominatie` is the superseded spelling of MDTO's `waardering`
 * and the abstract key is `appraisal`. The stored blocks keep their own
 * spellings — this class reads them all and answers in one.
 *
 * It reads; it never writes to storage and it never decides that anything may be
 * destroyed. That stays with RetentionService and the destruction pipeline.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Merges every archival source an object carries into one resolved
 * `@self._retention` decision, in MDTO concepts with English keys.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity IS the job.
 *              Five stored blocks describe the same arc in different words, and
 *              each branch here is one source this class had to learn to read;
 *              the class exists because those branches used to be spread over
 *              the codebase and had already drifted apart. Folding them together
 *              would not simplify the problem, it would hide which source
 *              answered, which is the one thing a records officer needs when a
 *              disposal date looks wrong.
 */
class ArchivalDecisionResolver {

    /**
     * The record-state vocabulary lives in RecordState, not here.
     *
     * 🔴 THIS CLASS USED TO KEEP ITS OWN COPY, AND THE COPY HAD DRIFTED. It
     * knew `actief`, `semi_statisch`, `overgebracht`, `vernietigd` and
     * `nog_te_archiveren`, but not `gearchiveerd`, which RecordState has always
     * listed as semi-static. A record stored with that spelling resolved to the
     * raw Dutch word, so a consumer comparing against `semi_static` saw no
     * match, from the one layer whose job is to hand out a single vocabulary.
     *
     * The Dutch spellings are a compatibility shim for stored data, not a
     * translation between two live conventions: RetentionService now writes the
     * English lifecycle. TmloService keeps its own Dutch spellings for
     * `tmlo.archiefstatus`, which is a separate block with its own transition
     * matrix and its own MDTO export mapping.
     */

    /**
     * States after which the record may not be changed.
     *
     * Mirrors `RetentionService::IMMUTABLE_STATUSES`. A record that has been
     * transferred to an e-Depot or destroyed is no longer this system's to
     * alter, and a consumer needs to know that to grey an edit rather than
     * offer one the server will refuse.
     *
     * @var array<int, string>
     */
    private const IMMUTABLE_STATES = ['transferred', 'destroyed'];

    /**
     * The archival facts MDTO asks for, each with its TMLO spelling.
     *
     * The abstract key is also the key in the retention block and in the
     * evaluated annotation.
     *
     * @var array<string, string>
     */
    private const TMLO_FACT_KEYS = [
        'aggregationLevel' => 'aggregatieniveau',
        'useRestriction' => 'beperkingGebruik',
        'temporalCoverage' => 'dekkingInTijd',
    ];

    /**
     * The ZGW archival properties a record may declare, both spellings each.
     *
     * @var array<string, array<int, string>>
     */
    private const DECLARED_FIELDS = [
        'appraisal' => ['archiveNomination', 'archiefnominatie'],
        'disposalDate' => ['archiveActionDate', 'archiefactiedatum'],
        'recordState' => ['archiveStatus', 'archiefstatus'],
    ];

    /**
     * Resolve an object's archival decision.
     *
     * Returns null when the object has nothing to say about its own archiving.
     * Null means the key is omitted from `@self` entirely, which is deliberate:
     * an empty `_retention: {}` reads as "we looked and there is no obligation",
     * and a records officer must be able to tell that apart from "this schema
     * never declared one".
     *
     * @param ObjectEntity $entity The object to resolve for.
     *
     * @return array<string, mixed>|null The resolved decision, or null when there is none.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    public function resolve(ObjectEntity $entity): ?array {
        $sources = $this->sourcesOf(entity: $entity);

        $decision = $this->classification(entity: $entity, sources: $sources);
        $decision = $this->withPeriodAndDate(decision: $decision, sources: $sources);
        $decision = $this->withRecordState(decision: $decision, sources: $sources);
        $decision = $this->withDeclaredFacts(decision: $decision, sources: $sources);
        $decision = $this->withProvenance(decision: $decision, sources: $sources);
        $decision = $this->withAnnotation(decision: $decision, annotation: $sources->annotation);

        // Omitted, not nulled, so every verb returns the same block. The read
        // path strips empty values and create does not; see UnestablishedValues.
        return $this->establishedOrNull(decision: (new UnestablishedValues())->without(values: $decision));
    }//end resolve()

    /**
     * Read the blocks the decision is resolved from off the object.
     *
     * @param ObjectEntity $entity The object to resolve for.
     *
     * @return ArchivalDecisionSources The blocks.
     */
    private function sourcesOf(ObjectEntity $entity): ArchivalDecisionSources {
        $retention = $this->blockOf(value: $entity->getRetention());

        // GAP A1: the TMLO block is a first-class source, not an afterthought.
        // TmloService writes it, MdtoXmlGenerator exports from it, and until
        // this line it was the one source `_retention` could not see.
        return new ArchivalDecisionSources(
            retention: $retention,
            tmlo: $this->blockOf(value: $entity->getTmlo()),
            annotation: $this->blockOf(value: ($retention['annotation'] ?? [])),
            declared: $this->declaredArchivalFields(entity: $entity)
        );
    }//end sourcesOf()

    /**
     * A stored block, or an empty one when it is absent or not an array.
     *
     * @param mixed $value The stored block.
     *
     * @return array<string, mixed> The block.
     */
    private function blockOf(mixed $value): array {
        if (is_array($value) === false) {
            return [];
        }

        return $value;
    }//end blockOf()

    /**
     * Start the decision: the appraisal, the disposal category and the legal hold.
     *
     * @param ObjectEntity            $entity   The object being resolved.
     * @param ArchivalDecisionSources $sources  The blocks the decision is resolved from.
     *
     * @return array<string, mixed> The decision so far.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function classification(ObjectEntity $entity, ArchivalDecisionSources $sources): array {
        $appraisal = $sources->firstText('retention.archiefnominatie', 'tmlo.archiefnominatie', 'declared.appraisal');
        $category = $sources->firstText('retention.classification', 'tmlo.classification', 'tmlo.vernietigingsCategorie');

        return [
            'appraisal' => $this->normaliseAppraisal(value: $appraisal),
            'disposalCategory' => $category,
            'legalHold' => $this->resolveLegalHold(entity: $entity, retention: $sources->retention),
        ];
    }//end classification()

    /**
     * Add the retention period and the disposal date.
     *
     * @param array<string, mixed>    $decision The decision so far.
     * @param ArchivalDecisionSources $sources  The blocks the decision is resolved from.
     *
     * @return array<string, mixed> The decision, with period and date.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function withPeriodAndDate(array $decision, ArchivalDecisionSources $sources): array {
        $decision['retentionPeriod'] = $sources->firstText('retention.bewaartermijn', 'tmlo.bewaarTermijn', 'annotation.effectiveRetention');
        $decision['disposalDate'] = $sources->firstText(
            'retention.archiefactiedatum',
            'tmlo.archiefactiedatum',
            'declared.disposalDate',
            'annotation.expiresAt'
        );

        return $decision;
    }//end withPeriodAndDate()

    /**
     * Add WHERE the answer came from, and the selection list it rests on.
     *
     * So a reader can tell a selectielijst obligation from a schema default
     * from a hand-set date. Without this a records officer sees a destruction
     * date and cannot say who claimed it.
     *
     * @param array<string, mixed>    $decision The decision so far.
     * @param ArchivalDecisionSources $sources  The blocks the decision is resolved from.
     *
     * @return array<string, mixed> The decision, with its basis and provenance.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function withProvenance(array $decision, ArchivalDecisionSources $sources): array {
        $decision['basis'] = $this->resolveBasis(sources: $sources);
        $decision['source'] = ArchivalText::fromString(value: ($sources->retention['selectielijstBron'] ?? null));
        $decision = $this->withSourceProvenance(decision: $decision, retention: $sources->retention);

        return $this->withProcessRecord(decision: $decision, retention: $sources->retention);
    }//end withProvenance()

    /**
     * Pass the raw annotation evaluation through rather than folding it away.
     *
     * `matchedRule` is the only thing that says WHICH rule in the schema's
     * `x-openregister-archival` block fired, and debugging a wrong destruction
     * date without it means re-evaluating the whole annotation by hand.
     *
     * @param array<string, mixed> $decision   The decision so far.
     * @param array<string, mixed> $annotation The evaluated annotation block.
     *
     * @return array<string, mixed> The decision, with the annotation when there is one.
     */
    private function withAnnotation(array $decision, array $annotation): array {
        if ($annotation !== []) {
            $decision['annotation'] = $this->annotationForRender(annotation: $annotation);
        }

        return $decision;
    }//end withAnnotation()

    /**
     * The decision, or null when nothing was established.
     *
     * Distinct from "kept forever": every field is absent, not merely
     * permissive, so the object genuinely has no archival claim on it and the
     * key is omitted.
     *
     * @param array<string, mixed> $decision The decision without unestablished values.
     *
     * @return array<string, mixed>|null The decision, or null.
     */
    private function establishedOrNull(array $decision): ?array {
        $established = array_filter(
            $decision,
            static function ($value) {
                return $value !== null && $value !== [] && $value !== false;
            }
        );

        if ($established === []) {
            return null;
        }

        return $decision;
    }//end establishedOrNull()

    /**
     * Shape the schema annotation's evaluation for the response.
     *
     * RetentionEvaluator reports "no rule matched, the default applied" as
     * `matchedRule: null`. That null is the one answer a records officer needs
     * when a destruction date looks wrong and no rule explains it, and it did
     * not survive a read: `ObjectsController::show()` strips null values from
     * every response, so on GET the key vanished and "no rule fired" became
     * indistinguishable from "this reader does not know", while the create
     * response still carried it. Only the read path lost it.
     *
     * So the fact travels as a boolean, which the strip keeps: `defaulted` is
     * true when the default applied and false when a rule fired, in which case
     * `matchedRule` still names that rule's index. The name follows the flow
     * decision tables, which already report a table that fell through to its
     * default as `defaulted`. The evaluator's own contract (`int|null`) is left
     * alone: the retention sweep reads it in PHP, where a null loses nothing.
     *
     * A block without a `matchedRule` key at all is passed through untouched,
     * because inventing `defaulted` for it would claim an evaluation that the
     * block does not record.
     *
     * @param array<string, mixed> $annotation The stored annotation evaluation.
     *
     * @return array<string, mixed> The evaluation, with `defaulted` beside `matchedRule`.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-get-on-an-archival-schema-row-surfaces-retention-block
     */
    private function annotationForRender(array $annotation): array {
        if (array_key_exists('matchedRule', $annotation) === false) {
            return $annotation;
        }

        // A null `matchedRule` stays in place here and is dropped with every
        // other null by UnestablishedValues; `defaulted` goes directly after
        // it so the key order reads the same either way.
        $defaulted = ($annotation['matchedRule'] === null);
        $shaped = [];
        foreach ($annotation as $key => $value) {
            $shaped[$key] = $value;
            if ($key === 'matchedRule') {
                $shaped['defaulted'] = $defaulted;
            }
        }

        return $shaped;
    }//end annotationForRender()

    /**
     * Add the three archival facts MDTO asks for and nothing used to write.
     *
     * GAP A3. `aggregatieniveau`, `beperkingGebruik` and `dekkingInTijd`
     * appeared in zero PHP files: the export could only ever omit them, and an
     * omission reads the same as a record that genuinely has none. They now
     * have a source, in the order a reader would expect:
     *
     * 1. the object's own `retention` block, which is the per-object override;
     * 2. the `tmlo` block, under TMLO's Dutch spelling, for objects written
     *    that way;
     * 3. the schema's `x-openregister-archival` annotation, resolved for this
     *    row by {@see RetentionEvaluator}.
     *
     * Each key is emitted only when one of those establishes it. A fact nobody
     * declared stays absent rather than becoming a placeholder, which is what
     * UnestablishedValues enforces for the rest of the block.
     *
     * @param array<string, mixed>    $decision The decision so far.
     * @param ArchivalDecisionSources $sources  The blocks the decision is resolved from.
     *
     * @return array<string, mixed> The decision, with whichever facts are established.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-declare-the-archival-facts-mdto-asks-for
     */
    private function withDeclaredFacts(array $decision, ArchivalDecisionSources $sources): array {
        foreach (self::TMLO_FACT_KEYS as $key => $tmloKey) {
            $value = $this->firstEstablished(
                candidates: [($sources->retention[$key] ?? null), ($sources->tmlo[$tmloKey] ?? null), ($sources->annotation[$key] ?? null)]
            );
            if ($value !== null) {
                $decision[$key] = $value;
            }
        }

        return $decision;
    }//end withDeclaredFacts()

    /**
     * The first candidate that is neither null, an empty string nor an empty array.
     *
     * @param array<int, mixed> $candidates Candidates in priority order.
     *
     * @return mixed The first established candidate, or null.
     */
    private function firstEstablished(array $candidates): mixed {
        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate !== '' && $candidate !== []) {
                return $candidate;
            }
        }

        return null;
    }//end firstEstablished()

    /**
     * Add the Archiefwet record state, and whether it is final.
     *
     * GAP A2. TmloService models `actief → semi_statisch → overgebracht |
     * vernietigd` with a transition matrix and treats the last two as
     * immutable, and none of that reached the abstract layer. Whether a record
     * has been transferred to an e-Depot or destroyed is the single most
     * consequential archival fact about it.
     *
     * `immutable` is derived rather than stored so a consumer never has to know
     * the lifecycle to act on it: it can grey an edit from the boolean alone.
     *
     * @param array<string, mixed>    $decision The decision so far.
     * @param ArchivalDecisionSources $sources  The blocks the decision is resolved from.
     *
     * @return array<string, mixed> The decision, with state.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function withRecordState(array $decision, ArchivalDecisionSources $sources): array {
        $raw = $sources->firstText('retention.archiefstatus', 'tmlo.archiefstatus', 'declared.recordState');

        if ($raw === null) {
            $decision['recordState'] = null;
            return $decision;
        }

        // An unknown state passes through for the same reason an unknown
        // appraisal does: reporting "no state" for a record that carries one is
        // the failure mode that hides a records obligation.
        $state = (RecordState::CANONICAL[$raw] ?? $raw);
        $decision['recordState'] = $state;
        $decision['immutable'] = in_array($state, self::IMMUTABLE_STATES, true);

        return $decision;
    }//end withRecordState()

    /**
     * Read the ZGW archival properties the object itself declares.
     *
     * 🔴 THIS IS WHAT MAKES `_retention` ABSTRACT RATHER THAN THEORETICAL.
     * `archiefnominatie` / `archiefactiedatum` / `archiefstatus` are the ZGW
     * contract, and an app that implements the zaak API declares them as
     * ordinary schema properties on its own record — dossiq derives them from a
     * case's resultaattype on close (zrc-021) and writes them there. Reading
     * only `@self.retention` would have left `_retention` empty on exactly the
     * records that HAVE an archival decision, while each app kept reading its
     * own field names, which is the per-app duplication this resolver exists to
     * end.
     *
     * These are not app-specific names: openregister already speaks the same
     * vocabulary in `retention`, in Dutch.
     *
     * `@self.retention` still WINS where both are present: that is a decision
     * recorded against the object through the retention service, and a schema
     * property is what an app wrote for its own API consumers.
     *
     * Both spellings are accepted for each field, because an app writes
     * whichever its own datamodel uses — dossiq's is English by policy.
     *
     * @param ObjectEntity $entity The object being resolved.
     *
     * @return array<string, string> The declared fields, keyed abstractly.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function declaredArchivalFields(ObjectEntity $entity): array {
        $object = ($entity->getObject() ?? []);
        if (is_array($object) === false) {
            return [];
        }

        $found = [];
        foreach (self::DECLARED_FIELDS as $key => $candidates) {
            $value = $this->firstNonEmpty(values: array_map(static fn (string $name) => ($object[$name] ?? null), $candidates));
            if ($value !== null) {
                $found[$key] = $value;
            }
        }

        return $found;
    }//end declaredArchivalFields()

    /**
     * Normalise an appraisal to MDTO's `waardering` vocabulary, in English.
     *
     * @param string|null $value The stored appraisal.
     *
     * @return string|null The canonical appraisal, the raw string when it is one
     *                     this resolver does not know, or null when absent.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function normaliseAppraisal(?string $value): ?string {
        if ($value === null) {
            return null;
        }

        // An unknown value is passed through rather than dropped. Dropping it
        // would report "no appraisal" for an object that carries one this
        // resolver has not been taught, which is the failure mode that hides a
        // records obligation.
        // {@see Appraisal} is the ONE home for this vocabulary. It used to be a
        // private constant here, which meant the destruction and transfer
        // sweeps — the two places that have to ACT on an appraisal — could not
        // see it and wrote their own string literals instead.
        return (Appraisal::CANONICAL[$value] ?? $value);
    }//end normaliseAppraisal()

    /**
     * Resolve the legal-hold state.
     *
     * Reports an inactive hold as `['active' => false]` rather than null when
     * the object has hold HISTORY, because "held in the past and released" is a
     * different fact from "never held", and an archivist reads the difference.
     *
     * @param ObjectEntity $entity The object being resolved.
     * @param array<string, mixed> $retention The stored retention block.
     *
     * @return array<string, mixed>|null The hold state, or null when never held.
     *
     * @spec openspec/specs/archival-destruction-workflow/spec.md
     */
    private function resolveLegalHold(ObjectEntity $entity, array $retention): ?array {
        $hold = ($retention['legalHold'] ?? null);
        if (is_array($hold) === false) {
            return null;
        }

        $state = ['active' => $entity->hasActiveLegalHold()];
        if ($state['active'] === true) {
            $state = array_merge($state, $this->activeHoldDetails(hold: $hold));
        }

        return $this->withReleasedCount(state: $state, hold: $hold);
    }//end resolveLegalHold()

    /**
     * Add how often a hold was released, when it ever was.
     *
     * @param array<string, mixed> $state The hold state so far.
     * @param array<string, mixed> $hold  The stored legal-hold block.
     *
     * @return array<string, mixed> The hold state.
     */
    private function withReleasedCount(array $state, array $hold): array {
        $history = ($hold['history'] ?? []);
        if (is_array($history) === true && $history !== []) {
            $state['releasedCount'] = count($history);
        }

        return $state;
    }//end withReleasedCount()

    /**
     * Who placed an active hold, when, and why.
     *
     * @param array<string, mixed> $hold The stored legal-hold block.
     *
     * @return array<string, string|null> The reason, placer and placement date.
     */
    private function activeHoldDetails(array $hold): array {
        $details = [];
        foreach (['reason', 'placedBy', 'placedDate'] as $key) {
            $details[$key] = ArchivalText::fromString(value: ($hold[$key] ?? null));
        }

        return $details;
    }//end activeHoldDetails()

    /**
     * Add the selection list's version and the moment it was consulted.
     *
     * GAP B1. The list's NAME is not its VERSION, and the same category
     * carries different retention periods across selectielijst revisions. A
     * decision recorded with only the name says which list it came from but
     * not which list AS IT STOOD, which is the provenance an audit asks for.
     *
     * Each key is omitted rather than nulled when nothing was recorded: an
     * absent key is silence, and a null is a claim that the version was looked
     * for and found to be nothing.
     *
     * @param array $decision  The decision so far
     * @param array $retention The object's stored retention block
     *
     * @return array The decision, with whatever provenance exists
     *
     * @spec openspec/specs/archival-destruction-workflow/spec.md
     */
    private function withSourceProvenance(array $decision, array $retention): array {
        $version = ArchivalText::fromString(value: ($retention['selectionListVersion'] ?? null));
        if ($version !== null) {
            $decision['sourceVersion'] = $version;
        }

        $consultedAt = ArchivalText::fromString(value: ($retention['selectionListConsultedAt'] ?? null));
        if ($consultedAt !== null) {
            $decision['sourceConsultedAt'] = $consultedAt;
        }

        return $decision;
    }//end withSourceProvenance()

    /**
     * Add the archiving process facts: which row, which nomination, what happened.
     *
     * 🔴 A HANDLER ANSWERING A WOO REQUEST NEEDS THE GRONDSLAG IN FRONT OF
     * THEM, not a category code they then have to look up. `disposalCategory`
     * says which class of record this is; `selectionListRow` says which row of
     * which list actually decided, which is the thing an archiefinspecteur
     * asks for.
     *
     * `nomination` carries the status, so an object nothing could nominate
     * reads as `unnominatable` with its reason rather than as an object nobody
     * has got to yet. Those two look identical from an absent appraisal, and
     * only one of them is somebody's problem.
     *
     * `outcome` is the destruction or transfer record once one exists. A
     * transfer decided on a destruction list used to live only on that list,
     * so the record itself could not say it had been handed over.
     *
     * @param array<string, mixed> $decision  The decision so far.
     * @param array<string, mixed> $retention The stored retention block.
     *
     * @return array<string, mixed> The decision, with the process facts.
     *
     * @spec openspec/changes/archiving-as-a-process-with-sign-off/specs/retention-management/spec.md
     */
    private function withProcessRecord(array $decision, array $retention): array {
        $row = ArchivalText::fromString(value: ($retention['selectielijstRow'] ?? null));
        if ($row !== null) {
            $decision['selectionListRow'] = $row;
        }

        foreach (['nomination', 'outcome'] as $key) {
            $record = ($retention[$key] ?? null);
            if (is_array($record) === true && $record !== []) {
                $decision[$key] = $record;
            }
        }

        return $decision;
    }//end withProcessRecord()

    /**
     * Decide which authority the retention period rests on.
     *
     * GAP B2: `selectielijst_not_consulted` is its own answer. When a schema
     * declares a `classification` — meaning it EXPECTS a selectielijst to be
     * applied — and no `selectielijstBron` came back, the honest report is that
     * the list was never consulted, not that the schema decided. An instance
     * that has simply not configured `selectielijstRegister` otherwise gets a
     * plausible-looking default with no signal at all.
     *
     * @param ArchivalDecisionSources $sources  The blocks the decision is resolved from.
     *
     * @return string|null The basis, or null when nothing established one.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function resolveBasis(ArchivalDecisionSources $sources): ?string {
        // In priority order: the first basis whose condition holds answers.
        $bases = [
            'selection_list' => ArchivalText::fromString(value: ($sources->retention['selectielijstBron'] ?? null)) !== null,
            'selection_list_not_consulted' => ArchivalText::fromString(value: ($sources->retention['classification'] ?? null)) !== null,
            'schema' => ArchivalText::fromString(value: ($sources->retention['bewaartermijn'] ?? null)) !== null,
            'tmlo' => (($sources->tmlo['bewaarTermijn'] ?? null) !== null || ($sources->tmlo['archiefnominatie'] ?? null) !== null),
            'record' => $sources->declared !== [],
            'schema_annotation' => ArchivalText::fromString(value: ($sources->annotation['effectiveRetention'] ?? null)) !== null,
        ];

        $basis = array_search(true, $bases, true);
        if ($basis === false) {
            return null;
        }

        return $basis;
    }//end resolveBasis()

    /**
     * Return the first value that is a non-empty string.
     *
     * @param array<int, mixed> $values Candidates in priority order.
     *
     * @return string|null The first usable value, or null.
     *
     * @spec openspec/specs/retention-management/spec.md
     */
    private function firstNonEmpty(array $values): ?string {
        foreach ($values as $value) {
            $candidate = ArchivalText::fromString(value: $value);
            if ($candidate !== null) {
                return $candidate;
            }
        }

        return null;
    }//end firstNonEmpty()

}//end class
