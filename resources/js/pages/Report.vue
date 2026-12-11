<script setup>
import { reactive } from 'vue';
import { Head, Link, router, useForm } from '@statamic/cms/inertia';
import { Button, Card, Header } from '@statamic/cms/ui';
import Findings from '../components/Findings.vue';
import RiskBadge from '../components/RiskBadge.vue';

const props = defineProps({
    rows: Array, showValueHits: Boolean, filters: Object, sites: Array, levels: Array, reportUrl: String,
    alert: String, alertUrl: String, messageWarnings: Array, copy: Object,
});

const selected = reactive({ ...props.filters });
const notice = useForm({ alert: props.alert || '' });

function filter() {
    router.get(props.reportUrl, {
        site: selected.site,
        ...(selected.severity && { severity: selected.severity }),
    }, { preserveScroll: true, replace: true });
}

function dateString(value) {
    return new Date(value).toLocaleDateString();
}
</script>

<template>
    <Head :title="copy.title" />
    <div data-form-marshal-report>
        <Header :title="copy.title" icon="forms" />
        <p class="mb-4">{{ copy.intro }}</p>
        <Card v-if="messageWarnings.length" class="mb-4">
            <ul class="ms-5 list-disc">
                <li v-for="warning in messageWarnings" :key="warning">{{ warning }}</li>
            </ul>
        </Card>

        <Card>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="filter">
                <div class="grid gap-1">
                    <label for="form-marshal-site">{{ copy.site }}</label>
                    <select id="form-marshal-site" v-model="selected.site" class="marshal-select">
                        <option v-for="site in sites" :key="site.value" :value="site.value">{{ site.label }}</option>
                    </select>
                </div>
                <div class="grid gap-1">
                    <label for="form-marshal-severity">{{ copy.severity }}</label>
                    <select id="form-marshal-severity" v-model="selected.severity" class="marshal-select">
                        <option value="">{{ copy.all_levels }}</option>
                        <option v-for="level in levels" :key="level.value" :value="level.value">{{ level.label }}</option>
                    </select>
                </div>
                <Button type="submit" :text="copy.apply_filters" />
            </form>
        </Card>
        <Card class="mt-4">
            <div class="overflow-x-auto">
                <table class="marshal-table">
                    <caption class="sr-only">{{ copy.report_caption }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ copy.form }}</th>
                            <th scope="col">{{ copy.severity }}</th>
                            <th scope="col">{{ copy.reasons }}</th>
                            <th scope="col">{{ copy.approval }}</th>
                            <th scope="col">{{ copy.submissions }}</th>
                            <th scope="col">{{ copy.oldest }}</th>
                            <th v-if="showValueHits" scope="col">{{ copy.value_hits }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="rows.length === 0"><td :colspan="showValueHits ? 7 : 6">{{ copy.no_forms }}</td></tr>
                        <tr v-for="row in rows" :key="row.form">
                            <th scope="row">
                                <Link v-if="row.editUrl" :href="row.editUrl" class="underline">{{ row.title }}</Link>
                                <span v-else>{{ row.title }}</span>
                                <div v-if="row.cleanupUrl">
                                    <Link :href="row.cleanupUrl" class="underline"
                                        :aria-label="copy.cleanup_manage + ' · ' + row.title">{{ copy.cleanup_manage }}</Link>
                                </div>
                            </th>
                            <td><RiskBadge :level="row.severity" :copy="copy" /></td>
                            <td><Findings :reasons="row.reasons" :copy="copy" /></td>
                            <td>
                                <div>{{ copy.approval_statuses[row.approvalStatus] }}</div>
                                <Link v-if="row.approvalUrl" :href="row.approvalUrl" class="underline"
                                    :aria-label="copy.review_approval + ' · ' + row.title">{{ copy.review_approval }}</Link>
                            </td>
                            <td>{{ row.submissions?.count ?? copy.unavailable }}</td>
                            <td>
                                <time v-if="row.submissions?.oldest" :datetime="row.submissions.oldest">
                                    {{ dateString(row.submissions.oldest) }}
                                </time>
                                <span v-else>{{ row.submissions ? copy.no_submissions : copy.unavailable }}</span>
                            </td>
                            <td v-if="showValueHits">
                                {{ row.valueHits
                                    ? copy.value_hits_summary.replace(':matched', row.valueHits.matched).replace(':scanned', row.valueHits.scanned)
                                    : copy.unavailable }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Card v-if="alertUrl" class="mt-4">
            <form class="grid gap-2" @submit.prevent="notice.patch(alertUrl, { preserveScroll: true })">
                <label for="form-marshal-alert" class="font-semibold">{{ copy.alert_heading }}</label>
                <p id="form-marshal-alert-help">{{ copy.alert_help }}</p>
                <textarea id="form-marshal-alert" v-model="notice.alert" maxlength="500" rows="3"
                    :aria-describedby="notice.errors.alert ? 'form-marshal-alert-help form-marshal-alert-error' : 'form-marshal-alert-help'"
                    :aria-invalid="!!notice.errors.alert" class="marshal-select" />
                <p v-if="notice.errors.alert" id="form-marshal-alert-error">{{ notice.errors.alert }}</p>
                <div><Button type="submit" :disabled="notice.processing" :text="copy.save_alert" /></div>
                <p v-if="notice.recentlySuccessful" role="status">{{ copy.alert_saved }}</p>
            </form>
        </Card>
    </div>
</template>

<style scoped>
.marshal-select {
    border: 1px solid currentColor;
    border-radius: .35rem;
    background: var(--color-body-bg, Canvas);
    color: inherit;
    padding: .45rem .65rem;
}

.marshal-table {
    width: 100%;
    text-align: start;
    border-collapse: collapse;
}

.marshal-table :is(th, td) {
    text-align: start;
    padding: .65rem .75rem;
    vertical-align: top;
    border-bottom: 1px solid var(--color-border, #888);
}

.marshal-table th:first-child {
    min-width: 10rem;
}

.marshal-select:focus-visible,
.marshal-table a:focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 2px;
}
</style>
