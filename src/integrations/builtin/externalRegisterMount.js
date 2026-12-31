// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
/**
 * The external register card together with the Vue it mounts under.
 *
 * The global script loads this one module when the card first renders, so
 * the card and Vue arrive in one lazy chunk. Loading Vue with its own
 * `import('vue')` made a second lazy chunk that needed the global script's
 * shared vendor chunk (2.3 MB) on the Dashboard.
 */
import ExternalRegisterCard from './ExternalRegisterCard.vue'

export { createApp } from 'vue'

export default ExternalRegisterCard
