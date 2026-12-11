<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import { Link, usePage } from '@statamic/cms/inertia';
import { Button, Card } from '@statamic/cms/ui';
import Findings from './Findings.vue';
import RiskBadge from './RiskBadge.vue';

const page = usePage();
const settings = computed(() => page.props?.formMarshalEditor);
const verdict = ref(null);
const state = ref('idle');
const target = shallowRef(null);
let request;

async function check(url) {
    request?.abort();
    verdict.value = null;
    state.value = 'idle';
    if (!url) return;

    const controller = new AbortController();
    request = controller;
    state.value = 'loading';

    try {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        if (!response.ok) throw new Error('Request failed');
        const data = await response.json();
        if (request !== controller) return;
        verdict.value = data;
        state.value = 'ready';
    } catch {
        if (request === controller && !controller.signal.aborted) state.value = 'error';
    }
}

async function placePanel() {
    await nextTick();
    const content = document.getElementById('main-content');
    if (!settings.value || !content) return;
    if (target.value && content.contains(target.value)) return;

    const previous = target.value;
    const slot = document.createElement('div');
    slot.className = 'mx-auto max-w-5xl px-4 pt-4';
    content.prepend(slot);
    target.value = slot;
    await nextTick();
    previous?.remove();
}

watch(() => [page.url, settings.value?.url], () => {
    placePanel();
    check(settings.value?.url);
});
onMounted(() => {
    placePanel();
    check(settings.value?.url);
});
onUnmounted(() => {
    request?.abort();
    target.value?.remove();
});
</script>

<template>
    <Teleport v-if="settings" :to="target || 'body'" :disabled="!target">
        <div class="space-y-3 pb-4">
            <Card v-if="settings.alert">
                <p>{{ settings.alert }}</p>
            </Card>
            <Card v-if="settings.url">
                <section aria-labelledby="form-marshal-editor-heading">
                    <header class="flex flex-wrap items-center gap-2">
                        <h2 id="form-marshal-editor-heading" class="font-semibold">{{ settings.copy.editor_heading }}</h2>
                        <RiskBadge v-if="verdict" :level="verdict.severity" :copy="settings.copy" />
                    </header>
                    <p class="my-2 text-sm">{{ settings.copy.editor_scope }}</p>
                    <div aria-live="polite">
                        <p v-if="state === 'loading'">{{ settings.copy.editor_loading }}</p>
                        <p v-else-if="state === 'error'">{{ settings.copy.editor_failed }}</p>
                        <Findings v-else-if="verdict" :reasons="verdict.reasons" :copy="settings.copy" advice />
                    </div>
                    <p v-if="verdict && verdict.approvalStatus !== 'not_required'" class="mt-3">
                        {{ settings.copy.approval_statuses[verdict.approvalStatus] }}
                        <Link v-if="verdict.approvalUrl" :href="verdict.approvalUrl" class="ms-2 underline">
                            {{ settings.copy.review_approval }}
                        </Link>
                    </p>
                    <Button class="mt-3" :text="settings.copy.check_again" @click="check(settings.url)" />
                </section>
            </Card>
        </div>
    </Teleport>
</template>
