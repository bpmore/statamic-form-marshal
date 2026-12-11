<script setup>
import { Badge } from '@statamic/cms/ui';

defineProps({ level: String, copy: Object });

const colors = { none: 'gray', 'pii-low': 'blue', 'pii-high': 'amber', phi: 'red' };
</script>

<template>
    <Badge :color="colors[level]" :text="copy.levels[level]" />
</template>
