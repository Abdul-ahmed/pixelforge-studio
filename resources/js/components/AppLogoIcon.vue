<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
    >
        <!-- A "P" made of pixels, with one still hot from the forge. -->
        <g fill="currentColor">
            <rect x="6" y="1" width="8" height="8" rx="1.5" />
            <rect x="16" y="1" width="8" height="8" rx="1.5" />
            <rect x="26" y="1" width="8" height="8" rx="1.5" />
            <rect x="6" y="11" width="8" height="8" rx="1.5" />
            <rect x="26" y="11" width="8" height="8" rx="1.5" />
            <rect x="6" y="21" width="8" height="8" rx="1.5" />
            <rect x="16" y="21" width="8" height="8" rx="1.5" />
            <rect x="26" y="21" width="8" height="8" rx="1.5" />
            <rect x="6" y="31" width="8" height="8" rx="1.5" />
        </g>
        <rect x="16" y="11" width="8" height="8" rx="1.5" fill="#f97316" />
    </svg>
</template>
