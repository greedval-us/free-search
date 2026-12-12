<script setup lang="ts">
import { computed } from 'vue';
import AnalyticsControlPanel from '@/components/ui/analytics/AnalyticsControlPanel.vue';
import { useI18n } from '@/composables/useI18n';
import type { useSocialAnalytics } from '@/composables/useSocialAnalytics';
import type { SocialSource } from './useSocialBreakdown';

const props = defineProps<{
    source: SocialSource;
    loading: boolean;
    canRun: boolean;
    canUseReportActions: boolean;
    error: string | null;
    pagesMax: number;
    limitMax: number;
}>();
const emit = defineEmits<{
    run: [];
    openReport: [];
    downloadReport: [];
    clampLimit: [];
    clampPages: [];
}>();
const panelCollapsed = defineModel<boolean>('collapsed', { required: true });
const form = defineModel<
    ReturnType<typeof useSocialAnalytics>['form']['value']
>({ required: true });
const { t } = useI18n();
const resolveLabel = computed(() =>
    props.source === 'mastodon'
        ? t('mastodon.search.resolveRemote')
        : t('bluesky.analytics.resolveProfile')
);
</script>

<template>
    <AnalyticsControlPanel
        :title="t(`${source}.analytics.title`)"
        :help-label="t(`${source}.help.label`)"
        :help-text="t(`${source}.analytics.hint`)"
        :subtitle="t(`${source}.analytics.hint`)"
        :collapsed-text="t(`${source}.analytics.collapsed`)"
        :collapsed="panelCollapsed"
        :loading="loading"
        :can-run="canRun"
        :can-use-report-actions="canUseReportActions"
        :run-label="t(`${source}.analytics.refresh`)"
        :loading-label="t(`${source}.analytics.loading`)"
        :report-label="t(`${source}.analytics.report`)"
        :download-report-label="t(`${source}.analytics.downloadReport`)"
        @update:collapsed="panelCollapsed = $event"
        @run="emit('run')"
        @open-report="emit('openReport')"
        @download-report="emit('downloadReport')"
    >
        <template #fields>
            <div class="grid gap-2.5 md:grid-cols-2 xl:grid-cols-12">
                <label class="intel-field xl:col-span-2">
                    <span class="intel-label">{{
                        t(`${source}.analytics.mode`)
                    }}</span>
                    <select v-model="form.mode" class="intel-select">
                        <option value="account">
                            {{ t(`${source}.analytics.modes.account`) }}
                        </option>
                        <option value="hashtag">
                            {{ t(`${source}.analytics.modes.hashtag`) }}
                        </option>
                    </select>
                </label>

                <label class="intel-field xl:col-span-4">
                    <span class="intel-label">{{
                        t(`${source}.analytics.target`)
                    }}</span>
                    <input
                        v-model="form.target"
                        type="text"
                        class="intel-input"
                        :placeholder="
                            form.mode === 'account'
                                ? t(`${source}.analytics.accountPlaceholder`)
                                : t(`${source}.analytics.hashtagPlaceholder`)
                        "
                    />
                </label>

                <label class="intel-field xl:col-span-2">
                    <span class="intel-label">{{
                        t(`${source}.analytics.limit`)
                    }}</span>
                    <input
                        v-model.number="form.limit"
                        type="number"
                        min="1"
                        :max="limitMax"
                        class="intel-input"
                        @change="emit('clampLimit')"
                    />
                </label>

                <label class="intel-field xl:col-span-2">
                    <span class="intel-label">{{
                        t(`${source}.analytics.pages`)
                    }}</span>
                    <input
                        v-model.number="form.pages"
                        type="number"
                        min="1"
                        :max="pagesMax"
                        class="intel-input"
                        @change="emit('clampPages')"
                    />
                </label>

                <label class="intel-field xl:col-span-1">
                    <span class="intel-label">{{
                        t(`${source}.analytics.dateFrom`)
                    }}</span>
                    <input
                        v-model="form.dateFrom"
                        type="date"
                        class="intel-input"
                    />
                </label>

                <label class="intel-field xl:col-span-1">
                    <span class="intel-label">{{
                        t(`${source}.analytics.dateTo`)
                    }}</span>
                    <input
                        v-model="form.dateTo"
                        type="date"
                        class="intel-input"
                    />
                </label>
            </div>
        </template>
        <template #toolbarLeading>
            <label class="intel-field">
                <span class="intel-label">
                    {{ resolveLabel }}
                </span>
                <span
                    class="flex h-10 items-center gap-3 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <input
                        v-model="form.resolve"
                        type="checkbox"
                        class="h-4 w-4"
                    />
                    <span>{{ resolveLabel }}</span>
                </span>
            </label>
            <p class="intel-inline-note">
                {{ t(`${source}.analytics.targetHint`) }}
            </p>
        </template>
        <template #afterActions>
            <p v-if="error" class="text-sm break-words text-destructive">
                {{ error }}
            </p>
        </template>
    </AnalyticsControlPanel>
</template>
