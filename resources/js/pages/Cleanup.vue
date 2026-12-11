<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@statamic/cms/inertia';
import { Button, Card, Header } from '@statamic/cms/ui';

const props = defineProps({
    title: String, site: String, run: Object, prepareUrl: String, retentionUrl: String,
    retention: Object, reportUrl: String, copy: Object,
});

const operation = ref(props.run);
const pending = computed(() => ['planning', 'preparing', 'queued', 'running'].includes(operation.value?.status));
const dialog = ref(null);
const result = ref(null);
const dialogTrigger = ref(null);
const pollError = ref(false);
const prepare = useForm({ action: 'redact', days: 30 });
const confirm = useForm({ confirmed_count: 0 });
const retentionForm = useForm({ mode: props.retention.mode, days: props.retention.days ?? '' });
let interval;
let request;

watch(() => props.run, async run => {
    operation.value = run;
    pollError.value = false;
    if (run) {
        await nextTick();
        result.value?.focus();
    }
});
watch(() => props.retention, retention => {
    retentionForm.mode = retention.mode;
    retentionForm.days = retention.days ?? '';
});

function message(template, values) {
    return Object.entries(values).reduce((copy, [key, value]) => copy.replace(':' + key, String(value)), template);
}

async function poll() {
    if (!pending.value || request || pollError.value) return;
    const controller = new AbortController();
    request = controller;
    const url = operation.value.statusUrl;
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error('Could not read cleanup progress.');
        const status = await response.json();
        if (operation.value?.statusUrl === url) operation.value = status;
    } catch {
        if (!controller.signal.aborted && operation.value?.statusUrl === url) pollError.value = true;
    } finally {
        request = null;
    }
}

onMounted(() => { interval = window.setInterval(poll, 1500); });
onBeforeUnmount(() => {
    window.clearInterval(interval);
    request?.abort();
});

function openDialog(event) {
    dialogTrigger.value = event.currentTarget;
    dialog.value.showModal();
}

function returnFocus() {
    if (dialogTrigger.value?.isConnected) dialogTrigger.value.focus();
}

function approve() {
    confirm.confirmed_count = operation.value.total;
    dialog.value.close();
    confirm.post(operation.value.confirmUrl, { preserveScroll: true });
}

