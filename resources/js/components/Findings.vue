<script setup>
import RiskBadge from './RiskBadge.vue';

defineProps({ reasons: Array, copy: Object, advice: Boolean });
</script>

<template>
    <p v-if="reasons.length === 0">{{ copy.none_found }}</p>
    <ul v-else class="space-y-2">
        <li v-for="(reason, index) in reasons" :key="index">
            <strong>{{ reason.label || copy.form_context }}</strong>
            <span v-if="reason.match"> · {{ reason.match }}</span>
            <span v-else> · {{ reason.rule }}</span>
            <span v-if="copy.sources[reason.source]"> ({{ copy.sources[reason.source] }})</span>
            <RiskBadge v-if="advice && reason.field && reason.severity !== 'none'" class="ms-2" :level="reason.severity" :copy="copy" />
            <p v-if="advice" class="text-sm">{{ copy[reason.kind + '_suggestion'] }}</p>
        </li>
    </ul>
</template>
