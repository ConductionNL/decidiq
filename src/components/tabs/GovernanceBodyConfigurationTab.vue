<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Body page tab: the body's governance configuration (generic-body-configuration).

 Shows how members' agenda items reach the agenda (`agendaSubmission`) and
 who opens a written round (`writtenRoundOpeners`), with the default a body
 without the setting gets, and opens the body's configuration page, or sets
 one up with the defaults written out when the body has none yet.
-->
<template>
	<div
		class="decidiq-tab decidiq-tab--body-configuration"
		data-testid="body-configuration-tab">
		<div class="decidiq-tab__header">
			<h3 class="decidiq-tab__title">
				{{ t('decidiq', 'Governance configuration') }}
			</h3>
			<div class="decidiq-tab__header-actions">
				<NcButton
					v-if="configuration"
					variant="primary"
					data-testid="body-configuration-open"
					@click="openConfiguration(configuration.id)">
					{{ t('decidiq', 'Open configuration') }}
				</NcButton>
				<NcButton
					v-else-if="!loading"
					variant="primary"
					data-testid="body-configuration-create"
					:disabled="creating"
					@click="createConfiguration">
					{{ t('decidiq', 'Set up configuration') }}
				</NcButton>
			</div>
		</div>

		<CnNoteCard
			v-if="error"
			data-testid="body-configuration-error"
			type="error"
			:title="t('decidiq', 'Could not load the configuration')">
			{{ error }}
		</CnNoteCard>

		<p v-if="!loading && !configuration" class="decidiq-tab__muted">
			{{
				t(
					'decidiq',
					'This body has no configuration yet, so it uses the defaults below.',
				)
			}}
		</p>

		<dl v-if="!loading" class="decidiq-body-configuration__settings">
			<dt>{{ t('decidiq', 'Agenda submission') }}</dt>
			<dd data-testid="body-configuration-agenda-submission">
				{{ agendaSubmissionLabel }}
			</dd>
			<dt>{{ t('decidiq', 'Who opens a written round') }}</dt>
			<dd data-testid="body-configuration-written-round-openers">
				{{ writtenRoundOpenersLabel }}
			</dd>
		</dl>
	</div>
</template>

<script>
import { CnNoteCard } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import {
	agendaSubmissionOf,
	configurationOf,
	newConfiguration,
	writtenRoundOpenersOf,
} from '../../utils/bodyGovernanceConfiguration.js'
import { saveOrThrow } from '../../utils/saveOrThrow.js'
import { objectIdLoader } from './objectIdLoader.js'
import { ensureRelationType } from './useRelationStore.js'

const SCHEMA = 'body-governance-configuration'

export default {
	name: 'GovernanceBodyConfigurationTab',

	components: { CnNoteCard, NcButton },

	mixins: [objectIdLoader],

	data() {
		return {
			loading: true,
			creating: false,
			error: '',
			configuration: null,
		}
	},

	computed: {
		/**
		 * How members' items reach the agenda, in words.
		 *
		 * @return {string}
		 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
		 */
		agendaSubmissionLabel() {
			return agendaSubmissionOf(this.configuration) === 'direct'
				? this.t('decidiq', 'A member\'s item goes straight onto the agenda')
				: this.t(
						'decidiq',
						'The chair accepts a member\'s item before it joins the agenda',
					)
		},

		/**
		 * Who opens a written round, in words.
		 *
		 * @return {string}
		 * @spec openspec/changes/members-open-written-rounds/specs/generic-body-configuration/spec.md
		 */
		writtenRoundOpenersLabel() {
			return writtenRoundOpenersOf(this.configuration) === 'members'
				? this.t('decidiq', 'Every member')
				: this.t('decidiq', 'The chair, vice-chair or secretary')
		},
	},

	methods: {
		/**
		 * Read the body's configuration.
		 *
		 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
		 */
		async load() {
			if (!this.objectId) return
			this.loading = true
			this.error = ''
			try {
				this.configuration = await this.fetchConfiguration()
			} catch (e) {
				this.error = e?.message || this.t('decidiq', 'Loading failed.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The body's own configuration, or null when it has none.
		 *
		 * @return {Promise<?object>}
		 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
		 */
		async fetchConfiguration() {
			const configurations = await ensureRelationType(SCHEMA).fetchCollection(
				SCHEMA,
				{ governanceBody: this.objectId, _limit: 10 },
			)
			return configurationOf(configurations, this.objectId)
		},

		/**
		 * Set up the body's configuration with the defaults, then open it.
		 *
		 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
		 */
		async createConfiguration() {
			this.creating = true
			this.error = ''
			try {
				this.configuration = await saveOrThrow(ensureRelationType(SCHEMA), SCHEMA, newConfiguration(this.objectId))
				this.openConfiguration(this.configuration?.id)
			} catch (e) {
				this.error = e?.message || this.t('decidiq', 'The configuration could not be set up.')
			} finally {
				this.creating = false
			}
		},

		/**
		 * @param {string} id The configuration.
		 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
		 */
		openConfiguration(id) {
			if (!id) return
			this.$router.push({ name: 'BodyConfigurationDetail', params: { id } })
		},
	},
}
</script>

<style scoped src="./relationTab.css"></style>

<style scoped>
.decidiq-body-configuration__settings {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 4);
	margin: 0;
}

.decidiq-body-configuration__settings dt {
	font-weight: bold;
}

.decidiq-body-configuration__settings dd {
	margin: 0;
}
</style>