function trapDialogFocus(event) {
    const buttons = dialog.value.querySelectorAll('button:not([disabled])');
    const first = buttons[0];
    const last = buttons[buttons.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

const destructiveText = computed(() => {
    const action = operation.value?.action === 'redact' ? 'redact' : 'delete';
    const singular = operation.value?.total === 1 ? '_one' : '';
    return props.copy['cleanup_confirm_' + action + singular];
});
</script>

<template>
    <Head :title="copy.cleanup_manage + ' · ' + title" />
    <div data-form-marshal-cleanup class="space-y-4">
        <Header :title="copy.cleanup_manage" icon="forms" />
        <Link v-if="reportUrl" :href="reportUrl" class="underline">{{ copy.back_to_report }}</Link>
        <p>{{ message(copy.cleanup_scope, { form: title, site }) }}</p>

        <Card>
            <section aria-labelledby="marshal-cleanup-heading" class="space-y-4">
                <h2 id="marshal-cleanup-heading" class="font-semibold">{{ copy.cleanup_actions }}</h2>
                <form class="grid max-w-xl gap-3" @submit.prevent="prepare.post(prepareUrl, { preserveScroll: true })">
                    <div class="grid gap-1">
                        <label for="marshal-action">{{ copy.cleanup_action }}</label>
                        <select id="marshal-action" v-model="prepare.action" class="marshal-input">
                            <option v-for="(label, action) in copy.cleanup_actions_labels" :key="action" :value="action">
                                {{ label }}
                            </option>
                        </select>
                        <p v-if="prepare.action === 'redact'" class="text-sm">{{ copy.cleanup_redact_help }}</p>
                        <p v-if="prepare.action === 'export'" class="text-sm">{{ copy.cleanup_export_help }}</p>
                    </div>
                    <div v-if="prepare.action === 'delete'" class="grid gap-1">
                        <label for="marshal-delete-days">{{ copy.cleanup_older_than }}</label>
                        <input id="marshal-delete-days" v-model="prepare.days" type="number" min="1" max="36500" required
                            aria-describedby="marshal-delete-help" :aria-invalid="!!prepare.errors.days" class="marshal-input" />
                        <p id="marshal-delete-help" class="text-sm">{{ copy.cleanup_delete_help }}</p>
                    </div>
                    <div v-if="prepare.hasErrors" role="alert">
                        <p v-for="(error, field) in prepare.errors" :key="field">{{ error }}</p>
                    </div>
                    <div>
                        <Button type="submit" :disabled="prepare.processing || pending"
                            :text="prepare.action === 'export' ? copy.cleanup_prepare_export : copy.cleanup_preview" />
                    </div>
                </form>
            </section>
        </Card>

        <Card v-if="operation">
            <section aria-labelledby="marshal-cleanup-result" class="space-y-3">
                <h2 id="marshal-cleanup-result" ref="result" tabindex="-1" class="font-semibold">
                    {{ copy.cleanup_actions_labels[operation.action] }}
                </h2>
                <div aria-live="polite" aria-atomic="true">
                    <p>{{ copy.cleanup_status[operation.status] }}</p>
                    <p v-if="operation.status === 'preparing'">{{ message(copy.cleanup_checked, { count: operation.checked }) }}</p>
                    <p v-if="operation.status === 'running' && operation.total > 0">
                        {{ message(copy.cleanup_processed, { checked: operation.processed, total: operation.total }) }}
                    </p>
                    <template v-if="operation.status === 'ready'">
                        <p>{{ message(copy.cleanup_exact_count, { count: operation.total }) }}</p>
                        <p v-if="operation.days">{{ message(copy.cleanup_cutoff, { days: operation.days }) }}</p>
                    </template>
                    <p v-if="['complete', 'failed'].includes(operation.status) && operation.action !== 'export'">
                        {{ message(copy.cleanup_affected, { count: operation.changed, total: operation.total }) }}
                    </p>
                    <p v-if="operation.status === 'complete' && operation.action === 'export'">
                        {{ message(copy.cleanup_csv_rows, { count: operation.changed }) }}
                    </p>
                </div>
                <div v-if="pollError" role="alert">
                    <p>{{ copy.cleanup_poll_error }}</p>
                    <Button :text="copy.cleanup_poll_retry" @click="pollError = false; poll()" />
                </div>
                <p v-if="confirm.errors.confirmed_count" role="alert">{{ confirm.errors.confirmed_count }}</p>
                <Button v-if="operation.confirmUrl && operation.total > 0"
                    :text="copy.cleanup_show_confirmation" :disabled="confirm.processing" @click="openDialog" />
                <a v-if="operation.downloadUrl" :href="operation.downloadUrl" download class="underline">{{ copy.cleanup_download }}</a>
            </section>
        </Card>

        <Card>
            <section aria-labelledby="marshal-retention-heading" class="space-y-3">
                <h2 id="marshal-retention-heading" class="font-semibold">{{ copy.retention_heading }}</h2>
                <p>{{ retention.effectiveDays === null
                    ? copy.retention_is_off : message(copy.retention_is_on, { days: retention.effectiveDays }) }}</p>
                <form class="grid max-w-xl gap-3" @submit.prevent="retentionForm.patch(retentionUrl, { preserveScroll: true })">
                    <div class="grid gap-1">
                        <label for="marshal-retention-mode">{{ copy.retention_schedule }}</label>
                        <select id="marshal-retention-mode" v-model="retentionForm.mode" class="marshal-input">
                            <option value="inherit">{{ copy.retention_inherit }}</option>
                            <option value="off">{{ copy.retention_off }}</option>
                            <option value="custom">{{ copy.retention_custom }}</option>
                        </select>
                        <p v-if="retentionForm.mode === 'inherit'" class="text-sm">{{ retention.defaultDays === null
                            ? copy.retention_default_off : message(copy.retention_default_on, { days: retention.defaultDays }) }}</p>
                    </div>
                    <div v-if="retentionForm.mode === 'custom'" class="grid gap-1">
                        <label for="marshal-retention-days">{{ copy.retention_days }}</label>
                        <input id="marshal-retention-days" type="number" v-model="retentionForm.days" min="1" max="36500" required
                            aria-describedby="marshal-retention-help" :aria-invalid="!!retentionForm.errors.days" class="marshal-input" />
                    </div>
                    <p id="marshal-retention-help" class="text-sm">{{ copy.retention_help }}</p>
                    <div v-if="retentionForm.hasErrors" role="alert">
                        <p v-for="(error, field) in retentionForm.errors" :key="field">{{ error }}</p>
                    </div>
                    <div><Button type="submit" :disabled="retentionForm.processing" :text="copy.retention_save" /></div>
                    <p v-if="retentionForm.recentlySuccessful" role="status">{{ copy.retention_saved }}</p>
                </form>
            </section>
        </Card>

        <dialog v-if="operation?.confirmUrl" ref="dialog" @close="returnFocus" @keydown.tab="trapDialogFocus"
            aria-labelledby="marshal-confirm-title" aria-describedby="marshal-confirm-description" class="marshal-dialog">
            <div class="space-y-4">
                <h2 id="marshal-confirm-title" class="font-semibold">{{ message(destructiveText, { count: operation.total }) }}</h2>
                <p id="marshal-confirm-description">{{ message(copy.cleanup_confirmation_scope, { form: title, site }) }}</p>
                <div class="flex flex-wrap gap-3">
                    <Button autofocus :text="copy.cleanup_cancel" @click="dialog.close()" />
                    <Button :text="message(destructiveText, { count: operation.total })" variant="danger"
                        :disabled="confirm.processing" @click="approve" />
                </div>
            </div>
        </dialog>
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

.marshal-dialog {
    width: min(32rem, 90vw);
    margin: auto;
    padding: 1.25rem;
    background: var(--color-body-bg, Canvas);
    color: var(--color-body-text, CanvasText);
    border: 1px solid currentColor;
    border-radius: .5rem;
}

.marshal-dialog::backdrop {
    background: rgb(0 0 0 / 60%);
}

:where(.marshal-input, a, h2):focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 2px;
}
</style>
