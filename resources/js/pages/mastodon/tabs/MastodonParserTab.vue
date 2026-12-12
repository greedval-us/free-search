<script setup lang="ts">
import { computed } from 'vue';
import ParserTabLayout from '@/components/ui/parser/ParserTabLayout.vue';
import { useI18n } from '@/composables/useI18n';
import { useStageLabel } from '@/composables/useStageLabel';
import { useMastodonParser } from '../composables/useMastodonParser';
import MastodonParserHistoryPanel from './components/MastodonParserHistoryPanel.vue';

const { t } = useI18n();

const {
    form,
    settingsCollapsed,
    loading,
    stopping,
    error,
    progress,
    stage,
    processedStatuses,
    processedComments,
    downloadUrl,
    downloadJsonUrl,
    historyItems,
    historyLoading,
    historyRetentionDays,
    canStart,
    start,
    stop,
    download,
    downloadJson,
    downloadHistoryRun,
    downloadHistoryRunJson,
} = useMastodonParser(t);

const stageLabel = useStageLabel(stage, (value) =>
    t(`mastodon.parser.progress.stage.${value}`)
);

const progressStats = computed(() => [
    {
        label: t('mastodon.parser.progress.statuses'),
        value: processedStatuses.value,
    },
    {
        label: t('mastodon.parser.progress.comments'),
        value: processedComments.value,
    },
]);
</script>

<template>
    <ParserTabLayout
        :title="t('mastodon.parser.title')"
        :help-label="t('mastodon.help.label')"
        :help-text="t('mastodon.parser.help.overview')"
        :subtitle="t('mastodon.parser.subtitle')"
        :collapsed-text="t('mastodon.parser.collapsed')"
        :settings-collapsed="settingsCollapsed"
        :loading="loading"
        :stopping="stopping"
        :can-start="canStart"
        :download-url="downloadUrl"
        :download-json-url="downloadJsonUrl"
        :start-label="t('mastodon.parser.start')"
        :collecting-label="t('mastodon.parser.collecting')"
        :stop-label="t('mastodon.parser.stop')"
        :download-label="t('mastodon.parser.download')"
        :download-json-label="t('mastodon.parser.downloadJson')"
        :progress-title="t('mastodon.parser.progress.title')"
        :stage-label="stageLabel"
        :stage="stage"
        :progress="progress"
        :stats="progressStats"
        @update:settings-collapsed="settingsCollapsed = $event"
        @start="start"
        @stop="stop"
        @download="download"
        @download-json="downloadJson"
    >
        <template #fields>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-12">
                <label class="intel-field xl:col-span-12">
                    <span class="intel-label">{{
                        t('mastodon.parser.account')
                    }}</span>
                    <input
                        v-model="form.account"
                        type="text"
                        class="intel-input"
                        :placeholder="t('mastodon.parser.accountPlaceholder')"
                    />
                </label>
            </div>

            <div class="intel-section text-muted-foreground">
                {{ t('mastodon.parser.hint') }}
            </div>
        </template>
        <template #afterActions>
            <p v-if="error" class="text-sm break-words text-destructive">
                {{ error }}
            </p>
        </template>
    </ParserTabLayout>

    <MastodonParserHistoryPanel
        :items="historyItems"
        :loading="historyLoading"
        :retention-days="historyRetentionDays"
        @download="downloadHistoryRun"
        @download-json="downloadHistoryRunJson"
    />
</template>
