<script setup>
import { Head, Link, useForm } from '@statamic/cms/inertia';
import { Button, Card, Header } from '@statamic/cms/ui';
import RiskBadge from '../components/RiskBadge.vue';

const props = defineProps({
    title: String, severity: String, reviewFields: Array, reviewHash: String,
    approvalStatus: String, blocked: Boolean, acknowledgeUrl: String, approveUrl: String,
    exceptions: Array, acknowledgements: Array, expiryMin: String, expiryMax: String,
    timeZone: String, reportUrl: String, editorUrl: String, copy: Object,
});

const exception = useForm({ scope: 'all', fields: [], reason: '', expires_on: '' });
const acknowledgement = useForm({ confirmed: false });

function save(form, url) {
    form.transform(data => ({ ...data, blueprint_hash: props.reviewHash }))
        .post(url, { preserveScroll: true, onSuccess: () => form.reset() });
}

function dateTime(value) {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium', timeStyle: 'short', timeZone: props.timeZone,
    }).format(new Date(value));
}
</script>

<template>
    <Head :title="copy.approvals_title + ' · ' + title" />
    <div data-form-marshal-approvals class="space-y-4">
        <Header :title="title" icon="forms" />
        <div v-if="reportUrl || editorUrl" class="flex flex-wrap gap-4">
            <Link v-if="reportUrl" :href="reportUrl" class="underline">{{ copy.back_to_report }}</Link>
            <Link v-if="editorUrl" :href="editorUrl" class="underline">{{ copy.open_editor }}</Link>
        </div>

        <Card>
            <section aria-labelledby="form-marshal-approval-heading" class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 id="form-marshal-approval-heading" class="font-semibold">{{ copy.approvals_title }}</h2>
                    <RiskBadge :level="severity" :copy="copy" />
                </div>
                <p aria-live="polite">
                    {{ copy.approval_statuses[approvalStatus] }}. {{ blocked ? copy.approval_closed : copy.approval_open }}
                </p>
                <div v-if="reviewFields.length">
                    <h3 class="font-semibold">{{ copy.approval_fields }}</h3>
                    <ul class="ms-5 list-disc">
                        <li v-for="field in reviewFields" :key="field.field">
                            {{ field.label || field.field }} <span class="text-sm">({{ field.field }})</span>
                        </li>
                    </ul>
                </div>
                <p v-else-if="approveUrl || acknowledgeUrl">{{ copy.approval_form_wide }}</p>
            </section>
        </Card>

        <Card v-if="approveUrl">
            <h2 id="form-marshal-exception-heading" class="mb-3 font-semibold">{{ copy.approve }}</h2>
            <form aria-labelledby="form-marshal-exception-heading" class="grid max-w-xl gap-4"
                @submit.prevent="save(exception, approveUrl)">
                <div class="grid gap-1">
                    <label for="form-marshal-reason">{{ copy.approval_reason }}</label>
                    <textarea id="form-marshal-reason" v-model="exception.reason" required maxlength="1000" rows="3"
                        aria-describedby="form-marshal-reason-help" :aria-invalid="!!exception.errors.reason" class="marshal-input" />
                    <p id="form-marshal-reason-help" class="text-sm">{{ copy.approval_reason_help }}</p>
                </div>
                <div class="grid gap-1">
                    <label for="form-marshal-scope">{{ copy.approval_scope }}</label>
                    <select id="form-marshal-scope" v-model="exception.scope" class="marshal-input"
                        aria-describedby="form-marshal-scope-help" :aria-invalid="!!exception.errors.scope">
                        <option value="all">{{ copy.scope_all }}</option>
                        <option v-if="reviewFields.length" value="named">{{ copy.scope_named }}</option>
                    </select>
                    <p id="form-marshal-scope-help" class="text-sm">{{ copy.scope_help }}</p>
                </div>
                <fieldset v-if="exception.scope === 'named'" class="space-y-2">
                    <legend>{{ copy.scope_fields }}</legend>
                    <label v-for="field in reviewFields" :key="field.field" class="flex items-start gap-2">
                        <input v-model="exception.fields" type="checkbox" :value="field.field" class="mt-1" />
                        <span>{{ field.label || field.field }} ({{ field.field }})</span>
                    </label>
                </fieldset>
                <div class="grid gap-1">
                    <label for="form-marshal-expiry">{{ copy.expires_on }}</label>
                    <input id="form-marshal-expiry" v-model="exception.expires_on" type="date" required
                        :min="expiryMin" :max="expiryMax" aria-describedby="form-marshal-expiry-help"
                        :aria-invalid="!!exception.errors.expires_on" class="marshal-input" />
                    <p id="form-marshal-expiry-help" class="text-sm">{{ copy.expiry_help }} ({{ timeZone }})</p>
                </div>
                <div v-if="exception.hasErrors" role="alert">
                    <p>{{ copy.approval_errors }}</p>
                    <ul class="ms-5 list-disc">
                        <li v-for="(error, field) in exception.errors" :key="field">{{ error }}</li>
                    </ul>
                </div>
                <div><Button type="submit" :disabled="exception.processing" :text="copy.approve" /></div>
                <p v-if="exception.recentlySuccessful" role="status">{{ copy.approval_saved }}</p>
            </form>
        </Card>

        <Card v-if="acknowledgeUrl">
            <h2 id="form-marshal-ack-heading" class="mb-3 font-semibold">{{ copy.acknowledge }}</h2>
            <form aria-labelledby="form-marshal-ack-heading" class="grid gap-3"
                @submit.prevent="save(acknowledgement, acknowledgeUrl)">
                <label class="flex items-start gap-2">
                    <input v-model="acknowledgement.confirmed" type="checkbox" required class="mt-1" />
                    <span>{{ copy.ack_confirm }}</span>
                </label>
                <div v-if="acknowledgement.hasErrors" role="alert">
                    <p>{{ copy.approval_errors }}</p>
                    <ul class="ms-5 list-disc">
                        <li v-for="(error, field) in acknowledgement.errors" :key="field">{{ error }}</li>
                    </ul>
                </div>
                <div><Button type="submit" :disabled="acknowledgement.processing" :text="copy.acknowledge" /></div>
                <p v-if="acknowledgement.recentlySuccessful" role="status">{{ copy.ack_saved }}</p>
            </form>
        </Card>

        <template v-for="history in [
            { id: 'exceptions', title: copy.exception_history, records: exceptions, visible: approveUrl },
            { id: 'acknowledgements', title: copy.ack_history, records: acknowledgements, visible: acknowledgeUrl },
        ]" :key="history.id">
            <Card v-if="history.visible || history.records.length">
                <section :aria-labelledby="'form-marshal-' + history.id">
                    <h2 :id="'form-marshal-' + history.id" class="mb-2 font-semibold">{{ history.title }}</h2>
                    <p v-if="!history.records.length">{{ copy.history_empty }}</p>
                    <ol v-else class="space-y-3">
                        <li v-for="record in history.records" :key="record.id" class="border-t pt-3">
                            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                                <dt>{{ copy.history_actor }}</dt><dd>{{ record.actor }}</dd>
                                <dt>{{ copy.history_date }}</dt>
                                <dd><time :datetime="record.at">{{ dateTime(record.at) }}</time></dd>
                                <dt>{{ copy.approval_scope }}</dt>
                                <dd>{{ record.scope === 'all' ? copy.scope_all : record.scope.join(', ') || copy.approval_form_wide }}</dd>
                                <template v-if="record.reason">
                                    <dt>{{ copy.approval_reason }}</dt><dd class="whitespace-pre-wrap break-words">{{ record.reason }}</dd>
                                </template>
                                <template v-if="record.expiresAt">
                                    <dt>{{ copy.history_expiry }}</dt>
                                    <dd><time :datetime="record.expiresAt">{{ dateTime(record.expiresAt) }}</time></dd>
                                </template>
                                <template v-if="record.voidedAt">
                                    <dt>{{ copy.history_voided }}</dt>
                                    <dd><time :datetime="record.voidedAt">{{ dateTime(record.voidedAt) }}</time></dd>
                                </template>
                            </dl>
                        </li>
                    </ol>
                </section>
            </Card>
        </template>
    </div>
</template>

<style scoped>
.marshal-input {
    border: 1px solid currentColor;
    border-radius: .35rem;
    background: var(--color-body-bg, Canvas);
    color: inherit;
    padding: .45rem .65rem;
}

:where(.marshal-input, input, a):focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 2px;
}
</style>
